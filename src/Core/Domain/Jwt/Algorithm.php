<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * The three supported algorithms (DEC-01). Each one is bound to a single key type (INV-02).
 */
enum Algorithm: string
{
    case HS256 = 'HS256';
    case RS256 = 'RS256';
    case ES256 = 'ES256';

    public function keyType(): string
    {
        return match ($this) {
            self::HS256 => 'oct',
            self::RS256 => 'RSA',
            self::ES256 => 'EC',
        };
    }
}
