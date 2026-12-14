<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Keys;

use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\GetJwkSetHandler;
use App\Core\Application\Keys\GetJwkSetQuery;
use App\Core\Application\Keys\KeyRefusedException;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Keys\InMemoryKeyStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class GetJwkSetHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int DAY = 86400;

    #[Test]
    public function it_should_publish_an_empty_jwk_set_without_keys(): void
    {
        // GIVEN
        $handler = new GetJwkSetHandler(new InMemoryKeyStore(), self::DAY);

        // WHEN
        $published = $handler(new GetJwkSetQuery());

        // THEN
        self::assertSame('{"keys":[]}', $published->json);
    }

    #[Test]
    public function it_should_publish_the_public_form_of_every_key_in_creation_order(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = new MockClock(new \DateTimeImmutable('@' . self::T0));
        $k1 = self::generate($keys, $clock, 'RS256');
        self::activate($keys, $clock, $k1);
        $clock->sleep(1);
        $k2 = self::generate($keys, $clock, 'ES256');
        $clock->sleep(1);
        $k3 = self::generate($keys, $clock, 'RS256');
        self::activate($keys, $clock, $k3);
        $handler = new GetJwkSetHandler($keys, self::DAY);

        // WHEN
        $published = $handler(new GetJwkSetQuery());

        // THEN
        $publicForms = array_map(static fn(string $kid): string => $keys->find($kid)->publicJwk ?? '', [$k1, $k2, $k3]);
        self::assertSame('{"keys":[' . implode(',', $publicForms) . ']}', $published->json);
        /** @var array{keys: list<array<string, mixed>>} $decoded */
        $decoded = json_decode($published->json, true, flags: \JSON_THROW_ON_ERROR);
        foreach ($decoded['keys'] as $element) {
            self::assertSame([], array_intersect(['d', 'p', 'q', 'dp', 'dq', 'qi', 'k'], array_keys($element)));
        }
    }

    #[Test]
    public function it_should_order_the_keys_of_one_instant_by_kid(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = new MockClock(new \DateTimeImmutable('@' . self::T0));
        $kids = [self::generate($keys, $clock, 'ES256'), self::generate($keys, $clock, 'ES256')];
        $handler = new GetJwkSetHandler($keys, self::DAY);

        // WHEN
        $published = $handler(new GetJwkSetQuery());

        // THEN
        usort($kids, strcmp(...));
        $publicForms = array_map(static fn(string $kid): string => $keys->find($kid)->publicJwk ?? '', $kids);
        self::assertSame('{"keys":[' . implode(',', $publicForms) . ']}', $published->json);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function announcementDelaysAndCacheDurations(): iterable
    {
        yield 'a day' => [self::DAY, 3600];
        yield 'one second more than an hour' => [3601, 3600];
        yield 'an hour' => [3600, 3600];
        yield 'one second less than an hour' => [3599, 3599];
        yield 'no delay' => [0, 0];
    }

    #[Test]
    #[DataProvider('announcementDelaysAndCacheDurations')]
    public function it_should_cap_the_cache_duration_at_one_hour_and_at_the_announcement_delay(int $announcementDelay, int $maxAge): void
    {
        // GIVEN
        $handler = new GetJwkSetHandler(new InMemoryKeyStore(), $announcementDelay);

        // WHEN
        $published = $handler(new GetJwkSetQuery());

        // THEN
        self::assertSame($maxAge, $published->maxAge);
    }

    #[Test]
    public function it_should_refuse_a_negative_announcement_delay(): void
    {
        // GIVEN
        $handler = new GetJwkSetHandler(new InMemoryKeyStore(), -1);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new GetJwkSetQuery()), KeyRefusedException::class);

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
    }

    private static function generate(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        return (new GenerateKeyHandler($keys, $clock, new NullLogger(), self::SECRET))(new GenerateKeyCommand($algorithm));
    }

    private static function activate(InMemoryKeyStore $keys, MockClock $clock, string $kid): void
    {
        (new ActivateKeyHandler($keys, $clock, new NullLogger(), self::DAY))(new ActivateKeyCommand($kid, true));
    }
}
