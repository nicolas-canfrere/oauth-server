<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence;

use App\Core\Domain\Keys\KeyStoreInterface;
use App\Infrastructure\Persistence\DbalKeyStore;
use App\Tests\Core\Domain\Keys\AbstractKeyStoreTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

final class DbalKeyStoreTest extends AbstractKeyStoreTestCase
{
    #[Test]
    public function it_should_keep_every_byte_of_a_sealed_key(): void
    {
        // GIVEN
        $store = $this->createStore();
        $everyByte = implode('', array_map(\chr(...), range(0, 255)));
        $key = self::serverKey('RS256', $everyByte, null, null);
        $store->add($key);

        // WHEN
        $found = $store->find($key->kid);

        // THEN
        self::assertSame($everyByte, $found?->sealedPrivateJwk);
    }

    #[\Override]
    protected function createStore(): KeyStoreInterface
    {
        return new DbalKeyStore(self::getContainer()->get(Connection::class));
    }
}
