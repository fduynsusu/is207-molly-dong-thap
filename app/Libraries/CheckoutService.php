<?php

namespace App\Libraries;

use App\Models\CartModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\I18n\Time;
use Config\Database;
use DomainException;
use Throwable;

/**
 * CODE-11 · Checkout (thao tác O1, docs/code-04-contract.md).
 *
 * Tạo đơn cho Guest/Customer: máy chủ tính lại giá từ DB, lưu snapshot SKU/giá,
 * cọc 30% và hạn cọc gốc 24 giờ; chống gửi lặp bằng orders.idempotency_key.
 * Đặt đơn KHÔNG giữ/trừ farm_stocks. Đề xuất trại (S1) thuộc CODE-12 nên đơn
 * mới luôn ở NEEDS_COORDINATION và chưa có order_allocations.
 */
class CheckoutService
{
    public const STATUS_NEW            = 'NEEDS_COORDINATION';
    public const PAYMENT_STATUS_NEW    = 'UNPAID';
    public const SHIPPING_FEE_ESTIMATE = 'ESTIMATED';
    public const PAYMENT_METHODS       = ['COD', 'TRANSFER'];

    public const DEPOSIT_HOURS      = 24;
    public const ACCESS_TOKEN_HOURS = 72;
    public const MAX_QUANTITY       = 999;
    public const MAX_NOTE_LENGTH    = 200;

    /** Bỏ ký tự dễ nhầm (0/O, 1/I/L) để khách gõ lại mã không sai. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private BaseConnection $db;
    private CartModel $catalog;
    private PricingService $pricing;
    private B2bEligibilityService $eligibility;

    public function __construct(
        ?BaseConnection $db = null,
        ?PricingService $pricing = null,
        ?B2bEligibilityService $eligibility = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->catalog     = new CartModel($this->db);
        $this->pricing     = $pricing ?? new PricingService();
        $this->eligibility = $eligibility ?? new B2bEligibilityService($this->db);
    }

    /**
     * Tính tiền đơn từ dữ liệu DB (không tin giá trình duyệt gửi lên).
     *
     * @param array<int|string, int|string> $lines   sku_id => số lượng (giỏ CODE-08)
     * @param array<string, mixed>|null      $profile hồ sơ B2B đã qua checkEligibility, null = B2C
     *
     * @return array{items: list<array<string, mixed>>, pricing: array<string, int|float>}
     *
     * @throws CheckoutException khi giỏ rỗng, SKU ngừng bán hoặc thiếu giá sỉ
     */
    public function quote(array $lines, ?array $profile = null): array
    {
        if ($lines === []) {
            throw new CheckoutException('Giỏ hàng đang trống.');
        }

        $isB2b    = $profile !== null;
        $items    = [];
        $subtotal = 0;

        foreach ($lines as $skuId => $quantity) {
            $skuId    = (int) $skuId;
            $quantity = (int) $quantity;

            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw new CheckoutException('Số lượng mỗi SKU phải từ 1 đến ' . self::MAX_QUANTITY . '.');
            }

            $sku = $this->catalog->findActiveSku($skuId);
            if ($sku === null) {
                throw new CheckoutException('Có sản phẩm trong giỏ đã ngừng bán. Vui lòng quay lại giỏ hàng để cập nhật.');
            }

            $price = $isB2b ? $this->catalog->findWholesalePrice($skuId) : (string) $sku['unit_price'];
            if ($price === null) {
                throw new CheckoutException('SKU ' . $sku['sku_code'] . ' chưa có giá sỉ nên chưa thể đặt theo hồ sơ B2B.');
            }

            $unitPrice = $this->toVnd($price);
            $lineTotal = $unitPrice * $quantity;
            $subtotal += $lineTotal;

            $items[] = [
                'sku_id'       => $skuId,
                'sku_code'     => (string) $sku['sku_code'],
                'product_name' => (string) $sku['product_name'],
                'sale_unit'    => (string) $sku['sale_unit'],
                'grade'        => $sku['grade'] !== null ? (string) $sku['grade'] : null,
                'image_url'    => $sku['image_url'] ?? null,
                'quantity'     => $quantity,
                'unit_price'   => $unitPrice,
                'line_total'   => $lineTotal,
            ];
        }

        return [
            'items'   => $items,
            'pricing' => $this->pricing->calculate($subtotal, $isB2b),
        ];
    }

    /**
     * Kiểm tra quyền giá sỉ qua hợp đồng CODE-10. Trả về hồ sơ hợp lệ.
     *
     * @return array<string, mixed>
     *
     * @throws CheckoutException khi hồ sơ không hợp lệ (không tự rơi về giá lẻ)
     */
    public function resolveB2bProfile(int $profileId, ?int $customerId, ?string $verifiedGuestEmail): array
    {
        $result = $this->eligibility->checkEligibility($profileId, $customerId, $verifiedGuestEmail);
        if (! $result['eligible']) {
            throw new CheckoutException($result['reason'], ['b2b_profile_id' => $result['reason']]);
        }

        return $result['profile'];
    }

    /**
     * Tạo đơn (O1). Gọi lại cùng idempotency_key trả về đúng đơn đã tạo.
     *
     * @param array<int|string, int|string> $lines     sku_id => số lượng
     * @param array<string, mixed>          $buyer     recipient_name, recipient_phone, buyer_email,
     *                                                 shipping_address, province, ward, note (tùy chọn), payment_method
     * @param array{customer_id?: ?int, b2b_profile_id?: ?int, verified_guest_email?: ?string} $context
     *
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>, access_code: ?string, replayed: bool}
     *               access_code chỉ có ở lần tạo đầu tiên (DB chỉ lưu hash).
     */
    public function placeOrder(array $lines, array $buyer, string $idempotencyKey, array $context = []): array
    {
        $idempotencyKey = trim($idempotencyKey);
        if (! self::isValidIdempotencyKey($idempotencyKey)) {
            throw new CheckoutException('Phiên đặt hàng không hợp lệ. Vui lòng tải lại trang thanh toán.');
        }

        $existing = $this->findByIdempotencyKey($idempotencyKey);
        if ($existing !== null) {
            return $existing;
        }

        $clean      = $this->validateBuyer($buyer);
        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : null;
        $profileId  = isset($context['b2b_profile_id']) ? (int) $context['b2b_profile_id'] : 0;
        $profile    = $profileId > 0
            ? $this->resolveB2bProfile($profileId, $customerId, $context['verified_guest_email'] ?? null)
            : null;

        $quote   = $this->quote($lines, $profile);
        $pricing = $quote['pricing'];

        $now        = Time::now();
        $accessCode = $this->randomCode(10);

        $order = [
            'order_code'              => '',
            'customer_id'             => $customerId,
            'b2b_profile_id'          => $profile !== null ? (int) $profile['id'] : null,
            'order_type'              => $profile !== null ? 'B2B' : 'B2C',
            'buyer_email'             => $clean['buyer_email'],
            'recipient_name'          => $clean['recipient_name'],
            'recipient_phone'         => $clean['recipient_phone'],
            'shipping_address'        => $clean['shipping_address'],
            'selected_payment_method' => $clean['payment_method'],
            'shipping_latitude'       => $clean['shipping_latitude'],
            'shipping_longitude'      => $clean['shipping_longitude'],
            'subtotal'                => $pricing['subtotal'],
            'discount_rate'           => $pricing['discount_rate'],
            'discount_amount'         => $pricing['discount_amount'],
            'goods_total'             => $pricing['goods_total'],
            'shipping_fee'            => 0,
            'shipping_fee_status'     => self::SHIPPING_FEE_ESTIMATE,
            'deposit_amount'          => $pricing['deposit_amount'],
            'deposit_deadline'        => $now->addHours(self::DEPOSIT_HOURS)->toDateTimeString(),
            'access_token_hash'       => hash('sha256', $accessCode),
            'access_token_expires_at' => $now->addHours(self::ACCESS_TOKEN_HOURS)->toDateTimeString(),
            'status'                  => self::STATUS_NEW,
            'payment_status'          => self::PAYMENT_STATUS_NEW,
            'allocation_type'         => null,
            'hub_farm_id'             => null,
            'stock_deducted_at'       => null,
            'created_at'              => $now->toDateTimeString(),
            'handed_over_at'          => null,
            'idempotency_key'         => $idempotencyKey,
        ];

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $order['order_code'] = 'AQ' . $now->format('ymd') . '-' . $this->randomCode(6);

            try {
                $orderId = $this->insertOrder($order, $quote['items']);
            } catch (DatabaseException $e) {
                if (! $this->isDuplicateKey($e)) {
                    throw $e;
                }

                // Cùng khóa vừa được một request song song ghi trước: trả lại đơn đó.
                $existing = $this->findByIdempotencyKey($idempotencyKey);
                if ($existing !== null) {
                    return $existing;
                }

                continue; // Trùng order_code (rất hiếm): sinh mã khác và thử lại.
            }

            $saved = $this->findOrder($orderId);

            return [
                'order'       => $saved['order'],
                'items'       => $saved['items'],
                'access_code' => $accessCode,
                'replayed'    => false,
            ];
        }

        throw new DomainException('Không tạo được mã đơn hàng, vui lòng thử lại.');
    }

    /**
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>}|null
     */
    public function findOrderByCode(string $orderCode): ?array
    {
        $row = $this->db->table('orders')->select('id')->where('order_code', $orderCode)->get()->getRowArray();

        return $row === null ? null : $this->findOrder((int) $row['id']);
    }

    public static function isValidIdempotencyKey(string $key): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $key) === 1;
    }

    public static function newIdempotencyKey(): string
    {
        $bytes    = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @param array<string, mixed>             $order
     * @param list<array<string, mixed>>       $items
     */
    private function insertOrder(array $order, array $items): int
    {
        $this->db->transBegin();

        try {
            $this->db->table('orders')->insert($order);
            $orderId = (int) $this->db->insertID();

            $rows = [];
            foreach ($items as $item) {
                $rows[] = [
                    'order_id'              => $orderId,
                    'sku_id'                => $item['sku_id'],
                    'sku_code_snapshot'     => $item['sku_code'],
                    'product_name_snapshot' => $item['product_name'],
                    'sale_unit_snapshot'    => $item['sale_unit'],
                    'grade_snapshot'        => $item['grade'],
                    'quantity'              => $item['quantity'],
                    'unit_price'            => $item['unit_price'],
                    'line_total'            => $item['line_total'],
                ];
            }
            $this->db->table('order_items')->insertBatch($rows);

            $this->db->transCommit();

            return $orderId;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>, access_code: null, replayed: true}|null
     */
    private function findByIdempotencyKey(string $key): ?array
    {
        $row = $this->db->table('orders')->select('id')->where('idempotency_key', $key)->get()->getRowArray();
        if ($row === null) {
            return null;
        }

        return $this->findOrder((int) $row['id']) + ['access_code' => null, 'replayed' => true];
    }

    /**
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>}
     */
    private function findOrder(int $orderId): array
    {
        $items = $this->db->table('order_items oi')
            ->select('oi.*, s.product_id')
            ->join('skus s', 's.id = oi.sku_id', 'left')
            ->where('oi.order_id', $orderId)->orderBy('oi.id')
            ->get()->getResultArray();

        foreach ($items as &$item) {
            $item['image_url'] = $item['product_id'] !== null
                ? $this->catalog->findProductImage((int) $item['product_id'])
                : null;
            unset($item['product_id']);
        }
        unset($item);

        return [
            'order' => $this->db->table('orders')->where('id', $orderId)->get()->getRowArray(),
            'items' => $items,
        ];
    }

    /**
     * @param array<string, mixed> $buyer
     *
     * @return array{recipient_name: string, recipient_phone: string, buyer_email: string, shipping_address: string, payment_method: string}
     */
    private function validateBuyer(array $buyer): array
    {
        $text = static fn (string $key): string => trim(preg_replace('/\s+/u', ' ', (string) ($buyer[$key] ?? '')));

        $name     = $text('recipient_name');
        $phone    = preg_replace('/[\s.\-]/', '', (string) ($buyer['recipient_phone'] ?? ''));
        $email    = mb_strtolower($text('buyer_email'));
        $address  = $text('shipping_address');
        $ward     = $text('ward');
        $province = $text('province');
        $note     = $text('note');
        $method   = strtoupper($text('payment_method'));

        $errors = [];

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['recipient_name'] = 'Vui lòng nhập họ tên người nhận (tối đa 150 ký tự).';
        }
        if (preg_match('/^(0|\+84)[35789]\d{8}$/D', $phone) !== 1) {
            $errors['recipient_phone'] = 'Số điện thoại chưa đúng định dạng Việt Nam (ví dụ 0900 000 000).';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
            $errors['buyer_email'] = 'Vui lòng nhập email hợp lệ để nhận mã tra cứu đơn.';
        }
        if ($address === '') {
            $errors['shipping_address'] = 'Vui lòng nhập số nhà, tên đường.';
        }
        if ($ward === '') {
            $errors['ward'] = 'Vui lòng nhập phường / xã.';
        }
        if ($province === '') {
            $errors['province'] = 'Vui lòng nhập tỉnh / thành phố.';
        }
        if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            $errors['note'] = 'Ghi chú tối đa ' . self::MAX_NOTE_LENGTH . ' ký tự.';
        }
        if (! in_array($method, self::PAYMENT_METHODS, true)) {
            $errors['payment_method'] = 'Vui lòng chọn cách trả phần còn lại.';
        }

        $fullAddress = implode(', ', array_filter([$address, $ward, $province], static fn ($p) => $p !== ''));
        // Schema chưa có cột ghi chú (Figma MH04 có ô "Ghi chú"): V1 lưu kèm địa chỉ để trại đọc được trên đơn/bản in.
        if ($note !== '') {
            $fullAddress .= ' · Ghi chú: ' . $note;
        }
        if (! isset($errors['shipping_address']) && mb_strlen($fullAddress) > 500) {
            $errors['shipping_address'] = 'Địa chỉ giao hàng quá dài (tối đa 500 ký tự).';
        }

        // CODE-13: tọa độ giao tùy chọn (nút "Dùng vị trí hiện tại"); thiếu thì Admin tổng nhập khi chốt phí.
        $latitude  = $text('shipping_latitude');
        $longitude = $text('shipping_longitude');
        $coords    = [null, null];
        if ($latitude !== '' || $longitude !== '') {
            try {
                $coords = ShippingFeeService::parseCoordinates($latitude, $longitude);
            } catch (PaymentException) {
                $errors['shipping_address'] = 'Vị trí lấy từ trình duyệt không hợp lệ, vui lòng thử lại hoặc bỏ qua.';
            }
        }

        if ($errors !== []) {
            throw new CheckoutException('Vui lòng kiểm tra lại thông tin người nhận.', $errors);
        }

        return [
            'shipping_latitude'  => $coords[0] === null ? null : number_format($coords[0], 7, '.', ''),
            'shipping_longitude' => $coords[1] === null ? null : number_format($coords[1], 7, '.', ''),
            'recipient_name'   => $name,
            'recipient_phone'  => $phone,
            'buyer_email'      => $email,
            'shipping_address' => $fullAddress,
            'payment_method'   => $method,
        ];
    }

    private function toVnd(string $price): int
    {
        if (preg_match('/^\d+(\.0{1,2})?$/D', $price) !== 1) {
            throw new DomainException('Đơn giá VND không hợp lệ.');
        }

        return (int) $price;
    }

    private function randomCode(int $length): string
    {
        $max  = strlen(self::CODE_ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    private function isDuplicateKey(DatabaseException $e): bool
    {
        return $e->getCode() === 1062 || str_contains($e->getMessage(), 'Duplicate entry');
    }
}
