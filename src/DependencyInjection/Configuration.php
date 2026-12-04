<?php
declare(strict_types=1);

namespace Pereval\Bundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('pereval');
        $tree->getRootNode()->children()
            ->scalarNode('api_key')->defaultValue('%env(PEREVAL_API_KEY)%')->cannotBeEmpty()->end()
            ->scalarNode('origin')->defaultValue('https://api.pereval.dating')->cannotBeEmpty()->end()
            ->scalarNode('commerce_key')->defaultValue('')->end()
            ->scalarNode('http_client')->defaultValue('http_client')->cannotBeEmpty()->end()
            ->scalarNode('logger')->defaultNull()->end()
            ->booleanNode('profiler')->defaultTrue()->end()
            ->arrayNode('webhooks')
                ->canBeEnabled()
                ->children()
                    ->scalarNode('secret')->defaultValue('%env(PEREVAL_WEBHOOK_SECRET)%')->cannotBeEmpty()->end()
                    ->scalarNode('dispatcher')->defaultValue('event_dispatcher')->cannotBeEmpty()->end()
                    ->scalarNode('bus')->defaultNull()->end()
                ->end()
            ->end()
        ->end();
        return $tree;
    }
}
