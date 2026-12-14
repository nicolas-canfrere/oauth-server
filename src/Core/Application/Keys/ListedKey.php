<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

/**
 * A server key as the list shows it: its state (`announced`, `active` or `retired`) and the next instant at which it
 * can change, in whole Unix seconds. An announced key can be activated without forcing from that instant, a retired
 * key can be pruned from it; an active key waits for no instant.
 */
final readonly class ListedKey
{
    public function __construct(
        public string $kid,
        public string $algorithm,
        public string $state,
        public ?int $nextTransitionAt,
    ) {}
}
