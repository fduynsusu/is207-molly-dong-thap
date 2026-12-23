<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;
use Throwable;

/** Re-runnable development data for the admin order, refund, statistics and support screens. */
final class AdminShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('AdminShowcaseSeeder is disabled in production.');
        }

        $skus = $this->db->table('skus s')->select('s.id, s.sku_code, s.sale_unit, s.grade, s.unit_price, p.name AS product_name')
            ->join('products p', 'p.id = s.product_id')->where('s.is_active', 1)->where('p.is_active', 1)
            ->orderBy('s.id')->limit(10)->get()->getResultArray();
        $farm = $this->db->table('farms')->select('id')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if ($skus === [] || ! $farm || ! $this->db->tableExists('support_threads')) {
            throw new RuntimeException('Run migrations and catalog seeders before AdminShowcaseSeeder.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            foreach ([
                ['code' => 'AQ-DEMO-ADMIN-OPEN', 'status' => 'PENDING_SOURCE', 'quantity' => 2],
                ['code' => 'AQ-DEMO-ADMIN-CANCEL', 'status' => 'CANCELLED', 'quantity' => 3],
                ['code' => 'AQ-DEMO-ADMIN-OPEN-2', 'status' => 'PENDING_SOURCE', 'quantity' => 1],
                ['code' => 'AQ-DEMO-ADMIN-OPEN-3', 'status' => 'PENDING_SOURCE', 'quantity' => 4],
                ['code' => 'AQ-DEMO-ADMIN-OPEN-4', 'status' => 'PENDING_SOURCE', 'quantity' => 2],
                ['code' => 'AQ-DEMO-ADMIN-OPEN-5', 'status' => 'PENDING_SOURCE', 'quantity' => 3],
                ['code' => 'AQ-DEMO-ADMIN-CANCEL-2', 'status' => 'CANCELLED', 'quantity' => 2],
                ['code' => 'AQ-DEMO-ADMIN-CANCEL-3', 'status' => 'CANCELLED', 'quantity' => 1],
                ['code' => 'AQ-DEMO-ADMIN-CANCEL-4', 'status' => 'CANCELLED', 'quantity' => 4],
                ['code' => 'AQ-DEMO-ADMIN-CANCEL-5', 'status' => 'CANCELLED', 'quantity' => 2],
            ] as $index => $sample) {
                if ($this->db->table('orders')->where('order_code', $sample['code'])->countAllResults() > 0) {
                    continue;
                }
                $sku = $skus[$index % count($skus)];
                $price = (float) $sku['unit_price'];
                $total = $price * $sample['quantity'];
                $deposit = round($total * 0.3, 2);
                $cancelled = $sample['status'] === 'CANCELLED';
                $this->db->table('orders')->insert([
                    'order_code' => $sample['code'], 'customer_id' => null, 'b2b_profile_id' => null,
                    'order_type' => 'B2C', 'buyer_email' => 'demo-admin@aquafish.local',
                    'recipient_name' => 'Khách demo quản trị', 'recipient_phone' => '0900000000',
                    'shipping_address' => 'Cao Lãnh, Đồng Tháp', 'selected_payment_method' => 'BANK_TRANSFER',
                    'shipping_latitude' => null, 'shipping_longitude' => null,
                    'subtotal' => $total, 'discount_rate' => 0, 'discount_amount' => 0,
                    'goods_total' => $total, 'shipping_fee' => 0, 'shipping_fee_status' => 'ESTIMATED',
                    'deposit_amount' => $deposit, 'deposit_deadline' => date('Y-m-d H:i:s', time() + 86400),
                    'access_token_hash' => hash('sha256', $sample['code'] . ':demo'),
                    'access_token_expires_at' => date('Y-m-d H:i:s', time() + 259200),
                    'status' => $sample['status'], 'payment_status' => $cancelled ? 'REFUNDED' : 'UNPAID',
                    'allocation_type' => 'SINGLE', 'hub_farm_id' => null,
                    'stock_deducted_at' => null, 'created_at' => $now, 'handed_over_at' => null,
                    'idempotency_key' => 'admin-showcase:' . $sample['code'],
                ]);
                $orderId = (int) $this->db->insertID();
                $this->db->table('order_items')->insert([
                    'order_id' => $orderId, 'sku_id' => $sku['id'],
                    'sku_code_snapshot' => $sku['sku_code'], 'product_name_snapshot' => $sku['product_name'],
                    'sale_unit_snapshot' => $sku['sale_unit'], 'grade_snapshot' => $sku['grade'],
                    'quantity' => $sample['quantity'], 'unit_price' => $price, 'line_total' => $total,
                ]);
                $itemId = (int) $this->db->insertID();
                $this->db->table('allocation_changes')->insert([
                    'order_id' => $orderId, 'changed_by' => null,
                    'reason' => 'Phân bổ minh họa cho dữ liệu demo quản trị', 'created_at' => $now,
                ]);
                $changeId = (int) $this->db->insertID();
                $this->db->table('order_allocations')->insert([
                    'order_item_id' => $itemId, 'farm_id' => $farm['id'], 'quantity' => $sample['quantity'],
                    'allocation_change_id' => $changeId, 'source_status' => 'PENDING',
                    'confirmed_at' => null, 'is_current' => 1, 'created_at' => $now,
                ]);
                if ($cancelled) {
                    $this->db->table('payments')->insert([
                        'order_id' => $orderId, 'payment_kind' => 'DEPOSIT', 'method' => 'BANK_TRANSFER',
                        'amount' => $deposit, 'reference_code' => 'DEMO-PAID', 'proof_url' => null,
                        'status' => 'VERIFIED', 'verified_by' => null, 'verified_at' => $now,
                        'paid_at' => $now, 'received_at' => $now, 'created_at' => $now,
                        'idempotency_key' => 'admin-showcase:deposit:' . $orderId,
                    ]);
                    $this->db->table('cancellations')->insert([
                        'order_id' => $orderId, 'cancelled_by' => 'BUYER', 'performed_by' => null,
                        'reason' => 'Yêu cầu hủy minh họa', 'cancelled_at' => $now,
                        'before_handover' => 1, 'deposit_forfeited' => 0,
                    ]);
                    $this->db->table('refunds')->insert([
                        'cancellation_id' => $this->db->insertID(), 'amount' => $deposit,
                        'status' => 'COMPLETED', 'reference_code' => 'DEMO-REFUND',
                        'processed_by' => null, 'processed_at' => $now,
                    ]);
                }
            }

            $questions = [
                'Tôi muốn hỏi về cách chăm sóc cá Molly sau khi nhận hàng.',
                'Cá Guppy nên cho ăn bao nhiêu lần mỗi ngày?',
                'Đơn hàng của tôi đang ở bước nào?',
                'Có thể mua cá theo giá sỉ không?',
                'Cách xử lý khi cá mới về chưa ăn?',
                'Phí giao cá đến Cao Lãnh được tính thế nào?',
                'Tôi muốn hỏi về chính sách hủy đơn.',
                'Có thể liên hệ nhân viên tư vấn không?',
            ];
            foreach ($questions as $index => $question) {
                $tokenHash = hash('sha256', $index === 0 ? 'admin-showcase-support' : 'admin-showcase-support-' . $index);
                if ($this->db->table('support_threads')->where('visitor_token_hash', $tokenHash)->countAllResults() > 0) {
                    continue;
                }
                $this->db->table('support_threads')->insert([
                    'visitor_token_hash' => $tokenHash, 'customer_id' => null, 'status' => 'HUMAN',
                    'created_at' => $now, 'updated_at' => $now, 'last_message_at' => $now,
                ]);
                $this->db->table('support_messages')->insert([
                    'thread_id' => $this->db->insertID(), 'sender' => 'visitor', 'sender_user_id' => null,
                    'body' => $question, 'sku_links_json' => null, 'created_at' => $now,
                ]);
            }

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Admin showcase transaction failed.');
            }
        } catch (Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }
}
