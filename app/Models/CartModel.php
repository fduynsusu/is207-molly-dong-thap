<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;

class CartModel
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    // Lấy thông tin SKU đang được bán
    public function findActiveSku(int $skuId): ?array
    {
        $sku = $this->db->table('skus s')
            ->select('s.id, s.sku_code, s.sale_unit,
                      s.grade, s.unit_price, s.product_id,
                      p.name AS product_name')
            ->join('products p', 'p.id = s.product_id')
            ->where('s.id', $skuId)
            ->where('s.is_active', 1)
            ->where('p.is_active', 1)
            ->get()
            ->getRowArray();

        if ($sku === null) {
            return null;
        }

        // Lấy ảnh đại diện của sản phẩm
        $sku['image_url'] = $this->findProductImage(
            (int) $sku['product_id']
        );

        return $sku;
    }

    // Lấy ảnh đại diện theo thứ tự hiển thị
    public function findProductImage(int $productId): ?string
    {
        $row = $this->db->table('product_images')
            ->select('image_url')
            ->where('product_id', $productId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get(1)
            ->getRowArray();

        if ($row === null || empty($row['image_url'])) {
            return null;
        }

        return (string) $row['image_url'];
    }

    // Lấy giá sỉ theo SKU
    // Chỉ gọi sau khi đã xác minh quyền mua B2B
    public function findWholesalePrice(int $skuId): ?string
    {
        $row = $this->db->table('b2b_prices')
            ->select('unit_price')
            ->where('sku_id', $skuId)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        return (string) $row['unit_price'];
    }
}