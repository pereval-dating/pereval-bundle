<?php
declare(strict_types=1);

use Pereval\Symfony\WebhookController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('pereval_webhook', '/webhooks/pereval')->controller(WebhookController::class)->methods(['POST']);
};
