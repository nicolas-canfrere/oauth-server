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
}
