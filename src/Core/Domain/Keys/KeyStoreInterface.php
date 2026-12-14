<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

/**
 * Keeps the server keys. It knows neither the delays nor the encryption secret: the sealed private JWK is opaque bytes.
 */
interface KeyStoreInterface
{
    public function add(ServerKey $key): void;

    public function find(string $kid): ?ServerKey;

    /**
     * Every key, whatever its state, by creation instant, then by kid compared byte for byte.
     *
     * @return list<ServerKey>
     */
    public function all(): array;

    /**
     * The active key of the algorithm, compared character for character, or null when the algorithm has none.
     */
    public function active(string $algorithm): ?ServerKey;

    /**
     * Activates the key of the kid at the instant, if it exists and is announced, and retires at the same instant the
     * active key of its algorithm, if there is one. Changes nothing otherwise.
     */
    public function activate(string $kid, int $now): ActivationResult;

    /**
     * Removes the key of the kid, whatever its state. Returns whether it existed.
     */
    public function remove(string $kid): bool;
}
