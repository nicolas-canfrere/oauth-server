<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\App;

// The channels that THIS service writes itself. The only list to maintain: it declares the
// channels to Monolog and defines, by difference, what belongs to the framework.
// 'app' is the default channel: always present, never declared.
$applicative = ['app'];
$declared = array_slice($applicative, 1);

// The framework channels: every channel but the applicative ones.
$framework = array_map(static fn(string $channel): string => '!' . $channel, $applicative);

return App::config([
    'parameters' => [
        // In a container, everything goes to stdout. Never a file.
        'env(LOG_STREAM)' => 'php://stdout',
        // Threshold of the applicative channels.
        'env(LOG_LEVEL)' => 'info',
        // Threshold that flushes the framework buffer. Set it to `info` in the environment to
        // write the whole framework detail during an investigation.
        'env(LOG_LEVEL_FRAMEWORK_ACTION)' => 'error',
    ],
    'monolog' => [
        'channels' => [...$declared, 'deprecation'],
    ],
    'when@dev' => [
        'monolog' => [
            'handlers' => [
                'main' => [
                    'type' => 'stream',
                    'path' => '%kernel.logs_dir%/%kernel.environment%.log',
                    'level' => 'debug',
                    'channels' => ['elements' => ['!event']],
                ],
                'console' => [
                    'type' => 'console',
                    'process_psr_3_messages' => ['enabled' => false],
                    'channels' => ['elements' => ['!event', '!doctrine', '!console']],
                ],
            ],
        ],
    ],
    'when@test' => [
        'monolog' => [
            'handlers' => [
                'main' => [
                    'type' => 'fingers_crossed',
                    'action_level' => 'error',
                    'handler' => 'nested',
                    'excluded_http_codes' => [['code' => 404], ['code' => 405]],
                    'channels' => ['elements' => ['!event']],
                ],
                'nested' => [
                    'type' => 'stream',
                    'path' => '%kernel.logs_dir%/%kernel.environment%.log',
                    'level' => 'debug',
                ],
            ],
        ],
    ],
    'when@prod' => [
        'monolog' => [
            'handlers' => [
                // 1. Applicative channels, written directly: a business fact is written even
                //    when everything goes well.
                'app' => [
                    'type' => 'stream',
                    'path' => '%env(LOG_STREAM)%',
                    'level' => '%env(LOG_LEVEL)%',
                    'formatter' => 'monolog.formatter.json',
                    'include_stacktraces' => true,
                    'process_psr_3_messages' => ['enabled' => false],
                    'channels' => ['elements' => $applicative],
                ],
                // 2. Everything else (Symfony, bundles, deprecations) is buffered and only
                //    written when the unit of work actually fails.
                'framework' => [
                    'type' => 'fingers_crossed',
                    'action_level' => '%env(LOG_LEVEL_FRAMEWORK_ACTION)%',
                    'handler' => 'framework_target',
                    'excluded_http_codes' => [['code' => 404], ['code' => 405]],
                    'buffer_size' => 50,
                    'include_stacktraces' => true,
                    'channels' => ['elements' => $framework],
                ],
                // 3. Target of the buffer, removed from the stack by markNestedHandler(): never
                //    put `channels` here (no effect). `process_psr_3_messages` belongs HERE.
                'framework_target' => [
                    'type' => 'stream',
                    'path' => '%env(LOG_STREAM)%',
                    'level' => 'info',
                    'formatter' => 'monolog.formatter.json',
                    'process_psr_3_messages' => ['enabled' => false],
                ],
            ],
        ],
    ],
]);
