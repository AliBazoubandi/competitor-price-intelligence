<?php
declare(strict_types=1);

/**
 * Token-Bucket Rate Limiter & Adaptive Backoff Handler
 */
class RateLimiter
{
    private static array $lastCallTime = [];
    private static array $backoffCount = [];

    /**
     * Throttle requests to a specific service key
     *
     * @param string $serviceKey Identifier for service (e.g. 'snapp', 'okala')
     * @param int $minIntervalMs Minimum interval between requests in milliseconds (default: 350ms)
     * @return void
     */
    public static function throttle(string $serviceKey, int $minIntervalMs = 350): void
    {
        $now = microtime(true);
        if (isset(self::$lastCallTime[$serviceKey])) {
            $elapsedMs = ($now - self::$lastCallTime[$serviceKey]) * 1000;
            if ($elapsedMs < $minIntervalMs) {
                $waitMs = (int) ($minIntervalMs - $elapsedMs);
                // Add minor random jitter (10ms - 50ms)
                $waitMs += random_int(10, 50);
                usleep($waitMs * 1000);
            }
        }
        self::$lastCallTime[$serviceKey] = microtime(true);
    }

    /**
     * Handle backoff upon encountering 429 or 50x error codes
     *
     * @param string $serviceKey
     * @param int $httpStatus
     * @return void
     */
    public static function handleBackoff(string $serviceKey, int $httpStatus): void
    {
        if ($httpStatus === 429 || ($httpStatus >= 500 && $httpStatus <= 504)) {
            $count = self::$backoffCount[$serviceKey] ?? 0;
            $count = min($count + 1, 4); // Max 4 levels
            self::$backoffCount[$serviceKey] = $count;

            // Exponential backoff: 2^count * 500ms + jitter
            $backoffMs = (int) (pow(2, $count) * 500) + random_int(50, 200);
            usleep($backoffMs * 1000);
        } else {
            // Reset backoff on success
            self::$backoffCount[$serviceKey] = 0;
        }
    }
}
