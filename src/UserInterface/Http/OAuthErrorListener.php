<?php

declare(strict_types=1);

namespace App\UserInterface\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

#[AsEventListener]
final readonly class OAuthErrorListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        if (!$error instanceof OAuthErrorException) {
            return;
        }

        $headers = ['Cache-Control' => 'no-store'];
        if ($error->challenge) {
            $headers['WWW-Authenticate'] = 'Basic realm="clients"';
        }

        $response = new JsonResponse(['error' => $error->error, 'error_description' => $error->getMessage()], $error->status, $headers);
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES);
        $event->setResponse($response);
    }
}
