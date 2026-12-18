<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

enum ClientChange
{
    case Applied;
    case ClientNotFound;
    case NotApplicable;
}
