<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Keys;

use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Application\Keys\PruneKeysCommand;
use App\Core\Application\Keys\PruneKeysHandler;
use App\Core\Domain\Keys\ServerKey;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Keys\InMemoryKeyStore;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class PruneKeysHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int DAY = 86400;

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function retentionDelaysAndGaps(): iterable
    {
        yield 'one second before the end of the delay' => [self::DAY, self::DAY - 1, false];
        yield 'at the end of the delay' => [self::DAY, self::DAY, true];
        yield 'no delay' => [0, 0, true];
    }

    #[Test]
    #[DataProvider('retentionDelaysAndGaps')]
    public function it_should_prune_a_retired_key_only_from_the_end_of_the_retention_delay(int $retentionDelay, int $gap, bool $pruned): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        [$k1, $k2, $k3] = [self::generate($keys, $clock, 'RS256'), self::generate($keys, $clock, 'RS256'), self::generate($keys, $clock, 'RS256')];
        self::activate($keys, $clock, $k1);
        self::activate($keys, $clock, $k2);
        $active = $keys->find($k2);
        $announced = $keys->find($k3);
        $clock->sleep($gap);
        $handler = self::handler($keys, $clock, $retentionDelay);

        // WHEN
        $kids = $handler(new PruneKeysCommand());

        // THEN
        self::assertSame($pruned ? [$k1] : [], $kids);
        self::assertSame($pruned, $keys->find($k1) === null);
        self::assertEquals($active, $keys->find($k2));
        self::assertEquals($announced, $keys->find($k3));
    }

    #[Test]
    public function it_should_prune_every_due_key_in_creation_order_and_no_other(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = new MockClock(new \DateTimeImmutable('@' . (self::T0 - 2)));
        $r1 = self::generate($keys, $clock, 'RS256');
        $clock->sleep(1);
        $r2 = self::generate($keys, $clock, 'RS256');
        $clock->sleep(1);
        $r3 = self::generate($keys, $clock, 'RS256');
        $e1 = self::generate($keys, $clock, 'ES256');
        self::activate($keys, $clock, $r1);
        self::activate($keys, $clock, $r2);
        self::activate($keys, $clock, $e1);
        $clock->sleep(10);
        self::activate($keys, $clock, $r3);
        $clock->sleep(self::DAY - 10);
        $e2 = self::generate($keys, $clock, 'ES256');
        self::activate($keys, $clock, $e2);
        $clock->sleep(10);
        $handler = self::handler($keys, $clock, self::DAY);

        // WHEN
        $kids = $handler(new PruneKeysCommand());

        // THEN
        self::assertSame([$r1, $r2], $kids);
        self::assertSame(self::T0 + self::DAY, $keys->find($e1)?->retiredAt);
        self::assertEqualsCanonicalizing([$r3, $e1, $e2], array_map(static fn(ServerKey $key): string => $key->kid, $keys->all()));
    }

    #[Test]
    public function it_should_refuse_a_negative_retention_delay(): void
    {
        // GIVEN
        $handler = self::handler(new InMemoryKeyStore(), self::clock(), -1);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new PruneKeysCommand()), KeyRefusedException::class);

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function gapsAndWhetherARetiredKeyIsDue(): iterable
    {
        yield 'a retired key is due' => [self::DAY, true];
        yield 'nothing is due' => [self::DAY - 1, false];
    }

    #[Test]
    #[DataProvider('gapsAndWhetherARetiredKeyIsDue')]
    public function it_should_log_each_pruned_key_and_nothing_else(int $gap, bool $due): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        [$k1, $k2] = [self::generate($keys, $clock, 'RS256'), self::generate($keys, $clock, 'RS256')];
        self::generate($keys, $clock, 'ES256');
        self::activate($keys, $clock, $k1);
        self::activate($keys, $clock, $k2);
        $clock->sleep($gap);
        $logs = new TestHandler();
        $handler = new PruneKeysHandler($keys, $clock, new Logger('app', [$logs]), self::DAY);

        // WHEN
        $handler(new PruneKeysCommand());

        // THEN
        $records = $logs->getRecords();
        self::assertCount($due ? 1 : 0, $records);
        foreach ($records as $record) {
            self::assertSame(Level::Info, $record->level);
            self::assertSame(['kid' => $k1], $record->context);
        }
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function generate(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        return (new GenerateKeyHandler($keys, $clock, new NullLogger(), self::SECRET))(new GenerateKeyCommand($algorithm));
    }

    private static function activate(InMemoryKeyStore $keys, MockClock $clock, string $kid): void
    {
        (new ActivateKeyHandler($keys, $clock, new NullLogger(), self::DAY))(new ActivateKeyCommand($kid, true));
    }

    private static function handler(InMemoryKeyStore $keys, MockClock $clock, int $retentionDelay): PruneKeysHandler
    {
        return new PruneKeysHandler($keys, $clock, new NullLogger(), $retentionDelay);
    }
}
