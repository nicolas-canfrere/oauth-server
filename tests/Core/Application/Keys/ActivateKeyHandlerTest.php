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
use App\Core\Domain\Keys\KeyState;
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

final class ActivateKeyHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int DAY = 86400;

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function activationsBeforeTheEndOfTheDelay(): iterable
    {
        yield 'one second before a day' => [self::DAY, self::DAY - 1, '2026-12-15T09:30:00Z'];
        yield 'one second before an hour and a second' => [3601, 3600, '2026-12-14T10:30:01Z'];
        yield 'one second before an hour, with a shorter delay' => [600, 3599, '2026-12-14T10:30:00Z'];
        yield 'one second before an hour, with no delay' => [0, 3599, '2026-12-14T10:30:00Z'];
    }

    #[Test]
    #[DataProvider('activationsBeforeTheEndOfTheDelay')]
    public function it_should_refuse_to_activate_a_key_before_the_end_of_the_announcement_delay(int $delay, int $gap, string $firstAllowedInstant): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::generate($keys, $clock, 'ES256');
        $clock->sleep($gap);
        $handler = self::handler($keys, $clock, $delay);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand($kid, false)));

        // THEN
        self::assertSame('announcement_delay_not_elapsed', $refusal->reason);
        self::assertStringContainsString($firstAllowedInstant, $refusal->getMessage());
        self::assertSame(KeyState::Announced, $keys->find($kid)?->state());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function activationsFromTheEndOfTheDelay(): iterable
    {
        yield 'at the end of the delay' => [self::DAY, self::DAY];
        yield 'after the end of the delay' => [self::DAY, 90000];
        yield 'an hour after the creation, with a shorter delay' => [600, 3600];
        yield 'an hour after the creation, with no delay' => [0, 3600];
    }

    #[Test]
    #[DataProvider('activationsFromTheEndOfTheDelay')]
    public function it_should_activate_a_key_from_the_end_of_the_announcement_delay(int $delay, int $gap): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::generate($keys, $clock, 'ES256');
        $clock->sleep($gap);
        $handler = self::handler($keys, $clock, $delay);

        // WHEN
        $handler(new ActivateKeyCommand($kid, false));

        // THEN
        $key = $keys->find($kid);
        self::assertNotNull($key);
        self::assertSame(KeyState::Active, $key->state());
        self::assertSame(self::T0 + $gap, $key->activatedAt);
    }

    #[Test]
    public function it_should_refuse_to_activate_a_key_that_a_reader_may_not_have_after_the_delay_is_lowered(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $cachedFor = (new GetJwkSetHandler($keys, self::DAY))(new GetJwkSetQuery())->maxAge;
        $kid = self::generate($keys, $clock, 'ES256');
        $clock->sleep($cachedFor - 1);
        $handler = self::handler($keys, $clock, 600);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand($kid, false)));

        // THEN
        self::assertSame('announcement_delay_not_elapsed', $refusal->reason);
        self::assertSame(KeyState::Announced, $keys->find($kid)?->state());
    }

    #[Test]
    public function it_should_activate_a_key_before_the_delay_when_forced(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::generate($keys, $clock, 'ES256');
        $clock->sleep(1);
        $handler = self::handler($keys, $clock);

        // WHEN
        $handler(new ActivateKeyCommand($kid, true));

        // THEN
        $key = $keys->find($kid);
        self::assertNotNull($key);
        self::assertSame(KeyState::Active, $key->state());
        self::assertSame(self::T0 + 1, $key->activatedAt);
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function activationsOfKeysThatAreAbsentOrNotAnnounced(): iterable
    {
        yield 'active key, not forced' => ['active', false, 'key_not_announced'];
        yield 'active key, forced' => ['active', true, 'key_not_announced'];
        yield 'retired key, forced' => ['retired', true, 'key_not_announced'];
        yield 'unknown kid, forced' => ['unknown', true, 'key_not_found'];
        yield 'kid of the retired key in upper case, not forced' => ['retired in upper case', false, 'key_not_found'];
    }

    #[Test]
    #[DataProvider('activationsOfKeysThatAreAbsentOrNotAnnounced')]
    public function it_should_refuse_to_activate_a_key_that_is_absent_or_not_announced(string $target, bool $force, string $reason): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $handler = self::handler($keys, $clock);
        [$retired, $active] = self::retiredAndActiveKeys($keys, $clock, $handler);
        $before = [$keys->find($retired), $keys->find($active)];
        $clock->sleep(90000);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand(self::target($target, $retired, $active), $force)));

        // THEN
        self::assertSame($reason, $refusal->reason);
        self::assertEquals($before, [$keys->find($retired), $keys->find($active)]);
        self::assertSame(KeyState::Retired, $keys->find($retired)?->state());
        self::assertSame(KeyState::Active, $keys->find($active)?->state());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keysThatAreNotAnnounced(): iterable
    {
        yield 'active key' => ['active'];
        yield 'retired key' => ['retired'];
    }

    #[Test]
    #[DataProvider('keysThatAreNotAnnounced')]
    public function it_should_check_the_state_before_the_delay(string $target): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $handler = self::handler($keys, $clock);
        [$retired, $active] = self::retiredAndActiveKeys($keys, $clock, $handler);
        $clock->sleep(1);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand(self::target($target, $retired, $active), false)));

        // THEN
        self::assertSame('key_not_announced', $refusal->reason);
    }

    #[Test]
    public function it_should_retire_only_the_active_key_of_the_same_algorithm(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $handler = self::handler($keys, $clock);
        $r1 = self::generate($keys, $clock, 'RS256');
        $e1 = self::generate($keys, $clock, 'ES256');
        $handler(new ActivateKeyCommand($r1, true));
        $handler(new ActivateKeyCommand($e1, true));
        $clock->sleep(1);
        $e2 = self::generate($keys, $clock, 'ES256');
        $clock->sleep(1);

        // WHEN
        $retiredKid = $handler(new ActivateKeyCommand($e2, true));

        // THEN
        self::assertSame($e1, $retiredKid);
        self::assertSame(KeyState::Active, $keys->find($r1)?->state());
        self::assertSame(KeyState::Retired, $keys->find($e1)?->state());
        self::assertSame(self::T0 + 2, $keys->find($e1)->retiredAt);
        self::assertSame(KeyState::Active, $keys->find($e2)?->state());
    }

    #[Test]
    public function it_should_return_no_retired_key_for_a_first_activation(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $handler = self::handler($keys, $clock);
        $r1 = self::generate($keys, $clock, 'RS256');

        // WHEN
        $retiredKid = $handler(new ActivateKeyCommand($r1, true));

        // THEN
        self::assertNull($retiredKid);
    }

    #[Test]
    public function it_should_leave_the_other_announced_keys_announced(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $handler = self::handler($keys, $clock);
        $a = self::generate($keys, $clock, 'RS256');
        $b = self::generate($keys, $clock, 'RS256');
        $c = self::generate($keys, $clock, 'RS256');
        $handler(new ActivateKeyCommand($a, true));

        // WHEN
        $handler(new ActivateKeyCommand($c, true));

        // THEN
        self::assertSame(KeyState::Retired, $keys->find($a)?->state());
        self::assertSame(KeyState::Announced, $keys->find($b)?->state());
        self::assertSame(KeyState::Active, $keys->find($c)?->state());
    }

    #[Test]
    public function it_should_refuse_a_negative_announcement_delay(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::generate($keys, $clock, 'ES256');
        $clock->sleep(self::DAY);
        $handler = self::handler($keys, $clock, -1);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand($kid, false)));

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
        self::assertSame(KeyState::Announced, $keys->find($kid)?->state());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keysThatAreAbsentOrNotAnnounced(): iterable
    {
        yield 'unknown kid' => ['unknown'];
        yield 'active key' => ['active'];
        yield 'retired key' => ['retired'];
    }

    #[Test]
    #[DataProvider('keysThatAreAbsentOrNotAnnounced')]
    public function it_should_check_the_announcement_delay_before_the_key(string $target): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        [$retired, $active] = self::retiredAndActiveKeys($keys, $clock, self::handler($keys, $clock));
        $handler = self::handler($keys, $clock, -1);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand(self::target($target, $retired, $active), true)));

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
    }

    /**
     * @return iterable<string, array{int, int, bool, Level}>
     */
    public static function activationsOfAFirstKey(): iterable
    {
        yield 'not forced, after the delay' => [self::DAY, self::DAY, false, Level::Info];
        yield 'forced, before the end of the delay' => [self::DAY, 1, true, Level::Warning];
        yield 'forced, before an hour, with a shorter delay' => [600, 3599, true, Level::Warning];
        yield 'forced, after the end of the delay' => [self::DAY, self::DAY, true, Level::Info];
    }

    #[Test]
    #[DataProvider('activationsOfAFirstKey')]
    public function it_should_log_an_activation_as_info_or_as_warning_when_forced_early(int $delay, int $gap, bool $force, Level $level): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::generate($keys, $clock, 'RS256');
        $clock->sleep($gap);
        $logs = new TestHandler();
        $handler = self::handler($keys, $clock, $delay, $logs);

        // WHEN
        $handler(new ActivateKeyCommand($kid, $force));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame($level, $record->level);
        self::assertSame($kid, $record->context['kid'] ?? null);
        self::assertSame('RS256', $record->context['algorithm'] ?? null);
    }

    #[Test]
    public function it_should_log_the_activated_key_and_the_retired_key(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $k1 = self::generate($keys, $clock, 'RS256');
        self::handler($keys, $clock)(new ActivateKeyCommand($k1, true));
        $k2 = self::generate($keys, $clock, 'RS256');
        $clock->sleep(self::DAY);
        $logs = new TestHandler();
        $handler = self::handler($keys, $clock, logs: $logs);

        // WHEN
        $handler(new ActivateKeyCommand($k2, false));

        // THEN
        $records = $logs->getRecords();
        self::assertCount(2, $records);
        $kids = [];
        foreach ($records as $record) {
            self::assertSame(Level::Info, $record->level);
            self::assertSame('RS256', $record->context['algorithm'] ?? null);
            $kids[] = $record->context['kid'] ?? null;
        }
        self::assertEqualsCanonicalizing([$k2, $k1], $kids);
    }

    #[Test]
    public function it_should_not_log_a_refused_activation(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::generate($keys, $clock, 'RS256');
        $clock->sleep(1);
        $logs = new TestHandler();
        $handler = self::handler($keys, $clock, logs: $logs);

        // WHEN
        self::captureKeyRefusal(static fn() => $handler(new ActivateKeyCommand($kid, false)));

        // THEN
        self::assertCount(0, $logs->getRecords());
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function generate(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        return (new GenerateKeyHandler($keys, $clock, new NullLogger(), self::SECRET))(new GenerateKeyCommand($algorithm));
    }

    private static function handler(
        InMemoryKeyStore $keys,
        MockClock $clock,
        int $announcementDelay = self::DAY,
        TestHandler $logs = new TestHandler(),
    ): ActivateKeyHandler {
        return new ActivateKeyHandler($keys, $clock, new Logger('app', [$logs]), $announcementDelay);
    }

    /**
     * Creates two RS256 keys at the current instant, then activates the first and the second by forcing: the first is
     * retired, the second active.
     *
     * @return array{string, string} the kids of the retired key and of the active key
     */
    private static function retiredAndActiveKeys(InMemoryKeyStore $keys, MockClock $clock, ActivateKeyHandler $handler): array
    {
        $first = self::generate($keys, $clock, 'RS256');
        $second = self::generate($keys, $clock, 'RS256');
        $handler(new ActivateKeyCommand($first, true));
        $handler(new ActivateKeyCommand($second, true));

        return [$first, $second];
    }

    private static function target(string $target, string $retired, string $active): string
    {
        return match ($target) {
            'active' => $active,
            'retired' => $retired,
            'retired in upper case' => strtoupper($retired),
            default => 'inconnu',
        };
    }

    private static function captureKeyRefusal(callable $action): KeyRefusedException
    {
        return self::captureRefusalOf($action, KeyRefusedException::class);
    }
}
