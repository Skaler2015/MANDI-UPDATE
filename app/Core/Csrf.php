<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Per-session CSRF token, verified with hash_equals on every state-changing
 * POST in the admin panel.
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        Session::start();

        $token = Session::get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::KEY, $token);
        }

        return $token;
    }

    public static function field(): string
    {
        return sprintf(
            '<input type="hidden" name="_token" value="%s">',
            htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8')
        );
    }

    public static function verify(?string $token): bool
    {
        Session::start();
        $expected = Session::get(self::KEY);

        return is_string($expected)
            && $expected !== ''
            && is_string($token)
            && hash_equals($expected, $token);
    }

    /** Verifies the POSTed token or aborts with 419. */
    public static function requireValidToken(): void
    {
        $token = isset($_POST['_token']) && is_string($_POST['_token']) ? $_POST['_token'] : null;

        if (!self::verify($token)) {
            Logger::warning('security', 'CSRF token mismatch', [
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
                'ip'  => Request::ip(),
            ]);
            http_response_code(419);
            exit('Session expired. Please reload the page and try again.');
        }
    }
}
