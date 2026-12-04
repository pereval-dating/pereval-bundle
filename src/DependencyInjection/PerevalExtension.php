<?php
declare(strict_types=1);

namespace Pereval\Bundle\DependencyInjection;

use Pereval\Bundle\Command\CheckCommand;
use Pereval\Bundle\Profiler\PerevalCollector;
use Pereval\Bundle\ListenerAwareSink;
use Pereval\Client;
use Pereval\Logger;
use Pereval\Symfony\ClientFactoryInterface;
use Pereval\Symfony\PerevalServices;
use Pereval\Symfony\WebhookController;
use Pereval\Symfony\WebhookSinkInterface;
use Pereval\Transport;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;

final class PerevalExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $hooks = $config['webhooks'];
        $secret = $hooks['enabled'] ? $hooks['secret'] : '';

        if (!$container->has(Client::class)) {
            if (!$container->has(ClientFactoryInterface::class)) {
                if (!$container->has(Transport::class)) {
                    PerevalServices::symfonyHttp($container, $config['http_client']);
                }
                if ($config['logger'] !== null && !$container->has(Logger::class)) {
                    PerevalServices::psr3($container, $config['logger']);
                }
            }
            PerevalServices::client($container, $config['api_key'], $config['origin'], $secret, $config['commerce_key']);
        }
        if (!$container->has(CheckCommand::class)) {
            $container->register(CheckCommand::class, CheckCommand::class)
                ->addArgument(new Reference(Client::class))
                ->addTag('console.command', ['command' => 'pereval:check']);
        }
        if ($hooks['enabled'] && !$container->has(WebhookController::class)) {
            if ($hooks['bus'] !== null && !$container->has(WebhookSinkInterface::class)) {
                PerevalServices::messenger($container, $hooks['bus']);
            }
            if (!$container->has(WebhookSinkInterface::class)) {
                $container->register(WebhookSinkInterface::class, ListenerAwareSink::class)
                    ->addArgument(new Reference($hooks['dispatcher']));
            }
            PerevalServices::webhooks($container, $secret, $hooks['dispatcher']);
        }
        $bundles = $container->getParameter('kernel.bundles');
        if ($config['profiler'] && $container->getParameter('kernel.debug') && isset($bundles['WebProfilerBundle'])) {
            $container->register(PerevalCollector::class, PerevalCollector::class)
                ->addTag('pereval.middleware', ['priority' => 10000])
                ->addTag('kernel.reset', ['method' => 'reset'])
                ->addTag('data_collector', [
                    'id' => 'pereval',
                    'template' => '@Pereval/Collector/pereval.html.twig',
                ]);
        }
    }
}
