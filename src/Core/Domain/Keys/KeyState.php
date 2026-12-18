<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

enum KeyState: string
{
    case Announced = 'announced';
    case Active = 'active';
    case Retired = 'retired';
}
