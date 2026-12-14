<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

/**
 * What the key store did when asked to activate a key.
 */
enum ActivationOutcome
{
    case Activated;
    case NotFound;
    case NotAnnounced;
}
