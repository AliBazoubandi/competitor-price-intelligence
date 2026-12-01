<?php
declare(strict_types=1);

require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/SnappExpressAPIClient.php';
require_once __DIR__ . '/JalaliDate.php';

/**
 * BranchDiscoveryService
 *
 * Discovers live competitor branches (Okala store IDs and Snapp Express vendors/coordinates),
 * searches Iranian cities/neighborhoods, validates saved or newly entered branch codes, and
 * proposes healthy alternatives when an existing store ID breaks or changes.
 */
class BranchDiscoveryService
{
    private const SNAPP_PWA_CLIENT_VERSION = '1.404.105';
    private const CACHE_TTL_SECONDS = 86400;

    private static ?string $cachedSnappToken = null;
    private static int $cachedSnappTokenExp = 0;

    /**
     * Fallback coordinates for major Iranian cities if live city catalogs fail
     */
    private const MAJOR_CITIES = [
        ['name' => 'تهران', 'code' => 'Tehran', 'lat' => 35.7150, 'lng' => 51.4050, 'rank' => 1],
        ['name' => 'مشهد', 'code' => 'Mashhad', 'lat' => 36.2970, 'lng' => 59.6060, 'rank' => 2],
        ['name' => 'اصفهان', 'code' => 'Isfahan', 'lat' => 32.6544, 'lng' => 51.6679, 'rank' => 3],
        ['name' => 'شیراز', 'code' => 'Shiraz', 'lat' => 29.5918, 'lng' => 52.5837, 'rank' => 4],
        ['name' => 'تبریز', 'code' => 'Tabriz', 'lat' => 38.0800, 'lng' => 46.2919, 'rank' => 5],
        ['name' => 'کرج', 'code' => 'Karaj', 'lat' => 35.8327, 'lng' => 50.9916, 'rank' => 6],
        ['name' => 'اهواز', 'code' => 'Ahvaz', 'lat' => 31.3203, 'lng' => 48.6693, 'rank' => 7],
        ['name' => 'قم', 'code' => 'Qom', 'lat' => 34.6401, 'lng' => 50.8764, 'rank' => 8],
        ['name' => 'رشت', 'code' => 'Rasht', 'lat' => 37.2808, 'lng' => 49.5832, 'rank' => 9],
        ['name' => 'کرمان', 'code' => 'Kerman', 'lat' => 30.2839, 'lng' => 57.0834, 'rank' => 10],
        ['name' => 'نیشابور', 'code' => 'Nishabur', 'lat' => 36.219112, 'lng' => 58.791851, 'rank' => 11],
        ['name' => 'یزد', 'code' => 'Yazd', 'lat' => 31.8974, 'lng' => 54.3569, 'rank' => 12],
        ['name' => 'ارومیه', 'code' => 'Urmia', 'lat' => 37.5527, 'lng' => 45.0761, 'rank' => 13],
        ['name' => 'کرمانشاه', 'code' => 'Kermanshah', 'lat' => 34.3142, 'lng' => 47.0650, 'rank' => 14],
        ['name' => 'همدان', 'code' => 'Hamadan', 'lat' => 34.7983, 'lng' => 48.5148, 'rank' => 15],
        ['name' => 'ساری', 'code' => 'Sari', 'lat' => 36.5633, 'lng' => 53.0601, 'rank' => 16],
    ];

    private const SNAPP_VENDOR_TYPE_LABELS = [
        'DARK_STORE'  => 'دارک‌استور اسنپ (اسمارت)',
        'SUPER_MALL'  => 'هایپرمارکت',
        'CHAIN_STORE' => 'فروشگاه زنجیره‌ای',
        'CORNER_SHOP' => 'سوپرمارکت',
    ];

    private static function getOkalaBaseUrl(): string
    {
        return rtrim((string) env('OKALA_BASE_URL', 'https://apigateway.okala.com/api'), '/');
    }

    private static function getSnappBaseUrl(): string
    {
        return rtrim((string) env('SNAPP_EXPRESS_BASE_URL', 'https://svc.snapp.market'), '/');
    }

    public static function cleanPersian(string $text): string
    {
        $find = ['ي', 'ك', 'ة', 'أ', 'إ', 'آ', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', "\xE2\x80\x8C"];
        $replace = ['ی', 'ک', 'ه', 'ا', 'ا', 'ا', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', ' '];
        return mb_strtolower(trim(str_replace($find, $replace, $text)));
    }

    private static function resolveCaBundlePath(): ?string
    {
        $candidates = [
            (string) ini_get('curl.cainfo'),
            (string) ini_get('openssl.cafile'),
            dirname(PHP_BINARY) . '/../apache/bin/curl-ca-bundle.crt',
            'C:/xampp/apache/bin/curl-ca-bundle.crt',
        ];
        foreach ($candidates as $path) {
            $path = trim($path);
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    private static function generateUuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private static function buildOkalaHeaders(): array
    {
        $headers = HeaderRotator::getOkalaHeaders();
        $headers['Origin'] = 'https://www.okala.com';
        $headers['Referer'] = 'https://www.okala.com/';
        $headers['source'] = 'okala';
        $headers['ui-version'] = '2.0';
        $headers['x-skip-authorization'] = 'false';

        $formatted = [];
        foreach ($headers as $k => $v) {
            $formatted[] = "{$k}: {$v}";
        }
        return $formatted;
    }

    private static function buildSnappHeaders(?string $token = null): array
    {
        $headers = HeaderRotator::getSnappHeaders();
        $formatted = [];
        foreach ($headers as $k => $v) {
            $formatted[] = "{$k}: {$v}";
        }
        if ($token !== null && $token !== '') {
            $formatted[] = 'Authorization: Bearer ' . $token;
        }
        return $formatted;
    }

    /**
     * Build a configured IPv4-first TLS 1.2 cURL handle for discovery requests.
     *
     * @param array<int, string> $headers
     * @return CurlHandle|false
     */
    private static function createCurlHandle(
        string $url,
        array $headers = [],
        string $method = 'GET',
        ?string $body = null,
        int $timeoutSeconds = 12,
        bool $verifySsl = true
    ) {
        $ch = curl_init($url);
        if ($ch === false) {
            return false;
        }

        $connectTimeout = max(5, (int) env('API_CONNECT_TIMEOUT', 10));
        $caBundle = $verifySsl ? self::resolveCaBundlePath() : null;

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 4,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT        => $timeoutSeconds,
            CURLOPT_ENCODING       => '',
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_SSLVERSION     => CURL_SSLVERSION_TLSv1_2 | CURL_SSLVERSION_MAX_TLSv1_2,
            CURLOPT_SSL_VERIFYPEER => $verifySsl && ($caBundle !== null),
            CURLOPT_SSL_VERIFYHOST => ($verifySsl && $caBundle !== null) ? 2 : 0,
        ];
        if ($verifySsl && $caBundle !== null) {
            $opts[CURLOPT_CAINFO] = $caBundle;
        }
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }
        }

        curl_setopt_array($ch, $opts);
        return $ch;
    }

    /**
     * Parse an executed cURL handle result into our standard JSON response envelope.
     *
     * @return array{http_code: int, data: array<string, mixed>|null, error: string|null, retryable: bool}
     */
    private static function parseCurlOutcome(mixed $raw, int $httpCode, int $errno, string $curlError): array
    {
        if ($errno === 0 && is_string($raw) && $httpCode >= 200 && $httpCode < 300) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return ['http_code' => $httpCode, 'data' => $decoded, 'error' => null, 'retryable' => false];
            }
            return ['http_code' => $httpCode, 'data' => null, 'error' => 'Invalid JSON response', 'retryable' => false];
        }

        $errMsg = $errno !== 0 ? "cURL error {$errno}: {$curlError}" : "HTTP {$httpCode}";
        $retryable = ($errno !== 0) || $httpCode === 429 || $httpCode >= 500;
        return ['http_code' => $httpCode, 'data' => null, 'error' => $errMsg, 'retryable' => $retryable];
    }

    /**
     * Perform an IPv4-first TLS 1.2 JSON HTTP request with retries.
     *
     * @param array<int, string> $headers
     * @return array{http_code: int, data: array<string, mixed>|null, error: string|null}
     */
    private static function requestJson(
        string $url,
        array $headers = [],
        string $method = 'GET',
        ?string $body = null,
        int $maxAttempts = 2,
        int $timeoutSeconds = 12,
        bool $verifySsl = true
    ): array {
        $maxAttempts = max(1, $maxAttempts);
        $last = ['http_code' => 0, 'data' => null, 'error' => 'Request failed'];

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $ch = self::createCurlHandle($url, $headers, $method, $body, $timeoutSeconds, $verifySsl);
            if ($ch === false) {
                return ['http_code' => 0, 'data' => null, 'error' => 'Unable to initialize cURL'];
            }

            $raw = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            $curlError = curl_error($ch);
            curl_close($ch);

            $outcome = self::parseCurlOutcome($raw, $httpCode, $errno, $curlError);
            $last = [
                'http_code' => $outcome['http_code'],
                'data'      => $outcome['data'],
                'error'     => $outcome['error'],
            ];

            if ($outcome['error'] === null || !$outcome['retryable'] || $attempt >= $maxAttempts) {
                break;
            }
            usleep(200000 * $attempt);
        }

        return $last;
    }

    /**
     * Execute multiple independent JSON HTTP requests concurrently via curl_multi with one retry pass.
     *
     * @param array<string|int, array{url: string, headers?: array<int, string>, method?: string, body?: ?string, verifySsl?: bool}> $requests
     * @return array<string|int, array{http_code: int, data: array<string, mixed>|null, error: string|null}>
     */
    private static function requestJsonBatch(array $requests, int $concurrency = 6, int $timeoutSeconds = 12): array
    {
        $results = [];
        if ($requests === []) {
            return $results;
        }

        $runPass = static function (array $passSpecs) use ($concurrency, $timeoutSeconds): array {
            $passOutcomes = [];
            foreach (array_chunk($passSpecs, max(1, $concurrency), true) as $chunk) {
                $mh = curl_multi_init();
                $handles = [];
                foreach ($chunk as $key => $spec) {
                    $ch = self::createCurlHandle(
                        (string) $spec['url'],
                        (array) ($spec['headers'] ?? []),
                        (string) ($spec['method'] ?? 'GET'),
                        $spec['body'] ?? null,
                        $timeoutSeconds,
                        (bool) ($spec['verifySsl'] ?? true)
                    );
                    if ($ch === false) {
                        $passOutcomes[$key] = ['http_code' => 0, 'data' => null, 'error' => 'Unable to initialize cURL', 'retryable' => false];
                        continue;
                    }
                    $handles[$key] = $ch;
                    curl_multi_add_handle($mh, $ch);
                }

                if ($handles !== []) {
                    $running = 0;
                    do {
                        $status = curl_multi_exec($mh, $running);
                        if ($running > 0 && $status === CURLM_OK) {
                            if (curl_multi_select($mh, 0.2) === -1) {
                                usleep(50000);
                            }
                        }
                    } while ($running > 0 && $status === CURLM_OK);

                    foreach ($handles as $key => $ch) {
                        $raw = curl_multi_getcontent($ch);
                        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        $errno = curl_errno($ch);
                        $curlError = curl_error($ch);
                        curl_multi_remove_handle($mh, $ch);
                        curl_close($ch);
                        $passOutcomes[$key] = self::parseCurlOutcome($raw, $httpCode, $errno, $curlError);
                    }
                }

                curl_multi_close($mh);
            }
            return $passOutcomes;
        };

        $firstPass = $runPass($requests);
        $retrySpecs = [];
        foreach ($firstPass as $key => $outcome) {
            if ($outcome['error'] !== null && !empty($outcome['retryable'])) {
                $retrySpecs[$key] = $requests[$key];
            } else {
                $results[$key] = [
                    'http_code' => $outcome['http_code'],
                    'data'      => $outcome['data'],
                    'error'     => $outcome['error'],
                ];
            }
        }

        if ($retrySpecs !== []) {
            usleep(200000);
            $secondPass = $runPass($retrySpecs);
            foreach ($secondPass as $key => $outcome) {
                $results[$key] = [
                    'http_code' => $outcome['http_code'],
                    'data'      => $outcome['data'],
                    'error'     => $outcome['error'],
                ];
            }
        }

        return $results;
    }

    /**
     * Acquire and cache an anonymous PWA Bearer JWT for Snapp Express endpoints.
     */
    public static function getSnappAnonymousToken(bool $forceRefresh = false): ?string
    {
        $now = time();
        if (!$forceRefresh && self::$cachedSnappToken !== null && self::$cachedSnappTokenExp > ($now + 120)) {
            return self::$cachedSnappToken;
        }

        $dataDir = dirname(__DIR__) . '/data';
        $cachePath = $dataDir . '/snapp_anon_token.json';
        if (!$forceRefresh && is_file($cachePath) && is_readable($cachePath)) {
            $cached = json_decode((string) file_get_contents($cachePath), true);
            if (is_array($cached) && !empty($cached['token']) && (int) ($cached['expires_at'] ?? 0) > ($now + 300)) {
                self::$cachedSnappToken = (string) $cached['token'];
                self::$cachedSnappTokenExp = (int) $cached['expires_at'];
                return self::$cachedSnappToken;
            }
        }

        $udid = self::generateUuidV4();
        $url = self::getSnappBaseUrl() . '/oauth2/default/token?' . http_build_query([
            'client'     => 'PWA',
            'deviceType' => 'PWA',
            'appVersion' => self::SNAPP_PWA_CLIENT_VERSION,
            'UDID'       => $udid,
            'lat'        => 35.7150,
            'long'       => 51.4050,
        ]);

        $headers = self::buildSnappHeaders();
        $headers[] = 'Content-Type: application/json';

        $payload = json_encode([
            'data' => [
                'time'          => gmdate('Y-m-d\TH:i:s.000\Z'),
                'device_uid'    => $udid,
                'client_id'     => 'snappfood_pwa',
                'grant_type'    => 'client_credentials',
                'scope'         => 'mobile_v2 mobile_v1 webview',
                'client_secret' => 'snappfood_pwa_secret',
            ],
        ]);

        $res = self::requestJson($url, $headers, 'POST', $payload ?: '{}', 2, 12);
        $token = (string) ($res['data']['data']['access_token'] ?? '');
        if ($token === '') {
            return null;
        }

        $expiresIn = max(1800, (int) ($res['data']['data']['expires_in'] ?? 86400));
        $expiresAt = $now + $expiresIn;

        self::$cachedSnappToken = $token;
        self::$cachedSnappTokenExp = $expiresAt;

        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        @file_put_contents($cachePath, json_encode([
            'token'      => $token,
            'expires_at' => $expiresAt,
            'updated_at' => date('c'),
        ], JSON_UNESCAPED_UNICODE));

        return $token;
    }

    /**
     * Get supported cities with coordinates across Okala and Snapp Express.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getCities(?string $platform = null, bool $forceRefresh = false): array
    {
        $platform = $platform !== null ? strtolower(trim($platform)) : null;
        if (!in_array($platform, ['okala', 'snapp'], true)) {
            $platform = null;
        }

        $dataDir = dirname(__DIR__) . '/data';
        $cachePath = $dataDir . '/discovery_cities_cache.json';
        $merged = null;

        if (!$forceRefresh && is_file($cachePath) && is_readable($cachePath)) {
            $cached = json_decode((string) file_get_contents($cachePath), true);
            if (
                is_array($cached)
                && !empty($cached['cities'])
                && ((time() - (int) ($cached['cached_at'] ?? 0)) < self::CACHE_TTL_SECONDS)
            ) {
                $merged = $cached['cities'];
            }
        }

        if ($merged === null) {
            $byKey = [];
            $rankLookup = [];
            foreach (self::MAJOR_CITIES as $mc) {
                $key = self::cleanPersian($mc['name']);
                $rankLookup[$key] = $mc['rank'];
                $byKey[$key] = [
                    'name'      => $mc['name'],
                    'code'      => $mc['code'],
                    'lat'       => (float) $mc['lat'],
                    'lng'       => (float) $mc['lng'],
                    'rank'      => $mc['rank'],
                    'platforms' => ['okala', 'snapp'],
                ];
            }

            // Live Okala cities
            $okalaVerifySsl = filter_var(env('OKALA_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN);
            $okalaCitiesRes = self::requestJson(
                self::getOkalaBaseUrl() . '/voyager/C/Location/GetCitiesForReact',
                self::buildOkalaHeaders(),
                'GET',
                null,
                2,
                15,
                $okalaVerifySsl
            );
            $okalaCities = $okalaCitiesRes['data']['data'] ?? [];
            $okalaFetched = is_array($okalaCities) && count($okalaCities) > 0;
            if ($okalaFetched) {
                foreach ($okalaCities as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $name = trim((string) ($c['name'] ?? ''));
                    $lat = isset($c['lat']) ? (float) $c['lat'] : 0.0;
                    $lng = isset($c['lng']) ? (float) $c['lng'] : 0.0;
                    if ($name === '' || $lat == 0.0 || $lng == 0.0) {
                        continue;
                    }
                    $key = self::cleanPersian($name);
                    if (!isset($byKey[$key])) {
                        $byKey[$key] = [
                            'name'      => $name,
                            'code'      => '',
                            'lat'       => $lat,
                            'lng'       => $lng,
                            'rank'      => $rankLookup[$key] ?? 500,
                            'platforms' => ['okala'],
                        ];
                    } else {
                        if (!in_array('okala', $byKey[$key]['platforms'], true)) {
                            $byKey[$key]['platforms'][] = 'okala';
                        }
                    }
                }
            }

            // Live Snapp cities
            $snappCitiesRes = self::requestJson(
                self::getSnappBaseUrl() . '/mobile/v2/area/cities?' . http_build_query([
                    'client'     => 'PWA',
                    'deviceType' => 'PWA',
                    'appVersion' => self::SNAPP_PWA_CLIENT_VERSION,
                    'lat'        => 35.7150,
                    'long'       => 51.4050,
                ]),
                self::buildSnappHeaders(),
                'GET',
                null,
                2,
                15
            );
            $snappCities = $snappCitiesRes['data']['data']['cities'] ?? [];
            $snappFetched = is_array($snappCities) && count($snappCities) > 0;
            if ($snappFetched) {
                foreach ($snappCities as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $title = trim((string) ($c['title'] ?? ''));
                    $code = trim((string) ($c['code'] ?? ''));
                    $lat = isset($c['latitude']) ? (float) $c['latitude'] : 0.0;
                    $lng = isset($c['longitude']) ? (float) $c['longitude'] : 0.0;
                    if ($title === '' || $lat == 0.0 || $lng == 0.0) {
                        continue;
                    }
                    $key = self::cleanPersian($title);
                    if (!isset($byKey[$key])) {
                        $byKey[$key] = [
                            'name'      => $title,
                            'code'      => $code,
                            'lat'       => $lat,
                            'lng'       => $lng,
                            'rank'      => $rankLookup[$key] ?? (100 + (int) ($c['rank'] ?? 400)),
                            'platforms' => ['snapp'],
                        ];
                    } else {
                        if ($code !== '' && $byKey[$key]['code'] === '') {
                            $byKey[$key]['code'] = $code;
                        }
                        if (!in_array('snapp', $byKey[$key]['platforms'], true)) {
                            $byKey[$key]['platforms'][] = 'snapp';
                        }
                    }
                }
            }

            $merged = array_values($byKey);
            usort($merged, static function (array $a, array $b): int {
                $rankCmp = ($a['rank'] ?? 999) <=> ($b['rank'] ?? 999);
                if ($rankCmp !== 0) {
                    return $rankCmp;
                }
                return strcmp((string) $a['name'], (string) $b['name']);
            });

            if ($okalaFetched || $snappFetched) {
                if (!is_dir($dataDir)) {
                    @mkdir($dataDir, 0775, true);
                }
                @file_put_contents($cachePath, json_encode([
                    'cached_at' => time(),
                    'cities'    => $merged,
                ], JSON_UNESCAPED_UNICODE));
            }
        }

        if ($platform === null) {
            return $merged;
        }

        return array_values(array_filter(
            $merged,
            static fn (array $city): bool => in_array($platform, (array) ($city['platforms'] ?? []), true)
        ));
    }

    /**
     * Resolve a Persian or English city name to coordinates.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveCityCoordinates(string $cityInput, ?string $platform = null): ?array
    {
        $needle = self::cleanPersian($cityInput);
        if ($needle === '') {
            return null;
        }

        // Handle "تهران (مرکز)" -> "تهران"
        $baseNeedle = trim((string) preg_replace('/\s*\(.*?\)\s*/u', ' ', $needle));

        $cities = self::getCities($platform);
        foreach ($cities as $c) {
            $nameClean = self::cleanPersian((string) ($c['name'] ?? ''));
            $codeClean = self::cleanPersian((string) ($c['code'] ?? ''));
            if ($nameClean === $needle || $codeClean === $needle || ($baseNeedle !== '' && ($nameClean === $baseNeedle || $codeClean === $baseNeedle))) {
                return $c;
            }
        }

        // Prefix/substring match
        foreach ($cities as $c) {
            $nameClean = self::cleanPersian((string) ($c['name'] ?? ''));
            $codeClean = self::cleanPersian((string) ($c['code'] ?? ''));
            if (($nameClean !== '' && (str_contains($needle, $nameClean) || str_contains($nameClean, $needle)))
                || ($codeClean !== '' && $baseNeedle !== '' && str_contains($codeClean, $baseNeedle))) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Search neighborhoods, streets, or landmarks via Okala's public geocoder.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchPlaces(string $query, string $cityName = ''): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $verifySsl = filter_var(env('OKALA_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN);
        $params = [
            'area'           => trim($cityName),
            'query'          => $query,
            'restrictToArea' => 'false',
        ];
        $url = self::getOkalaBaseUrl() . '/mapleap/v1/providers/place-search?' . http_build_query($params);
        $res = self::requestJson($url, self::buildOkalaHeaders(), 'GET', null, 2, 12, $verifySsl);

        $items = $res['data']['data']['items'] ?? [];
        if (!is_array($items)) {
            return [];
        }

        $places = [];
        foreach (array_slice($items, 0, 12) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $loc = $item['location'] ?? [];
            $lat = isset($loc['latitude']) ? (float) $loc['latitude'] : 0.0;
            $lng = isset($loc['longitude']) ? (float) $loc['longitude'] : 0.0;
            if ($lat == 0.0 || $lng == 0.0) {
                continue;
            }
            $compCity = trim((string) ($item['components']['city'] ?? $cityName));
            $places[] = [
                'title'   => trim((string) ($item['title'] ?? $query)),
                'address' => trim((string) ($item['formattedAddress'] ?? '')),
                'city'    => $compCity !== '' ? $compCity : $cityName,
                'lat'     => $lat,
                'lng'     => $lng,
            ];
        }

        return $places;
    }

    private static function isOkalaGroceryCategory(string $categoryName, string $storeName = ''): bool
    {
        $combined = self::cleanPersian($categoryName . ' ' . $storeName);
        if ($combined === '') {
            return true;
        }
        foreach (['نانوا', 'بربری', 'سنگک', 'تافتون', 'لواش', 'سوپرمیوه', 'میوه', 'قصاب', 'پروتئین', 'مرغ', 'ماهی', 'شیرینی', 'قنادی', 'عطاری', 'گل', 'کافه', 'دارو'] as $nonGrocery) {
            if (str_contains($combined, $nonGrocery)) {
                return false;
            }
        }
        foreach (['افق کوروش', 'هایپر فمیلی', 'هایپرفامیلی', 'اپک', 'گندم', 'سوپرمارکت', 'هایپرمارکت', 'مارکت', 'یاران دریان', 'جانبو', 'رفاه', 'دیلی', 'سحرخیز'] as $grocery) {
            if (str_contains($combined, $grocery)) {
                return true;
            }
        }
        return true;
    }

    private static function formatOkalaDisplayName(string $storeType, string $storeName): string
    {
        $storeType = trim($storeType);
        $storeName = trim($storeName);
        if ($storeName === '') {
            return $storeType !== '' ? $storeType : 'فروشگاه اکالا';
        }
        if ($storeType === '') {
            return $storeName;
        }
        $cleanType = self::cleanPersian($storeType);
        $cleanName = self::cleanPersian($storeName);
        if (str_contains($cleanName, $cleanType)) {
            return $storeName;
        }
        return "{$storeType} — {$storeName}";
    }

    /**
     * Build request spec for Okala nearby stores endpoint.
     *
     * @return array<string, mixed>
     */
    private static function buildOkalaNearbySpec(float $lat, float $lng): array
    {
        $verifySsl = filter_var(env('OKALA_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN);
        return [
            'url'       => self::getOkalaBaseUrl() . '/opex/v4/stores/nearby?' . http_build_query([
                'latitude'  => $lat,
                'longitude' => $lng,
            ]),
            'headers'   => self::buildOkalaHeaders(),
            'verifySsl' => $verifySsl,
        ];
    }

    /**
     * Parse raw Okala nearby stores HTTP outcome into sorted normalized store list.
     *
     * @param array<string, mixed> $res
     * @return array{stores: array<int, array<string, mixed>>, error: string|null}
     */
    private static function parseOkalaStoresResponse(array $res, float $lat, float $lng, string $cityName, bool $groceryOnly): array
    {
        if (($res['error'] ?? null) !== null || !is_array($res['data'] ?? null)) {
            return ['stores' => [], 'error' => 'خطا در دریافت لیست شعب اکالا: ' . ($res['error'] ?? 'نامشخص')];
        }

        $payload = $res['data'];
        if (($payload['success'] ?? true) === false) {
            return ['stores' => [], 'error' => (string) ($payload['errorMessage'] ?? 'خطای وب‌سرویس اکالا')];
        }

        $rawStores = $payload['data']['stores'] ?? [];
        if (!is_array($rawStores)) {
            return ['stores' => [], 'error' => null];
        }

        $normalized = [];
        $seenIds = [];
        foreach ($rawStores as $s) {
            if (!is_array($s)) {
                continue;
            }
            $storeId = trim((string) ($s['storeId'] ?? ''));
            if ($storeId === '' || isset($seenIds[$storeId])) {
                continue;
            }
            $seenIds[$storeId] = true;

            $rawName = trim((string) ($s['storeName'] ?? ''));
            $storeType = trim((string) ($s['storeType'] ?? $s['storeCategoryName'] ?? ''));
            $isGrocery = self::isOkalaGroceryCategory($storeType, $rawName);
            if ($groceryOnly && !$isGrocery) {
                continue;
            }

            $storeTypeId = (int) ($s['storeTypeId'] ?? 0);
            $normalized[] = [
                'platform'          => 'okala',
                'store_id'          => $storeId,
                'name'              => self::formatOkalaDisplayName($storeType, $rawName),
                'raw_store_name'    => $rawName,
                'store_type'        => $storeType !== '' ? $storeType : 'فروشگاه',
                'store_type_id'     => $storeTypeId,
                'store_category_id' => (int) ($s['storeCategoryId'] ?? 0),
                'city'              => $cityName !== '' ? $cityName : 'عمومی',
                'area'              => '',
                'latitude'          => round($lat, 7),
                'longitude'         => round($lng, 7),
                'distance_km'       => isset($s['distance']) ? round((float) $s['distance'], 2) : null,
                'rate'              => isset($s['rate']) ? round((float) $s['rate'], 1) : null,
                'csat_count'        => (int) ($s['csatCount'] ?? 0),
                'eta'               => (string) ($s['onDemandEta'] ?? ($s['earliestSlot']['caption'] ?? '')),
                'is_grocery'        => $isGrocery,
                'is_priority_chain' => in_array($storeTypeId, [1, 2, 9, 12], true) || $isGrocery,
                'logo'              => isset($s['logo']) ? (string) $s['logo'] : null,
                'is_active_remote'  => isset($s['isActive']) ? (bool) $s['isActive'] : true,
            ];
        }

        usort($normalized, static function (array $a, array $b): int {
            $gCmp = ((int) $b['is_grocery']) <=> ((int) $a['is_grocery']);
            if ($gCmp !== 0) {
                return $gCmp;
            }
            $chainScore = static function (array $item): int {
                $cat = (int) ($item['store_type_id'] ?? 0);
                if ($cat === 2) return 4;
                if ($cat === 1) return 3;
                if ($cat === 9 || $cat === 12) return 2;
                return 1;
            };
            $cCmp = $chainScore($b) <=> $chainScore($a);
            if ($cCmp !== 0) {
                return $cCmp;
            }
            return ($a['distance_km'] ?? 999.0) <=> ($b['distance_km'] ?? 999.0);
        });

        return ['stores' => $normalized, 'error' => null];
    }

    /**
     * Discover nearby Okala branches at coordinates.
     *
     * @return array{stores: array<int, array<string, mixed>>, error: string|null}
     */
    public static function discoverOkalaStores(float $lat, float $lng, string $cityName = '', bool $groceryOnly = false): array
    {
        $spec = self::buildOkalaNearbySpec($lat, $lng);
        $res = self::requestJson($spec['url'], $spec['headers'], 'GET', null, 2, 15, (bool) $spec['verifySsl']);
        return self::parseOkalaStoresResponse($res, $lat, $lng, $cityName, $groceryOnly);
    }

    private static function isSnappGroceryVendor(string $vendorType, string $title): bool
    {
        if (in_array($vendorType, ['DARK_STORE', 'SUPER_MALL', 'CHAIN_STORE'], true)) {
            return true;
        }
        $clean = self::cleanPersian($title);
        if (str_contains($clean, 'کالای دیجیتال') || str_contains($clean, 'نانوا') || str_contains($clean, 'داروخانه') || str_contains($clean, 'پت شاپ')) {
            return false;
        }
        return true;
    }

    /**
     * Build request spec for Snapp Express nearby vendors endpoint.
     *
     * @return array<string, mixed>
     */
    private static function buildSnappNearbySpec(float $lat, float $lng, int $pageSize = 24, ?string $token = null): array
    {
        return [
            'url' => self::getSnappBaseUrl() . '/express-vendor/general/vendors-list?' . http_build_query([
                'page'                            => 0,
                'page_size'                       => max(6, min(36, $pageSize)),
                'is_home'                         => 'false',
                'page_type'                       => 'vendor_list',
                'extra-filter[vendor_collection]' => -1,
                'client'                          => 'PWA',
                'deviceType'                      => 'PWA',
                'appVersion'                      => self::SNAPP_PWA_CLIENT_VERSION,
                'UDID'                            => self::generateUuidV4(),
                'lat'                             => $lat,
                'long'                            => $lng,
            ]),
            'headers'   => self::buildSnappHeaders($token),
            'verifySsl' => true,
        ];
    }

    /**
     * Parse raw Snapp vendors-list outcome into normalized list.
     *
     * @param array<string, mixed> $res
     * @return array{stores: array<int, array<string, mixed>>, total_count: int, error: string|null}
     */
    private static function parseSnappVendorsResponse(array $res, float $lat, float $lng, string $cityName, bool $groceryOnly): array
    {
        if (($res['error'] ?? null) !== null || !is_array($res['data'] ?? null)) {
            return [
                'stores'      => [],
                'total_count' => 0,
                'error'       => 'خطا در دریافت لیست شعب اسنپ: ' . ($res['error'] ?? 'نامشخص'),
            ];
        }

        $totalCount = (int) ($res['data']['data']['count'] ?? 0);
        $finalResult = $res['data']['data']['finalResult'] ?? [];
        if (!is_array($finalResult)) {
            return ['stores' => [], 'total_count' => $totalCount, 'error' => null];
        }

        $stores = [];
        $seenCodes = [];
        foreach ($finalResult as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $d = (isset($entry['data']) && is_array($entry['data'])) ? $entry['data'] : $entry;
            $code = trim((string) ($d['code'] ?? ''));
            $title = trim((string) ($d['title'] ?? ''));
            if ($code === '' || $title === '' || isset($seenCodes[$code])) {
                continue;
            }
            $seenCodes[$code] = true;

            $vendorType = strtoupper(trim((string) ($d['vendor_type'] ?? 'CORNER_SHOP')));
            $isGrocery = self::isSnappGroceryVendor($vendorType, $title);
            if ($groceryOnly && !$isGrocery) {
                continue;
            }

            $vLat = isset($d['lat']) ? (float) $d['lat'] : $lat;
            $vLng = isset($d['long']) ? (float) $d['long'] : $lng;
            $vCity = trim((string) ($d['city'] ?? ''));
            $vArea = trim((string) ($d['area'] ?? ''));
            if ($vArea === 'FIXME') {
                $vArea = '';
            }
            $typeLabel = self::SNAPP_VENDOR_TYPE_LABELS[$vendorType] ?? $vendorType;

            $stores[] = [
                'platform'          => 'snapp',
                'store_id'          => $code,
                'vendor_numeric_id' => isset($d['id']) ? (int) $d['id'] : null,
                'name'              => $title,
                'store_type'        => $typeLabel,
                'vendor_type'       => $vendorType,
                'city'              => $vCity !== '' ? $vCity : ($cityName !== '' ? $cityName : 'عمومی'),
                'area'              => $vArea,
                'latitude'          => round($vLat, 7),
                'longitude'         => round($vLng, 7),
                'distance_km'       => null,
                'rate'              => isset($d['rate']) ? round((float) $d['rate'], 1) : null,
                'eta'               => isset($d['deliveryTime']) ? ((int) $d['deliveryTime'] . ' دقیقه') : '',
                'is_grocery'        => $isGrocery,
                'is_open'           => (bool) ($d['isOpen'] ?? true),
                'logo'              => isset($d['logo']) ? (string) $d['logo'] : null,
                'is_active_remote'  => strtoupper((string) ($d['status'] ?? 'ACTIVE')) === 'ACTIVE',
            ];
        }

        usort($stores, static function (array $a, array $b): int {
            $gCmp = ((int) $b['is_grocery']) <=> ((int) $a['is_grocery']);
            if ($gCmp !== 0) {
                return $gCmp;
            }
            $typeRank = static function (string $t): int {
                return match ($t) {
                    'DARK_STORE'  => 4,
                    'SUPER_MALL'  => 3,
                    'CHAIN_STORE' => 2,
                    default       => 1,
                };
            };
            $tCmp = $typeRank((string) ($b['vendor_type'] ?? '')) <=> $typeRank((string) ($a['vendor_type'] ?? ''));
            if ($tCmp !== 0) {
                return $tCmp;
            }
            return ($b['rate'] ?? 0.0) <=> ($a['rate'] ?? 0.0);
        });

        return [
            'stores'      => $stores,
            'total_count' => $totalCount > 0 ? $totalCount : count($stores),
            'error'       => null,
        ];
    }

    /**
     * Discover nearby Snapp Express vendors/stores at coordinates.
     *
     * @return array{stores: array<int, array<string, mixed>>, total_count: int, error: string|null}
     */
    public static function discoverSnappVendors(
        float $lat,
        float $lng,
        string $cityName = '',
        bool $groceryOnly = false,
        int $pageSize = 24
    ): array {
        $token = self::getSnappAnonymousToken();
        $spec = self::buildSnappNearbySpec($lat, $lng, $pageSize, $token);
        $res = self::requestJson($spec['url'], $spec['headers'], 'GET', null, 2, 15);
        if ($res['http_code'] === 401 && $token !== null) {
            $token = self::getSnappAnonymousToken(true);
            $res = self::requestJson($spec['url'], self::buildSnappHeaders($token), 'GET', null, 1, 15);
        }

        return self::parseSnappVendorsResponse($res, $lat, $lng, $cityName, $groceryOnly);
    }

    /**
     * Build request spec for Okala category availability probe.
     *
     * @return array<string, mixed>
     */
    private static function buildOkalaCategoriesSpec(string $storeId): array
    {
        $verifySsl = filter_var(env('OKALA_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN);
        return [
            'url'       => self::getOkalaBaseUrl() . '/unicorn/v3/categories/nearby?' . http_build_query([
                'sId' => trim($storeId),
                'ch'  => 'false',
            ]),
            'headers'   => self::buildOkalaHeaders(),
            'verifySsl' => $verifySsl,
        ];
    }

    /**
     * Parse raw Okala category probe response.
     *
     * @param array<string, mixed> $res
     * @return array{ok: bool, categories_count: int, error: string|null}
     */
    private static function parseOkalaCategoriesResponse(array $res): array
    {
        if (($res['error'] ?? null) !== null || !is_array($res['data'] ?? null)) {
            return ['ok' => false, 'categories_count' => 0, 'error' => (string) ($res['error'] ?? 'خطای ارتباط با اکالا')];
        }

        if (($res['data']['success'] ?? true) === false) {
            return [
                'ok'               => false,
                'categories_count' => 0,
                'error'            => (string) ($res['data']['errorMessage'] ?? 'اکالا کد فروشگاه را نپذیرفت'),
            ];
        }

        $categories = $res['data']['data']['categories'] ?? [];
        $count = is_array($categories) ? count($categories) : 0;
        return [
            'ok'               => $count > 0,
            'categories_count' => $count,
            'error'            => $count > 0 ? null : 'هیچ دسته‌بندی فعالی برای این فروشگاه برنگشت',
        ];
    }

    /**
     * Quick check against Okala's /unicorn/v3/categories/nearby endpoint used for catalog harvesting.
     *
     * @return array{ok: bool, categories_count: int, error: string|null}
     */
    public static function probeOkalaStoreCategories(string $storeId): array
    {
        $storeId = trim($storeId);
        if ($storeId === '') {
            return ['ok' => false, 'categories_count' => 0, 'error' => 'کد فروشگاه خالی است'];
        }

        $spec = self::buildOkalaCategoriesSpec($storeId);
        $res = self::requestJson($spec['url'], $spec['headers'], 'GET', null, 2, 15, (bool) $spec['verifySsl']);
        return self::parseOkalaCategoriesResponse($res);
    }

    /**
     * Build request spec for Okala single store details endpoint.
     *
     * @return array<string, mixed>
     */
    private static function buildOkalaDetailsSpec(string $storeId, float $probeLat, float $probeLng): array
    {
        $verifySsl = filter_var(env('OKALA_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN);
        return [
            'url'       => self::getOkalaBaseUrl() . '/opex/v2/stores/details?' . http_build_query([
                'Latitude'                   => $probeLat,
                'longitude'                  => $probeLng,
                'StoreId'                    => $storeId,
                'IncludeAlternativeBranches' => 'true',
            ]),
            'headers'   => self::buildOkalaHeaders(),
            'verifySsl' => $verifySsl,
        ];
    }

    /**
     * Build Okala store validation verdict from already-fetched details & category responses.
     *
     * @param array<string, mixed> $detailsRes
     * @param array<string, mixed> $catRes
     * @return array<string, mixed>
     */
    private static function buildOkalaValidationResult(
        string $storeId,
        ?array $detailsRes,
        ?array $catRes,
        string $cityHint = ''
    ): array {
        $detailsData = (is_array($detailsRes) && is_array($detailsRes['data']['data'] ?? null))
            ? $detailsRes['data']['data']
            : null;
        $catCheck = is_array($catRes)
            ? self::parseOkalaCategoriesResponse($catRes)
            : ['ok' => false, 'categories_count' => 0, 'error' => 'خطا در بررسی دسته‌بندی'];

        $rawStoreName = $detailsData !== null ? trim((string) ($detailsData['storeName'] ?? '')) : '';
        $storeType = $detailsData !== null ? trim((string) ($detailsData['storeType'] ?? $detailsData['storeCategoryName'] ?? '')) : '';
        $storeLat = ($detailsData !== null && isset($detailsData['storeLat']) && $detailsData['storeLat'] !== null)
            ? round((float) $detailsData['storeLat'], 7)
            : null;
        $storeLng = ($detailsData !== null && isset($detailsData['storeLng']) && $detailsData['storeLng'] !== null)
            ? round((float) $detailsData['storeLng'], 7)
            : null;
        $detailsStatus = $detailsData !== null ? trim((string) ($detailsData['storeStatusMessage'] ?? '')) : '';

        $existsByDetails = ($rawStoreName !== '') && !str_contains($detailsStatus, 'یافت نشد');
        $canHarvest = $catCheck['ok'] && $catCheck['categories_count'] > 0;
        $isValid = $canHarvest || $existsByDetails;

        $detectedName = $existsByDetails
            ? self::formatOkalaDisplayName($storeType, $rawStoreName)
            : '';

        if (!$isValid) {
            $statusMsg = $detailsStatus !== ''
                ? $detailsStatus
                : ($catCheck['error'] ?? 'کد فروشگاه در اکالا یافت نشد یا منقضی شده است.');
        } elseif ($canHarvest) {
            $statusMsg = sprintf(
                'کد معتبر است (%s — %s دسته‌بندی قابل همگام‌سازی)',
                $detectedName !== '' ? $detectedName : "کد {$storeId}",
                JalaliDate::toPersianDigits((string) $catCheck['categories_count'])
            );
        } else {
            $statusMsg = 'فروشگاه در اکالا شناسایی شد اما دسته‌بندی فعالی برای همگام‌سازی برنگرداند.';
        }

        return [
            'valid'               => $isValid,
            'can_harvest'         => $canHarvest,
            'platform'            => 'okala',
            'store_id'            => $storeId,
            'detected_name'       => $detectedName,
            'raw_store_name'      => $rawStoreName,
            'store_type'          => $storeType !== '' ? $storeType : 'فروشگاه اکالا',
            'city'                => $cityHint !== '' ? $cityHint : 'عمومی',
            'latitude'            => $storeLat,
            'longitude'           => $storeLng,
            'categories_count'    => $catCheck['categories_count'],
            'rate'                => isset($detailsData['rate']) ? round((float) $detailsData['rate'], 1) : null,
            'status_message'      => $statusMsg,
            'raw_alternative_br'  => $detailsData['alternativeBranches'] ?? [],
        ];
    }

    /**
     * Validate an Okala Store ID (metadata + category availability) and fetch alternatives.
     *
     * @return array<string, mixed>
     */
    public static function validateOkalaStoreCode(
        string $storeId,
        ?float $lat = null,
        ?float $lng = null,
        string $cityHint = '',
        bool $withAlternatives = true
    ): array {
        $storeId = trim($storeId);
        if ($storeId === '') {
            return [
                'valid'            => false,
                'platform'         => 'okala',
                'store_id'         => '',
                'status_message'   => 'شناسه فروشگاه اکالا الزامی است.',
                'categories_count' => 0,
                'alternatives'     => [],
            ];
        }

        $probeLat = $lat;
        $probeLng = $lng;
        if ($probeLat === null || $probeLng === null) {
            $resolvedCity = $cityHint !== '' ? self::resolveCityCoordinates($cityHint, 'okala') : null;
            $probeLat = $resolvedCity['lat'] ?? 35.7150;
            $probeLng = $resolvedCity['lng'] ?? 51.4050;
        }

        $batchRes = self::requestJsonBatch([
            'details' => self::buildOkalaDetailsSpec($storeId, (float) $probeLat, (float) $probeLng),
            'cats'    => self::buildOkalaCategoriesSpec($storeId),
        ], 2, 14);

        $val = self::buildOkalaValidationResult($storeId, $batchRes['details'] ?? null, $batchRes['cats'] ?? null, $cityHint);
        $rawAlts = is_array($val['raw_alternative_br'] ?? null) ? $val['raw_alternative_br'] : [];
        unset($val['raw_alternative_br']);

        $alternatives = [];
        if ($withAlternatives) {
            $seenAlt = [$storeId => true];
            $storeLat = $val['latitude'];
            $storeLng = $val['longitude'];

            foreach ($rawAlts as $alt) {
                if (!is_array($alt)) {
                    continue;
                }
                $altId = trim((string) ($alt['storeId'] ?? ''));
                if ($altId === '' || isset($seenAlt[$altId])) {
                    continue;
                }
                $seenAlt[$altId] = true;
                $altName = trim((string) ($alt['storeName'] ?? ''));
                $altType = trim((string) ($alt['storeType'] ?? $alt['storeCategoryName'] ?? 'افق کوروش'));
                $alternatives[] = [
                    'platform'    => 'okala',
                    'store_id'    => $altId,
                    'name'        => self::formatOkalaDisplayName($altType, $altName),
                    'store_type'  => $altType,
                    'city'        => $cityHint !== '' ? $cityHint : 'عمومی',
                    'latitude'    => $storeLat ?? $probeLat,
                    'longitude'   => $storeLng ?? $probeLng,
                    'distance_km' => isset($alt['distance']) ? round((float) $alt['distance'], 2) : null,
                    'rate'        => isset($alt['rate']) ? round((float) $alt['rate'], 1) : null,
                    'is_grocery'  => true,
                ];
            }

            $searchLat = (float) ($storeLat ?? $probeLat);
            $searchLng = (float) ($storeLng ?? $probeLng);
            $nearby = self::discoverOkalaStores($searchLat, $searchLng, $cityHint, true);
            foreach ($nearby['stores'] as $st) {
                $altId = (string) ($st['store_id'] ?? '');
                if ($altId === '' || isset($seenAlt[$altId])) {
                    continue;
                }
                $seenAlt[$altId] = true;
                $alternatives[] = $st;
                if (count($alternatives) >= 12) {
                    break;
                }
            }
        }

        $val['alternatives'] = $alternatives;
        return $val;
    }

    /**
     * Validate a Snapp Express vendor code and/or coordinates and discover nearby vendors.
     *
     * @return array<string, mixed>
     */
    public static function validateSnappBranch(
        ?string $vendorCode = null,
        ?float $lat = null,
        ?float $lng = null,
        string $cityHint = '',
        bool $withAlternatives = true
    ): array {
        $vendorCode = $vendorCode !== null ? trim($vendorCode) : '';
        $probeLat = $lat;
        $probeLng = $lng;

        if ($probeLat === null || $probeLng === null) {
            $resolvedCity = $cityHint !== '' ? self::resolveCityCoordinates($cityHint, 'snapp') : null;
            $probeLat = $resolvedCity['lat'] ?? 35.7150;
            $probeLng = $resolvedCity['lng'] ?? 51.4050;
        }

        $vendorValid = null;
        $detectedName = '';
        $detectedCity = $cityHint;
        $detectedArea = '';
        $detectedAddress = '';
        $vendorType = '';
        $isOpen = null;
        $codeMessage = '';

        if ($vendorCode !== '') {
            $token = self::getSnappAnonymousToken();
            $vendorUrl = self::getSnappBaseUrl() . '/express-home/vendor/' . rawurlencode($vendorCode) . '?' . http_build_query([
                'variable'     => $vendorCode,
                'pro_discount' => 0,
                'client'       => 'PWA',
                'deviceType'   => 'PWA',
                'appVersion'   => self::SNAPP_PWA_CLIENT_VERSION,
                'UDID'         => self::generateUuidV4(),
                'lat'          => $probeLat,
                'long'         => $probeLng,
            ]);

            $res = self::requestJson($vendorUrl, self::buildSnappHeaders($token), 'GET', null, 2, 15);
            if ($res['http_code'] === 401 && $token !== null) {
                $token = self::getSnappAnonymousToken(true);
                $res = self::requestJson($vendorUrl, self::buildSnappHeaders($token), 'GET', null, 1, 15);
            }

            $vi = $res['data']['vendorInfo'] ?? $res['data']['data']['vendorInfo'] ?? null;
            if (is_array($vi) && !empty($vi['title'])) {
                $statusStr = strtoupper(trim((string) ($vi['status'] ?? 'ACTIVE')));
                $vendorValid = ($statusStr === 'ACTIVE');
                $detectedName = trim((string) $vi['title']);
                $detectedCity = trim((string) ($vi['city'] ?? $detectedCity));
                $detectedArea = trim((string) ($vi['area'] ?? ''));
                if ($detectedArea === 'FIXME') {
                    $detectedArea = '';
                }
                $detectedAddress = trim((string) ($vi['address'] ?? ''));
                $rawType = strtoupper(trim((string) ($vi['vendor_type'] ?? 'CORNER_SHOP')));
                $vendorType = self::SNAPP_VENDOR_TYPE_LABELS[$rawType] ?? $rawType;
                $isOpen = (bool) ($vi['isOpen'] ?? true);

                if (isset($vi['location']['lat'], $vi['location']['lon'])) {
                    $probeLat = round((float) $vi['location']['lat'], 7);
                    $probeLng = round((float) $vi['location']['lon'], 7);
                }

                $codeMessage = $vendorValid
                    ? "کد وندور «{$vendorCode}» معتبر و فعال است ({$detectedName})"
                    : "وضعیت وندور «{$vendorCode}» در اسنپ غیرفعال است ({$statusStr})";
            } else {
                $vendorValid = false;
                $codeMessage = "کد وندور «{$vendorCode}» در اسنپ اکسپرس یافت نشد (HTTP {$res['http_code']}).";
            }
        }

        $nearbyRes = self::discoverSnappVendors($probeLat, $probeLng, $detectedCity, true, 18);
        $nearbyStores = $nearbyRes['stores'];
        $nearbyCount = $nearbyRes['total_count'];

        $alternatives = [];
        if ($withAlternatives) {
            foreach ($nearbyStores as $st) {
                if ($vendorCode !== '' && ($st['store_id'] ?? '') === $vendorCode) {
                    continue;
                }
                $alternatives[] = $st;
                if (count($alternatives) >= 12) {
                    break;
                }
            }
        }

        $isValid = $vendorCode !== '' ? (bool) $vendorValid : ($nearbyCount > 0);
        if ($vendorCode === '') {
            $countFa = JalaliDate::toPersianDigits((string) $nearbyCount);
            $codeMessage = $nearbyCount > 0
                ? "مختصات معتبر است — {$countFa} فروشگاه فعال اسنپ اکسپرس در این محدوده یافت شد"
                : 'هیچ فروشگاه فعال اسنپ اکسپرس در این مختصات یافت نشد.';
        }

        return [
            'valid'                => $isValid,
            'platform'             => 'snapp',
            'store_id'             => $vendorCode !== '' ? $vendorCode : null,
            'detected_name'        => $detectedName,
            'store_type'           => $vendorType,
            'city'                 => $detectedCity !== '' ? $detectedCity : 'عمومی',
            'area'                 => $detectedArea,
            'address'              => $detectedAddress,
            'latitude'             => round($probeLat, 7),
            'longitude'            => round($probeLng, 7),
            'is_open'              => $isOpen,
            'nearby_vendors_count' => $nearbyCount,
            'status_message'       => $codeMessage,
            'alternatives'         => $alternatives,
        ];
    }

    /**
     * Annotate discovered branches with duplicate status against existing competitor_shops rows.
     *
     * @param array<int, array<string, mixed>> $discovered
     * @param array<int, array<string, mixed>> $existingShops
     * @return array<int, array<string, mixed>>
     */
    public static function annotateExistingStatus(array $discovered, array $existingShops): array
    {
        $byPlatformCode = [];
        $snappCoordIndex = [];

        foreach ($existingShops as $shop) {
            $plat = (string) ($shop['platform'] ?? '');
            $sId = trim((string) ($shop['store_id'] ?? ''));
            if ($sId !== '') {
                $byPlatformCode[$plat . ':' . mb_strtolower($sId)] = $shop;
            }
            if ($plat === 'snapp' && $shop['latitude'] !== null && $shop['longitude'] !== null) {
                $snappCoordIndex[] = $shop;
            }
        }

        foreach ($discovered as &$item) {
            $plat = (string) ($item['platform'] ?? '');
            $sId = trim((string) ($item['store_id'] ?? ''));
            $matchedShop = null;

            if ($sId !== '' && isset($byPlatformCode[$plat . ':' . mb_strtolower($sId)])) {
                $matchedShop = $byPlatformCode[$plat . ':' . mb_strtolower($sId)];
            } elseif ($plat === 'snapp' && isset($item['latitude'], $item['longitude'])) {
                foreach ($snappCoordIndex as $existing) {
                    $dLat = abs((float) $existing['latitude'] - (float) $item['latitude']);
                    $dLng = abs((float) $existing['longitude'] - (float) $item['longitude']);
                    if ($dLat < 0.0005 && $dLng < 0.0005) {
                        $matchedShop = $existing;
                        break;
                    }
                }
            }

            $item['already_added'] = ($matchedShop !== null);
            $item['existing_shop_id'] = $matchedShop !== null ? (int) $matchedShop['id'] : null;
            $item['existing_shop_name'] = $matchedShop !== null ? (string) $matchedShop['name'] : null;
        }
        unset($item);

        return $discovered;
    }

    /**
     * Automatically recommend active branches across key cities, prioritizing cities with missing or broken coverage.
     *
     * @return array<string, mixed>
     */
    public static function autoDiscoverRecommended(
        array $existingShops,
        string $platform = 'all',
        int $limitPerPlatform = 12,
        bool $groceryOnly = true
    ): array {
        $platform = strtolower(trim($platform));
        if (!in_array($platform, ['okala', 'snapp', 'all'], true)) {
            $platform = 'all';
        }

        // Prioritize cities that have inactive/missing Okala coverage first, then major cities
        $cityQueue = ['تهران', 'اصفهان', 'مشهد', 'شیراز', 'تبریز', 'کرج'];
        $priorityFirst = [];
        foreach ($existingShops as $shop) {
            if (($shop['platform'] ?? '') === 'okala' && empty($shop['is_active'])) {
                $cName = trim((string) ($shop['city'] ?? ''));
                if ($cName !== '' && !in_array($cName, $priorityFirst, true)) {
                    $priorityFirst[] = $cName;
                }
            }
        }
        $orderedCities = array_values(array_unique(array_merge($priorityFirst, $cityQueue)));
        $targetCities = array_slice($orderedCities, 0, 5);

        $cityCoords = [];
        $citiesScanned = [];
        $nearbySpecs = [];
        $snappToken = ($platform === 'all' || $platform === 'snapp') ? self::getSnappAnonymousToken() : null;

        foreach ($targetCities as $idx => $cityName) {
            $coord = self::resolveCityCoordinates($cityName);
            if ($coord === null) {
                continue;
            }
            $citiesScanned[] = $coord['name'];
            $cityCoords[$idx] = $coord;
            $lat = (float) $coord['lat'];
            $lng = (float) $coord['lng'];

            if ($platform === 'all' || $platform === 'okala') {
                $nearbySpecs["ok:{$idx}"] = self::buildOkalaNearbySpec($lat, $lng);
            }
            if ($platform === 'all' || $platform === 'snapp') {
                $nearbySpecs["sn:{$idx}"] = self::buildSnappNearbySpec($lat, $lng, 12, $snappToken);
            }
        }

        $batchResponses = self::requestJsonBatch($nearbySpecs, 6, 12);

        $okalaBuckets = [];
        $snappBuckets = [];
        $warnings = [];

        foreach ($cityCoords as $idx => $coord) {
            $lat = (float) $coord['lat'];
            $lng = (float) $coord['lng'];
            $cName = (string) $coord['name'];

            if (isset($nearbySpecs["ok:{$idx}"])) {
                $okRes = self::parseOkalaStoresResponse($batchResponses["ok:{$idx}"] ?? [], $lat, $lng, $cName, $groceryOnly);
                if ($okRes['error'] !== null) {
                    $warnings[] = "اکالا ({$cName}): " . $okRes['error'];
                } else {
                    $annotated = self::annotateExistingStatus($okRes['stores'], $existingShops);
                    $cityList = [];
                    foreach ($annotated as $st) {
                        if (!empty($st['already_added'])) {
                            continue;
                        }
                        $cityList[] = $st;
                        if (count($cityList) >= 4) {
                            break;
                        }
                    }
                    if ($cityList !== []) {
                        $okalaBuckets[] = $cityList;
                    }
                }
            }

            if (isset($nearbySpecs["sn:{$idx}"])) {
                $snRes = self::parseSnappVendorsResponse($batchResponses["sn:{$idx}"] ?? [], $lat, $lng, $cName, $groceryOnly);
                if ($snRes['error'] !== null) {
                    $warnings[] = "اسنپ ({$cName}): " . $snRes['error'];
                } else {
                    $annotated = self::annotateExistingStatus($snRes['stores'], $existingShops);
                    $cityList = [];
                    foreach ($annotated as $st) {
                        if (!empty($st['already_added'])) {
                            continue;
                        }
                        $cityList[] = $st;
                        if (count($cityList) >= 4) {
                            break;
                        }
                    }
                    if ($cityList !== []) {
                        $snappBuckets[] = $cityList;
                    }
                }
            }
        }

        $pickRoundRobin = static function (array $buckets, int $limit): array {
            $picked = [];
            $seenIds = [];
            $round = 0;
            while (count($picked) < $limit) {
                $addedThisRound = false;
                foreach ($buckets as $bucket) {
                    if (!isset($bucket[$round])) {
                        continue;
                    }
                    $st = $bucket[$round];
                    $sid = (string) ($st['store_id'] ?? '');
                    if ($sid !== '' && !isset($seenIds[$sid])) {
                        $seenIds[$sid] = true;
                        $picked[] = $st;
                        $addedThisRound = true;
                        if (count($picked) >= $limit) {
                            break;
                        }
                    }
                }
                if (!$addedThisRound) {
                    break;
                }
                $round++;
            }
            return $picked;
        };

        // Concurrently verify top Okala recommendations so UI immediately displays category counts
        $okalaList = $pickRoundRobin($okalaBuckets, $limitPerPlatform);
        $catSpecs = [];
        foreach ($okalaList as $idx => $st) {
            if ($idx >= 8) {
                break;
            }
            $catSpecs["cat:{$idx}"] = self::buildOkalaCategoriesSpec((string) $st['store_id']);
        }
        if ($catSpecs !== []) {
            $catResponses = self::requestJsonBatch($catSpecs, 4, 14);
            foreach ($catSpecs as $key => $_spec) {
                $idx = (int) substr($key, 4);
                $catCheck = self::parseOkalaCategoriesResponse($catResponses[$key] ?? []);
                $okalaList[$idx]['verified'] = $catCheck['ok'];
                $okalaList[$idx]['categories_count'] = $catCheck['categories_count'];
            }
        }

        // Remove any auto-checked candidates that turned out to have 0 categories
        $okalaFiltered = array_values(array_filter(
            $okalaList,
            static fn (array $st): bool => !array_key_exists('verified', $st) || $st['verified'] === true
        ));

        $snappList = $pickRoundRobin($snappBuckets, $limitPerPlatform);
        $combined = array_merge($okalaFiltered, $snappList);

        return [
            'stores'         => $combined,
            'cities_scanned' => $citiesScanned,
            'okala_count'    => count($okalaFiltered),
            'snapp_count'    => count($snappList),
            'warnings'       => $warnings,
        ];
    }

    /**
     * Health-check saved shops in competitor_shops and fetch replacement options for broken entries.
     *
     * @param array<int, array<string, mixed>> $shops
     * @return array<string, mixed>
     */
    public static function checkSavedShops(array $shops, string $platform = 'all'): array
    {
        $platform = strtolower(trim($platform));
        if (!in_array($platform, ['okala', 'snapp', 'all'], true)) {
            $platform = 'all';
        }

        $targetShops = array_values(array_filter(
            $shops,
            static fn (array $s): bool => ($platform === 'all' || ($s['platform'] ?? '') === $platform)
        ));

        $hasSnapp = false;
        foreach ($targetShops as $s) {
            if (($s['platform'] ?? '') === 'snapp') {
                $hasSnapp = true;
                break;
            }
        }
        $snappToken = $hasSnapp ? self::getSnappAnonymousToken() : null;

        // Stage 1: Queue all primary validation & nearby requests in one concurrent batch
        $specs = [];
        $shopMeta = [];
        foreach ($targetShops as $shop) {
            $shopId = (int) $shop['id'];
            $plat = (string) ($shop['platform'] ?? '');
            $cityName = (string) ($shop['city'] ?? 'تهران');
            $sLat = $shop['latitude'] !== null ? (float) $shop['latitude'] : null;
            $sLng = $shop['longitude'] !== null ? (float) $shop['longitude'] : null;
            $storeId = trim((string) ($shop['store_id'] ?? ''));

            if ($plat === 'okala') {
                $pLat = $sLat;
                $pLng = $sLng;
                if ($pLat === null || $pLng === null) {
                    $resolved = self::resolveCityCoordinates($cityName, 'okala');
                    $pLat = $resolved['lat'] ?? 35.7150;
                    $pLng = $resolved['lng'] ?? 51.4050;
                }
                $shopMeta[$shopId] = ['probeLat' => (float) $pLat, 'probeLng' => (float) $pLng];
                if ($storeId !== '') {
                    $specs["ok:{$shopId}:det"] = self::buildOkalaDetailsSpec($storeId, (float) $pLat, (float) $pLng);
                    $specs["ok:{$shopId}:cat"] = self::buildOkalaCategoriesSpec($storeId);
                }
            } else {
                $pLat = $sLat;
                $pLng = $sLng;
                if ($pLat === null || $pLng === null) {
                    $resolved = self::resolveCityCoordinates($cityName, 'snapp');
                    $pLat = $resolved['lat'] ?? 35.7150;
                    $pLng = $resolved['lng'] ?? 51.4050;
                }
                $shopMeta[$shopId] = ['probeLat' => (float) $pLat, 'probeLng' => (float) $pLng];

                if ($storeId !== '') {
                    $specs["sn:{$shopId}:ven"] = [
                        'url' => self::getSnappBaseUrl() . '/express-home/vendor/' . rawurlencode($storeId) . '?' . http_build_query([
                            'variable'     => $storeId,
                            'pro_discount' => 0,
                            'client'       => 'PWA',
                            'deviceType'   => 'PWA',
                            'appVersion'   => self::SNAPP_PWA_CLIENT_VERSION,
                            'UDID'         => self::generateUuidV4(),
                            'lat'          => $pLat,
                            'long'         => $pLng,
                        ]),
                        'headers'   => self::buildSnappHeaders($snappToken),
                        'verifySsl' => true,
                    ];
                }
                if ($sLat !== null && $sLng !== null) {
                    $specs["sn:{$shopId}:nbr"] = self::buildSnappNearbySpec($sLat, $sLng, 12, $snappToken);
                }
            }
        }

        $responses = self::requestJsonBatch($specs, 4, 15);

        $results = [];
        $summary = ['checked' => 0, 'healthy' => 0, 'broken' => 0, 'warning' => 0];
        $brokenOkalaCityQueries = [];

        foreach ($targetShops as $shop) {
            $shopId = (int) $shop['id'];
            $plat = (string) ($shop['platform'] ?? '');
            $cityName = (string) ($shop['city'] ?? 'تهران');
            $storeId = trim((string) ($shop['store_id'] ?? ''));
            $pLat = $shopMeta[$shopId]['probeLat'];
            $pLng = $shopMeta[$shopId]['probeLng'];
            $summary['checked']++;

            if ($plat === 'okala') {
                if ($storeId === '') {
                    $status = 'broken';
                    $val = [
                        'detected_name'    => '',
                        'categories_count' => 0,
                        'latitude'         => null,
                        'longitude'        => null,
                        'status_message'   => 'شناسه فروشگاه اکالا ثبت نشده است.',
                    ];
                } else {
                    $catRes = $responses["ok:{$shopId}:cat"] ?? null;
                    $val = self::buildOkalaValidationResult(
                        $storeId,
                        $responses["ok:{$shopId}:det"] ?? null,
                        $catRes,
                        $cityName
                    );
                    // Guard against transient Okala CDN empty/timeout on concurrent category probe
                    if (!empty($val['valid']) && empty($val['can_harvest'])) {
                        $retryCat = self::probeOkalaStoreCategories($storeId);
                        if (!empty($retryCat['ok']) && $retryCat['categories_count'] > 0) {
                            $val['can_harvest'] = true;
                            $val['categories_count'] = $retryCat['categories_count'];
                            $val['status_message'] = sprintf(
                                'کد معتبر است (%s — %s دسته‌بندی قابل همگام‌سازی)',
                                $val['detected_name'] !== '' ? $val['detected_name'] : "کد {$storeId}",
                                JalaliDate::toPersianDigits((string) $retryCat['categories_count'])
                            );
                        }
                    }
                    $status = !empty($val['can_harvest'])
                        ? 'healthy'
                        : (!empty($val['valid']) ? 'warning' : 'broken');
                }

                $altKey = null;
                if ($status !== 'healthy') {
                    $altLat = (float) ($val['latitude'] ?? $pLat);
                    $altLng = (float) ($val['longitude'] ?? $pLng);
                    $altKey = self::cleanPersian($cityName) . ':' . round($altLat, 3) . ':' . round($altLng, 3);
                    if (!isset($brokenOkalaCityQueries[$altKey])) {
                        $brokenOkalaCityQueries[$altKey] = [
                            'lat'  => $altLat,
                            'lng'  => $altLng,
                            'city' => $cityName,
                            'spec' => self::buildOkalaNearbySpec($altLat, $altLng),
                        ];
                    }
                }

                $summary[$status]++;
                $results[] = [
                    'shop_id'          => $shopId,
                    'platform'         => 'okala',
                    'name'             => (string) $shop['name'],
                    'city'             => $cityName,
                    'store_id'         => $storeId,
                    'status'           => $status,
                    'detected_name'    => $val['detected_name'],
                    'categories_count' => $val['categories_count'],
                    'latitude'         => $val['latitude'],
                    'longitude'        => $val['longitude'],
                    'message'          => $val['status_message'],
                    'alternatives'     => [],
                    '_alt_key'         => $altKey,
                ];
            } else {
                $sLat = $shop['latitude'] !== null ? (float) $shop['latitude'] : null;
                $sLng = $shop['longitude'] !== null ? (float) $shop['longitude'] : null;

                if ($storeId !== '') {
                    $vRes = $responses["sn:{$shopId}:ven"] ?? [];
                    $vi = $vRes['data']['vendorInfo'] ?? $vRes['data']['data']['vendorInfo'] ?? null;
                    $nbrRes = isset($responses["sn:{$shopId}:nbr"])
                        ? self::parseSnappVendorsResponse($responses["sn:{$shopId}:nbr"], (float) $pLat, (float) $pLng, $cityName, true)
                        : ['stores' => [], 'total_count' => 0];
                    $alts = array_slice(array_values(array_filter(
                        self::annotateExistingStatus($nbrRes['stores'], $shops),
                        static fn (array $a): bool => (string) ($a['store_id'] ?? '') !== $storeId
                    )), 0, 8);

                    if (is_array($vi) && !empty($vi['title'])) {
                        $statusStr = strtoupper(trim((string) ($vi['status'] ?? 'ACTIVE')));
                        $isActiveVendor = ($statusStr === 'ACTIVE');
                        $status = $isActiveVendor ? 'healthy' : 'broken';
                        $detectedName = trim((string) $vi['title']);
                        $msg = $isActiveVendor
                            ? "کد وندور «{$storeId}» معتبر و فعال است ({$detectedName})"
                            : "وضعیت وندور «{$storeId}» در اسنپ غیرفعال است ({$statusStr})";
                    } else {
                        $status = 'broken';
                        $detectedName = '';
                        $msg = "کد وندور «{$storeId}» در اسنپ اکسپرس یافت نشد.";
                    }

                    $summary[$status]++;
                    $results[] = [
                        'shop_id'              => $shopId,
                        'platform'             => 'snapp',
                        'name'                 => (string) $shop['name'],
                        'city'                 => $cityName,
                        'store_id'             => $storeId,
                        'status'               => $status,
                        'detected_name'        => $detectedName,
                        'nearby_vendors_count' => $nbrRes['total_count'],
                        'latitude'             => $sLat,
                        'longitude'            => $sLng,
                        'message'              => $msg,
                        'alternatives'         => $alts,
                    ];
                } elseif ($sLat === null || $sLng === null) {
                    $summary['broken']++;
                    $results[] = [
                        'shop_id'              => $shopId,
                        'platform'             => 'snapp',
                        'name'                 => (string) $shop['name'],
                        'city'                 => $cityName,
                        'store_id'             => null,
                        'status'               => 'broken',
                        'detected_name'        => '',
                        'nearby_vendors_count' => 0,
                        'message'              => 'مختصات جغرافیایی این نقطه ثبت نشده است.',
                        'alternatives'         => [],
                    ];
                } else {
                    $nbrRes = self::parseSnappVendorsResponse($responses["sn:{$shopId}:nbr"] ?? [], $sLat, $sLng, $cityName, true);
                    $alts = array_slice(self::annotateExistingStatus($nbrRes['stores'], $shops), 0, 6);
                    $cnt = $nbrRes['total_count'] > 0 ? $nbrRes['total_count'] : count($nbrRes['stores']);
                    $status = $cnt > 0 ? 'healthy' : 'warning';
                    $summary[$status]++;
                    $countFa = JalaliDate::toPersianDigits((string) $cnt);
                    $results[] = [
                        'shop_id'              => $shopId,
                        'platform'             => 'snapp',
                        'name'                 => (string) $shop['name'],
                        'city'                 => $cityName,
                        'store_id'             => null,
                        'status'               => $status,
                        'detected_name'        => (string) $shop['name'],
                        'nearby_vendors_count' => $cnt,
                        'message'              => $cnt > 0
                            ? "نقطه معتبر — {$countFa} شعبه فعال اسنپ در اطراف این مختصات"
                            : 'فروشگاه فعالی در این مختصات دیده نشد.',
                        'alternatives'         => $alts,
                    ];
                }
            }
        }

        // Stage 2: Concurrently fetch alternative Okala branches only for cities with broken/warning entries
        if ($brokenOkalaCityQueries !== []) {
            $altSpecs = [];
            foreach ($brokenOkalaCityQueries as $key => $info) {
                $altSpecs[$key] = $info['spec'];
            }
            $altResponses = self::requestJsonBatch($altSpecs, 6, 12);
            $parsedCityAlts = [];
            foreach ($brokenOkalaCityQueries as $key => $info) {
                $parsed = self::parseOkalaStoresResponse(
                    $altResponses[$key] ?? [],
                    (float) $info['lat'],
                    (float) $info['lng'],
                    (string) $info['city'],
                    true
                );
                $parsedCityAlts[$key] = self::annotateExistingStatus($parsed['stores'], $shops);
            }

            foreach ($results as &$resItem) {
                $altKey = $resItem['_alt_key'] ?? null;
                if ($altKey !== null && isset($parsedCityAlts[$altKey])) {
                    $curId = (string) ($resItem['store_id'] ?? '');
                    $resItem['alternatives'] = array_slice(array_values(array_filter(
                        $parsedCityAlts[$altKey],
                        static fn (array $a): bool => (string) ($a['store_id'] ?? '') !== $curId
                    )), 0, 8);
                }
                unset($resItem['_alt_key']);
            }
            unset($resItem);
        } else {
            foreach ($results as &$resItem) {
                unset($resItem['_alt_key']);
            }
            unset($resItem);
        }

        return [
            'summary' => $summary,
            'results' => $results,
        ];
    }
}
