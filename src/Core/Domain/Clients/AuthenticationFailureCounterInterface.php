<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

interface AuthenticationFailureCounterInterface
{
    public const int THRESHOLD = 10;

    public const int WINDOW = 300;

    public function isBlocked(string $clientId, string $ipAddress, int $now): bool;

    public function recordFailure(string $clientId, string $ipAddress, int $now): void;
}
