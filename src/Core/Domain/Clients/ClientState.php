<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

enum ClientState: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}
