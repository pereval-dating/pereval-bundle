<?php
declare(strict_types=1);

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

require getcwd().'/vendor/autoload.php';
require __DIR__.'/../examples/SandboxDelivery.php';
require __DIR__.'/Kernel.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

TestKernel::$root = sys_get_temp_dir().'/pereval-tests-'.bin2hex(random_bytes(8));
$_ENV['PEREVAL_API_KEY'] = 'fixture-key';
$_ENV['PEREVAL_MCP_KEY'] = 'fixture-mcp';
$modes = ['minimal', 'events', 'queue', 'unhandled'];
if (class_exists(WebProfilerBundle::class)) {
    $modes[] = 'profile';
}
try {
    foreach ($modes as $mode) {
        if ($mode !== 'minimal') {
            $_ENV['PEREVAL_WEBHOOK_SECRET'] = 'fixture-secret';
        }
        $kernel = new TestKernel($mode, $mode === 'profile');
        $kernel->boot();
        $c = $kernel->getContainer();
        Probe::$calls = 0;
        $c->get('mock.http')->setResponseFactory(static function ($method, $url) {
            check($url === 'https://api.pereval.dating/v2/capabilities' && $method === 'GET', 'Read-only probe');
            return new MockResponse('{"mode":"sandbox","protocol_version":"2.0.0"}');
        });
        $client = $c->get(Consumer::class)->client;
        check($client->capabilities->get()['mode'] === 'sandbox' && Probe::$calls === 1, 'DI and middleware');
        $tester = new CommandTester((new Application($kernel))->find('pereval:check'));
        check($tester->execute(['--expect' => 'sandbox']) === 0 && strpos($tester->getDisplay(), '2.0.0') !== false, 'Command');
        check($tester->execute(['--expect' => 'live']) === 1, 'Expected mode');
        check($tester->execute(['--expect' => 'bad']) === 2, 'Bad option');
        $c->get('mock.http')->setResponseFactory(new MockResponse('{"message":"fixture-key"}', ['http_code' => 401]));
        check($tester->execute([]) === 1 && strpos($tester->getDisplay(), 'fixture-key') === false, 'Redacted failure');
        check(count($c->get('test.logs')->getRecords()) === 4 && Probe::$calls === 4, 'Logging and middleware count');
        if ($mode === 'profile') {
            $collector = $c->get('test.panel');
            check(count($collector->getCalls()) === 4, 'Profiler calls');
            check(strpos(serialize($collector), 'fixture-key') === false, 'Profiler redaction');
            $panel = $c->get('test.twig')->load('@Pereval/Collector/pereval.html.twig');
            $html = $panel->renderBlock('panel', ['collector' => $collector]);
            check(strpos($html, '401') !== false && strpos($html, 'GET') !== false, 'Profiler rendering');
            $collector->reset();
            check(!$collector->getCalls(), 'Profiler reset');
        }
        if ($mode !== 'minimal') {
            Receiver::$events = [];
            $body = '{"id":"event-1","type":"ping","created_at":"2026-01-01T00:00:00Z","data":{}}';
            $send = static function (string $body, string $signature) use ($kernel): int {
                $req = Request::create('/webhooks/pereval', 'POST', [], [], [], ['HTTP_X_NETWORK_SIGNATURE' => $signature], $body);
                return $kernel->handle($req, 1, false)->getStatusCode();
            };
            $sign = static fn(string $body): string => 'sha256='.hash_hmac('sha256', $body, 'fixture-secret');
            check($send($body, 'invalid') === 401 && $send('{', $sign('{')) === 400, 'Invalid input');
            if ($mode === 'unhandled') {
                try {
                    $send($body, $sign($body));
                    throw new RuntimeException('Event was silently accepted');
                } catch (LogicException $e) {
                    check(strpos($e->getMessage(), 'WebhookEvent listener') !== false, 'Missing handler');
                }
            } else {
                check($send($body, $sign($body)) === 204 && Receiver::$events === ['event-1'], 'Single delivery');
            }
        }
        if ($mode === 'minimal') {
            require __DIR__.'/delivery.php';
        }
        $kernel->shutdown();
        echo PHP_VERSION.' / '.TestKernel::VERSION.' '.$mode." OK\n";
    }
} finally {
    (new Filesystem())->remove(TestKernel::$root);
}
