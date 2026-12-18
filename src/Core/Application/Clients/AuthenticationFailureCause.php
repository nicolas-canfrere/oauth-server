<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

enum AuthenticationFailureCause: string
{
    case UnknownClient = 'unknown_client';
    case DisabledClient = 'disabled_client';
    case WrongSecret = 'wrong_secret';
    case MissingSecret = 'missing_secret';
    case UnexpectedSecret = 'unexpected_secret';
    case Throttled = 'throttled';
}
