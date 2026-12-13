<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\Routes;

return Routes::config([
    'controllers' => [
        'resource' => 'routing.controllers',
    ],
]);
