# Pereval Bundle

[![Version](https://img.shields.io/packagist/v/pereval-dating/pereval-bundle)](https://packagist.org/packages/pereval-dating/pereval-bundle)
[![Tests](https://github.com/pereval-dating/pereval-bundle/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/pereval-dating/pereval-bundle/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/pereval-dating/pereval-bundle/blob/main/LICENSE)
[API documentation](https://pereval.dating/en/docs/) · [API reference](https://pereval.dating/en/docs/reference/)

Connect a Symfony application to the [Pereval partner API](https://pereval.dating/en/docs/).
The bundle wires [pereval-symfony](https://github.com/pereval-dating/pereval-symfony)
and [pereval-php](https://github.com/pereval-dating/pereval-php) into FrameworkBundle.
The HTTP client, logging, webhook handling and middleware remain replaceable.

## Partner API 2.5.0

Bundle 2.x requires [pereval-symfony](https://github.com/pereval-dating/pereval-symfony)
`^2.0`, which brings in the PHP SDK `^2.5`. When upgrading from 1.x, update any explicit constraints on these packages
together. The old integration targets the retired API. Review your
[API migration](https://pereval.dating/en/docs/changelog/) and verify the installed
SDK with `composer show pereval-dating/pereval-php`.

Store a dedicated test key in Symfony secrets. Before testing writes, call
`$client->capabilities->get()` (`GET /v2/capabilities`). Proceed only if
`mode` is `sandbox` and `protocol_version` is `2.0.0`. Keep keys out of
source control, exception output, request logs and agent prompts.

## Installation

Use a maintained PHP and Symfony release in production. The bundle works with
Symfony 5.4, 6.4, 7.4 and 8.x on compatible PHP versions.

```sh
composer require 'pereval-dating/pereval-bundle:^2.0'
```

For outbound API calls, skip the optional webhook configuration. If Symfony Flex
installed a recipe, review the generated files before activating inbound events.

If not already registered, add this entry to `config/bundles.php`:

```php
Pereval\Bundle\PerevalBundle::class => ['all' => true],
```

Set `PEREVAL_API_KEY` in Symfony secrets or your local environment.
The default client requires no YAML. Enable FrameworkBundle's HTTP client
(`framework.http_client: ~`) or provide a transport. Verify the key before writes:

```sh
php bin/console pereval:check --expect=sandbox
```

This reads capabilities once and reports mode and protocol. Use `--expect=live`
in production, or omit the option to display either mode. A mode mismatch or API
failure returns 1. Invalid options return 2. Check that the reported network
protocol is `2.0.0` before testing. The command checks its format only.

Type-hint `Pereval\Client $client` in your service and use the injected client.

```php
$caps = $client->capabilities->get();
```

## Inspect sandbox delivery with MCP

The updated example requires an MCP-enabled server and a PHP SDK that
provides `Client::forMcp()` (unreleased). It stops before sending a request
with older SDKs. Your REST services keep their existing API key.

Copy [SandboxDelivery.php](examples/SandboxDelivery.php) to
`src/Integration/`. Give this check a dedicated TEST key with `read` and
`diagnostics` through the secret store. Register the example separately.

```yaml
# config/services.yaml
services:
    App\Integration\SandboxDelivery:
        arguments: ['@http_client', '%env(PEREVAL_MCP_KEY)%']
```

Inject `App\Integration\SandboxDelivery` into an operator command and call
`$delivery->inspect()` on demand. The result contains `method` (`polling` or
`webhook`) and `recent_error_rows`, the number of entries in a bounded error
sample. A polling connection can still have entries from a previous webhook.
Even an empty sample needs a separate end-to-end delivery test.

`pereval:check` continues to make only the capabilities request. Running the
example is a separate step. To see the network checklist, use the component's
[readiness example](https://github.com/pereval-dating/pereval-symfony/blob/main/examples/SandboxReadiness.php).

The example calls `tools/list`, then uses `tools/call` for `capabilities` and
`get_diagnostics`. It stops on a live key, an
unexpected protocol, a missing tool or an error. Catch `Throwable` at your
command boundary and return a generic failure. HTTP 200 can still carry a
JSON-RPC error or a tool result with `isError: true`.

Run the check manually. A successful TEST capabilities request can mark `auth`.
The diagnostic and readiness tools themselves do not consume events or
advance the checklist. They count against request limits.

### Choose the right endpoint

- Use [`search_docs`](https://pereval.dating/en/docs/agent-kit/#mcp-docs) at
  `https://pereval.dating/mcp/docs` without credentials. Send only public questions.
- Try [fictional profiles](https://pereval.dating/en/docs/agent-kit/#mcp-playground)
  at `https://api.pereval.dating/mcp/playground` without a key. Keep the
  session token private, replace it after reset and close the session when done.
  Use a separate MCP client for these two public endpoints. The SDK's
  `$client->mcp->demo('tools/list')` targets the fixed demo at `/mcp/demo`.
- For your platform, `$client->mcp->call('tools/list')` uses `/mcp` with
  the dedicated key for that environment. Keep the REST key out of the agent.
  On LIVE, the default tools are `capabilities` and `list_languages`.
  Only diagnostics, aggregate analytics and platform settings can be added.
  Member data, actions, events and Commerce are TEST-only over MCP.
  Check the tool list again after changing the key. If the agent previously
  held a REST key, rotate it after migrating the application.

| Task | Tools and access |
| --- | --- |
| [Inspect delivery](https://pereval.dating/en/docs/agent-kit/#mcp-diagnostics) | `get_diagnostics` needs `read` and `diagnostics`. |
| [Review progress](https://pereval.dating/en/docs/agent-kit/#mcp-readiness-call) | `get_readiness` needs the same permissions on a test connection. |
| [Rehearse nine scenarios](https://pereval.dating/en/docs/agent-kit/#mcp-scenarios) | Test only. `run_sandbox_checks` needs `read`, `write` and `delete`. Ask for explicit approval before sending `confirm: true`. Verify `passed` and `rolled_back`. The exercise creates no checklist credit. |
| [Review settings](https://pereval.dating/en/docs/agent-kit/#mcp-settings) | `get_settings` and `preview_settings` need `read` and `settings`. Show the owner the environment, changes and effects. Only after approval, `apply_settings` also requires `write`, `settings_write`, a single-use `preview_id` from the same key within five minutes, `confirm: true` and any required extra confirmations. |
| [Review audience quality](https://pereval.dating/en/docs/agent-kit/#mcp-analytics) | `get_audience_summary` requires `read` and `analytics` on a live connection. Leave suppressed or unavailable values as `null`. Do not infer individual activity. |

[Tool reference](https://pereval.dating/en/docs/mcp/) ·
[Русский](https://pereval.dating/ru/docs/mcp/) ·
[Deutsch](https://pereval.dating/de/docs/mcp/) ·
[Français](https://pereval.dating/fr/docs/mcp/)

## Webhooks

For inbound events, copy the two YAML files in the
[sample configuration](recipes/pereval-dating/pereval-bundle/1.0/config)
into the corresponding directories in your project unless already installed.
For an HTTP-only client, skip both files. Configure `PEREVAL_WEBHOOK_SECRET`
separately from the API key. Keep real credentials out of version control.

The recipe imports POST `/webhooks/pereval`. To change the path, replace the
import with your own POST route targeting `Pereval\Symfony\WebhookController`.
Allow Pereval to reach this endpoint without a browser session. The SDK
authenticates the raw request with X-Network-Signature.

Register a listener before enabling deliveries. For example, in config/services.yaml:

```yaml
services:
    App\Pereval\HandleEvent:
        tags:
            - { name: kernel.event_listener, event: 'Pereval\Symfony\WebhookEvent', method: __invoke }
```

The listener receives `Pereval\Symfony\WebhookEvent`. Persist
`$event->payload` transactionally and deduplicate by partner and event ID.
The endpoint returns 401 for invalid signatures, 400 for malformed signed
payloads and 204 after delivery. Exceptions propagate. The default Symfony
dispatcher also fails if no listener is registered.

### Messenger

Install symfony/messenger and set `pereval.webhooks.bus` to
`messenger.default_bus` or a named bus. This replaces synchronous event
dispatch. Register a handler for WebhookEvent. To enqueue instead of handling
inline, configure a durable transport and a worker, then add:

```yaml
framework:
    messenger:
        routing:
            'Pereval\Symfony\WebhookEvent': async
```

A successful queue write acknowledges delivery. The worker owns subsequent
retries. Do not enable delivery to a bus that silently allows missing handlers.

## Configuration and overrides

Example config/packages/pereval.yaml with optional features:

```yaml
pereval:
    api_key: '%env(PEREVAL_API_KEY)%'
    origin: 'https://api.pereval.dating'
    http_client: http_client
    logger: monolog.logger.pereval
    profiler: true
    webhooks:
        enabled: true
        secret: '%env(PEREVAL_WEBHOOK_SECRET)%'
        dispatcher: event_dispatcher
        # bus: messenger.default_bus
```

Logging is off by default. Set logger to an existing PSR-3 service such as
`logger` or a configured Monolog channel. Set `commerce_key` only if issued.
Use a scoped Symfony HTTP client by service ID or bind `Pereval\Transport`
to your own service. The SDK's Psr18Transport accepts a PSR-18 client
(e.g. Guzzle) and PSR-17 factories.

| Service override | Purpose |
| --- | --- |
| Pereval\Client | Supply a fully configured SDK instance |
| Pereval\Symfony\ClientFactoryInterface | Control client construction |
| Pereval\Transport | Replace HTTP transport |
| Pereval\Logger | Replace SDK metadata logging |
| Pereval\Symfony\WebhookDecoderInterface | Authenticate and decode events |
| Pereval\Symfony\WebhookSinkInterface | Replace event delivery |

Bind these IDs to services in the application container. A replacement factory
or client owns its middleware and logging. A custom decoder must authenticate
the raw body before parsing it. A custom sink must throw on failure.

Autoconfigured implementations of `Pereval\Middleware` are picked up automatically.
For explicit ordering, disable autoconfiguration on the service and use
`tags: [{ name: pereval.middleware, priority: 100 }]`. Higher priority wraps
lower priority. Middleware receives sensitive request data. Never log raw requests.

## Development

In debug mode with WebProfilerBundle enabled, the Pereval toolbar and panel
show method, status and elapsed time. The collector stores no URLs, headers
or payloads. Other HTTP profilers and third-party loggers have independent
settings. Disable this panel with `pereval.profiler: false`.

Run `composer install` and `composer test`. To include the profiler tests,
install symfony/web-profiler-bundle as a development dependency on a compatible
PHP version. The suite boots real kernels and uses mock outbound HTTP responses.
No partner key or production access is needed. PHP 7.4 and Symfony 5.4 are
compatibility targets. Use a maintained PHP and Symfony release in production.

MIT licensed. See [LICENSE](LICENSE).
