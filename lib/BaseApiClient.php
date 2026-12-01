<?php
declare(strict_types=1);

require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/RateLimiter.php';

/**
 * Base HTTP API Client using PHP cURL
 */
class BaseApiClient
{
    protected string $baseUrl;
    protected int $timeout;
    protected string $serviceKey;
    protected ?string $lastError = null;

    public function __construct(string $baseUrl, string $serviceKey = 'default', int $timeout = 20)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->serviceKey = $serviceKey;
        $envTimeout = (int) env(strtoupper($serviceKey) . '_TIMEOUT', $timeout);
        $this->timeout = $envTimeout > 0 ? $envTimeout : $timeout;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Send a GET request
     *
     * @param string $endpoint Path or query string starting with '/'
     * @param array<string, mixed> $params Query parameters
     * @param array<string, string> $headers Custom HTTP headers
     * @param int $maxRetries Maximum retry attempts on failure
     * @return array{status: int, data: mixed, error: string|null}
     */
    public function get(string $endpoint, array $params = [], array $headers = [], int $maxRetries = 2): array
    {
        $this->lastError = null;
        $url = $this->baseUrl . $endpoint;
        if (!empty($params)) {
            $queryString = http_build_query($params);
            $url .= (str_contains($url, '?') ? '&' : '?') . $queryString;
        }

        $attempt = 0;
        $lastError = null;
        $statusCode = 0;

        while ($attempt <= $maxRetries) {
            $attempt++;
            RateLimiter::throttle($this->serviceKey);

            $ch = curl_init();
            
            // Convert associative header array to cURL header list
            $formattedHeaders = [];
            foreach ($headers as $k => $v) {
                $formattedHeaders[] = "{$k}: {$v}";
            }

            $connectTimeout = max(3, (int) env('API_CONNECT_TIMEOUT', 10));

            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                CURLOPT_HTTPHEADER     => $formattedHeaders,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_ENCODING       => 'gzip,deflate',
            ]);

            $responseBody = curl_exec($ch);
            $statusCode   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError    = curl_error($ch);
            curl_close($ch);

            RateLimiter::handleBackoff($this->serviceKey, $statusCode);

            if ($curlError !== '') {
                $lastError = "cURL error: {$curlError}";
                continue;
            }

            if ($statusCode >= 200 && $statusCode < 300 && is_string($responseBody)) {
                $decoded = json_decode($responseBody, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return [
                        'status' => $statusCode,
                        'data'   => $decoded,
                        'error'  => null,
                    ];
                }
                return [
                    'status' => $statusCode,
                    'data'   => $responseBody,
                    'error'  => $this->lastError = 'Non-JSON response',
                ];
            }

            if ($statusCode === 429 || $statusCode >= 500) {
                $lastError = "HTTP {$statusCode} Server/RateLimit error";
                continue;
            }

            // Client error (4xx except 429) -> don't retry unnecessarily
            $this->lastError = "HTTP {$statusCode} Client Error";
            return [
                'status' => $statusCode,
                'data'   => null,
                'error'  => $this->lastError,
            ];
        }

        $this->lastError = $lastError ?? 'Unknown request error';
        return [
            'status' => $statusCode,
            'data'   => null,
            'error'  => $this->lastError,
        ];
    }

    /**
     * Execute multiple GET requests concurrently in bounded cURL-multi batches.
     *
     * @param array<int, array{key?: string|int, endpoint: string, params?: array<string, mixed>, query?: string}> $requests
     * @param array<string, string> $headers
     * @param int|null $timeoutOverride
     * @param int $concurrency
     * @return array<string|int, array{status: int, data: mixed, error: string|null}>
     */
    protected function getMulti(array $requests, array $headers = [], ?int $timeoutOverride = null, int $concurrency = 10): array
    {
        $results = [];
        if ($requests === []) {
            return $results;
        }

        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = "{$k}: {$v}";
        }
        $connectTimeout = max(3, (int) env('API_CONNECT_TIMEOUT', 10));
        $reqTimeout = $timeoutOverride !== null && $timeoutOverride > 0 ? $timeoutOverride : $this->timeout;
        $concurrency = max(1, min(20, $concurrency));

        foreach (array_chunk($requests, $concurrency, true) as $batch) {
            RateLimiter::throttle($this->serviceKey);
            $mh = curl_multi_init();
            $handles = [];

            foreach ($batch as $idx => $req) {
                $key = $req['key'] ?? $idx;
                $url = $this->baseUrl . (string) ($req['endpoint'] ?? '');
                if (!empty($req['query'])) {
                    $url .= (str_contains($url, '?') ? '&' : '?') . ltrim((string) $req['query'], '?');
                } elseif (!empty($req['params']) && is_array($req['params'])) {
                    $qs = http_build_query($req['params']);
                    if ($qs !== '') {
                        $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
                    }
                }

                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL            => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS      => 5,
                    CURLOPT_TIMEOUT        => $reqTimeout,
                    CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                    CURLOPT_HTTPHEADER     => $formattedHeaders,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                    CURLOPT_ENCODING       => 'gzip,deflate',
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[] = ['key' => $key, 'ch' => $ch];
            }

            do {
                $status = curl_multi_exec($mh, $active);
                if ($active) {
                    curl_multi_select($mh, 0.5);
                }
            } while ($active && $status === CURLM_OK);

            foreach ($handles as $entry) {
                $key = $entry['key'];
                $ch = $entry['ch'];
                $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlErr = curl_error($ch);
                $body = curl_multi_getcontent($ch);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);

                if ($curlErr !== '') {
                    $results[$key] = ['status' => $statusCode, 'data' => null, 'error' => "cURL error: {$curlErr}"];
                    continue;
                }
                if ($statusCode >= 200 && $statusCode < 300 && is_string($body)) {
                    $decoded = json_decode($body, true);
                    $results[$key] = [
                        'status' => $statusCode,
                        'data'   => (json_last_error() === JSON_ERROR_NONE) ? $decoded : $body,
                        'error'  => (json_last_error() === JSON_ERROR_NONE) ? null : 'Non-JSON response',
                    ];
                } else {
                    $results[$key] = ['status' => $statusCode, 'data' => null, 'error' => "HTTP {$statusCode}"];
                }
            }

            curl_multi_close($mh);
        }

        return $results;
    }
}
