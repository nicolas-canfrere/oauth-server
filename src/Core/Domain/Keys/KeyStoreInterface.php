<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

interface KeyStoreInterface
{
    public function add(ServerKey $key): void;

    public function find(string $kid): ?ServerKey;

    /**
     * @return list<ServerKey>
     */
    public function all(): array;

    public function active(string $algorithm): ?ServerKey;

    public function activate(string $kid, int $now): ActivationResult;

    public function remove(string $kid): bool;
}
