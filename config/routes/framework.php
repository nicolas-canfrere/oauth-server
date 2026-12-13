<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\Routes;

return Routes::config([
    'when@dev' => [
        '_errors' => [
            'resource' => '@FrameworkBundle/Resources/config/routing/errors.php',
            'prefix' => '/_error',
        ],
    ],
]);
