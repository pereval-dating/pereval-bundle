<?php
declare(strict_types=1);

namespace App\Integration;

use Pereval\Client;

/** Optional, on-demand check for an operator. Never schedule this as a heartbeat. */
final class SandboxDelivery
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /** @return array{method:string,recent_error_rows:int} */
    public function inspect(): array
    {
        $caps = $this->client->capabilities->get();
        if (($caps['mode'] ?? null) !== 'sandbox' || ($caps['protocol_version'] ?? null) !== '2.0.0') {
            throw new \RuntimeException('Expected a sandbox connection on network protocol 2.0.0.');
        }
        $list = $this->client->mcp->call('tools/list');
        $tools = $list['tools'] ?? null;
        if (!is_array($tools) || (array_key_exists('isError', $list) && $list['isError'] !== false)
            || !in_array('get_diagnostics', array_column($tools, 'name'), true)) {
            throw new \RuntimeException('This key does not advertise get_diagnostics.');
        }

        $reply = $this->client->mcp->call('tools/call', [
            'name' => 'get_diagnostics',
            'arguments' => (object) [],
        ]);
        $report = $reply['structuredContent'] ?? null;
        $delivery = $report['delivery'] ?? null;
        if (!is_array($reply) || (array_key_exists('isError', $reply) && $reply['isError'] !== false)
            || ($report['mode'] ?? null) !== 'sandbox'
            || !in_array($delivery['method'] ?? null, ['polling', 'webhook'], true)
            || !is_array($delivery['recent_errors'] ?? null)) {
            throw new \RuntimeException('Diagnostics unavailable.');
        }

        // A bounded sample may include errors from an earlier webhook configuration.
        return ['method' => $delivery['method'], 'recent_error_rows' => count($delivery['recent_errors'])];
    }
}
