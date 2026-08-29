<?php
declare(strict_types=1);

/**
 * User-Agent & HTTP Request Headers Rotator
 */
class HeaderRotator
{
    /**
     * Modern Desktop Browser User-Agents (Windows / macOS / Linux)
     */
    private const USER_AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:125.0) Gecko/20100101 Firefox/125.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36 Edg/123.0.0.0',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.4; rv:125.0) Gecko/20100101 Firefox/125.0'
    ];

    /**
     * Get a random modern User-Agent string
     *
     * @return string
     */
    public static function getRandomUserAgent(): string
    {
        $index = array_rand(self::USER_AGENTS);
        return self::USER_AGENTS[$index];
    }

    /**
     * Headers tailored for Snapp Express / Market API
     *
     * @param string|null $customUa Optional custom UA
     * @return array<string, string>
     */
    public static function getSnappHeaders(?string $customUa = null): array
    {
        return [
            'User-Agent'      => $customUa ?? self::getRandomUserAgent(),
            'Accept'          => 'application/json, text/plain, */*',
            'Accept-Language'  => 'fa-IR,fa;q=0.9,en;q=0.8',
            'Origin'          => 'https://snapp.market',
            'Referer'         => 'https://snapp.market/',
            'Sec-Fetch-Dest'  => 'empty',
            'Sec-Fetch-Mode'  => 'cors',
            'Sec-Fetch-Site'  => 'same-site',
        ];
    }

    /**
     * Headers tailored for Okala API Gateway
     *
     * @param string|null $customUa Optional custom UA
     * @return array<string, string>
     */
    public static function getOkalaHeaders(?string $customUa = null): array
    {
        return [
            'User-Agent'      => $customUa ?? self::getRandomUserAgent(),
            'Accept'          => 'application/json, text/plain, */*',
            'Accept-Language'  => 'fa-IR,fa;q=0.9,en;q=0.8',
            'Origin'          => 'https://okala.com',
            'Referer'         => 'https://okala.com/',
            'Sec-Fetch-Dest'  => 'empty',
            'Sec-Fetch-Mode'  => 'cors',
            'Sec-Fetch-Site'  => 'cross-site',
        ];
    }
}
