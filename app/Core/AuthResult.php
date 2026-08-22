<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

final class AuthResult
{
    /** @param array<string,mixed>|null $user */
    private function __construct(
        public readonly bool $ok,
        public readonly ?array $user,
        public readonly ?string $error,
    ) {
    }

    /** @param array<string,mixed> $user */
    public static function success(array $user): self
    {
        return new self(true, $user, null);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }

    public static function locked(int $minutes): self
    {
        return new self(false, null, sprintf(
            'बहुत अधिक असफल प्रयास। कृपया %d मिनट बाद पुनः प्रयास करें।',
            max(1, $minutes)
        ));
    }
}
