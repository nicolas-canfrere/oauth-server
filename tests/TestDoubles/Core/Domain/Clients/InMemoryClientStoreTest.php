<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Clients;

use App\Core\Domain\Clients\ClientStoreInterface;
use App\Tests\Core\Domain\Clients\AbstractClientStoreTestCase;

final class InMemoryClientStoreTest extends AbstractClientStoreTestCase
{
    #[\Override]
    protected function createStore(): ClientStoreInterface
    {
        return new InMemoryClientStore();
    }
}
