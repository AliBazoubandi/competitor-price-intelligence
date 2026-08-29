<?php
declare(strict_types=1);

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

    public function __construct(string $baseUrl, string $serviceKey = 'default', int $timeout = 10)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->serviceKey = $serviceKey;
        $this->timeout = $timeout;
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

            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER     => $formattedHeaders,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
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
                    'error'  => 'Non-JSON response',
                ];
            }

            if ($statusCode === 429 || $statusCode >= 500) {
                $lastError = "HTTP {$statusCode} Server/RateLimit error";
                continue;
            }

            // Client error (4xx except 429) -> don't retry unnecessarily
            return [
                'status' => $statusCode,
                'data'   => null,
                'error'  => "HTTP {$statusCode} Client Error",
            ];
        }

        return [
            'status' => $statusCode,
            'data'   => null,
            'error'  => $lastError ?? 'Unknown request error',
        ];
    }
}
