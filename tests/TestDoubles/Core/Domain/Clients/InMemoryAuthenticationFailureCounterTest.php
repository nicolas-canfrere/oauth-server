<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Clients;

use App\Core\Domain\Clients\AuthenticationFailureCounterInterface;
use App\Tests\Core\Domain\Clients\AbstractAuthenticationFailureCounterTestCase;

final class InMemoryAuthenticationFailureCounterTest extends AbstractAuthenticationFailureCounterTestCase
{
    #[\Override]
    protected function createCounter(): AuthenticationFailureCounterInterface
    {
        return new InMemoryAuthenticationFailureCounter();
    }
}
