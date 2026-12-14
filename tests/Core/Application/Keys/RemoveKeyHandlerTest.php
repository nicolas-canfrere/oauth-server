<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Keys;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Application\Jwt\SignJwtWithServerKeyCommand;
use App\Core\Application\Jwt\SignJwtWithServerKeyHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetQuery;
use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\GetJwkSetHandler;
use App\Core\Application\Keys\GetJwkSetQuery;
use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Application\Keys\ListedKey;
use App\Core\Application\Keys\ListKeysHandler;
use App\Core\Application\Keys\ListKeysQuery;
use App\Core\Application\Keys\RemoveKeyCommand;
use App\Core\Application\Keys\RemoveKeyHandler;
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

final class RemoveKeyHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int DAY = 86400;

    // Ten days after T0.
    private const string CLAIMS = '{"iss":"https://as.example","exp":1798104600}';

    #[Test]
    public function it_should_remove_the_active_key_without_promoting_another(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $k1 = self::generate($keys, $clock, 'RS256');
        self::activate($keys, $clock, $k1);
        $t1 = self::sign($keys);
        $k2 = self::generate($keys, $clock, 'RS256');
        $publicK2 = $keys->find($k2)->publicJwk ?? '';
        $clock->sleep(1);
        $handler = self::handler($keys);

        // WHEN
        $handler(new RemoveKeyCommand($k1));

        // THEN
        $jwkSet = (new GetJwkSetHandler($keys, self::DAY))(new GetJwkSetQuery())->json;
        self::assertSame('{"keys":[' . $publicK2 . ']}', $jwkSet);
        self::assertSame('announced', self::listed($keys, $k2)?->state);
        $verification = self::captureRefusalOf(
            static fn() => (new VerifyJwtWithKeySetHandler($clock, new NullLogger()))(
                new VerifyJwtWithKeySetQuery($t1, $jwkSet, 'JWT', 'https://as.example', null),
            ),
            JwtRefusedException::class,
        );
        self::assertSame('unknown_key_id', $verification->reason);
        $signature = self::captureRefusalOf(static fn() => self::sign($keys), JwtRefusedException::class);
        self::assertSame('no_active_key', $signature->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statesOtherThanActive(): iterable
    {
        yield 'announced' => ['announced'];
        yield 'retired' => ['retired'];
    }

    #[Test]
    #[DataProvider('statesOtherThanActive')]
    public function it_should_remove_a_key_whatever_its_state(string $state): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::keyInState($keys, $clock, 'ES256', $state);
        $handler = self::handler($keys);

        // WHEN
        $handler(new RemoveKeyCommand($kid));

        // THEN
        self::assertNull(self::listed($keys, $kid));
    }

    #[Test]
    public function it_should_refuse_to_remove_an_unknown_kid(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $k1 = self::generate($keys, self::clock(), 'RS256');
        $handler = self::handler($keys);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new RemoveKeyCommand('inconnu')), KeyRefusedException::class);

        // THEN
        self::assertSame('key_not_found', $refusal->reason);
        self::assertNotNull($keys->find($k1));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statesOfAKey(): iterable
    {
        yield 'announced' => ['announced'];
        yield 'active' => ['active'];
        yield 'retired' => ['retired'];
    }

    #[Test]
    #[DataProvider('statesOfAKey')]
    public function it_should_log_a_removal_as_a_warning_with_the_state_of_the_key(string $state): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $kid = self::keyInState($keys, self::clock(), 'RS256', $state);
        $logs = new TestHandler();
        $handler = self::handler($keys, $logs);

        // WHEN
        $handler(new RemoveKeyCommand($kid));
        self::captureRefusalOf(static fn() => $handler(new RemoveKeyCommand('inconnu')), KeyRefusedException::class);

        // THEN
        $records = $logs->getRecords();
        self::assertCount(1, $records);
        self::assertSame(Level::Warning, $records[0]->level);
        self::assertSame(['kid' => $kid, 'state' => $state], $records[0]->context);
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

    private static function sign(InMemoryKeyStore $keys): string
    {
        return (new SignJwtWithServerKeyHandler($keys, new NullLogger(), self::SECRET))(
            new SignJwtWithServerKeyCommand('RS256', 'JWT', self::CLAIMS),
        );
    }

    /**
     * Creates a key of the algorithm in the state: an announced key, an activated key, or a key activated then retired
     * by the activation of a second key, which stays active.
     */
    private static function keyInState(InMemoryKeyStore $keys, MockClock $clock, string $algorithm, string $state): string
    {
        $kid = self::generate($keys, $clock, $algorithm);
        if ($state !== 'announced') {
            self::activate($keys, $clock, $kid);
        }
        if ($state === 'retired') {
            self::activate($keys, $clock, self::generate($keys, $clock, $algorithm));
        }

        return $kid;
    }

    private static function listed(InMemoryKeyStore $keys, string $kid): ?ListedKey
    {
        $listed = (new ListKeysHandler($keys, self::DAY, self::DAY))(new ListKeysQuery());

        return array_find($listed, static fn(ListedKey $key): bool => $key->kid === $kid);
    }

    private static function handler(InMemoryKeyStore $keys, TestHandler $logs = new TestHandler()): RemoveKeyHandler
    {
        return new RemoveKeyHandler($keys, new Logger('app', [$logs]));
    }
}
