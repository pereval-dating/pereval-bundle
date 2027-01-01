<?php
declare(strict_types=1);

use App\Integration\SandboxDelivery;
use Symfony\Component\HttpClient\Response\MockResponse;

if (!method_exists(\Pereval\Client::class, 'forMcp')) {
    try {
        $c->get(SandboxDelivery::class);
        throw new RuntimeException('An old SDK must fail before making any request.');
    } catch (LogicException $e) {
        check(strpos($e->getMessage(), 'Client::forMcp') !== false, 'Require a dedicated MCP client');
    }
    echo "Old SDK rejected for the MCP example. REST remains enabled.\n";
    return;
}

$service = $c->get(SandboxDelivery::class);
foreach (['ok', 'live', 'wrongProtocol', 'capError', 'hiddenCaps', 'hidden', 'listError', 'error', 'wrongMode', 'missing'] as $case) {
    $calls = [];
    $c->get('mock.http')->setResponseFactory(static function ($method, $url, $options) use (&$calls, $case) {
        check(in_array('Authorization: Bearer fixture-mcp', $options['headers'], true), 'Dedicated MCP key');
        check(!in_array('Authorization: Bearer fixture-key', $options['headers'], true), 'No REST key');
        check($method === 'POST' && $url === 'https://api.pereval.dating/mcp', 'MCP path');
        $request = json_decode($options['body'], false, 512, JSON_THROW_ON_ERROR);
        $calls[] = $request->method;
        if ($request->method === 'tools/list') {
            $tools = $case === 'hiddenCaps' ? [] : [['name' => 'capabilities']];
            if ($case !== 'hidden') {
                $tools[] = ['name' => 'get_diagnostics'];
            }
            $result = ['isError' => $case === 'listError', 'tools' => $tools];
        } elseif ($request->params->name === 'capabilities') {
            check($request->method === 'tools/call', 'MCP capabilities');
            $result = ['isError' => $case === 'capError', 'structuredContent' => [
                'mode' => $case === 'live' ? 'live' : 'sandbox',
                'protocol_version' => $case === 'wrongProtocol' ? '1.0.0' : '2.0.0',
            ]];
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
    $sequence = ['tools/list'];
    if (!in_array($case, ['hidden', 'hiddenCaps', 'listError'], true)) {
        $sequence[] = 'tools/call';
        if (!in_array($case, ['live', 'wrongProtocol', 'capError'], true)) {
            $sequence[] = 'tools/call';
        }
    }
    check($calls === $sequence, 'Request order: '.$case);
    check($received === ($case === 'ok' ? ['method' => 'polling', 'recent_error_rows' => 0] : null),
        'Delivery result: '.$case);
}
echo "Sandbox diagnostics example OK\n";
