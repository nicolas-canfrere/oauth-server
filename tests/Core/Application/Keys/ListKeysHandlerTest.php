<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Keys;

use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Application\Keys\ListedKey;
use App\Core\Application\Keys\ListKeysHandler;
use App\Core\Application\Keys\ListKeysQuery;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Keys\InMemoryKeyStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class ListKeysHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int ANNOUNCEMENT = 3600;

    private const int RETENTION = 7200;

    #[Test]
    public function it_should_list_each_key_with_its_state_and_its_next_permitted_instant(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = new MockClock(new \DateTimeImmutable('@' . self::T0));
        $retired = self::generate($keys, $clock, 'RS256');
        $clock->sleep(3600);
        self::activate($keys, $clock, $retired);
        $clock->sleep(3600);
        $active = self::generate($keys, $clock, 'RS256');
        $clock->sleep(3600);
        self::activate($keys, $clock, $active);
        $clock->sleep(1800);
        $announced = self::generate($keys, $clock, 'ES256');
        $handler = new ListKeysHandler($keys, self::ANNOUNCEMENT, self::RETENTION);

        // WHEN
        $listed = $handler(new ListKeysQuery());

        // THEN
        self::assertEquals([
            new ListedKey($retired, 'RS256', 'retired', self::T0 + 18000),
            new ListedKey($active, 'RS256', 'active', null),
            new ListedKey($announced, 'ES256', 'announced', self::T0 + 16200),
        ], $listed);
    }

    #[Test]
    public function it_should_list_an_announced_key_as_activable_after_an_hour_when_the_delay_is_shorter(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $announced = self::generate($keys, new MockClock(new \DateTimeImmutable('@' . self::T0)), 'ES256');
        $handler = new ListKeysHandler($keys, 600, self::RETENTION);

        // WHEN
        $listed = $handler(new ListKeysQuery());

        // THEN
        self::assertEquals([new ListedKey($announced, 'ES256', 'announced', self::T0 + 3600)], $listed);
    }

    #[Test]
    public function it_should_list_nothing_without_keys(): void
    {
        // GIVEN
        $handler = new ListKeysHandler(new InMemoryKeyStore(), self::ANNOUNCEMENT, self::RETENTION);

        // WHEN
        $listed = $handler(new ListKeysQuery());

        // THEN
        self::assertSame([], $listed);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function negativeDelays(): iterable
    {
        yield 'a negative announcement delay' => [-1, self::RETENTION];
        yield 'a negative retention delay' => [self::ANNOUNCEMENT, -1];
    }

    #[Test]
    #[DataProvider('negativeDelays')]
    public function it_should_refuse_a_negative_delay(int $announcementDelay, int $retentionDelay): void
    {
        // GIVEN
        $handler = new ListKeysHandler(new InMemoryKeyStore(), $announcementDelay, $retentionDelay);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new ListKeysQuery()), KeyRefusedException::class);

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
    }

    private static function generate(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        return (new GenerateKeyHandler($keys, $clock, new NullLogger(), self::SECRET))(new GenerateKeyCommand($algorithm));
    }

    private static function activate(InMemoryKeyStore $keys, MockClock $clock, string $kid): void
    {
        (new ActivateKeyHandler($keys, $clock, new NullLogger(), self::ANNOUNCEMENT))(new ActivateKeyCommand($kid, false));
    }
}
