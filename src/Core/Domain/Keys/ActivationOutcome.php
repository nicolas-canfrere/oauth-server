<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

enum ActivationOutcome
{
    case Activated;
    case NotFound;
    case NotAnnounced;
}
