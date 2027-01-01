# Changelog

## Unreleased

- Use a separate TEST key and MCP capabilities for the delivery example. It requires a PHP SDK with `Client::forMcp()`. Existing REST services are unchanged.

## 2.0.0 — 2027-01-01

- Require `pereval-dating/pereval-symfony:^2.0` and use the PHP SDK 2.5 series or later in 2.x for Partner API 2.5.0.
- Add an [on-demand delivery example](examples/SandboxDelivery.php) with an injected client. The existing `pereval:check` command still reads capabilities only.
- Document the public MCP endpoints, sandbox checks, settings approvals and permission-gated audience summaries. See [the upgrade instructions](README.md#partner-api-250).

## 1.1.0 — 2026-12-14

- Require the PHP integration packages with support for Partner API 1.3.0.

## 1.0.0

- Wire the Pereval client into Symfony with configurable transport, middleware and PSR-3 logging.
- Verify webhooks before dispatching them through EventDispatcher or Messenger.
- Add the pereval:check command, optional profiler panel and Flex configuration example.
