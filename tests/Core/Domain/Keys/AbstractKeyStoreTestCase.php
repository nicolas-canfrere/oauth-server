<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Keys;

use App\Core\Domain\Keys\ActivationOutcome;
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

    private const int ACTIVATED_AT = self::CREATED_AT + 86400;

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

    #[Test]
    public function it_should_activate_an_announced_key_and_retire_the_active_key_of_its_algorithm(): void
    {
        // GIVEN
        $store = $this->createStore();
        $active = self::serverKey('RS256', random_bytes(64), self::CREATED_AT + 60, null);
        $announced = self::serverKey('RS256', random_bytes(64), null, null);
        $otherAlgorithm = [
            self::serverKey('ES256', random_bytes(64), self::CREATED_AT + 60, null),
            self::serverKey('ES256', random_bytes(64), null, null),
        ];
        foreach ([$active, $announced, ...$otherAlgorithm] as $key) {
            $store->add($key);
        }

        // WHEN
        $result = $store->activate($announced->kid, self::ACTIVATED_AT);

        // THEN
        self::assertSame(ActivationOutcome::Activated, $result->outcome);
        $retired = self::withInstants($active, self::CREATED_AT + 60, self::ACTIVATED_AT);
        self::assertSame((array) $retired, (array) $result->retired);
        self::assertSame((array) $retired, (array) $store->find($active->kid));
        self::assertSame((array) self::withInstants($announced, self::ACTIVATED_AT, null), (array) $store->find($announced->kid));
        foreach ($otherAlgorithm as $key) {
            self::assertSame((array) $key, (array) $store->find($key->kid));
        }
    }

    #[Test]
    public function it_should_retire_nothing_when_the_algorithm_has_no_active_key(): void
    {
        // GIVEN
        $store = $this->createStore();
        $announced = self::serverKey('RS256', random_bytes(64), null, null);
        $unchanged = [
            self::serverKey('RS256', random_bytes(64), self::CREATED_AT + 60, self::CREATED_AT + 3600),
            self::serverKey('ES256', random_bytes(64), self::CREATED_AT + 60, null),
        ];
        foreach ([$announced, ...$unchanged] as $key) {
            $store->add($key);
        }

        // WHEN
        $result = $store->activate($announced->kid, self::ACTIVATED_AT);

        // THEN
        self::assertSame(ActivationOutcome::Activated, $result->outcome);
        self::assertNull($result->retired);
        self::assertSame((array) self::withInstants($announced, self::ACTIVATED_AT, null), (array) $store->find($announced->kid));
        foreach ($unchanged as $key) {
            self::assertSame((array) $key, (array) $store->find($key->kid));
        }
    }

    /**
     * @return iterable<string, array{string, ActivationOutcome}>
     */
    public static function keysThatAreAbsentOrNotAnnounced(): iterable
    {
        yield 'unknown kid' => ['unknown', ActivationOutcome::NotFound];
        yield 'active key' => ['active', ActivationOutcome::NotAnnounced];
        yield 'retired key' => ['retired', ActivationOutcome::NotAnnounced];
    }

    #[Test]
    #[DataProvider('keysThatAreAbsentOrNotAnnounced')]
    public function it_should_change_nothing_when_the_key_is_absent_or_not_announced(string $target, ActivationOutcome $expected): void
    {
        // GIVEN
        $store = $this->createStore();
        $keys = [
            'active' => self::serverKey('RS256', random_bytes(64), self::CREATED_AT + 60, null),
            'retired' => self::serverKey('RS256', random_bytes(64), self::CREATED_AT + 60, self::CREATED_AT + 3600),
            'announced' => self::serverKey('RS256', random_bytes(64), null, null),
        ];
        foreach ($keys as $key) {
            $store->add($key);
        }
        $kid = isset($keys[$target]) ? $keys[$target]->kid : self::freshKid();

        // WHEN
        $result = $store->activate($kid, self::ACTIVATED_AT);

        // THEN
        self::assertSame($expected, $result->outcome);
        self::assertNull($result->retired);
        foreach ($keys as $key) {
            self::assertSame((array) $key, (array) $store->find($key->kid));
        }
    }

    #[Test]
    public function it_should_return_the_active_key_of_an_algorithm_or_nothing(): void
    {
        // GIVEN
        $store = $this->createStore();
        $activeEs = self::serverKey('ES256', random_bytes(64), self::CREATED_AT + 60, null);
        foreach ([
            self::serverKey('RS256', random_bytes(64), null, null),
            self::serverKey('RS256', random_bytes(64), self::CREATED_AT + 60, self::CREATED_AT + 3600),
            $activeEs,
        ] as $key) {
            $store->add($key);
        }

        // WHEN
        $activeRs = $store->active('RS256');

        // THEN
        self::assertNull($activeRs);
        self::assertNull($store->active('rs256'));
        self::assertNull($store->active('HS256'));
        self::assertSame((array) $activeEs, (array) $store->active('ES256'));
    }

    #[Test]
    public function it_should_return_all_keys_by_creation_instant_then_kid(): void
    {
        // GIVEN
        $store = $this->createStore();
        $empty = $store->all();
        // A lower case letter comes after an upper case one byte by byte, but before it in a linguistic order.
        $prefix = self::freshKid();
        $later = self::keyCreatedAt($prefix . '-', self::CREATED_AT + 1, self::CREATED_AT + 60, null);
        $lowerCase = self::keyCreatedAt($prefix . 'a', self::CREATED_AT, null, null);
        $upperCase = self::keyCreatedAt($prefix . 'B', self::CREATED_AT, self::CREATED_AT + 60, self::CREATED_AT + 3600);
        $earlier = self::keyCreatedAt($prefix . 'z', self::CREATED_AT - 1, null, null);
        foreach ([$later, $lowerCase, $upperCase, $earlier] as $key) {
            $store->add($key);
        }

        // WHEN
        $all = $store->all();

        // THEN
        self::assertSame([], $empty);
        self::assertSame(
            array_map(static fn(ServerKey $key): array => (array) $key, [$earlier, $upperCase, $lowerCase, $later]),
            array_map(static fn(ServerKey $key): array => (array) $key, $all),
        );
    }

    #[Test]
    public function it_should_remove_a_key_and_tell_whether_it_existed(): void
    {
        // GIVEN
        $store = $this->createStore();
        $removed = self::serverKey('RS256', random_bytes(64), self::CREATED_AT + 60, null);
        $kept = [
            self::serverKey('RS256', random_bytes(64), null, null),
            self::serverKey('ES256', random_bytes(64), self::CREATED_AT + 60, self::CREATED_AT + 3600),
        ];
        foreach ([$removed, ...$kept] as $key) {
            $store->add($key);
        }

        // WHEN
        $removedAKnownKid = $store->remove($removed->kid);
        $removedAnUnknownKid = $store->remove(self::freshKid());

        // THEN
        self::assertTrue($removedAKnownKid);
        self::assertFalse($removedAnUnknownKid);
        self::assertNull($store->find($removed->kid));
        foreach ($kept as $key) {
            self::assertSame((array) $key, (array) $store->find($key->kid));
        }
        self::assertCount(\count($kept), $store->all());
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

    private static function keyCreatedAt(string $kid, int $createdAt, ?int $activatedAt, ?int $retiredAt): ServerKey
    {
        return new ServerKey(
            $kid,
            'ES256',
            \sprintf('{"kty":"EC","use":"sig","alg":"ES256","kid":"%s"}', $kid),
            random_bytes(64),
            $createdAt,
            $activatedAt,
            $retiredAt,
        );
    }

    private static function withInstants(ServerKey $key, ?int $activatedAt, ?int $retiredAt): ServerKey
    {
        return new ServerKey($key->kid, $key->algorithm, $key->publicJwk, $key->sealedPrivateJwk, $key->createdAt, $activatedAt, $retiredAt);
    }

    private static function freshKid(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
