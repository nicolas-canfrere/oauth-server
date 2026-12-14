<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Keys;

use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The behaviour of the key store port, which its in-memory double and its PostgreSQL adapter share.
 */
abstract class AbstractKeyStoreTestCase extends KernelTestCase
{
    private const int CREATED_AT = 1797240600;

    /**
     * @return iterable<string, array{?int, ?int}>
     */
    public static function instantsOfEachState(): iterable
    {
        yield 'announced' => [null, null];
        yield 'active' => [self::CREATED_AT + 60, null];
        yield 'retired' => [self::CREATED_AT + 60, self::CREATED_AT + 3600];
    }

    #[Test]
    #[DataProvider('instantsOfEachState')]
    public function it_should_return_a_key_that_was_added(?int $activatedAt, ?int $retiredAt): void
    {
        // GIVEN
        $store = $this->createStore();
        $key = self::serverKey('ES256', random_bytes(64), $activatedAt, $retiredAt);
        $store->add($key);

        // WHEN
        $found = $store->find($key->kid);

        // THEN
        self::assertInstanceOf(ServerKey::class, $found);
        // Strict comparison, member by member: the sealed key must come back byte for byte.
        self::assertSame((array) $key, (array) $found);
    }

    #[Test]
    public function it_should_return_nothing_for_an_unknown_kid(): void
    {
        // GIVEN
        $store = $this->createStore();
        $store->add(self::serverKey('RS256', random_bytes(64), null, null));

        // WHEN
        $found = $store->find(self::freshKid());

        // THEN
        self::assertNull($found);
    }

    abstract protected function createStore(): KeyStoreInterface;

    protected static function serverKey(string $algorithm, string $sealedPrivateJwk, ?int $activatedAt, ?int $retiredAt): ServerKey
    {
        $kid = self::freshKid();

        return new ServerKey(
            $kid,
            $algorithm,
            \sprintf('{"kty":"EC","use":"sig","alg":"%s","kid":"%s"}', $algorithm, $kid),
            $sealedPrivateJwk,
            self::CREATED_AT,
            $activatedAt,
            $retiredAt,
        );
    }

    private static function freshKid(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
