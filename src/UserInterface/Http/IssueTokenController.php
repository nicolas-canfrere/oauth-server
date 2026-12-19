<?php

declare(strict_types=1);

namespace App\UserInterface\Http;

use App\Core\Application\Clients\AuthenticateClientCommand;
use App\Core\Application\Clients\AuthenticateClientHandler;
use App\Core\Application\Clients\ClientRefusedException;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class IssueTokenController
{
    public function __construct(
        private AuthenticateClientHandler $handler,
    ) {}

    #[Route('/token', methods: ['POST'])]
    #[OA\Post(
        description: 'Token endpoint of OAuth 2.1. The client authenticates with its secret, in the body or with HTTP Basic; a public client only gives its client_id. No grant is supported yet: an identified client receives unsupported_grant_type. The route is public.',
        summary: 'Request a token',
        security: [],
        tags: ['Token']
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\MediaType(
            mediaType: 'application/x-www-form-urlencoded',
            schema: new OA\Schema(
                required: ['grant_type'],
                properties: [
                    new OA\Property(property: 'grant_type', description: 'Identifier of the grant that the client uses', type: 'string'),
                    new OA\Property(property: 'client_id', description: 'Client identifier, required without the Authorization header', type: 'string'),
                    new OA\Property(property: 'client_secret', description: 'Client secret, forbidden with the Authorization header', type: 'string'),
                ],
                type: 'object'
            )
        )
    )]
    #[OA\Response(
        response: Response::HTTP_BAD_REQUEST,
        description: 'The request is refused: malformed request, failed client authentication without the Authorization header, or unsupported grant',
        headers: [
            new OA\Header(header: 'Cache-Control', description: 'Contains no-store', schema: new OA\Schema(type: 'string')),
        ],
        content: new OA\MediaType(
            mediaType: 'application/json',
            schema: new OA\Schema(
                required: ['error', 'error_description'],
                properties: [
                    new OA\Property(property: 'error', description: 'Error code', type: 'string', enum: ['invalid_request', 'invalid_client', 'unsupported_grant_type']),
                    new OA\Property(property: 'error_description', description: 'Human-readable cause, in ASCII', type: 'string'),
                ],
                type: 'object'
            )
        )
    )]
    #[OA\Response(
        response: Response::HTTP_UNAUTHORIZED,
        description: 'Client authentication failed, and the request carried an Authorization header',
        headers: [
            new OA\Header(header: 'Cache-Control', description: 'Contains no-store', schema: new OA\Schema(type: 'string')),
            new OA\Header(header: 'WWW-Authenticate', description: 'The challenge: Basic realm="clients"', schema: new OA\Schema(type: 'string')),
        ],
        content: new OA\MediaType(
            mediaType: 'application/json',
            schema: new OA\Schema(
                required: ['error', 'error_description'],
                properties: [
                    new OA\Property(property: 'error', description: 'Error code', type: 'string', enum: ['invalid_client']),
                    new OA\Property(property: 'error_description', description: 'Human-readable cause, in ASCII', type: 'string'),
                ],
                type: 'object'
            )
        )
    )]
    public function __invoke(TokenRequest $tokenRequest, Request $request): never
    {
        try {
            ($this->handler)(new AuthenticateClientCommand($tokenRequest->clientId, $tokenRequest->clientSecret, $request->getClientIp() ?? ''));
        } catch (ClientRefusedException) {
            throw OAuthErrorException::invalidClient('Client authentication failed.', $tokenRequest->hasAuthorizationHeader);
        }

        throw OAuthErrorException::unsupportedGrantType();
    }
}
