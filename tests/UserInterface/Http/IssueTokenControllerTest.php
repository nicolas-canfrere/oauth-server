<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Http;

use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\Client;
use App\Core\Domain\Jwt\Base64Url;
use App\Infrastructure\Persistence\DbalClientStore;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

final class IssueTokenControllerTest extends WebTestCase
{
    private const int T0 = 1797586200;

    private const array CASES = [
        1 => [400, 'invalid_request', 'The content type is not application/x-www-form-urlencoded.'],
        2 => [400, 'invalid_request', 'A parameter is repeated.'],
        3 => [400, 'invalid_request', 'A parameter value is not valid UTF-8.'],
        4 => [401, 'invalid_client', 'The authentication scheme is not supported.'],
        5 => [401, 'invalid_client', 'The Authorization header is malformed.'],
        6 => [400, 'invalid_request', 'More than one client authentication is included.'],
        7 => [400, 'invalid_request', 'The client_id parameter does not match the Authorization header.'],
        8 => [400, 'invalid_request', 'The client_secret parameter requires the client_id parameter.'],
        9 => [400, 'invalid_request', 'The grant_type parameter is missing.'],
        10 => [400, 'invalid_client', 'No client authentication is included.'],
        11 => [400, 'invalid_client', 'Client authentication failed.'],
        12 => [400, 'unsupported_grant_type', 'The grant type is not supported.'],
    ];

    private KernelBrowser $client;
    private MockClock $clock;
    private Application $application;
    private TestHandler $logs;
    private TestHandler $requestLogs;

    #[Test]
    public function it_should_refuse_the_grant_of_a_confidential_client_that_presents_its_secret_in_the_body(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post('grant_type=client_credentials&client_id=' . $id . '&client_secret=' . $secret);

        // THEN
        self::assertCase(12);
        self::assertSame([], $this->appLogs());
    }

    #[Test]
    public function it_should_refuse_the_grant_of_a_public_client_that_presents_its_client_id(): void
    {
        // GIVEN
        $this->start();
        $id = $this->publicClient();

        // WHEN
        $this->post('grant_type=refresh_token&client_id=' . $id);

        // THEN
        self::assertCase(12);
    }

    #[Test]
    public function it_should_answer_every_failed_authentication_by_the_body_alike_and_log_its_cause(): void
    {
        // GIVEN
        $this->start();
        $unknown = self::freshClientId();
        $other = Base64Url::encode(random_bytes(32));
        ['id' => $wrong] = $this->confidential();
        ['id' => $changed, 'secret' => $oldSecret] = $this->confidential();
        $this->runCommand('app:clients:change-secret', ['client_id' => $changed]);
        ['id' => $disabled, 'secret' => $disabledSecret] = $this->confidential();
        $this->runCommand('app:clients:disable', ['client_id' => $disabled]);
        ['id' => $missing] = $this->confidential();
        ['id' => $disabledMissing] = $this->confidential();
        $this->runCommand('app:clients:disable', ['client_id' => $disabledMissing]);
        $public = $this->publicClient();
        $disabledPublic = $this->publicClient();
        $this->runCommand('app:clients:disable', ['client_id' => $disabledPublic]);
        $disabledPublicWithoutSecret = $this->publicClient();
        $this->runCommand('app:clients:disable', ['client_id' => $disabledPublicWithoutSecret]);
        $rows = [
            ['grant_type=a&client_id=' . $unknown . '&client_secret=' . $other, 'unknown_client', $unknown],
            ['grant_type=a&client_id=' . $wrong . '&client_secret=' . $other, 'wrong_secret', $wrong],
            ['grant_type=a&client_id=' . $changed . '&client_secret=' . $oldSecret, 'wrong_secret', $changed],
            ['grant_type=a&client_id=' . $disabled . '&client_secret=' . $disabledSecret, 'disabled_client', $disabled],
            ['grant_type=a&client_id=' . $missing, 'missing_secret', $missing],
            ['grant_type=a&client_id=' . $disabledMissing, 'disabled_client', $disabledMissing],
            ['grant_type=a&client_id=' . $public . '&client_secret=' . $other, 'unexpected_secret', $public],
            ['grant_type=a&client_id=' . $disabledPublic . '&client_secret=' . $other, 'unexpected_secret', $disabledPublic],
            ['grant_type=a&client_id=' . $disabledPublicWithoutSecret, 'disabled_client', $disabledPublicWithoutSecret],
        ];

        // WHEN
        $results = [];
        foreach ($rows as [$body]) {
            $this->logs->clear();
            $this->post($body);
            $results[] = [$this->client->getResponse(), $this->appLogs()];
        }

        // THEN
        $headers = null;
        foreach ($rows as $index => [, $cause, $loggedId]) {
            [$response, $logs] = $results[$index];
            self::assertOAuthErrorResponse($response, 400, 'invalid_client', 'Client authentication failed.');
            $responseHeaders = $response->headers->all();
            unset($responseHeaders['date']);
            $headers ??= $responseHeaders;
            self::assertSame($headers, $responseHeaders);
            self::assertCount(1, $logs);
            self::assertSame(Level::Notice, $logs[0]->level);
            self::assertSame(['cause' => $cause, 'client_id' => $loggedId, 'ip_address' => '127.0.0.1'], $logs[0]->context);
        }
    }

    #[Test]
    public function it_should_authenticate_with_an_empty_ip_address_when_none_is_reported(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();
        $other = Base64Url::encode(random_bytes(32));
        $this->logs->clear();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . $other, ['REMOTE_ADDR' => null]);

        // THEN
        self::assertCase(11);
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame(['cause' => 'wrong_secret', 'client_id' => $id, 'ip_address' => ''], $logs[0]->context);
    }

    #[Test]
    public function it_should_authenticate_with_the_ip_address_of_the_request(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();
        $other = Base64Url::encode(random_bytes(32));
        $this->logs->clear();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . $other, ['REMOTE_ADDR' => '192.0.2.7']);

        // THEN
        self::assertCase(11);
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame(['cause' => 'wrong_secret', 'client_id' => $id, 'ip_address' => '192.0.2.7'], $logs[0]->context);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithoutGrantType(): iterable
    {
        yield 'no grant_type' => ['client_id={C}&client_secret={s}'];
        yield 'empty grant_type' => ['grant_type=&client_id={C}&client_secret={s}'];
        yield 'grant_type without value' => ['grant_type&client_id={C}&client_secret={s}'];
    }

    #[Test]
    #[DataProvider('bodiesWithoutGrantType')]
    public function it_should_refuse_a_request_without_a_grant_type(string $body): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(strtr($body, ['{C}' => $id, '{s}' => $secret]));

        // THEN
        self::assertCase(9);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithARepeatedParameter(): iterable
    {
        yield 'grant_type' => ['grant_type=a&grant_type=a&client_id={C}&client_secret={s}'];
        yield 'client_secret' => ['grant_type=a&client_id={C}&client_secret={s}&client_secret={s}'];
        yield 'scope' => ['grant_type=a&client_id={C}&client_secret={s}&scope=x&scope=y'];
        yield 'empty then filled grant_type' => ['grant_type=&grant_type=a&client_id={C}&client_secret={s}'];
        yield 'client_id' => ['grant_type=a&client_secret={s}&client_id={C}&client_id={C}'];
        yield 'code' => ['grant_type=a&client_id={C}&client_secret={s}&code=x&code=y'];
        yield 'code_verifier' => ['grant_type=a&client_id={C}&client_secret={s}&code_verifier=x&code_verifier=y'];
        yield 'refresh_token' => ['grant_type=a&client_id={C}&client_secret={s}&refresh_token=x&refresh_token=y'];
    }

    #[Test]
    #[DataProvider('bodiesWithARepeatedParameter')]
    public function it_should_refuse_a_request_that_repeats_a_known_parameter(string $body): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(strtr($body, ['{C}' => $id, '{s}' => $secret]));

        // THEN
        self::assertCase(2);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function bodiesWithAnUnknownParameter(): iterable
    {
        yield 'repeated unknown parameter' => ['grant_type=a&client_id={C}&client_secret={s}&foo=1&foo=2', 12];
        yield 'unknown parameter with brackets' => ['grant_type=a&client_id={C}&client_secret={s}&client_id[]=z', 12];
        yield 'unknown parameter with a dot' => ['grant_type=a&client.id={P}', 10];
    }

    #[Test]
    #[DataProvider('bodiesWithAnUnknownParameter')]
    public function it_should_ignore_an_unknown_parameter(string $body, int $case): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();
        $public = $this->publicClient();

        // WHEN
        $this->post(strtr($body, ['{C}' => $id, '{s}' => $secret, '{P}' => $public]));

        // THEN
        self::assertCase($case);
    }

    #[Test]
    public function it_should_treat_a_client_secret_without_a_value_as_absent(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();
        $this->logs->clear();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=');

        // THEN
        self::assertCase(11);
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame('missing_secret', $logs[0]->context['cause']);
    }

    #[Test]
    public function it_should_compare_parameter_names_case_sensitively(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post('Grant_Type=a&client_id=' . $id . '&client_secret=' . $secret);

        // THEN
        self::assertCase(9);
    }

    #[Test]
    public function it_should_never_read_credentials_in_the_url(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post('grant_type=a', [], '/token?client_id=' . $id . '&client_secret=' . $secret);

        // THEN
        self::assertCase(10);
    }

    #[Test]
    public function it_should_decode_the_form_encoding_example_of_the_draft_in_the_body(): void
    {
        // GIVEN
        $this->start();
        $id = self::freshClientId();
        (new DbalClientStore(self::getContainer()->get(Connection::class)))->add(new Client(
            $id,
            'Annex B',
            AuthenticationMethod::ClientSecret,
            hash('sha256', "\x20\x25\x26\x2B\xC2\xA3\xE2\x82\xAC"),
            self::T0,
            null,
        ));

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=+%25%26%2B%C2%A3%E2%82%AC');

        // THEN
        self::assertCase(12);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function authorizationHeadersOfAnotherScheme(): iterable
    {
        yield 'bearer' => ['Bearer xyz'];
        yield 'scheme glued to its value' => ['Basicxyz'];
        yield 'basic then a tab' => ["Basic\t{encoded}"];
        yield 'empty value' => [''];
    }

    #[Test]
    #[DataProvider('authorizationHeadersOfAnotherScheme')]
    public function it_should_refuse_an_authentication_scheme_other_than_basic(string $header): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(
            'grant_type=a&client_id=' . $id . '&client_secret=' . $secret,
            ['HTTP_AUTHORIZATION' => strtr($header, ['{encoded}' => base64_encode($id . ':' . $secret)])],
        );

        // THEN
        self::assertCase(4);
    }

    #[Test]
    public function it_should_refuse_the_grant_of_a_confidential_client_that_presents_its_secret_by_basic(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post('grant_type=authorization_code', ['HTTP_AUTHORIZATION' => self::basic($id, $secret)]);

        // THEN
        self::assertCase(12);
        self::assertSame([], $this->appLogs());
    }

    #[Test]
    public function it_should_answer_every_failed_authentication_by_basic_alike_with_a_challenge(): void
    {
        // GIVEN
        $this->start();
        $unknown = self::freshClientId();
        ['id' => $confidential, 'secret' => $secret] = $this->confidential();
        $other = Base64Url::encode(random_bytes(32));
        ['id' => $disabled, 'secret' => $disabledSecret] = $this->confidential();
        $this->runCommand('app:clients:disable', ['client_id' => $disabled]);
        $public = $this->publicClient();
        $rows = [
            [$unknown, $secret],
            [$confidential, $other],
            [$disabled, $disabledSecret],
            [$public, $secret],
        ];

        // WHEN
        $responses = [];
        foreach ($rows as [$id, $password]) {
            $this->post('grant_type=a', ['HTTP_AUTHORIZATION' => self::basic($id, $password)]);
            $responses[] = $this->client->getResponse();
        }

        // THEN
        $headers = null;
        foreach ($responses as $response) {
            self::assertOAuthErrorResponse($response, 401, 'invalid_client', 'Client authentication failed.');
            $responseHeaders = $response->headers->all();
            unset($responseHeaders['date']);
            $headers ??= $responseHeaders;
            self::assertSame($headers, $responseHeaders);
        }
    }

    #[Test]
    public function it_should_decode_the_form_encoding_example_of_the_draft_in_the_basic_header(): void
    {
        // GIVEN
        $this->start();
        $id = self::freshClientId();
        (new DbalClientStore(self::getContainer()->get(Connection::class)))->add(new Client(
            $id,
            'Annex B',
            AuthenticationMethod::ClientSecret,
            hash('sha256', "\x20\x25\x26\x2B\xC2\xA3\xE2\x82\xAC"),
            self::T0,
            null,
        ));

        // WHEN
        $this->post('grant_type=a', ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode($id . ':+%25%26%2B%C2%A3%E2%82%AC')]);

        // THEN
        self::assertCase(12);
    }

    /**
     * @return iterable<string, array{string|\Closure(string): string}>
     */
    public static function unreadableBasicHeaders(): iterable
    {
        yield 'not base64' => ['Basic %%%'];
        yield 'no colon' => ['Basic ' . base64_encode('abcdef')];
        yield 'empty identifier' => ['Basic ' . base64_encode(':def')];
        yield 'empty password' => ['Basic ' . base64_encode('abc:')];
        yield 'empty password of a public client' => [static fn(string $public): string => 'Basic ' . base64_encode($public . ':')];
        yield 'no value' => ['Basic'];
        yield 'two headers glued' => ['Basic YWJjOmRlZg==, Basic eHl6OnV2dw=='];
        yield 'password not utf-8' => ['Basic ' . base64_encode('abc:%FF')];
        yield 'identifier not utf-8' => ['Basic ' . base64_encode('%FF:def')];
    }

    /**
     * @param string|\Closure(string): string $header
     */
    #[Test]
    #[DataProvider('unreadableBasicHeaders')]
    public function it_should_refuse_a_basic_header_that_it_cannot_read(string|\Closure $header): void
    {
        // GIVEN
        $this->start();
        $public = $this->publicClient();
        $authorization = $header instanceof \Closure ? $header($public) : $header;

        // WHEN
        $this->post('grant_type=a', ['HTTP_AUTHORIZATION' => $authorization]);

        // THEN
        self::assertCase(5);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function doubleOrIncompletePresentations(): iterable
    {
        yield 'a secret in the body' => ['basic', 'grant_type=a&client_secret={s}', 6];
        yield 'another client_id in the body' => ['basic', 'grant_type=a&client_id={P}', 7];
        yield 'the same client_id after decoding' => ['plus', 'grant_type=a&client_id=a%20b', 0];
        yield 'a secret without a header' => ['none', 'grant_type=a&client_secret={s}', 8];
    }

    #[Test]
    #[DataProvider('doubleOrIncompletePresentations')]
    public function it_should_refuse_a_double_or_incomplete_presentation(string $header, string $body, int $case): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();
        $public = $this->publicClient();
        $server = match ($header) {
            'basic' => ['HTTP_AUTHORIZATION' => self::basic($id, $secret)],
            'plus' => ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('a+b:' . $secret)],
            default => [],
        };

        // WHEN
        $this->post(strtr($body, ['{s}' => $secret, '{P}' => $public]), $server);

        // THEN
        if ($case === 0) {
            self::assertOAuthErrorResponse($this->client->getResponse(), 401, 'invalid_client', 'Client authentication failed.');
        } else {
            self::assertCase($case);
        }
    }

    #[Test]
    public function it_should_accept_the_same_client_id_in_the_basic_header_and_in_the_body(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id, ['HTTP_AUTHORIZATION' => self::basic($id, $secret)]);

        // THEN
        self::assertCase(12);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithAParameterWithoutAValue(): iterable
    {
        yield 'client_secret' => ['grant_type=a&client_secret='];
        yield 'client_id' => ['grant_type=a&client_id='];
    }

    #[Test]
    #[DataProvider('bodiesWithAParameterWithoutAValue')]
    public function it_should_treat_a_body_parameter_without_a_value_as_absent_with_a_basic_header(string $body): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post($body, ['HTTP_AUTHORIZATION' => self::basic($id, $secret)]);

        // THEN
        self::assertCase(12);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithoutGrantTypeWithABasicHeader(): iterable
    {
        yield 'empty body' => [''];
        yield 'client_id only' => ['client_id={C}'];
    }

    #[Test]
    #[DataProvider('bodiesWithoutGrantTypeWithABasicHeader')]
    public function it_should_require_a_grant_type_with_a_basic_header(string $body): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(strtr($body, ['{C}' => $id]), ['HTTP_AUTHORIZATION' => self::basic($id, $secret)]);

        // THEN
        self::assertCase(9);
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function twoDefects(): iterable
    {
        yield 'another scheme and no grant_type' => ['Bearer xyz', 'application/x-www-form-urlencoded', 'client_id={C}&client_secret={s}', 4];
        yield 'unreadable header and a secret in the body' => ['Basic %%%', 'application/x-www-form-urlencoded', 'grant_type=a&client_secret={s}', 5];
        yield 'another scheme and another content type' => ['Bearer xyz', 'application/json', 'grant_type=a&client_id={C}&client_secret={s}', 1];
        yield 'basic header and a secret without grant_type' => ['basic', 'application/x-www-form-urlencoded', 'client_secret={s}', 6];
        yield 'no header and a secret without client_id' => ['', 'application/x-www-form-urlencoded', 'client_secret={s}', 8];
    }

    #[Test]
    #[DataProvider('twoDefects')]
    public function it_should_answer_by_the_first_case_that_applies(string $header, string $contentType, string $body, int $case): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();
        $server = ['CONTENT_TYPE' => $contentType];
        if ($header === 'basic') {
            $server['HTTP_AUTHORIZATION'] = self::basic($id, $secret);
        } elseif ($header !== '') {
            $server['HTTP_AUTHORIZATION'] = $header;
        }

        // WHEN
        $this->post(strtr($body, ['{C}' => $id, '{s}' => $secret]), $server);

        // THEN
        self::assertCase($case);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesWithASecretWithoutAClientId(): iterable
    {
        yield 'with a grant_type' => ['grant_type=a&client_secret={s}'];
        yield 'without a grant_type' => ['client_secret={s}'];
    }

    #[Test]
    #[DataProvider('bodiesWithASecretWithoutAClientId')]
    public function it_should_refuse_a_client_secret_without_a_client_id(string $body): void
    {
        // GIVEN
        $this->start();
        ['secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(strtr($body, ['{s}' => $secret]));

        // THEN
        self::assertCase(8);
    }

    #[Test]
    public function it_should_refuse_a_request_that_presents_no_client_id(): void
    {
        // GIVEN
        $this->start();

        // WHEN
        $this->post('grant_type=a');

        // THEN
        self::assertCase(10);
    }

    #[Test]
    public function it_should_refuse_another_method_than_post(): void
    {
        // GIVEN
        $this->start();

        // WHEN
        $this->client->request('GET', '/token?grant_type=a');

        // THEN
        self::assertResponseStatusCodeSame(405);
        self::assertSame('POST', $this->client->getResponse()->headers->get('Allow'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bodiesOfAnUnidentifiedClient(): iterable
    {
        yield 'a grant_type' => ['grant_type=a&client_id={C}&client_secret={other}', 'invalid_client'];
        yield 'no grant_type' => ['client_id={C}&client_secret={other}', 'invalid_request'];
    }

    #[Test]
    #[DataProvider('bodiesOfAnUnidentifiedClient')]
    public function it_should_never_tell_an_unidentified_client_that_the_grant_is_unsupported(string $body, string $error): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();

        // WHEN
        $this->post(strtr($body, ['{C}' => $id, '{other}' => Base64Url::encode(random_bytes(32))]));

        // THEN
        self::assertStringContainsString('"error":"' . $error . '"', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function contentTypes(): iterable
    {
        yield 'json' => ['application/json', 1];
        yield 'multipart' => ['multipart/form-data; boundary=x', 1];
        yield 'empty' => ['', 1];
        yield 'with a charset' => ['application/x-www-form-urlencoded; charset=UTF-8', 12];
        yield 'in upper case' => ['APPLICATION/X-WWW-FORM-URLENCODED', 12];
        yield 'with a blank before the parameters' => ['application/x-www-form-urlencoded ; charset=UTF-8', 12];
    }

    #[Test]
    #[DataProvider('contentTypes')]
    public function it_should_require_the_form_content_type(string $contentType, int $case): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . $secret, ['CONTENT_TYPE' => $contentType]);

        // THEN
        self::assertCase($case);
    }

    #[Test]
    public function it_should_ignore_the_blanks_around_the_media_type(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(
            'grant_type=a&client_id=' . $id . '&client_secret=' . $secret,
            ['CONTENT_TYPE' => "\tapplication/x-www-form-urlencoded\t; charset=UTF-8"],
        );

        // THEN
        self::assertCase(12);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function bodiesWithAnInvalidUtf8Value(): iterable
    {
        yield 'grant_type' => ['grant_type=%FF&client_id={C}&client_secret={s}', 3];
        yield 'scope' => ['grant_type=a&client_id={C}&client_secret={s}&scope=%C3', 3];
        yield 'unknown parameter' => ['grant_type=a&client_id={C}&client_secret={s}&foo=%FF', 12];
        yield 'client_secret' => ['grant_type=a&client_id={C}&client_secret=%FF', 3];
        yield 'repeated before invalid' => ['grant_type=a&grant_type=%FF&client_id={C}&client_secret={s}', 2];
    }

    #[Test]
    #[DataProvider('bodiesWithAnInvalidUtf8Value')]
    public function it_should_refuse_a_known_parameter_value_that_is_not_utf_8(string $body, int $case): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();

        // WHEN
        $this->post(strtr($body, ['{C}' => $id, '{s}' => $secret]));

        // THEN
        self::assertCase($case);
    }

    #[Test]
    public function it_should_check_the_content_type_before_the_parameters(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();
        $this->logs->clear();

        // WHEN
        $this->post(
            'grant_type=a&grant_type=a&client_id=' . $id . '&client_secret=' . Base64Url::encode(random_bytes(32)),
            ['CONTENT_TYPE' => 'application/json'],
        );

        // THEN
        self::assertCase(1);
        self::assertSame([], $this->appLogs());
    }

    #[Test]
    public function it_should_log_no_error_of_the_framework_for_an_oauth_error(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . Base64Url::encode(random_bytes(32)));
        $this->post('client_id=' . $id);

        // THEN
        self::assertSame([], array_filter(
            $this->requestLogs->getRecords(),
            static fn(LogRecord $record): bool => $record->level->value >= Level::Error->value,
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function blockableAuthentications(): iterable
    {
        yield 'a wrong secret' => ['grant_type=a&client_id={C}&client_secret={other}', '{C}'];
        yield 'a client that does not exist' => ['grant_type=a&client_id={X}&client_secret={s}', '{X}'];
        yield 'a disabled client' => ['grant_type=a&client_id={D}&client_secret={sD}', '{D}'];
        yield 'a missing secret' => ['grant_type=a&client_id={C}', '{C}'];
        yield 'a public client that presents a secret' => ['grant_type=a&client_id={P}&client_secret={s}', '{P}'];
    }

    #[Test]
    #[DataProvider('blockableAuthentications')]
    public function it_should_block_a_couple_at_the_tenth_failure_with_the_common_answer(string $body, string $clientIdKey): void
    {
        // GIVEN
        $this->start();
        ['id' => $confidential, 'secret' => $secret] = $this->confidential();
        ['id' => $disabled, 'secret' => $disabledSecret] = $this->confidential();
        $this->runCommand('app:clients:disable', ['client_id' => $disabled]);
        $values = [
            '{C}' => $confidential,
            '{s}' => $secret,
            '{other}' => Base64Url::encode(random_bytes(32)),
            '{X}' => self::freshClientId(),
            '{D}' => $disabled,
            '{sD}' => $disabledSecret,
            '{P}' => $this->publicClient(),
        ];
        $body = strtr($body, $values);
        $firstTen = [];
        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $this->post($body);
            $firstTen[] = $this->client->getResponse();
        }
        $this->logs->clear();
        $this->clock->sleep(299);

        // WHEN
        $this->post($body);

        // THEN
        $response = $this->client->getResponse();
        self::assertOAuthErrorResponse($response, 400, 'invalid_client', 'Client authentication failed.');
        foreach ($firstTen as $earlier) {
            self::assertOAuthErrorResponse($earlier, 400, 'invalid_client', 'Client authentication failed.');
            self::assertSame(self::headersWithoutDate($earlier), self::headersWithoutDate($response));
        }
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame(Level::Warning, $logs[0]->level);
        self::assertSame(
            ['cause' => 'throttled', 'client_id' => $values[$clientIdKey], 'ip_address' => '127.0.0.1'],
            $logs[0]->context,
        );
    }

    #[Test]
    public function it_should_block_a_couple_at_the_tenth_failure_by_basic(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();
        $header = ['HTTP_AUTHORIZATION' => self::basic($id, Base64Url::encode(random_bytes(32)))];
        $failures = [];
        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $this->logs->clear();
            $this->post('grant_type=a', $header);
            $failures[] = $this->appLogs();
        }
        $this->logs->clear();
        $this->clock->sleep(299);

        // WHEN
        $this->post('grant_type=a', $header);

        // THEN
        foreach ($failures as $logs) {
            self::assertCount(1, $logs);
            self::assertSame(Level::Notice, $logs[0]->level);
            self::assertSame('wrong_secret', $logs[0]->context['cause']);
        }
        self::assertOAuthErrorResponse($this->client->getResponse(), 401, 'invalid_client', 'Client authentication failed.');
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame(Level::Warning, $logs[0]->level);
        self::assertSame('throttled', $logs[0]->context['cause']);
    }

    #[Test]
    public function it_should_refuse_the_right_secret_of_a_blocked_couple(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();
        $wrong = 'grant_type=a&client_id=' . $id . '&client_secret=' . Base64Url::encode(random_bytes(32));
        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $this->post($wrong);
        }
        $this->logs->clear();
        $this->clock->sleep(299);

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . $secret);

        // THEN
        self::assertOAuthErrorResponse($this->client->getResponse(), 400, 'invalid_client', 'Client authentication failed.');
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame(Level::Warning, $logs[0]->level);
        self::assertSame('throttled', $logs[0]->context['cause']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function clientIdsThatAreNotWellFormed(): iterable
    {
        yield 'too short' => ['abc'];
        yield 'very long' => [str_repeat('a', 100000)];
        yield 'well formed then a NUL byte' => ['{fresh}%00'];
    }

    #[Test]
    #[DataProvider('clientIdsThatAreNotWellFormed')]
    public function it_should_never_count_a_client_id_that_is_not_well_formed(string $clientId): void
    {
        // GIVEN
        $this->start();
        $body = 'grant_type=a&client_id=' . strtr($clientId, ['{fresh}' => self::freshClientId()]) . '&client_secret=x';
        $this->logs->clear();

        // WHEN
        $responses = [];
        $logs = [];
        for ($attempt = 0; $attempt < 11; ++$attempt) {
            $this->logs->clear();
            $this->post($body);
            $responses[] = $this->client->getResponse();
            $logs[] = $this->appLogs();
        }

        // THEN
        foreach ($responses as $index => $response) {
            self::assertOAuthErrorResponse($response, 400, 'invalid_client', 'Client authentication failed.');
            self::assertCount(1, $logs[$index]);
            self::assertSame(Level::Notice, $logs[$index][0]->level);
            self::assertSame(
                ['cause' => 'unknown_client', 'client_id' => null, 'ip_address' => '127.0.0.1'],
                $logs[$index][0]->context,
            );
        }
        self::assertSame(0, $this->failureCounters());
    }

    #[Test]
    public function it_should_answer_a_long_value_by_the_answer_of_its_value(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id] = $this->confidential();
        $this->logs->clear();

        // WHEN
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . str_repeat('a', 100000));

        // THEN
        self::assertOAuthErrorResponse($this->client->getResponse(), 400, 'invalid_client', 'Client authentication failed.');
        $logs = $this->appLogs();
        self::assertCount(1, $logs);
        self::assertSame('wrong_secret', $logs[0]->context['cause']);
    }

    #[Test]
    public function it_should_neither_log_nor_count_a_refusal_of_reading(): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();
        $other = Base64Url::encode(random_bytes(32));
        $this->logs->clear();

        // WHEN
        $refusals = [];
        for ($attempt = 0; $attempt < 11; ++$attempt) {
            $this->post('client_id=' . $id . '&client_secret=' . $other);
            $refusals[] = $this->client->getResponse();
        }
        $logsAfterRefusals = $this->appLogs();
        $countersAfterRefusals = $this->failureCounters();
        $this->post('grant_type=a&client_id=' . $id . '&client_secret=' . $secret);

        // THEN
        foreach ($refusals as $response) {
            self::assertOAuthErrorResponse($response, 400, self::CASES[9][1], self::CASES[9][2]);
        }
        self::assertSame([], $logsAfterRefusals);
        self::assertSame(0, $countersAfterRefusals);
        self::assertCase(12);
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function requestsOfEachCase(): iterable
    {
        yield 'case 1' => [1, '', 'application/json', 'grant_type=a'];
        yield 'case 2' => [2, '', 'application/x-www-form-urlencoded', 'grant_type=a&grant_type=a'];
        yield 'case 3' => [3, '', 'application/x-www-form-urlencoded', 'grant_type=%FF'];
        yield 'case 4' => [4, 'Bearer xyz', 'application/x-www-form-urlencoded', 'grant_type=a'];
        yield 'case 5' => [5, 'Basic %%%', 'application/x-www-form-urlencoded', 'grant_type=a'];
        yield 'case 6' => [6, '{basicCs}', 'application/x-www-form-urlencoded', 'grant_type=a&client_secret={s}'];
        yield 'case 7' => [7, '{basicCs}', 'application/x-www-form-urlencoded', 'grant_type=a&client_id={P}'];
        yield 'case 8' => [8, '', 'application/x-www-form-urlencoded', 'grant_type=a&client_secret={s}'];
        yield 'case 9' => [9, '', 'application/x-www-form-urlencoded', 'client_id={C}'];
        yield 'case 10' => [10, '', 'application/x-www-form-urlencoded', 'grant_type=a'];
        yield 'case 11' => [11, '', 'application/x-www-form-urlencoded', 'grant_type=a&client_id={C}&client_secret={other}'];
        yield 'case 12' => [12, '', 'application/x-www-form-urlencoded', 'grant_type=a&client_id={C}&client_secret={s}'];
    }

    #[Test]
    #[DataProvider('requestsOfEachCase')]
    public function it_should_only_use_the_characters_allowed_in_an_error(int $case, string $header, string $contentType, string $body): void
    {
        // GIVEN
        $this->start();
        ['id' => $id, 'secret' => $secret] = $this->confidential();
        $values = [
            '{C}' => $id,
            '{s}' => $secret,
            '{P}' => $this->publicClient(),
            '{other}' => Base64Url::encode(random_bytes(32)),
            '{basicCs}' => self::basic($id, $secret),
        ];
        $server = ['CONTENT_TYPE' => $contentType];
        if ($header !== '') {
            $server['HTTP_AUTHORIZATION'] = strtr($header, $values);
        }

        // WHEN
        $this->post(strtr($body, $values), $server);

        // THEN
        $error = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($error);
        self::assertIsString($error['error']);
        self::assertIsString($error['error_description']);
        self::assertMatchesRegularExpression('/\A[\x20-\x21\x23-\x5B\x5D-\x7E]+\z/', $error['error']);
        self::assertMatchesRegularExpression('/\A[\x20-\x21\x23-\x5B\x5D-\x7E]+\z/', $error['error_description']);
        self::assertCase($case);
    }

    private function start(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->clock = new MockClock(new \DateTimeImmutable('@' . self::T0));
        self::getContainer()->set('clock', $this->clock);
        $this->logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($this->logs);
        $this->requestLogs = new TestHandler();
        self::getContainer()->get('monolog.logger.request')->pushHandler($this->requestLogs);
        $this->application = new Application($this->client->getKernel());
    }

    /**
     * @param array<string, ?string> $server
     */
    private function post(string $body, array $server = [], string $uri = '/token'): void
    {
        $this->client->request('POST', $uri, server: $server, content: $body);
    }

    /**
     * @return array{id: string, secret: string}
     */
    private function confidential(): array
    {
        $registration = $this->runCommand('app:clients:register', ['method' => 'client_secret', 'name' => 'Billing API']);
        $this->logs->clear();

        return ['id' => self::valueOf('client_id', $registration), 'secret' => self::valueOf('client_secret', $registration)];
    }

    private function publicClient(): string
    {
        $registration = $this->runCommand('app:clients:register', ['method' => 'none', 'name' => 'Mobile app']);
        $this->logs->clear();

        return self::valueOf('client_id', $registration);
    }

    /**
     * @param array<string, string> $input
     */
    private function runCommand(string $command, array $input): CommandTester
    {
        $tester = new CommandTester($this->application->find($command));
        $tester->execute($input, ['capture_stderr_separately' => true]);

        return $tester;
    }

    private static function valueOf(string $label, CommandTester $tester): string
    {
        self::assertSame(1, preg_match('/^' . $label . ' (\S+)$/m', $tester->getDisplay(), $matches));

        return $matches[1];
    }

    private static function basic(string $clientId, string $clientSecret): string
    {
        return 'Basic ' . base64_encode($clientId . ':' . $clientSecret);
    }

    private function failureCounters(): int
    {
        $count = self::getContainer()->get(Connection::class)->fetchOne('SELECT count(*) FROM client_authentication_failure');
        self::assertIsInt($count);

        return $count;
    }

    /**
     * @return array<string, list<string|null>>
     */
    private static function headersWithoutDate(Response $response): array
    {
        $headers = $response->headers->all();
        unset($headers['date']);

        return $headers;
    }

    private static function freshClientId(): string
    {
        return Base64Url::encode(random_bytes(16));
    }

    /**
     * @return list<LogRecord>
     */
    private function appLogs(): array
    {
        return array_values(array_filter(
            $this->logs->getRecords(),
            static fn(LogRecord $record): bool => $record->channel === 'app',
        ));
    }

    private function assertCase(int $case): void
    {
        [$status, $error, $description] = self::CASES[$case];

        self::assertOAuthErrorResponse($this->client->getResponse(), $status, $error, $description);
    }

    private static function assertOAuthErrorResponse(Response $response, int $status, string $error, string $description): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertContains('no-store', array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))));
        self::assertSame(
            '{"error":"' . $error . '","error_description":"' . $description . '"}',
            $response->getContent(),
        );
        self::assertSame($status === 401 ? 'Basic realm="clients"' : null, $response->headers->get('WWW-Authenticate'));
    }
}
