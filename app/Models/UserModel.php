<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Model for the `users` table.
 */
class UserModel extends Model
{
    public const ROLE_CUSTOMER    = 'CUSTOMER';
    public const ROLE_FARM_ADMIN  = 'FARM_ADMIN';
    public const ROLE_SUPER_ADMIN = 'SUPER_ADMIN';

    public const VALID_ROLES = [
        self::ROLE_CUSTOMER,
        self::ROLE_FARM_ADMIN,
        self::ROLE_SUPER_ADMIN,
    ];

    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'full_name',
        'email',
        'password_hash',
        'role',
        'farm_id',
        'phone',
        'is_active',
    ];

    protected $useTimestamps = false;

    /**
     * Find a user by normalized email.
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $normalized = mb_strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        $user = $this->where('email', $normalized)->first();

        return is_array($user) ? $user : null;
    }

    /**
     * Find an active user by primary key.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $user = $this->where('id', $id)
            ->where('is_active', 1)
            ->first();

        return is_array($user) ? $user : null;
    }
}
