<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;

final class UserRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->selectOne(
            'SELECT * FROM users WHERE email = :email LIMIT 1',
            ['email' => strtolower(trim($email))]
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM users WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    public function create(string $name, string $email, string $plainPassword, string $role = 'admin'): int
    {
        return $this->db->insert('users', [
            'name'     => $name,
            'email'    => strtolower(trim($email)),
            'password' => password_hash($plainPassword, PASSWORD_DEFAULT),
            'role'     => $role,
            'status'   => 1,
        ]);
    }

    public function updatePassword(int $id, string $plainPassword): void
    {
        $this->db->update('users', ['password' => password_hash($plainPassword, PASSWORD_DEFAULT)], ['id' => $id]);
    }

    public function recordLogin(int $id, string $ip): void
    {
        $this->db->update('users', ['last_login_at' => date('Y-m-d H:i:s'), 'last_login_ip' => $ip], ['id' => $id]);
    }

    public function count(): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM users');
    }
}
