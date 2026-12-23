<?php

namespace App\Models;

use CodeIgniter\Model;

class B2bProfileModel extends Model
{
    public const STATUS_PENDING        = 'PENDING';
    public const STATUS_NEED_MORE_INFO = 'NEED_MORE_INFO';
    public const STATUS_APPROVED       = 'APPROVED';
    public const STATUS_REJECTED       = 'REJECTED';

    public const VALID_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_NEED_MORE_INFO,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $table            = 'b2b_profiles';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = [
        'user_id',
        'business_name',
        'tax_code',
        'business_type',
        'business_address',
        'contact_name',
        'email',
        'phone',
        'document_url',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];
    protected $useTimestamps = false;
}
