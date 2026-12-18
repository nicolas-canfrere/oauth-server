<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Clients;

use App\Core\Application\Clients\DisableClientCommand;
use App\Core\Application\Clients\DisableClientHandler;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
use App\Core\Application\Clients\RegisteredClient;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Jwt\Base64Url;
use App\Tests\TestDoubles\Core\Domain\Clients\InMemoryClientStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class ClientSecretTest extends TestCase
{
    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    /**
     * Each row gives the client to disable first, the presented secret, the targeted client id and the expected answer.
     * The closures receive the registered confidential client, another one and a public client.
     *
     * @return iterable<string, array{
     *     ?string,
     *     \Closure(RegisteredClient, RegisteredClient): string,
     *     \Closure(RegisteredClient, RegisteredClient): string,
     *     string
     * }>
     */
    public static function verifications(): iterable
    {
        $secret = static fn(RegisteredClient $client): string => (string) $client->secret;
        $longer = static fn(RegisteredClient $client): string => $client->secret . 'x';
        $empty = static fn(): string => '';
        $confidential = static fn(RegisteredClient $client): string => $client->clientId;
        $public = static fn(RegisteredClient $client, RegisteredClient $public): string => $public->clientId;

        yield 'the secret' => [null, $secret, $confidential, 'valid'];
        yield 'a longer secret' => [null, $longer, $confidential, 'wrong_secret'];
        yield 'a shorter secret' => [
            null,
            static fn(RegisteredClient $client): string => substr((string) $client->secret, 0, -1),
            $confidential,
            'wrong_secret',
        ];
        yield 'the secret and a line feed' => [
            null,
            static fn(RegisteredClient $client): string => $client->secret . "\n",
            $confidential,
            'wrong_secret',
        ];
        yield 'an empty secret' => [null, $empty, $confidential, 'wrong_secret'];
        yield 'the hash of the secret' => [
            null,
            static fn(RegisteredClient $client): string => hash('sha256', (string) $client->secret),
            $confidential,
            'wrong_secret',
        ];
        yield 'the secret of another client' => [
            null,
            static fn(RegisteredClient $client, RegisteredClient $other): string => (string) $other->secret,
            $confidential,
            'wrong_secret',
        ];
        yield 'a client id that no client has' => [
            null,
            $secret,
            static fn(): string => Base64Url::encode(random_bytes(16)),
            'unknown_client',
        ];
        yield 'the client id of a client in the other case' => [
            null,
            $secret,
            static fn(RegisteredClient $client): string => strtoupper($client->clientId) === $client->clientId
                ? strtolower($client->clientId)
                : strtoupper($client->clientId),
            'unknown_client',
        ];
        yield 'an empty secret for a public client' => [null, $empty, $public, 'public_client'];
        yield 'a secret for a public client' => [null, $secret, $public, 'public_client'];
        yield 'a disabled public client' => ['public', $empty, $public, 'public_client'];
        yield 'the secret of a disabled client' => ['confidential', $secret, $confidential, 'disabled_client'];
        yield 'a wrong secret for a disabled client' => ['confidential', $longer, $confidential, 'disabled_client'];
    }

    /**
     * @param \Closure(RegisteredClient, RegisteredClient): string $presentedSecret
     * @param \Closure(RegisteredClient, RegisteredClient): string $target
     */
    #[Test]
    #[DataProvider('verifications')]
    public function it_should_answer_by_the_first_failing_check(
        ?string $disabled,
        \Closure $presentedSecret,
        \Closure $target,
        string $expected,
    ): void {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = new MockClock(new \DateTimeImmutable('@' . self::T0));
        $register = new RegisterClientHandler($clients, $clock, new NullLogger());
        $confidential = $register(new RegisterClientCommand('client_secret', 'Billing API'));
        $other = $register(new RegisterClientCommand('client_secret', 'Reporting API'));
        $public = $register(new RegisterClientCommand('none', 'Mobile app'));
        if ($disabled !== null) {
            $disable = new DisableClientHandler($clients, $clock, new NullLogger());
            $disable(new DisableClientCommand($disabled === 'public' ? $public->clientId : $confidential->clientId));
        }
        $secret = $presentedSecret($confidential, $other);
        $clientId = $target($confidential, $public);

        // WHEN
        $verification = ClientSecret::verify($clients->find($clientId), $secret);

        // THEN
        self::assertSame($expected, $verification->value);
    }
}
