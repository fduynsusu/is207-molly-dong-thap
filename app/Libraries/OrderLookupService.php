<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

final class OrderLookupService
{
    private BaseConnection $db;
    private OrderAccessTokenService $tokens;

    public function __construct(
        ?BaseConnection $db = null,
        ?OrderAccessTokenService $tokens = null
    ) {
        $this->db = $db ?? Database::connect();
        $this->tokens = $tokens ?? new OrderAccessTokenService();
    }

    // Các trường được phép trả về cho người mua
    private const ORDER_FIELDS =
        'id, order_code, order_type, recipient_name, recipient_phone,
        shipping_address, selected_payment_method, subtotal,
        discount_rate, discount_amount, goods_total, shipping_fee,
        shipping_fee_status, deposit_amount, deposit_deadline,
        status, payment_status, created_at, handed_over_at';

    // Tra cứu đơn hàng Guest
    public function lookupGuest(
        string $orderCode,
        string $secret
    ): ?array {
        $orderCode = trim($orderCode);
        $secret = trim($secret);

        if ($orderCode === '' || $secret === '') {
            return null;
        }

        $order = $this->db->table('orders')
            ->select(
                self::ORDER_FIELDS .
                ', access_token_hash, access_token_expires_at'
            )
            ->where('order_code', $orderCode)
            ->where('customer_id', null)
            ->get()
            ->getRowArray();

        if ($order === null) {
            return null;
        }

        $valid = $this->tokens->verify(
            $secret,
            $order['access_token_hash'],
            $order['access_token_expires_at']
        );

        if (!$valid) {
            return null;
        }

        unset(
            $order['access_token_hash'],
            $order['access_token_expires_at']
        );

        return $this->withItems($order);
    }

    // Lấy danh sách đơn hàng của Customer
    public function getCustomerOrders(int $customerId): array
    {
        if ($customerId <= 0) {
            return [];
        }

        return $this->db->table('orders')
            ->select(self::ORDER_FIELDS)
            ->where('customer_id', $customerId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
    }

    // Lấy chi tiết đơn thuộc Customer
    public function getCustomerOrder(
        int $customerId,
        string $orderCode
    ): ?array {
        $orderCode = trim($orderCode);

        if ($customerId <= 0 || $orderCode === '') {
            return null;
        }

        $order = $this->db->table('orders')
            ->select(self::ORDER_FIELDS)
            ->where('customer_id', $customerId)
            ->where('order_code', $orderCode)
            ->get()
            ->getRowArray();

        if ($order === null) {
            return null;
        }

        return $this->withItems($order);
    }

    // Lấy danh sách sản phẩm theo snapshot đơn hàng
    private function withItems(array $order): array
    {
        $order['items'] = $this->db->table('order_items')
            ->select(
                'sku_code_snapshot, product_name_snapshot,
                sale_unit_snapshot, grade_snapshot,
                quantity, unit_price, line_total'
            )
            ->where('order_id', $order['id'])
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        return $order;
    }
}
