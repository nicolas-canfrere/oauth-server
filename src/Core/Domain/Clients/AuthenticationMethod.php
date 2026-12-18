<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

enum AuthenticationMethod: string
{
    case ClientSecret = 'client_secret';
    case None = 'none';
}
