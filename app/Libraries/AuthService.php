<?php

namespace App\Libraries;

use App\Models\UserModel;
use CodeIgniter\Session\Session;
use Config\Services;
use RuntimeException;

/**
 * Centralized authentication, session, and server-side RBAC helper.
 */
class AuthService
{
    public const SESSION_KEY = 'auth_user';

    private Session $session;
    private UserModel $users;

    public function __construct(?Session $session = null, ?UserModel $users = null)
    {
        $this->session = $session ?? Services::session();
        $this->users   = $users ?? new UserModel();
    }

    /**
     * Register a new Customer account. Role and farm_id are always server-enforced.
     *
     * @param array{full_name:string, email:string, password:string, phone?:string|null} $input
     *
     * @return array<string, mixed>
     */
    public function registerCustomer(array $input): array
    {
        $email = mb_strtolower(trim($input['email']));
        $phone = isset($input['phone']) ? trim((string) $input['phone']) : '';

        $data = [
            'full_name'     => trim($input['full_name']),
            'email'         => $email,
            'password_hash' => password_hash($input['password'], PASSWORD_DEFAULT),
            'role'          => UserModel::ROLE_CUSTOMER,
            'farm_id'       => null,
            'phone'         => $phone !== '' ? $phone : null,
            'is_active'     => 1,
        ];

        $userId = $this->users->insert($data, true);
        if ($userId === false) {
            throw new RuntimeException('Failed to create customer account.');
        }

        $user = $this->users->find((int) $userId);
        if (! is_array($user)) {
            throw new RuntimeException('Created customer account could not be loaded.');
        }

        $this->loginUser($user);

        return $this->sanitizeUser($user);
    }

    /**
     * Attempt login with email and plaintext password.
     *
     * @return array<string, mixed>|null Sanitized user on success, null on failure.
     */
    public function attemptLogin(string $email, string $password): ?array
    {
        $user = $this->users->findByEmail($email);
        if ($user === null) {
            return null;
        }

        if ((int) ($user['is_active'] ?? 0) !== 1) {
            return null;
        }

        if (! password_verify($password, (string) ($user['password_hash'] ?? ''))) {
            return null;
        }

        // Enforce FARM_ADMIN invariant: must be bound to a valid farm_id.
        if (($user['role'] ?? '') === UserModel::ROLE_FARM_ADMIN && empty($user['farm_id'])) {
            return null;
        }

        $this->loginUser($user);

        return $this->sanitizeUser($user);
    }

    /**
     * Store authenticated user payload in session and regenerate session ID.
     *
     * @param array<string, mixed> $user
     */
    public function loginUser(array $user): void
    {
        $this->session->regenerate(true);
        $this->session->remove('support_chat_token');
        $this->session->set(self::SESSION_KEY, $this->sanitizeUser($user));
    }

    /**
     * Clear authentication state from session.
     */
    public function logout(): void
    {
        $this->session->remove(self::SESSION_KEY);
        $this->session->remove('support_chat_token');
        $this->session->regenerate(true);
    }

    /**
     * Return current authenticated user from session (refreshed from DB if active), or null.
     *
     * @return array<string, mixed>|null
     */
    public function currentUser(bool $refreshFromDb = true): ?array
    {
        $sessionUser = $this->session->get(self::SESSION_KEY);
        if (! is_array($sessionUser) || empty($sessionUser['id'])) {
            return null;
        }

        if (! $refreshFromDb) {
            return $sessionUser;
        }

        $fresh = $this->users->findActiveById((int) $sessionUser['id']);
        if ($fresh === null) {
            $this->session->remove(self::SESSION_KEY);

            return null;
        }

        $sanitized = $this->sanitizeUser($fresh);
        $this->session->set(self::SESSION_KEY, $sanitized);

        return $sanitized;
    }

    public function check(): bool
    {
        return $this->currentUser() !== null;
    }

    public function id(): ?int
    {
        $user = $this->currentUser();

        return $user !== null ? (int) $user['id'] : null;
    }

    /**
     * Check whether the current user has one of the allowed roles.
     *
     * @param list<string> $roles
     */
    public function hasRole(array $roles): bool
    {
        $user = $this->currentUser();
        if ($user === null) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        if (! in_array($role, $roles, true)) {
            return false;
        }

        if ($role === UserModel::ROLE_FARM_ADMIN && empty($user['farm_id'])) {
            return false;
        }

        return true;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole([UserModel::ROLE_SUPER_ADMIN]);
    }

    public function isFarmAdmin(): bool
    {
        return $this->hasRole([UserModel::ROLE_FARM_ADMIN]);
    }

    public function isCustomer(): bool
    {
        return $this->hasRole([UserModel::ROLE_CUSTOMER]);
    }

    /**
     * Server-side check for farm-scoped access.
     * SUPER_ADMIN can access any farm; FARM_ADMIN can only access their own farm_id.
     */
    public function canAccessFarm(int $targetFarmId): bool
    {
        if ($targetFarmId <= 0) {
            return false;
        }

        $user = $this->currentUser();
        if ($user === null) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        if ($role === UserModel::ROLE_SUPER_ADMIN) {
            return true;
        }

        if ($role === UserModel::ROLE_FARM_ADMIN) {
            $userFarmId = isset($user['farm_id']) ? (int) $user['farm_id'] : 0;

            return $userFarmId > 0 && $userFarmId === $targetFarmId;
        }

        return false;
    }

    /**
     * Update only the current authenticated user's allowed profile fields.
     * Never allows changing role, farm_id, is_active, email, or another user's id.
     *
     * @param array{full_name:string, phone?:string|null, new_password?:string|null} $input
     *
     * @return array<string, mixed>
     */
    public function updateOwnProfile(int $userId, array $input): array
    {
        $phone = isset($input['phone']) ? trim((string) $input['phone']) : '';

        $updateData = [
            'full_name' => trim($input['full_name']),
            'phone'     => $phone !== '' ? $phone : null,
        ];

        if (! empty($input['new_password'])) {
            $updateData['password_hash'] = password_hash((string) $input['new_password'], PASSWORD_DEFAULT);
        }

        if ($this->users->update($userId, $updateData) === false) {
            throw new RuntimeException('Failed to update user profile.');
        }

        $fresh = $this->users->findActiveById($userId);
        if ($fresh === null) {
            throw new RuntimeException('Updated user profile could not be reloaded.');
        }

        $sanitized = $this->sanitizeUser($fresh);
        $this->session->set(self::SESSION_KEY, $sanitized);

        return $sanitized;
    }

    /**
     * Strip sensitive fields before storing in session or returning to views.
     *
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    public function sanitizeUser(array $user): array
    {
        return [
            'id'        => (int) $user['id'],
            'full_name' => (string) $user['full_name'],
            'email'     => (string) $user['email'],
            'role'      => (string) $user['role'],
            'farm_id'   => $user['farm_id'] !== null ? (int) $user['farm_id'] : null,
            'phone'     => $user['phone'] !== null ? (string) $user['phone'] : null,
            'is_active' => (int) ($user['is_active'] ?? 1),
        ];
    }
}
