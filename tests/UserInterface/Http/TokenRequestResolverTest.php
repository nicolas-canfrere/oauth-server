<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Http;

use App\UserInterface\Http\OAuthErrorException;
use App\UserInterface\Http\TokenRequest;
use App\UserInterface\Http\TokenRequestResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final class TokenRequestResolverTest extends TestCase
{
    #[Test]
    public function it_should_read_the_parameters_of_the_body(): void
    {
        // GIVEN
        $request = Request::create('/token', 'POST', content: 'grant_type=a%3Db=c&&client_id=x+y&foo&client_secret=p%2Bq');

        // WHEN
        $read = self::read($request);

        // THEN
        self::assertCount(1, $read);
        self::assertSame('a=b=c', $read[0]->grantType);
        self::assertSame('x y', $read[0]->clientId);
        self::assertSame('p+q', $read[0]->clientSecret);
    }

    #[Test]
    public function it_should_read_a_client_secret_without_a_value_as_absent(): void
    {
        // GIVEN
        $withoutParameter = Request::create('/token', 'POST', content: 'grant_type=a&client_id=x');
        $withoutValue = Request::create('/token', 'POST', content: 'grant_type=a&client_id=x&client_secret=');

        // WHEN
        $first = self::read($withoutParameter);
        $second = self::read($withoutValue);

        // THEN
        self::assertNull($first[0]->clientSecret);
        self::assertNull($second[0]->clientSecret);
    }

    #[Test]
    public function it_should_resolve_nothing_for_an_argument_of_another_type(): void
    {
        // GIVEN
        $request = Request::create('/token', 'POST', content: 'grant_type=a&grant_type=b');

        // WHEN
        $read = [...(new TokenRequestResolver())->resolve($request, new ArgumentMetadata('request', Request::class, false, false, null))];

        // THEN
        self::assertSame([], $read);
    }

    #[Test]
    public function it_should_refuse_a_request_without_a_content_type(): void
    {
        // GIVEN
        $request = Request::create('/token', 'POST', content: 'grant_type=a&client_id=x');
        $request->headers->remove('Content-Type');
        $refusal = null;

        // WHEN
        try {
            self::read($request);
        } catch (OAuthErrorException $thrown) {
            $refusal = $thrown;
        }

        // THEN
        self::assertInstanceOf(OAuthErrorException::class, $refusal);
        self::assertSame('invalid_request', $refusal->error);
        self::assertSame('The content type is not application/x-www-form-urlencoded.', $refusal->getMessage());
        self::assertSame(400, $refusal->status);
        self::assertFalse($refusal->challenge);
    }

    /**
     * @return array<TokenRequest>
     */
    private static function read(Request $request): array
    {
        return [...(new TokenRequestResolver())->resolve($request, new ArgumentMetadata('tokenRequest', TokenRequest::class, false, false, null))];
    }
}
