<?php

namespace App\Libraries;

use App\Controllers\Checkout;
use App\Models\UserModel;

/**
 * Ai được xem / thao tác trên một đơn phía người mua (chi tiết đơn, báo chuyển cọc).
 *
 * - Phiên vừa đặt đơn (CODE-11 lưu mã đơn trong session).
 * - Customer đăng nhập là chủ đơn (`orders.customer_id`).
 * - Guest đã tra cứu đúng mã đơn + mã bí mật: CODE-14 gọi `OrderAccess::grant($orderCode)` sau khi xác thực.
 */
class OrderAccess
{
    /** order_code => true: các đơn phiên này đã được cấp quyền qua tra cứu mã (CODE-14). */
    public const GRANTED_SESSION = 'order_access_granted';

    private const GRANTED_KEEP = 10;

    /**
     * @param array<string, mixed> $order
     */
    public static function canView(array $order): bool
    {
        $code = (string) $order['order_code'];

        $placed = session()->get(Checkout::PLACED_SESSION);
        if (is_array($placed) && array_key_exists($code, $placed)) {
            return true;
        }

        $granted = session()->get(self::GRANTED_SESSION);
        if (is_array($granted) && isset($granted[$code])) {
            return true;
        }

        $user = (new AuthService())->currentUser();

        return $user !== null
            && ($user['role'] ?? '') === UserModel::ROLE_CUSTOMER
            && $order['customer_id'] !== null
            && (int) $order['customer_id'] === (int) $user['id'];
    }

    /** Cấp quyền xem đơn cho phiên hiện tại (CODE-14 gọi sau khi Guest nhập đúng mã bí mật). */
    public static function grant(string $orderCode): void
    {
        $granted = session()->get(self::GRANTED_SESSION);
        $granted = is_array($granted) ? $granted : [];
        unset($granted[$orderCode]);
        $granted[$orderCode] = true;

        session()->set(self::GRANTED_SESSION, array_slice($granted, -self::GRANTED_KEEP, null, true));
    }
}
