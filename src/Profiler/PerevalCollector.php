<?php
declare(strict_types=1);

namespace Pereval\Bundle\Profiler;

use Pereval\CallableMiddleware;
use Pereval\Middleware;
use Pereval\Transport;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;

final class PerevalCollector extends DataCollector implements Middleware
{
    public function wrap(Transport $next): Transport
    {
        $layer = new CallableMiddleware(function (Transport $next, string $method, string $url, array $headers, ?string $body): array {
            $start = hrtime(true);
            $status = null;
            try {
                $result = $next->send($method, $url, $headers, $body);
                $status = $result[0];
                return $result;
            } finally {
                $this->data[] = [
                    'method' => $method,
                    'status' => $status,
                    'ms' => round((hrtime(true) - $start) / 1e6, 2),
                ];
            }
        });
        return $layer->wrap($next);
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        // The middleware records each call when it completes.
    }

    public function getName(): string
    {
        return 'pereval';
    }

    public function getCalls(): array
    {
        return $this->data;
    }

    public function reset(): void
    {
        $this->data = [];
    }
}
