<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Keys;

use App\Core\Domain\Keys\KeyStoreInterface;
use App\Tests\Core\Domain\Keys\AbstractKeyStoreTestCase;

final class InMemoryKeyStoreTest extends AbstractKeyStoreTestCase
{
    #[\Override]
    protected function createStore(): KeyStoreInterface
    {
        return new InMemoryKeyStore();
    }
}
