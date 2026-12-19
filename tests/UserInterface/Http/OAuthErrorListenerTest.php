<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Http;

use App\UserInterface\Http\OAuthErrorException;
use App\UserInterface\Http\OAuthErrorListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class OAuthErrorListenerTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{\Closure(): OAuthErrorException, int, string, string, ?string}>
     */
    public static function oauthErrors(): iterable
    {
        yield 'invalid request' => [
            static fn(): OAuthErrorException => OAuthErrorException::invalidRequest('The grant_type parameter is missing.'),
            400,
            'invalid_request',
            'The grant_type parameter is missing.',
            null,
        ];
        yield 'invalid request with slashes' => [
            static fn(): OAuthErrorException => OAuthErrorException::invalidRequest('The content type is not application/x-www-form-urlencoded.'),
            400,
            'invalid_request',
            'The content type is not application/x-www-form-urlencoded.',
            null,
        ];
        yield 'invalid client without authorization header' => [
            static fn(): OAuthErrorException => OAuthErrorException::invalidClient('Client authentication failed.', false),
            400,
            'invalid_client',
            'Client authentication failed.',
            null,
        ];
        yield 'invalid client with authorization header' => [
            static fn(): OAuthErrorException => OAuthErrorException::invalidClient('Client authentication failed.', true),
            401,
            'invalid_client',
            'Client authentication failed.',
            'Basic realm="clients"',
        ];
        yield 'unsupported grant type' => [
            static fn(): OAuthErrorException => OAuthErrorException::unsupportedGrantType(),
            400,
            'unsupported_grant_type',
            'The grant type is not supported.',
            null,
        ];
    }

    /**
     * @param \Closure(): OAuthErrorException $exception
     */
    #[Test]
    #[DataProvider('oauthErrors')]
    public function it_should_render_an_oauth_error_as_a_json_object_that_is_never_stored(
        \Closure $exception,
        int $status,
        string $error,
        string $description,
        ?string $challenge,
    ): void {
        // GIVEN
        $event = self::eventOf($exception());

        // WHEN
        (new OAuthErrorListener())($event);

        // THEN
        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        $directives = array_map(trim(...), explode(',', (string) $response->headers->get('Cache-Control')));
        self::assertContains('no-store', $directives);
        self::assertSame(
            '{"error":"' . $error . '","error_description":"' . $description . '"}',
            $response->getContent(),
        );
        self::assertSame($challenge, $response->headers->get('WWW-Authenticate'));
    }

    #[Test]
    public function it_should_leave_any_other_exception_without_a_response(): void
    {
        // GIVEN
        $event = self::eventOf(new \RuntimeException('boom'));

        // WHEN
        (new OAuthErrorListener())($event);

        // THEN
        self::assertNull($event->getResponse());
    }

    private static function eventOf(\Throwable $exception): ExceptionEvent
    {
        return new ExceptionEvent(self::bootKernel(), new Request(), HttpKernelInterface::MAIN_REQUEST, $exception);
    }
}
