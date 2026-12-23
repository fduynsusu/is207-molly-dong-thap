<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\AquaFish;
use Config\Database;
use DateTimeImmutable;
use Throwable;

/**
 * CODE-13 · Cọc và khoản thu (docs/code-04-contract.md mục 2.1, 2.2, 4 và thao tác P2–P4, S4).
 *
 * - Chỉ khoản `VERIFIED` được cộng vào tiền đã thu; ảnh chứng từ không tự cấp trạng thái đã thu.
 * - `paid_at` (khách chuyển lúc nào) tách khỏi `verified_at` (Admin xác minh lúc nào).
 * - Hạn cọc gốc `deposit_deadline` không bao giờ bị sửa.
 * - Mỗi lần ghi khoản thu có `payments.idempotency_key` (UUID của form): gửi lại trả về khoản đã ghi.
 */
class PaymentService
{
    public const KIND_DEPOSIT = 'DEPOSIT';
    public const KIND_BALANCE = 'BALANCE';

    public const PAYMENT_PENDING  = 'PENDING';
    public const PAYMENT_VERIFIED = 'VERIFIED';
    public const PAYMENT_REJECTED = 'REJECTED';

    public const METHODS = ['TRANSFER', 'COD'];

    /** Trạng thái đơn mà hệ thống còn theo dõi nguồn (cảnh báo 12h nguồn chậm). */
    private const SOURCE_PENDING_STATUSES = ['PENDING_SOURCE', 'NEEDS_COORDINATION'];

    /** payment_status do luồng hủy/hoàn (CODE-18) quản lý: không ghi đè. */
    private const REFUND_STATUSES = ['REFUND_PENDING', 'REFUNDED'];

    private const MIN_AMOUNT        = 1000;
    private const MAX_REFERENCE     = 120;
    private const CLOCK_SKEW_SECOND = 300;

    private BaseConnection $db;
    private AquaFish $config;

    public function __construct(?BaseConnection $db = null, ?AquaFish $config = null)
    {
        $this->db     = $db ?? Database::connect();
        $this->config = $config ?? config(AquaFish::class);
    }

    // ───────────────────────────── Tính tiền

    /**
     * Tổng hợp tiền của một đơn để hiển thị (khách và Admin dùng chung một cách tính).
     *
     * @param array<string, mixed>            $order
     * @param list<array<string, mixed>>|null $payments null → đọc từ DB
     *
     * @return array<string, mixed>
     */
    public function summary(array $order, ?array $payments = null): array
    {
        $payments ??= $this->paymentsFor((int) $order['id']);
        $sums = self::sums($order, $payments);

        $goods        = (int) round((float) $order['goods_total']);
        $deposit      = (int) round((float) $order['deposit_amount']);
        $fee          = (int) round((float) $order['shipping_fee']);
        $feeConfirmed = $order['shipping_fee_status'] === ShippingFeeService::STATUS_CONFIRMED;
        $total        = $goods + $fee;

        return [
            'goods_total'       => $goods,
            'shipping_fee'      => $fee,
            'fee_confirmed'     => $feeConfirmed,
            'fee_known'         => $feeConfirmed || $fee > 0,
            'total'             => $total,
            'deposit_required'  => $deposit,
            'verified_deposit'  => $sums['verified_deposit'],
            'verified_all'      => $sums['verified_all'],
            'pending_amount'    => $sums['pending'],
            'pending_count'     => $sums['pending_count'],
            'deposit_shortfall' => max(0, $deposit - $sums['verified_deposit']),
            'remaining'         => max(0, $total - $sums['verified_all']),
            'after_deposit'     => max(0, $total - max($deposit, $sums['verified_deposit'])),
            'payment_status'    => $this->computePaymentStatus($order, $sums['verified_deposit'], $sums['verified_all']),
        ];
    }

    /**
     * Mục 2.2: UNPAID / DEPOSIT_PARTIAL / DEPOSIT_PAID / PAID. Trạng thái hoàn tiền giữ nguyên (CODE-18).
     *
     * @param array<string, mixed> $order
     */
    public function computePaymentStatus(array $order, int $verifiedDeposit, int $verifiedAll): string
    {
        if (in_array($order['payment_status'], self::REFUND_STATUSES, true)) {
            return (string) $order['payment_status'];
        }
        if ($verifiedAll <= 0) {
            return 'UNPAID';
        }

        $total = (int) round((float) $order['goods_total'] + (float) $order['shipping_fee']);
        if ($order['shipping_fee_status'] === ShippingFeeService::STATUS_CONFIRMED && $verifiedAll >= $total) {
            return 'PAID';
        }

        return $verifiedDeposit >= (int) round((float) $order['deposit_amount']) ? 'DEPOSIT_PAID' : 'DEPOSIT_PARTIAL';
    }

    /**
     * Mục 2.1: hướng dẫn chuyển cọc chỉ mở khi đủ cả ba điều kiện.
     *
     * @param array<string, mixed> $order
     *
     * @return array{open: bool, source_confirmed: bool, fee_confirmed: bool, before_deadline: bool}
     */
    public function depositGate(array $order, ?string $now = null): array
    {
        $gate = [
            'source_confirmed' => $order['status'] === 'SOURCE_CONFIRMED',
            'fee_confirmed'    => $order['shipping_fee_status'] === ShippingFeeService::STATUS_CONFIRMED,
            'before_deadline'  => strtotime($now ?? self::now()) < strtotime((string) $order['deposit_deadline']),
        ];

        return ['open' => $gate['source_confirmed'] && $gate['fee_confirmed'] && $gate['before_deadline']] + $gate;
    }

    // ───────────────────────────── P2 · Khách báo đã chuyển cọc

    /**
     * @param array<string, mixed>  $order
     * @param array<string, string> $input amount, paid_at, reference_code
     *
     * @return array{payment: array<string, mixed>, replayed: bool, duplicate_reference: bool}
     */
    /** Nhánh quá hạn (README "Quá hạn cọc"). Hạn gốc không bao giờ sửa, không tự hủy đơn. */
    public const OVERDUE_FARM_LATE     = 'FARM_LATE';     // nguồn chưa xác nhận / xác nhận sau hạn → đóng đơn cũ, tạo đơn mới (P7)
    public const OVERDUE_CUSTOMER_LATE = 'CUSTOMER_LATE'; // nguồn đã xác nhận trong hạn, cọc thiếu/chưa xác minh → Admin đối soát

    /**
     * Phân loại đơn đã qua hạn cọc gốc mà chưa đủ cọc đúng hạn; null nếu không quá hạn.
     *
     * @param array<string, mixed> $order
     */
    public function overdueBranch(array $order, ?string $now = null): ?string
    {
        $deadline = strtotime((string) $order['deposit_deadline']);
        if (strtotime($now ?? self::now()) < $deadline
            || ! in_array($order['status'], ['NEEDS_COORDINATION', 'PENDING_SOURCE', 'SOURCE_CONFIRMED'], true)) {
            return null; // còn hạn, đã chuẩn bị/giao, hoặc đã hủy
        }

        $deducted = $order['stock_deducted_at'] ?? null;

        return $deducted === null || strtotime((string) $deducted) > $deadline
            ? self::OVERDUE_FARM_LATE
            : self::OVERDUE_CUSTOMER_LATE;
    }

    /**
     * Nhánh khách trễ: Admin tổng đối soát xong và quyết định tiếp tục đơn → PREPARING.
     * Chỉ khi cọc đã xác minh (kể cả chuyển sau hạn) đủ cọc yêu cầu. Gọi lại khi đã PREPARING trả replayed.
     *
     * @return array{order: array<string, mixed>, replayed: bool}
     */
    public function continueAfterOverdue(int $orderId, int $adminId, ?string $now = null): array
    {
        $this->db->transStart();
        $order = $this->lockOrder($orderId);

        if ($order['status'] === 'PREPARING') {
            $this->db->transComplete();

            return ['order' => $order, 'replayed' => true];
        }

        $branch = $this->overdueBranch($order, $now);
        if ($branch !== self::OVERDUE_CUSTOMER_LATE) {
            $this->db->transRollback();

            throw new PaymentException($branch === self::OVERDUE_FARM_LATE
                ? 'Nguồn xác nhận sau hạn cọc: không tiếp tục đơn cũ. Đóng đơn và tạo đơn mới có hạn mới (P7).'
                : 'Chỉ áp dụng cho đơn đã quá hạn cọc mà nguồn được xác nhận trong hạn.');
        }

        $sums = self::sums($order, $this->paymentsFor($orderId));
        if ($order['shipping_fee_status'] !== ShippingFeeService::STATUS_CONFIRMED
            || $sums['verified_deposit'] < (int) round((float) $order['deposit_amount'])) {
            $this->db->transRollback();

            throw new PaymentException('Chưa đủ cọc đã xác minh để tiếp tục đơn. Xác minh khoản thu trước.');
        }

        $this->db->table('orders')->where('id', $orderId)->update(['status' => 'PREPARING']);
        $this->db->transComplete();

        log_message('info', 'CODE-13 continueAfterOverdue order={order} admin={admin} at={at}', [
            'order' => $orderId, 'admin' => $adminId, 'at' => $now ?? self::now(),
        ]);

        return ['order' => $this->db->table('orders')->where('id', $orderId)->get()->getRowArray(), 'replayed' => false];
    }

    public function declareDeposit(array $order, array $input, string $key, ?string $proofPath = null, ?string $now = null): array
    {
        $now = $now ?? self::now();
        $this->assertKey($key);

        $existing = $this->findByKey($key);
        if ($existing !== null) {
            return $this->replay($existing, (int) $order['id']);
        }

        $gate = $this->depositGate($order, $now);
        if (! $gate['open']) {
            throw new PaymentException(match (true) {
                ! $gate['before_deadline']  => 'Đơn đã quá hạn cọc, không nhận khai báo chuyển cọc mới. Vui lòng liên hệ AquaFish.',
                ! $gate['source_confirmed'] => 'Trại chưa xác nhận nguồn. Vui lòng chưa chuyển cọc.',
                default                     => 'AquaFish chưa chốt phí giao. Vui lòng chưa chuyển cọc.',
            });
        }

        $summary = $this->summary($order);
        $errors  = [];

        $amount = self::parseAmount($input['amount'] ?? '');
        if ($amount === null || $amount < self::MIN_AMOUNT) {
            $errors['amount'] = 'Nhập số tiền đã chuyển, tối thiểu 1.000 đ.';
        } elseif ($amount > $summary['remaining']) {
            $errors['amount'] = 'Số tiền lớn hơn số còn phải thanh toán (' . ShippingFeeService::money($summary['remaining']) . ').';
        }

        $paidAt = self::parseDateTime($input['paid_at'] ?? '');
        if ($paidAt === null) {
            $errors['paid_at'] = 'Chọn thời điểm bạn đã chuyển khoản.';
        } elseif (strtotime($paidAt) < strtotime(substr((string) $order['created_at'], 0, 16) . ':00')) {
            // Ô datetime-local chỉ chọn tới phút: chuyển ngay trong phút đặt đơn vẫn hợp lệ.
            $errors['paid_at'] = 'Thời điểm chuyển phải sau lúc đặt đơn.';
        } elseif (strtotime($paidAt) > strtotime($now) + self::CLOCK_SKEW_SECOND) {
            $errors['paid_at'] = 'Thời điểm chuyển không được ở tương lai.';
        }

        $reference = trim((string) ($input['reference_code'] ?? ''));
        if ($reference === '') {
            $errors['reference_code'] = 'Nhập mã giao dịch ngân hàng để Admin đối chiếu.';
        } elseif (mb_strlen($reference) > self::MAX_REFERENCE) {
            $errors['reference_code'] = 'Mã giao dịch tối đa 120 ký tự.';
        }

        if ($errors !== []) {
            throw new PaymentException('Vui lòng kiểm tra lại thông tin chuyển cọc.', $errors);
        }

        $this->db->transBegin();

        try {
            $lockedOrder = $this->lockOrder((int) $order['id']);

            $existing = $this->findByKey($key);

            if ($existing !== null) {
                $result = $this->replay($existing, (int) $order['id']);
            } else {
                if (! $this->depositGate($lockedOrder, $now)['open']) {
                    throw new PaymentException(
                        'Đơn không còn đủ điều kiện báo chuyển cọc.'
                    );
                }

                $result = $this->insertPayment([
                    'order_id'        => (int) $order['id'],
                    'payment_kind'    => self::KIND_DEPOSIT,
                    'method'          => 'TRANSFER',
                    'amount'          => self::decimal($amount),
                    'reference_code'  => $reference,
                    'proof_url'       => $proofPath,
                    'status'          => self::PAYMENT_PENDING,
                    'paid_at'         => $paidAt,
                    'created_at'      => $now,
                    'idempotency_key' => $key,
                ]);
            }

            if ($this->db->transStatus() === false
                || $this->db->transCommit() === false) {
                throw new PaymentException(
                    'Không thể lưu khoản cọc.'
                );
            }

            return $result;

        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    // ───────────────────────────── P3 · Admin tổng xác minh khoản thu

    /**
     * @return array{payment: array<string, mixed>, order: array<string, mixed>, replayed: bool}
     */
    public function verify(int $paymentId, int $adminId, string $decision, ?string $receivedAt = null, ?string $now = null): array
    {
        $now = $now ?? self::now();
        if (! in_array($decision, [self::PAYMENT_VERIFIED, self::PAYMENT_REJECTED], true)) {
            throw new PaymentException('Kết quả xác minh không hợp lệ.');
        }

        $received = null;
        if ($decision === self::PAYMENT_VERIFIED) {
            $received = self::parseDateTime((string) $receivedAt);
            if ($received === null) {
                throw new PaymentException('Nhập thời điểm tiền vào tài khoản.', ['received_at' => 'Chọn thời điểm tiền vào tài khoản.']);
            }
            if (strtotime($received) > strtotime($now) + self::CLOCK_SKEW_SECOND) {
                throw new PaymentException('Thời điểm nhận tiền không được ở tương lai.', ['received_at' => 'Thời điểm nhận không được ở tương lai.']);
            }
        }

        $this->db->transBegin();

        try {
            $payment = $this->db->query('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId])->getRowArray();
            if (! is_array($payment)) {
                throw new PaymentException('Không tìm thấy khoản thu.');
            }
            $order = $this->lockOrder((int) $payment['order_id']);

            // Xác minh lặp (bấm hai lần, gửi lại form): khoản đã xử lý thì giữ nguyên, không cộng lần hai.
            if ($payment['status'] !== self::PAYMENT_PENDING) {
                $this->db->transCommit();

                return ['payment' => $payment, 'order' => $order, 'replayed' => true];
            }
            if ($order['status'] === 'CANCELLED') {
                throw new PaymentException('Đơn đã hủy, khoản thu được xử lý ở luồng hoàn tiền.');
            }

            $this->db->table('payments')->where('id', $paymentId)->update([
                'status'      => $decision,
                'verified_by' => $adminId,
                'verified_at' => $now,
                'received_at' => $received,
            ]);
            $this->refreshOrder((int) $order['id']);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new PaymentException('Không lưu được kết quả xác minh, vui lòng thử lại.');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return [
            'payment'  => $this->db->table('payments')->where('id', $paymentId)->get()->getRowArray(),
            'order'    => $this->db->table('orders')->where('id', (int) $payment['order_id'])->get()->getRowArray(),
            'replayed' => false,
        ];
    }

    // ───────────────────────────── P4 · Admin tổng ghi thu phần còn lại (COD / chuyển khoản)

    /**
     * @param array<string, string> $input amount, method, received_at, reference_code (tùy chọn)
     *
     * @return array{payment: array<string, mixed>, replayed: bool, duplicate_reference: bool}
     */
    public function recordBalance(int $orderId, int $adminId, array $input, string $key, ?string $now = null): array
    {
        $now = $now ?? self::now();
        $this->assertKey($key);

        $existing = $this->findByKey($key);
        if ($existing !== null) {
            return $this->replay($existing, $orderId);
        }

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new PaymentException('Không tìm thấy đơn hàng.');
        }
        if ($order['status'] === 'CANCELLED') {
            throw new PaymentException('Đơn đã hủy, không ghi thu.');
        }
        if ($order['shipping_fee_status'] !== ShippingFeeService::STATUS_CONFIRMED) {
            throw new PaymentException('Chốt phí giao trước khi ghi thu phần còn lại.');
        }

        $summary = $this->summary($order);
        $errors  = [];

        $amount = self::parseAmount($input['amount'] ?? '');
        if ($amount === null || $amount < self::MIN_AMOUNT) {
            $errors['amount'] = 'Nhập số tiền đã thu, tối thiểu 1.000 đ.';
        } elseif ($amount > $summary['remaining']) {
            $errors['amount'] = 'Số tiền lớn hơn số còn phải thu (' . ShippingFeeService::money($summary['remaining']) . ').';
        }

        $method = (string) ($input['method'] ?? 'COD');
        if (! in_array($method, self::METHODS, true)) {
            $errors['method'] = 'Chọn hình thức thu.';
        }

        $received = self::parseDateTime($input['received_at'] ?? '');
        if ($received === null) {
            $errors['received_at'] = 'Chọn thời điểm nhận tiền.';
        } elseif (strtotime($received) > strtotime($now) + self::CLOCK_SKEW_SECOND) {
            $errors['received_at'] = 'Thời điểm nhận không được ở tương lai.';
        }

        $reference = trim((string) ($input['reference_code'] ?? ''));
        if (mb_strlen($reference) > self::MAX_REFERENCE) {
            $errors['reference_code'] = 'Mã tham chiếu tối đa 120 ký tự.';
        }

        if ($errors !== []) {
            throw new PaymentException('Vui lòng kiểm tra lại thông tin khoản thu.', $errors);
        }

        $this->db->transBegin();

        try {
            $lockedOrder = $this->lockOrder($orderId);

            if ($lockedOrder['status'] === 'CANCELLED') {
                throw new PaymentException(
                    'Đơn đã hủy, không ghi thu.'
                );
            }

            if ($lockedOrder['shipping_fee_status'] !== ShippingFeeService::STATUS_CONFIRMED) {
                throw new PaymentException(
                    'Phí giao chưa được chốt.'
                );
            }
            $result = $this->insertPayment([
                'order_id'        => $orderId,
                'payment_kind'    => self::KIND_BALANCE,
                'method'          => $method,
                'amount'          => self::decimal($amount),
                'reference_code'  => $reference === '' ? null : $reference,
                'status'          => self::PAYMENT_VERIFIED,
                'verified_by'     => $adminId,
                'verified_at'     => $now,
                'paid_at'         => $received,
                'received_at'     => $received,
                'created_at'      => $now,
                'idempotency_key' => $key,
            ]);
            if (! $result['replayed']) {
                $this->refreshOrder($orderId);
            }

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new PaymentException('Không lưu được khoản thu, vui lòng thử lại.');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return $result;
    }

    // ───────────────────────────── S4 · Cảnh báo nguồn chậm 12 giờ

    /**
     * Đơn đặt quá 12 giờ mà chưa xác nhận nguồn. Hạn cọc vẫn giữ nguyên.
     *
     * @return list<array<string, mixed>>
     */
    public function slowSourceOrders(?string $now = null): array
    {
        $limit = date('Y-m-d H:i:s', strtotime($now ?? self::now()) - $this->config->slowSourceWarningHours * 3600);

        return $this->db->table('orders')
            ->select('id, order_code, status, created_at, deposit_deadline')
            ->whereIn('status', self::SOURCE_PENDING_STATUSES)
            ->where('stock_deducted_at', null)
            ->where('created_at <=', $limit)
            ->orderBy('created_at')
            ->get()->getResultArray();
    }

    /**
     * Chỉ trả các cảnh báo 12h chưa phát lần nào (L7: schema không lưu mốc đã cảnh báo, App tự loại trùng
     * bằng cache). CODE-19/CODE-20 dùng hàm này để gửi email / WebSocket mà không lặp.
     *
     * @return list<array<string, mixed>>
     */
    public function takeNewSlowSourceWarnings(?string $now = null): array
    {
        $cache = cache();
        $fresh = [];
        foreach ($this->slowSourceOrders($now) as $order) {
            $key = 'aquafish_slow_source_' . $order['id'];
            if ($cache->get($key) === null) {
                $cache->save($key, 1, 7 * 24 * 3600);
                $fresh[] = $order;
            }
        }

        return $fresh;
    }

    // ───────────────────────────── Đọc dữ liệu

    /**
     * @return list<array<string, mixed>>
     */
    public function paymentsFor(int $orderId): array
    {
        return $this->db->table('payments')->where('order_id', $orderId)->orderBy('created_at')->orderBy('id')->get()->getResultArray();
    }

    /**
     * Mã giao dịch đã xuất hiện ở khoản thu khác (L8: không UNIQUE trong schema, App cảnh báo).
     */
    public function referenceUsedElsewhere(?string $reference, int $paymentId): bool
    {
        if ($reference === null || trim($reference) === '') {
            return false;
        }

        return $this->db->table('payments')->where('reference_code', $reference)->where('id !=', $paymentId)->countAllResults() > 0;
    }

    // ───────────────────────────── Nội bộ

    /**
     * Tính lại payment_status trong transaction đang mở; đơn đã xác nhận nguồn chuyển PREPARING khi cọc đủ.
     */
    private function refreshOrder(int $orderId): void
    {
        $order    = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $payments = $this->paymentsFor($orderId);
        $sums     = self::sums($order, $payments);

        $update = ['payment_status' => $this->computePaymentStatus($order, $sums['verified_deposit'], $sums['verified_all'])];

        // Cọc đủ tính theo paid_at trong hạn gốc. Khoản chuyển sau hạn không tự mở bước chuẩn bị:
        // Admin tổng đối soát rồi quyết định (continueAfterOverdue) — README "Quá hạn cọc", nhánh khách trễ.
        if ($order['status'] === 'SOURCE_CONFIRMED' && $sums['verified_deposit_in_time'] >= (int) round((float) $order['deposit_amount'])) {
            $update['status'] = 'PREPARING';
        }

        $this->db->table('orders')->where('id', $orderId)->update($update);
    }

    /**
     * @param array<string, mixed>       $order
     * @param list<array<string, mixed>> $payments
     *
     * @return array{verified_deposit: int, verified_deposit_in_time: int, verified_all: int, pending: int, pending_count: int}
     */
    private static function sums(array $order, array $payments): array
    {
        $deadline = strtotime((string) $order['deposit_deadline']);
        $sums     = ['verified_deposit' => 0, 'verified_deposit_in_time' => 0, 'verified_all' => 0, 'pending' => 0, 'pending_count' => 0];

        foreach ($payments as $p) {
            $amount = (int) round((float) $p['amount']);
            if ($p['status'] === self::PAYMENT_VERIFIED) {
                $sums['verified_all'] += $amount;
                if ($p['payment_kind'] === self::KIND_DEPOSIT) {
                    $sums['verified_deposit'] += $amount;
                    if ($p['paid_at'] !== null && strtotime((string) $p['paid_at']) <= $deadline) {
                        $sums['verified_deposit_in_time'] += $amount;
                    }
                }
            } elseif ($p['status'] === self::PAYMENT_PENDING) {
                $sums['pending'] += $amount;
                $sums['pending_count']++;
            }
        }

        return $sums;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{payment: array<string, mixed>, replayed: bool, duplicate_reference: bool}
     */
    private function insertPayment(array $row): array
    {
        try {
            $this->db->table('payments')->insert($row);
        } catch (DatabaseException $e) {
            // Hai request cùng khóa chạy song song: request sau nhận lại khoản của request trước.
            $existing = $this->findByKey((string) $row['idempotency_key']);
            if ($existing !== null) {
                return $this->replay($existing, (int) $row['order_id']);
            }

            throw $e;
        }

        $payment = $this->db->table('payments')->where('id', (int) $this->db->insertID())->get()->getRowArray();

        return [
            'payment'             => $payment,
            'replayed'            => false,
            'duplicate_reference' => $this->referenceUsedElsewhere($payment['reference_code'], (int) $payment['id']),
        ];
    }

    /**
     * @param array<string, mixed> $payment
     *
     * @return array{payment: array<string, mixed>, replayed: bool, duplicate_reference: bool}
     */
    private function replay(array $payment, int $orderId): array
    {
        if ((int) $payment['order_id'] !== $orderId) {
            throw new PaymentException('Biểu mẫu đã được dùng cho đơn khác, vui lòng tải lại trang.');
        }

        return [
            'payment'             => $payment,
            'replayed'            => true,
            'duplicate_reference' => $this->referenceUsedElsewhere($payment['reference_code'], (int) $payment['id']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByKey(string $key): ?array
    {
        $row = $this->db->table('payments')->where('idempotency_key', $key)->get()->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function lockOrder(int $orderId): array
    {
        $order = $this->db->query('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId])->getRowArray();
        if (! is_array($order)) {
            throw new PaymentException('Không tìm thấy đơn hàng.');
        }

        return $order;
    }

    private function assertKey(string $key): void
    {
        if (! CheckoutService::isValidIdempotencyKey($key)) {
            throw new PaymentException('Phiên biểu mẫu không hợp lệ, vui lòng tải lại trang.');
        }
    }

    /** "90.000", "90000", "90.000 đ" → 90000. */
    public static function parseAmount(string $raw): ?int
    {
        $digits = preg_replace('/[\s.,đ₫]|VND/iu', '', trim($raw));

        return ($digits !== '' && ctype_digit($digits) && strlen($digits) <= 12) ? (int) $digits : null;
    }

    /** Nhận "2026-12-21T09:30" (input datetime-local) hoặc "2026-12-21 09:30[:00]". */
    public static function parseDateTime(string $raw): ?string
    {
        $raw = str_replace('T', ' ', trim($raw));
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $raw);
            if ($date !== false && $date->format($format) === $raw) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    private static function decimal(int $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    private static function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
