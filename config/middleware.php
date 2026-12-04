<?php

declare(strict_types=1);

use Psr\Log\LoggerInterface;
use Slim\App;

return static function (App $app): void {
    $app->addBodyParsingMiddleware();
    $app->addRoutingMiddleware();

    $container = $app->getContainer();
    /** @var array<string, mixed> $settings */
    $settings = $container?->get('settings') ?? [];
    $displayErrorDetails = (bool) ($settings['app']['debug'] ?? false);

    $logger = ($container !== null && $container->has(LoggerInterface::class))
        ? $container->get(LoggerInterface::class)
        : null;

    $app->addErrorMiddleware(
        $displayErrorDetails,
        true,
        true,
        $logger instanceof LoggerInterface ? $logger : null
    );
};
