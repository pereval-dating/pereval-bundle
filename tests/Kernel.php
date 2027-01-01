<?php
declare(strict_types=1);

use Monolog\Handler\TestHandler;
use Pereval\Bundle\PerevalBundle;
use Pereval\Bundle\Profiler\PerevalCollector;
use Pereval\Symfony\WebhookEvent;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Kernel;

final class Probe implements Pereval\Middleware
{
    public static int $calls = 0;

    public function wrap(Pereval\Transport $next): Pereval\Transport
    {
        return (new Pereval\CallableMiddleware(static function ($next, ...$args): array {
            ++self::$calls;
            return $next->send(...$args);
        }))->wrap($next);
    }
}

final class Receiver
{
    public static array $events = [];

    public function __invoke(WebhookEvent $event): void
    {
        self::$events[] = $event->payload['id'];
    }
}

final class Consumer
{
    public Pereval\Client $client;

    public function __construct(Pereval\Client $client)
    {
        $this->client = $client;
    }
}

final class TestKernel extends Kernel
{
    public static string $root;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new PerevalBundle();
        if ($this->isDebug()) {
            yield new TwigBundle();
            yield new WebProfilerBundle();
        }
    }

    public function getProjectDir(): string
    {
        return self::$root;
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $recipe = dirname(__DIR__).'/recipes/pereval-dating/pereval-bundle/1.0/config';
        $mode = $this->getEnvironment();
        if ($mode !== 'minimal') {
            $loader->load($recipe.'/packages/pereval.yaml');
        }
        $loader->load(function (ContainerBuilder $c) use ($recipe, $mode): void {
            $framework = ['secret' => 'fixture', 'http_client' => true, 'test' => true];
            if ($mode !== 'minimal') {
                $framework['router'] = ['resource' => $recipe.'/routes/pereval.yaml'];
            }
            if ($this->isDebug()) {
                $framework['profiler'] = ['enabled' => true, 'collect' => false];
                $c->loadFromExtension('twig', []);
                $c->loadFromExtension('web_profiler', ['toolbar' => false]);
                $c->setAlias('test.panel', PerevalCollector::class)->setPublic(true);
                $c->setAlias('test.twig', 'twig')->setPublic(true);
            }
            $config = ['http_client' => 'mock.http', 'logger' => 'fixture.logger'];
            if ($mode === 'queue') {
                $framework['messenger'] = ['enabled' => true];
                $config['webhooks'] = ['bus' => 'messenger.default_bus'];
                $c->register(Receiver::class, Receiver::class)->addTag('messenger.message_handler');
            } elseif (!in_array($mode, ['minimal', 'unhandled'], true)) {
                $c->register(Receiver::class, Receiver::class)->addTag('kernel.event_listener', [
                    'event' => WebhookEvent::class, 'method' => '__invoke',
                ]);
            }
            $c->loadFromExtension('framework', $framework);
            $c->loadFromExtension('pereval', $config);
            $c->register('mock.http', MockHttpClient::class)->setPublic(true);
            $c->register('test.logs', TestHandler::class)->setPublic(true);
            $c->register('fixture.logger', Monolog\Logger::class)->setArguments(['test', [new Reference('test.logs')]]);
            $c->register(Consumer::class, Consumer::class)->setAutowired(true)->setPublic(true);
            $c->register(App\Integration\SandboxDelivery::class)
                ->setArguments([new Reference('mock.http'), '%env(PEREVAL_MCP_KEY)%'])
                ->setPublic(true);
            $c->register(Probe::class, Probe::class)->setAutoconfigured(true);
        });
    }
}
