<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence;

use App\Core\Domain\Clients\ClientStoreInterface;
use App\Infrastructure\Persistence\DbalClientStore;
use App\Tests\Core\Domain\Clients\AbstractClientStoreTestCase;
use Doctrine\DBAL\Connection;

final class DbalClientStoreTest extends AbstractClientStoreTestCase
{
    #[\Override]
    protected function createStore(): ClientStoreInterface
    {
        return new DbalClientStore(self::getContainer()->get(Connection::class));
    }
}
