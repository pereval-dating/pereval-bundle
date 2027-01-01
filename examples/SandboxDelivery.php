<?php
declare(strict_types=1);

namespace App\Integration;

use Pereval\Client;
use Pereval\SymfonyTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Optional, on-demand check for an operator. Never schedule this as a heartbeat. */
final class SandboxDelivery
{
    private Client $client;

    public function __construct(
        HttpClientInterface $http,
        string $mcpKey,
        string $origin = 'https://api.pereval.dating'
    ) {
        if (!method_exists(Client::class, 'forMcp')) {
            throw new \LogicException('The MCP example requires a PHP SDK with Client::forMcp().');
        }
        $this->client = Client::forMcp($mcpKey, $origin, new SymfonyTransport($http));
    }

    /** @return array{method:string,recent_error_rows:int} */
    public function inspect(): array
    {
        $list = $this->client->mcp->call('tools/list');
        $tools = $list['tools'] ?? null;
        if (!is_array($tools) || (array_key_exists('isError', $list) && $list['isError'] !== false)
            || array_diff(['capabilities', 'get_diagnostics'], array_column($tools, 'name'))) {
            throw new \RuntimeException('Required MCP tools unavailable.');
        }

        // A successful TEST capabilities call can mark the auth step.
        $result = $this->client->mcp->call('tools/call', [
            'name' => 'capabilities',
            'arguments' => (object) [],
        ]);
        $caps = $result['structuredContent'] ?? null;
        if (!is_array($result) || (array_key_exists('isError', $result) && $result['isError'] !== false)
            || ($caps['mode'] ?? null) !== 'sandbox' || ($caps['protocol_version'] ?? null) !== '2.0.0') {
            throw new \RuntimeException('Expected a sandbox connection on network protocol 2.0.0.');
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
