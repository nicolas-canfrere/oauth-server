<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Jwt\RefusalReason;

final class ClientRefusedException extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function clientNotFound(): self
    {
        return new self(RefusalReason::ClientNotFound->value, 'No client has this client_id.');
    }
}
