<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

/**
 * The state of a server key, deduced from its instants: never stored beside them.
 */
enum KeyState: string
{
    case Announced = 'announced';
    case Active = 'active';
    case Retired = 'retired';
}
