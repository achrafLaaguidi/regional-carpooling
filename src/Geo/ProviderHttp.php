<?php

declare(strict_types=1);

namespace App\Geo;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ProviderHttp
{
    public function __construct(
        #[Autowire(service: 'app.geo.public_http')] private readonly HttpClientInterface $client,
        private readonly ProviderGate $gate,
        #[Autowire(env: 'MAP_ALLOWED_HOSTS')] private readonly string $allowedHosts,
        #[Autowire(env: 'MAP_USER_AGENT')] private readonly string $userAgent,
        #[Autowire(env: 'int:MAP_TIMEOUT_SECONDS')] private readonly int $timeout,
    ) {
    }

    public function endpoint(string $base): string
    {
        $parsed = parse_url($base);
        $host = strtolower($parsed['host'] ?? '');
        if ($parsed === false || ($parsed['scheme'] ?? '') !== 'https' || $host === ''
            || !preg_match('/\A(?:[a-z0-9-]+\.)+[a-z]{2,}\z/', $host)
            || !in_array($host, array_map('trim', explode(',', strtolower($this->allowedHosts))), true)
            || isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['port'])
            || isset($parsed['query']) || isset($parsed['fragment'])
            || !preg_match('~\A(?:/[a-zA-Z0-9_-]+)*/?\z~', $parsed['path'] ?? '')
        ) {
            throw new MapFailure('configuration');
        }

        return 'https://'.$host.rtrim($parsed['path'] ?? '', '/');
    }

    public function get(string $provider, string $base, string $path, array $query): array
    {
        $endpoint = $this->endpoint($base);
        $timeout = min(8, max(1, $this->timeout));
        if (strlen($this->userAgent) < 8 || preg_match('/[\r\n]/', $this->userAgent)) {
            throw new MapFailure('configuration');
        }

        return $this->gate->run($provider, function () use ($endpoint, $path, $query, $timeout): array {
            $response = null;
            try {
                $response = $this->client->request('GET', $endpoint.$path, [
                    'query' => $query,
                    'headers' => ['User-Agent' => $this->userAgent, 'Accept' => 'application/json', 'Accept-Encoding' => 'identity'],
                    'timeout' => $timeout, 'max_duration' => $timeout, 'max_redirects' => 0, 'buffer' => false,
                ]);
                $status = $response->getStatusCode();
                if ($status === 429) {
                    $retry = $response->getHeaders(false)['retry-after'][0] ?? '';
                    $seconds = ctype_digit($retry) ? (int) $retry : max(60, (strtotime($retry) ?: 0) - time());
                    throw new MapFailure('rate_limit', min(86400, max(1, $seconds)));
                }
                if ($status !== 200) {
                    // OSRM uses HTTP 400 for legitimate no-route statuses.
                    if ($status !== 400) {
                        throw new MapFailure('unavailable');
                    }
                }
                $body = '';
                foreach ($this->client->stream($response, $timeout) as $chunk) {
                    if ($chunk->isTimeout()) {
                        throw new MapFailure('unavailable');
                    }
                    $body .= $chunk->getContent();
                    if (strlen($body) > 1_048_576) {
                        throw new MapFailure('malformed');
                    }
                }
                $json = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
                if (!is_array($json)) {
                    throw new MapFailure('malformed');
                }
                if ($status === 400 && !in_array($json['code'] ?? null, ['NoRoute', 'NoSegment'], true)) {
                    throw new MapFailure('unavailable');
                }

                return $json;
            } catch (TransportExceptionInterface) {
                throw new MapFailure('unavailable');
            } catch (\JsonException) {
                throw new MapFailure('malformed');
            } finally {
                $response?->cancel();
            }
        });
    }
}
