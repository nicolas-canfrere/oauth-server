<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

use App\Core\Domain\Jwt\Base64Url;

final class ClientSecret
{
    public static function generate(): string
    {
        return Base64Url::encode(random_bytes(32));
    }

    public static function hash(#[\SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function verify(?Client $client, #[\SensitiveParameter] string $presentedSecret): SecretVerification
    {
        if ($client === null) {
            return SecretVerification::UnknownClient;
        }
        if ($client->secretHash === null) {
            return SecretVerification::PublicClient;
        }
        if ($client->state() === ClientState::Disabled) {
            return SecretVerification::DisabledClient;
        }

        return hash_equals($client->secretHash, self::hash($presentedSecret))
            ? SecretVerification::Valid
            : SecretVerification::WrongSecret;
    }
}
