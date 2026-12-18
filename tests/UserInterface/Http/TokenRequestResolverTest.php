<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Http;

use App\UserInterface\Http\OAuthErrorException;
use App\UserInterface\Http\TokenRequest;
use App\UserInterface\Http\TokenRequestResolver;
use PHPUnit\Framework\Attributes\DataProvider;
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
        self::assertFalse($read[0]->hasAuthorizationHeader);
    }

    #[Test]
    public function it_should_read_the_basic_example_of_the_draft(): void
    {
        // GIVEN
        $request = Request::create(
            '/token',
            'POST',
            server: ['HTTP_AUTHORIZATION' => 'Basic czZCaGRSa3F0Mzo3RmpmcDBaQnIxS3REUmJuZlZkbUl3'],
            content: 'grant_type=refresh_token&refresh_token=tGzv3JOkF0XG5Qx2TlKWIA',
        );

        // WHEN
        $read = self::read($request);

        // THEN
        self::assertCount(1, $read);
        self::assertSame('s6BhdRkqt3', $read[0]->clientId);
        self::assertSame('7Fjfp0ZBr1KtDRbnfVdmIw', $read[0]->clientSecret);
        self::assertSame('refresh_token', $read[0]->grantType);
        self::assertTrue($read[0]->hasAuthorizationHeader);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function variantsOfTheBasicHeader(): iterable
    {
        yield 'scheme in lower case' => ['basic ' . base64_encode('abc:def'), 'abc', 'def'];
        yield 'several spaces after the scheme' => ['BASIC   ' . base64_encode('abc:def'), 'abc', 'def'];
        yield 'colon in the password' => ['Basic ' . base64_encode('a:b:c'), 'a', 'b:c'];
        yield 'form encoding' => ['Basic ' . base64_encode('a%3Ab:p+q'), 'a:b', 'p q'];
    }

    #[Test]
    #[DataProvider('variantsOfTheBasicHeader')]
    public function it_should_read_the_variants_of_the_basic_header(string $header, string $clientId, string $clientSecret): void
    {
        // GIVEN
        $request = Request::create('/token', 'POST', server: ['HTTP_AUTHORIZATION' => $header], content: 'grant_type=a');

        // WHEN
        $read = self::read($request);

        // THEN
        self::assertCount(1, $read);
        self::assertSame($clientId, $read[0]->clientId);
        self::assertSame($clientSecret, $read[0]->clientSecret);
    }

    #[Test]
    public function it_should_tell_that_the_request_carries_no_authorization_header(): void
    {
        // GIVEN
        $request = Request::create('/token', 'POST', content: 'grant_type=a&client_id=x');

        // WHEN
        $read = self::read($request);

        // THEN
        self::assertFalse($read[0]->hasAuthorizationHeader);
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
