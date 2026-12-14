<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\App;

return App::config([
    'services' => [
        '_defaults' => [
            'autowire' => true,
            'autoconfigure' => true,
            'bind' => [
                '$encryptionSecret' => '%env(KEY_ENCRYPTION_SECRET)%',
                '$announcementDelay' => '%env(int:KEY_ANNOUNCEMENT_DELAY)%',
                '$retentionDelay' => '%env(int:KEY_RETENTION_DELAY)%',
            ],
        ],
        'App\\' => [
            'resource' => '../src/',
        ],
    ],
]);
