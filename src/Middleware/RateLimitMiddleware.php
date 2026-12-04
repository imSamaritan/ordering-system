<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\ResponseHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Response as SlimResponse;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RateLimiterFactory $limiterFactory,
        private readonly string $bucket,
        private readonly bool $enabled = true,
        private readonly bool $trustProxyHeaders = false,
        private readonly ?LoggerInterface $logger = null
    ) {
    }

    public function process(Request $request, RequestHandler $handler): Response
    {
        if (!$this->enabled) {
            return $handler->handle($request);
        }

        $clientIp = $this->resolveClientIp($request);
        $key = 'rl_' . hash('sha256', $this->bucket . '|' . $clientIp);
        $limit = $this->limiterFactory->create($key)->consume(1);

        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            $this->logger?->warning('Rate limit exceeded', [
                'bucket' => $this->bucket,
                'client_ip' => $clientIp,
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
                'retry_after' => $retryAfter,
            ]);

            $response = ResponseHelper::error(
                new SlimResponse(),
                'Too many requests. Please try again shortly.',
                429
            );

            return $response
                ->withHeader('Retry-After', (string) $retryAfter)
                ->withHeader('X-RateLimit-Limit', (string) $limit->getLimit())
                ->withHeader('X-RateLimit-Remaining', '0');
        }

        $response = $handler->handle($request);

        return $response
            ->withHeader('X-RateLimit-Limit', (string) $limit->getLimit())
            ->withHeader('X-RateLimit-Remaining', (string) $limit->getRemainingTokens());
    }

    private function resolveClientIp(Request $request): string
    {
        if ($this->trustProxyHeaders) {
            $forwardedFor = trim($request->getHeaderLine('X-Forwarded-For'));
            if ($forwardedFor !== '') {
                $firstIp = trim(explode(',', $forwardedFor)[0]);
                if (filter_var($firstIp, FILTER_VALIDATE_IP) !== false) {
                    return $firstIp;
                }
            }

            $realIp = trim($request->getHeaderLine('X-Real-IP'));
            if ($realIp !== '' && filter_var($realIp, FILTER_VALIDATE_IP) !== false) {
                return $realIp;
            }
        }

        $serverParams = $request->getServerParams();
        $remoteAddr = is_string($serverParams['REMOTE_ADDR'] ?? null)
            ? trim($serverParams['REMOTE_ADDR'])
            : '';

        if ($remoteAddr !== '' && filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false) {
            return $remoteAddr;
        }

        return 'unknown';
    }
}
