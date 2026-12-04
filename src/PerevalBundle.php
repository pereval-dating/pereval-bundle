<?php
declare(strict_types=1);

namespace Pereval\Bundle;

use Pereval\Middleware;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class PerevalBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->registerForAutoconfiguration(Middleware::class)->addTag('pereval.middleware');
    }
}
