<?php

namespace App\Models;

use CodeIgniter\Model;

class SkuModel extends Model
{
    public const VALID_UNITS = ['con', 'cap', 'bo'];

    protected $table            = 'skus';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['product_id', 'sku_code', 'sale_unit', 'grade', 'unit_price', 'is_active'];
    protected $useTimestamps    = false;
}
