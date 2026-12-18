<?php

namespace App\Libraries;

use App\Models\CartModel;
use CodeIgniter\Session\Session;
use InvalidArgumentException;
use DomainException;

class CartService
{
    private Session $session;
    private CartModel $model;
    private PricingService $pricing;

    private const SESSION_KEY = 'cart';
    private const MAX_QUANTITY = 999;

    public function __construct(
        ?Session $session = null,
        ?CartModel $model = null,
        ?PricingService $pricing = null
    ) {
        $this->session = $session ?? session();
        $this->model = $model ?? new CartModel();
        $this->pricing = $pricing ?? new PricingService();
    }

    // 1. Lay gio hang tu Session
    public function getCart(): array
    {
        return $this->session->get(self::SESSION_KEY) ?? [];
    }

    // 2. Them san pham vao gio hang
    public function add(int $skuId, int $quantity): void
    {
        $this->validateQuantity($quantity);

        if ($this->model->findActiveSku($skuId) === null) {
            throw new InvalidArgumentException(
                'San pham khong ton tai hoac da ngung ban.'
            );
        }

        $cart = $this->getCart();

        $newQuantity = ($cart[$skuId] ?? 0) + $quantity;

        $this->validateQuantity($newQuantity);

        $cart[$skuId] = $newQuantity;

        $this->session->set(self::SESSION_KEY, $cart);
    }

    // 3. Cap nhat so luong
    public function update(int $skuId, int $quantity): void
    {
        $this->validateQuantity($quantity);

        $cart = $this->getCart();

        if (!isset($cart[$skuId])) {
            throw new InvalidArgumentException(
                'San pham khong co trong gio hang.'
            );
        }

        if ($this->model->findActiveSku($skuId) === null) {
            throw new InvalidArgumentException(
                'San pham da ngung ban.'
            );
        }

        $cart[$skuId] = $quantity;

        $this->session->set(self::SESSION_KEY, $cart);
    }

    // 4. Xoa san pham
    public function remove(int $skuId): void
    {
        $cart = $this->getCart();

        unset($cart[$skuId]);

        $this->session->set(self::SESSION_KEY, $cart);
    }

    // 5. Xoa toan bo gio hang
    public function clear(): void
    {
        $this->session->remove(self::SESSION_KEY);
    }

    // 6. Dem tong so luong trong gio hang
    public function count(): int
    {
        return array_sum($this->getCart());
    }

    // 7. Lay chi tiet va tinh gia gio hang
    public function getSummary(bool $verifiedB2b = false): array
    {
        $cart = $this->getCart();

        $items = [];
        $unavailable = [];
        $subtotal = 0;

        foreach ($cart as $skuId => $quantity) {
            $sku = $this->model->findActiveSku((int) $skuId);

            if ($sku === null) {
                $unavailable[] = (int) $skuId;
                continue;
            }

            // Lay gia tu database
            $price = $sku['unit_price'];

            // Chi su dung gia si khi da xac minh B2B
            if ($verifiedB2b) {
                $price = $this->model->findWholesalePrice(
                    (int) $skuId
                );

                if ($price === null) {
                    throw new DomainException(
                        'SKU chua co gia si.'
                    );
                }
            }

            $unitPrice = $this->parseMoney($price);

            // Tinh thanh tien tung dong
            $lineTotal = $unitPrice * $quantity;

            $sku['quantity'] = $quantity;
            $sku['unit_price'] = $unitPrice;
            $sku['line_total'] = $lineTotal;

            $items[] = $sku;

            $subtotal += $lineTotal;
        }

        $summary = $this->pricing->calculate(
            $subtotal,
            $verifiedB2b
        );

        return [
            'items' => $items,
            'total_quantity' => $this->count(),
            'unavailable_sku_ids' => $unavailable,
            'can_checkout' => !empty($items)
                && empty($unavailable),
            'pricing' => $summary
        ];
    }

    // 8. Kiem tra so luong hop le
    private function validateQuantity(int $quantity): void
    {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw new InvalidArgumentException(
                'So luong phai tu 1 den 999.'
            );
        }
    }

    // 9. Chuyen gia database thanh so nguyen VND
    private function parseMoney(string $price): int
    {
        if (!preg_match('/^\d+(\.0{1,2})?$/D', $price)) {
            throw new DomainException(
                'Don gia VND khong hop le.'
            );
        }

        return (int) $price;
    }
}