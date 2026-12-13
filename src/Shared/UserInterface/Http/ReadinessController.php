<?php

declare(strict_types=1);

namespace App\Shared\UserInterface\Http;

use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReadinessController
{
    #[Route('/ready', methods: ['GET'])]
    #[OA\Get(
        description: 'Readiness probe of the platform. The route is public and answers an empty body.',
        summary: 'Check the application is ready',
        security: [],
        tags: ['Health']
    )]
    #[OA\Response(response: Response::HTTP_OK, description: 'The application is ready')]
    public function __invoke(): Response
    {
        return new Response(status: Response::HTTP_OK);
    }
}
