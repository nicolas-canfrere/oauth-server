<?php

declare(strict_types=1);

namespace App\UserInterface\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final readonly class TokenRequestResolver implements ValueResolverInterface
{
    private const array KNOWN_PARAMETERS = ['grant_type', 'client_id', 'client_secret', 'code', 'code_verifier', 'refresh_token', 'scope'];

    /**
     * @return iterable<TokenRequest>
     */
    #[\Override]
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== TokenRequest::class) {
            return [];
        }

        self::requireFormContentType($request);
        $parameters = self::readBody($request->getContent());

        $hasAuthorizationHeader = $request->headers->has('Authorization');
        $clientId = $parameters['client_id'] ?? null;
        $clientSecret = $parameters['client_secret'] ?? null;
        if ($hasAuthorizationHeader) {
            [$clientId, $clientSecret] = self::readBasicCredentials((string) $request->headers->get('Authorization'), $clientId, $clientSecret);
        } elseif ($clientSecret !== null && $clientId === null) {
            throw OAuthErrorException::invalidRequest('The client_secret parameter requires the client_id parameter.');
        }
        $grantType = $parameters['grant_type'] ?? null;
        if ($grantType === null) {
            throw OAuthErrorException::invalidRequest('The grant_type parameter is missing.');
        }
        if ($clientId === null) {
            throw OAuthErrorException::invalidClient('No client authentication is included.', false);
        }

        return [new TokenRequest($grantType, $clientId, $clientSecret, $hasAuthorizationHeader)];
    }

    /**
     * @return array{string, string}
     */
    private static function readBasicCredentials(#[\SensitiveParameter] string $header, ?string $bodyClientId, #[\SensitiveParameter] ?string $bodyClientSecret): array
    {
        [$scheme, $encoded] = explode(' ', $header, 2) + [1 => ''];
        if (strcasecmp($scheme, 'basic') !== 0) {
            throw OAuthErrorException::invalidClient('The authentication scheme is not supported.', true);
        }

        [$clientId, $clientSecret] = self::decodeBasicCredentials($encoded);
        if ($bodyClientSecret !== null) {
            throw OAuthErrorException::invalidRequest('More than one client authentication is included.');
        }
        if ($bodyClientId !== null && $bodyClientId !== $clientId) {
            throw OAuthErrorException::invalidRequest('The client_id parameter does not match the Authorization header.');
        }

        return [$clientId, $clientSecret];
    }

    /**
     * @return array{non-empty-string, non-empty-string}
     */
    private static function decodeBasicCredentials(#[\SensitiveParameter] string $encoded): array
    {
        $decoded = base64_decode($encoded, true);
        $credentials = $decoded === false ? [] : array_map(urldecode(...), explode(':', $decoded, 2));
        if (\count($credentials) !== 2 || \in_array('', $credentials, true)) {
            throw OAuthErrorException::invalidClient('The Authorization header is malformed.', true);
        }
        foreach ($credentials as $credential) {
            if (!mb_check_encoding($credential, 'UTF-8')) {
                throw OAuthErrorException::invalidClient('The Authorization header is malformed.', true);
            }
        }

        return $credentials;
    }

    private static function requireFormContentType(Request $request): void
    {
        $mediaType = trim(explode(';', (string) $request->headers->get('Content-Type'))[0], " \t");
        if (strcasecmp($mediaType, 'application/x-www-form-urlencoded') !== 0) {
            throw OAuthErrorException::invalidRequest('The content type is not application/x-www-form-urlencoded.');
        }
    }

    /**
     * @return array<string, non-empty-string> the known parameters that carry a value
     */
    private static function readBody(#[\SensitiveParameter] string $body): array
    {
        $values = [];
        foreach (explode('&', $body) as $piece) {
            if ($piece === '') {
                continue;
            }
            [$name, $value] = explode('=', $piece, 2) + [1 => ''];
            $name = urldecode($name);
            if (!\in_array($name, self::KNOWN_PARAMETERS, true)) {
                continue;
            }
            if (isset($values[$name])) {
                throw OAuthErrorException::invalidRequest('A parameter is repeated.');
            }
            $values[$name] = urldecode($value);
        }

        foreach ($values as $value) {
            if (!mb_check_encoding($value, 'UTF-8')) {
                throw OAuthErrorException::invalidRequest('A parameter value is not valid UTF-8.');
            }
        }

        return array_filter($values, static fn(string $value): bool => $value !== '');
    }
}
