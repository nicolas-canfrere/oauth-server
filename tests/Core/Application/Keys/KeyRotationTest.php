<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Keys;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Application\Jwt\SignJwtWithServerKeyCommand;
use App\Core\Application\Jwt\SignJwtWithServerKeyHandler;
use App\Core\Application\Jwt\VerifiedJwt;
use App\Core\Application\Jwt\VerifyJwtWithKeySetHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetQuery;
use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\GetJwkSetHandler;
use App\Core\Application\Keys\GetJwkSetQuery;
use App\Core\Application\Keys\ListedKey;
use App\Core\Application\Keys\ListKeysHandler;
use App\Core\Application\Keys\ListKeysQuery;
use App\Core\Application\Keys\PruneKeysCommand;
use App\Core\Application\Keys\PruneKeysHandler;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Keys\InMemoryKeyStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * A whole rotation of the RS256 key of the server, through every use case, on one key store and one clock.
 */
final class KeyRotationTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int DAY = 86400;

    // Ten days after T0.
    private const string CLAIMS = '{"iss":"https://as.example","exp":1798104600}';

    private InMemoryKeyStore $keys;

    private MockClock $clock;

    #[Test]
    public function it_should_verify_a_jwt_signed_before_a_rotation_until_its_key_is_pruned(): void
    {
        // GIVEN
        $this->keys = new InMemoryKeyStore();
        $this->clock = new MockClock(new \DateTimeImmutable('@' . self::T0));
        $k1 = $this->generate();
        $this->activate($k1, true);
        $this->clock->sleep(10);
        $t1 = $this->sign();
        $this->clock->sleep(10);
        $k2 = $this->generate();
        $publicK1 = $this->keys->find($k1)->publicJwk ?? '';
        $publicK2 = $this->keys->find($k2)->publicJwk ?? '';

        // WHEN
        $listBeforeActivation = $this->list();
        $jwkSetBeforeActivation = $this->publishedJwkSet();
        $this->clock->sleep(10);
        $signedBeforeActivation = $this->verify($this->sign());
        $this->clock->modify('@' . (self::T0 + 20 + self::DAY));
        $retired = $this->activate($k2, false);
        $listAfterActivation = $this->list();
        $jwkSetAfterActivation = $this->publishedJwkSet();
        $t1AfterActivation = $this->verify($t1);
        $t2 = $this->sign();
        $t2AfterActivation = $this->verify($t2);
        $this->clock->modify('@' . (self::T0 + 20 + self::DAY + self::DAY));
        $pruned = (new PruneKeysHandler($this->keys, $this->clock, new NullLogger(), self::DAY))(new PruneKeysCommand());
        $jwkSetAfterPruning = $this->publishedJwkSet();
        $t1AfterPruning = self::captureRefusalOf(fn() => $this->verify($t1), JwtRefusedException::class);
        $t2AfterPruning = $this->verify($t2);

        // THEN
        self::assertEquals([
            new ListedKey($k1, 'RS256', 'active', null),
            new ListedKey($k2, 'RS256', 'announced', self::T0 + 20 + self::DAY),
        ], $listBeforeActivation);
        self::assertSame('{"keys":[' . $publicK1 . ',' . $publicK2 . ']}', $jwkSetBeforeActivation);
        self::assertSame($k1, $signedBeforeActivation->header['kid'] ?? null);

        self::assertSame($k1, $retired);
        self::assertEquals([
            new ListedKey($k1, 'RS256', 'retired', self::T0 + 20 + self::DAY + self::DAY),
            new ListedKey($k2, 'RS256', 'active', null),
        ], $listAfterActivation);
        self::assertSame('{"keys":[' . $publicK1 . ',' . $publicK2 . ']}', $jwkSetAfterActivation);
        self::assertSame(self::CLAIMS, $t1AfterActivation->claimsJson);
        self::assertSame($k2, $t2AfterActivation->header['kid'] ?? null);

        self::assertSame([$k1], $pruned);
        self::assertSame('{"keys":[' . $publicK2 . ']}', $jwkSetAfterPruning);
        self::assertSame('unknown_key_id', $t1AfterPruning->reason);
        self::assertSame(self::CLAIMS, $t2AfterPruning->claimsJson);
    }

    private function generate(): string
    {
        return (new GenerateKeyHandler($this->keys, $this->clock, new NullLogger(), self::SECRET))(new GenerateKeyCommand('RS256'));
    }

    private function activate(string $kid, bool $force): ?string
    {
        return (new ActivateKeyHandler($this->keys, $this->clock, new NullLogger(), self::DAY))(new ActivateKeyCommand($kid, $force));
    }

    private function sign(): string
    {
        return (new SignJwtWithServerKeyHandler($this->keys, new NullLogger(), self::SECRET))(
            new SignJwtWithServerKeyCommand('RS256', 'JWT', self::CLAIMS),
        );
    }

    /**
     * @return list<ListedKey>
     */
    private function list(): array
    {
        return (new ListKeysHandler($this->keys, self::DAY, self::DAY))(new ListKeysQuery());
    }

    private function publishedJwkSet(): string
    {
        return (new GetJwkSetHandler($this->keys, self::DAY))(new GetJwkSetQuery())->json;
    }

    private function verify(string $token): VerifiedJwt
    {
        return (new VerifyJwtWithKeySetHandler($this->clock, new NullLogger()))(
            new VerifyJwtWithKeySetQuery($token, $this->publishedJwkSet(), 'JWT', 'https://as.example', null),
        );
    }
}
