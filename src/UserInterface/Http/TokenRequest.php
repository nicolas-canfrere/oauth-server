<?php

declare(strict_types=1);

namespace App\UserInterface\Http;

final readonly class TokenRequest
{
    public function __construct(
        public string $grantType,
        public string $clientId,
        #[\SensitiveParameter] public ?string $clientSecret,
        public bool $hasAuthorizationHeader,
    ) {}
}
