<?php

namespace App\Models;

use CodeIgniter\Model;

class StockMovementModel extends Model
{
    public const TYPE_DEDUCT  = 'DEDUCT';
    public const TYPE_RESTORE = 'RESTORE';
    public const TYPE_ADJUST  = 'ADJUST';

    protected $table            = 'stock_movements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = [
        'farm_id',
        'sku_id',
        'order_allocation_id',
        'movement_type',
        'quantity_delta',
        'performed_by',
        'inspection_note',
        'idempotency_key',
        'created_at',
    ];
    protected $useTimestamps = false;
}
