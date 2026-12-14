<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

/**
 * A refusal of a use case of the server keys. The reason is a value of the closed list of refusal reasons, and the
 * message a fixed English sentence: it never carries the encryption secret nor a private member of a key.
 */
final class KeyRefusedException extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
