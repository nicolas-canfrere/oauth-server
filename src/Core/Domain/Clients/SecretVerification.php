<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

enum SecretVerification: string
{
    case Valid = 'valid';
    case UnknownClient = 'unknown_client';
    case PublicClient = 'public_client';
    case DisabledClient = 'disabled_client';
    case WrongSecret = 'wrong_secret';
}
