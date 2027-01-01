<?php
declare(strict_types=1);

use App\Integration\SandboxDelivery;
use Symfony\Component\HttpClient\Response\MockResponse;

$service = $c->get(SandboxDelivery::class);
foreach (['ok', 'live', 'wrongProtocol', 'hidden', 'listError', 'error', 'wrongMode', 'missing'] as $case) {
    $calls = [];
    $c->get('mock.http')->setResponseFactory(static function ($method, $url, $options) use (&$calls, $case) {
        if ($method === 'GET' && $url === 'https://api.pereval.dating/v2/capabilities') {
            $calls[] = 'capabilities';
            return new MockResponse(json_encode([
                'mode' => $case === 'live' ? 'live' : 'sandbox',
                'protocol_version' => $case === 'wrongProtocol' ? '1.0.0' : '2.0.0',
            ], JSON_THROW_ON_ERROR));
        }
        check($method === 'POST' && $url === 'https://api.pereval.dating/mcp', 'MCP path');
        $request = json_decode($options['body'], false, 512, JSON_THROW_ON_ERROR);
        $calls[] = $request->method;
        if ($request->method === 'tools/list') {
            $result = ['isError' => $case === 'listError', 'tools' => $case === 'hidden' ? [] : [['name' => 'get_diagnostics']]];
        } else {
            check($request->method === 'tools/call' && $request->params->name === 'get_diagnostics'
                && $request->params->arguments == new stdClass(), 'Diagnostic call with an empty object');
            $result = ['isError' => $case === 'error', 'structuredContent' => [
                'mode' => $case === 'wrongMode' ? 'live' : 'sandbox',
                'delivery' => ['method' => 'polling', 'recent_errors' => $case === 'missing' ? null : []],
            ]];
        }
        return new MockResponse(json_encode(['jsonrpc' => '2.0', 'id' => $request->id, 'result' => $result], JSON_THROW_ON_ERROR));
    });
    $received = null;
    try {
        $received = $service->inspect();
    } catch (RuntimeException $e) {
        check($case !== 'ok', 'Unexpected diagnostic failure');
    }
    $sequence = ['capabilities'];
    if (!in_array($case, ['live', 'wrongProtocol'], true)) {
        $sequence[] = 'tools/list';
        if (!in_array($case, ['hidden', 'listError'], true)) {
            $sequence[] = 'tools/call';
        }
    }
    check($calls === $sequence, 'Request order: '.$case);
    check($received === ($case === 'ok' ? ['method' => 'polling', 'recent_error_rows' => 0] : null),
        'Delivery result: '.$case);
}
echo "Sandbox diagnostics example OK\n";
