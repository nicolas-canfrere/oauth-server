<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final readonly class Expectations
{
    private const int MINIMUM_LEEWAY = 0;

    private const int MAXIMUM_LEEWAY = 300;

    public function __construct(
        public string $type,
        public ?string $issuer,
        public ?string $audience,
        public bool $expirationRequired,
        public int $leeway,
    ) {
        if ($type === '' || $issuer === '' || $audience === '' || $leeway < self::MINIMUM_LEEWAY || $leeway > self::MAXIMUM_LEEWAY) {
            throw new RefusalException(RefusalReason::InvalidExpectations, 'The expectations are not valid.');
        }
    }
}
