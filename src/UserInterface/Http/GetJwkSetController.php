<?php

declare(strict_types=1);

namespace App\UserInterface\Http;

use App\Core\Application\Keys\GetJwkSetHandler;
use App\Core\Application\Keys\GetJwkSetQuery;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the public form of every server key. A refusal of the handler, an invalid announcement delay, is not caught:
 * the framework answers 500 and logs it, so that the invalid configuration is seen at once.
 */
final readonly class GetJwkSetController
{
    public function __construct(
        private GetJwkSetHandler $handler,
    ) {}

    #[Route('/.well-known/jwks.json', methods: ['GET'])]
    #[OA\Get(
        description: 'Public keys of the server, as a JWK Set (RFC 7517), to verify the JWTs that it signs. The route is public.',
        summary: 'Get the JWK Set of the server',
        security: [],
        tags: ['Keys']
    )]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'The public form of every server key, announced, active or retired',
        headers: [
            new OA\Header(
                header: 'Cache-Control',
                description: 'Public, for at most one hour and never longer than the announcement delay',
                schema: new OA\Schema(type: 'string')
            ),
        ],
        content: new OA\MediaType(
            mediaType: 'application/jwk-set+json',
            schema: new OA\Schema(
                required: ['keys'],
                properties: [
                    new OA\Property(
                        property: 'keys',
                        description: 'The public JWK of each key',
                        type: 'array',
                        items: new OA\Items(type: 'object')
                    ),
                ],
                type: 'object'
            )
        )
    )]
    public function __invoke(): Response
    {
        $jwkSet = ($this->handler)(new GetJwkSetQuery());

        $response = new Response($jwkSet->json, Response::HTTP_OK, ['Content-Type' => 'application/jwk-set+json']);
        $response->setPublic();
        $response->setMaxAge($jwkSet->maxAge);

        return $response;
    }
}
