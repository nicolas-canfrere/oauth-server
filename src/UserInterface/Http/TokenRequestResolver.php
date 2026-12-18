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

        if ($request->headers->has('Authorization')) {
            throw OAuthErrorException::invalidClient('The authentication scheme is not supported.', true);
        }

        $clientId = $parameters['client_id'] ?? null;
        $clientSecret = $parameters['client_secret'] ?? null;
        if ($clientSecret !== null && $clientId === null) {
            throw OAuthErrorException::invalidRequest('The client_secret parameter requires the client_id parameter.');
        }
        $grantType = $parameters['grant_type'] ?? null;
        if ($grantType === null) {
            throw OAuthErrorException::invalidRequest('The grant_type parameter is missing.');
        }
        if ($clientId === null) {
            throw OAuthErrorException::invalidClient('No client authentication is included.', false);
        }

        return [new TokenRequest($grantType, $clientId, $clientSecret)];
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
    private static function readBody(string $body): array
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
