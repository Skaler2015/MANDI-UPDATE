<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

use MandiUpdate\Models\UserRepository;

/**
 * Session-based admin authentication.
 *
 * Login failures are rate-limited per IP *and* per email, the password hash is
 * upgraded transparently when PHP's default algorithm changes, and the session
 * id is regenerated on login to close fixation.
 */
final class Auth
{
    private const SESSION_KEY = '_admin_user_id';

    public function __construct(
        private readonly UserRepository $users,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function attempt(string $email, string $password, string $ip): AuthResult
    {
        $maxAttempts = (int) Config::get('app.admin.login_max_attempts', 5);
        $window = (int) Config::get('app.admin.login_lockout_minutes', 15) * 60;
        $keys = ['login:ip:' . $ip, 'login:email:' . strtolower(trim($email))];

        foreach ($keys as $key) {
            if ($this->limiter->tooManyAttempts($key, $maxAttempts, $window)) {
                $seconds = $this->limiter->availableIn($key, $window);
                Logger::warning('auth', 'Login blocked by rate limit', ['ip' => $ip]);
                return AuthResult::locked((int) ceil($seconds / 60));
            }
        }

        $user = $this->users->findByEmail($email);
        $hash = is_array($user) ? (string) $user['password'] : null;

        // Always run a hash comparison so a missing account and a wrong
        // password take the same time.
        $valid = password_verify($password, $hash ?? '$2y$12$usesomesillystringfor.no.match.padding.aaaaaaaaaaaaaaaaaaaaaa');

        if (!is_array($user) || !$valid) {
            foreach ($keys as $key) {
                $this->limiter->hit($key, $maxAttempts, $window);
            }
            Logger::warning('auth', 'Failed login attempt', ['email' => $email, 'ip' => $ip]);
            return AuthResult::failed('ईमेल या पासवर्ड गलत है।');
        }

        if ((int) $user['status'] !== 1) {
            Logger::warning('auth', 'Login attempt on disabled account', ['email' => $email, 'ip' => $ip]);
            return AuthResult::failed('यह खाता निष्क्रिय है।');
        }

        if (password_needs_rehash($hash ?? '', PASSWORD_DEFAULT)) {
            $this->users->updatePassword((int) $user['id'], $password);
        }

        foreach ($keys as $key) {
            $this->limiter->clear($key);
        }

        Session::start();
        Session::regenerate();
        Session::set(self::SESSION_KEY, (int) $user['id']);
        $this->users->recordLogin((int) $user['id'], $ip);
        Logger::info('auth', 'Admin login', ['email' => $email, 'ip' => $ip]);

        return AuthResult::success($user);
    }

    /** @return array<string,mixed>|null */
    public function user(): ?array
    {
        Session::start();
        $id = Session::get(self::SESSION_KEY);

        if (!is_int($id) && !ctype_digit((string) $id)) {
            return null;
        }

        $user = $this->users->find((int) $id);
        return is_array($user) && (int) $user['status'] === 1 ? $user : null;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function logout(): void
    {
        Session::start();
        Session::forget(self::SESSION_KEY);
        Session::destroy();
    }
}
