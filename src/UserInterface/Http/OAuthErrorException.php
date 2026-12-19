<?php

declare(strict_types=1);

namespace App\UserInterface\Http;

final class OAuthErrorException extends \RuntimeException
{
    private function __construct(
        public readonly string $error,
        string $description,
        public readonly int $status,
        public readonly bool $challenge,
    ) {
        parent::__construct($description);
    }

    public static function invalidRequest(string $description): self
    {
        return new self('invalid_request', $description, 400, false);
    }

    public static function invalidClient(string $description, bool $authorizationHeaderPresent): self
    {
        return new self('invalid_client', $description, $authorizationHeaderPresent ? 401 : 400, $authorizationHeaderPresent);
    }

    public static function unsupportedGrantType(): self
    {
        return new self('unsupported_grant_type', 'The grant type is not supported.', 400, false);
    }
}
