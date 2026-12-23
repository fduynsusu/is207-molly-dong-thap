<?php

namespace App\Controllers;

use App\Libraries\CartService;
use App\Models\CatalogModel;
use InvalidArgumentException;
use DomainException;

class Cart extends BaseController
{
    // Hien thi giao dien gio hang
    public function page()
    {
        helper('url');

        $cart = new CartService();

        $data = [
            'summary' => $cart->getSummary()
        ];

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('cart/index', $data));
    }
    // 1. Lay thong tin gio hang
    public function index()
    {
        $cart = new CartService();

        return $this->jsonResult(
            $cart->getSummary()
        );
    }

    // 2. Them san pham
    public function add()
    {
        $cart = new CartService();

        try {
            $skuCode = $this->request->getPost('sku_code');
            if (is_string($skuCode) && $skuCode !== '') {
                $detail = (new CatalogModel())->findBySkuCode($skuCode);
                if ($detail === null) {
                    throw new InvalidArgumentException('Sản phẩm không tồn tại hoặc đã ngừng bán.');
                }
                $skuId = (int) $detail['sku']['id'];
            } else {
                $skuId = $this->getPositiveInt('sku_id');
            }
            $quantity = $this->getPositiveInt('quantity');

            $cart->add($skuId, $quantity);

            return $this->jsonResult($cart->getSummary());

        } catch (InvalidArgumentException | DomainException $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    // 3. Cap nhat so luong
    public function update()
    {
        $cart = new CartService();

        try {
            $skuId = $this->getPositiveInt('sku_id');
            $quantity = $this->getPositiveInt('quantity');

            $cart->update($skuId, $quantity);

            return $this->jsonResult($cart->getSummary());

        } catch (InvalidArgumentException | DomainException $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    // 4. Xoa san pham
    public function remove()
    {
        $cart = new CartService();

        try {
            $skuId = $this->getPositiveInt('sku_id');

            $cart->remove($skuId);

            return $this->jsonResult($cart->getSummary());

        } catch (InvalidArgumentException | DomainException $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    // 5. Xoa toan bo gio hang
    public function clear()
    {
        $cart = new CartService();

        $cart->clear();

        return $this->jsonResult($cart->getSummary());
    }

    // 6. Kiem tra du lieu nhap
    private function getPositiveInt(string $field): int
    {
        $value = $this->request->getPost($field);

        if (!is_string($value)) {
            throw new InvalidArgumentException(
                'Du lieu khong hop le.'
            );
        }

        $number = filter_var($value, FILTER_VALIDATE_INT);

        if ($number === false || $number < 1) {
            throw new InvalidArgumentException(
                'Du lieu phai la so nguyen duong.'
            );
        }

        return $number;
    }

    // 7. Tra ve ket qua thanh cong
    private function jsonResult(array $data)
    {
        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success' => true,
                'data' => $data,
                'csrf_name' => csrf_token(),
                'csrf_hash' => csrf_hash()
            ]);
    }

    // 8. Tra ve thong bao loi
    private function jsonError(string $message)
    {
        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setStatusCode(422)
            ->setJSON([
                'success' => false,
                'message' => $message,
                'csrf_name' => csrf_token(),
                'csrf_hash' => csrf_hash()
            ]);
    }
}