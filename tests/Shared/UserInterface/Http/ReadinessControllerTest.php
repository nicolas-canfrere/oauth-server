<?php

declare(strict_types=1);

namespace App\Tests\Shared\UserInterface\Http;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReadinessControllerTest extends WebTestCase
{
    #[Test]
    public function it_should_answer_ok_with_an_empty_body(): void
    {
        // GIVEN
        $client = self::createClient();

        // WHEN
        $client->request('GET', '/ready');

        // THEN
        self::assertResponseStatusCodeSame(200);
        self::assertSame('', $client->getResponse()->getContent());
    }
}
