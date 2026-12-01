<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseApiClient.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/ProductNormalizer.php';
require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/DataStore.php';

/**
 * Snapp Express / Snapp Market API Client with City Fallbacks
 */
class SnappExpressAPIClient extends BaseApiClient
{
    /**
     * Supported cities and geo-clusters across Iran
     */
    public const CITIES = [
        'Tehran'         => ['name' => 'تهران (مرکز)', 'lat' => 35.7150, 'lng' => 51.4050],
        'Tehran_West'    => ['name' => 'تهران (غرب/صادقیه)', 'lat' => 35.7202, 'lng' => 51.3411],
        'Tehran_East'    => ['name' => 'تهران (شرق/تهرانپارس)', 'lat' => 35.7291, 'lng' => 51.5284],
        'Mashhad'        => ['name' => 'مشهد (مرکز/احمدآباد)', 'lat' => 36.2970, 'lng' => 59.6060],
        'Mashhad_West'   => ['name' => 'مشهد (غرب/وکیل‌آباد)', 'lat' => 36.3350, 'lng' => 59.5100],
        'Isfahan'        => ['name' => 'اصفهان', 'lat' => 32.6544, 'lng' => 51.6679],
        'Shiraz'         => ['name' => 'شیراز', 'lat' => 29.5918, 'lng' => 52.5837],
        'Tabriz'         => ['name' => 'تبریز', 'lat' => 38.0800, 'lng' => 46.2919],
        'Karaj'          => ['name' => 'کرج', 'lat' => 35.8327, 'lng' => 50.9916],
        'Ahvaz'          => ['name' => 'اهواز', 'lat' => 31.3203, 'lng' => 48.6693],
        'Qom'            => ['name' => 'قم', 'lat' => 34.6401, 'lng' => 50.8764],
        'Rasht'          => ['name' => 'رشت', 'lat' => 37.2808, 'lng' => 49.5832],
        'Nishabur'       => ['name' => 'نیشابور', 'lat' => 36.219112, 'lng' => 58.791851],
    ];

    public function __construct(?string $baseUrl = null)
    {
        $url = $baseUrl ?? env('SNAPP_EXPRESS_BASE_URL', 'https://svc.snapp.market');
        parent::__construct($url, 'snapp', 20);
    }

    /**
     * Get active shops/coordinates dynamically from database, falling back to CITIES
     *
     * @return array<int, array{name: string, lat: float, lng: float, city: string}>
     */
    public function getActiveShops(): array
    {
        try {
            $ds = new DataStore();
            $dbShops = $ds->getCompetitorShops('snapp', true);
            if (!empty($dbShops)) {
                $list = [];
                foreach ($dbShops as $s) {
                    if ($s['latitude'] !== null && $s['longitude'] !== null) {
                        $list[] = [
                            'name' => (string) $s['name'],
                            'lat'  => (float) $s['latitude'],
                            'lng'  => (float) $s['longitude'],
                            'city' => (string) ($s['city'] ?? 'عمومی'),
                        ];
                    }
                }
                if (!empty($list)) {
                    return $list;
                }
            }
        } catch (Throwable $e) {
            error_log("Failed to fetch dynamic Snapp shops: " . $e->getMessage());
        }

        $fallback = [];
        foreach (self::CITIES as $c) {
            $fallback[] = [
                'name' => $c['name'],
                'lat'  => $c['lat'],
                'lng'  => $c['lng'],
                'city' => $c['name'],
            ];
        }
        return $fallback;
    }

    /**
     * Search Snapp Express across ALL active shop clusters concurrently and return aggregated
     * min/max/discount summaries along with all per-shop offers in offers[].
     *
     * @param string $term Search query
     * @param float|null $customLat Optional custom latitude
     * @param float|null $customLng Optional custom longitude
     * @param int $limit Max aggregated products to return
     * @return array<int, array<string, mixed>> Normalized aggregated products with offers[]
     */
    public function search(string $term, ?float $customLat = null, ?float $customLng = null, int $limit = 40): array
    {
        $offers = $this->searchOffers($term, $customLat, $customLng, 150);
        if (empty($offers)) {
            return [];
        }

        return ProductNormalizer::aggregateProductOffers($offers, $limit);
    }

    /**
     * Search Snapp Express across all active coordinate clusters concurrently,
     * preserving one offer per (product_id, shop_key) without dropping cross-shop offers.
     *
     * @param string $term Search query
     * @param float|null $customLat Optional custom latitude
     * @param float|null $customLng Optional custom longitude
     * @param int $limitPerCoord Max offers extracted per coordinate request
     * @return array<int, array<string, mixed>> Per-shop normalized offers
     */
    public function searchOffers(string $term, ?float $customLat = null, ?float $customLng = null, int $limitPerCoord = 150): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $coordsList = [];
        $seenCoords = [];
        $appendCoord = static function (array $coord) use (&$coordsList, &$seenCoords): void {
            $lat = round((float) ($coord['lat'] ?? 0), 4);
            $lng = round((float) ($coord['lng'] ?? 0), 4);
            if ($lat == 0.0 && $lng == 0.0) {
                return;
            }
            $coordKey = $lat . ',' . $lng;
            if (isset($seenCoords[$coordKey])) {
                return;
            }
            $seenCoords[$coordKey] = true;
            $coordsList[] = [
                'lat'  => (float) $coord['lat'],
                'lng'  => (float) $coord['lng'],
                'name' => trim((string) ($coord['name'] ?? $coord['city'] ?? 'عمومی')),
                'city' => trim((string) ($coord['city'] ?? $coord['name'] ?? 'عمومی')),
            ];
        };

        if ($customLat !== null && $customLng !== null) {
            $appendCoord(['lat' => $customLat, 'lng' => $customLng, 'name' => 'سفارشی', 'city' => 'سفارشی']);
        }
        foreach ($this->getActiveShops() as $shop) {
            $appendCoord($shop);
        }

        if (empty($coordsList)) {
            return [];
        }

        $headers = HeaderRotator::getSnappHeaders();
        $primaryRequests = [];
        foreach ($coordsList as $idx => $coord) {
            $primaryRequests[] = [
                'key'      => $idx,
                'endpoint' => '/mobile/v3/search',
                'params'   => [
                    'query' => $term,
                    'page'  => 0,
                    'size'  => 50,
                    'lat'   => $coord['lat'],
                    'long'  => $coord['lng'],
                ],
            ];
        }

        $primaryResponses = $this->getMulti($primaryRequests, $headers, 12, 8);
        $offers = [];
        $seenOfferKeys = [];
        $fallbackRequests = [];

        $appendOffers = static function (array $items) use (&$offers, &$seenOfferKeys): void {
            foreach ($items as $it) {
                $id = trim((string) ($it['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $shopKey = trim((string) ($it['shop_key'] ?? ($it['vendor_name'] ?? 'default')));
                $dedupeKey = $id . '|' . $shopKey;
                if (isset($seenOfferKeys[$dedupeKey])) {
                    continue;
                }
                $seenOfferKeys[$dedupeKey] = true;
                $offers[] = $it;
            }
        };

        foreach ($coordsList as $idx => $coord) {
            $res = $primaryResponses[$idx] ?? null;
            $label = $coord['city'] !== '' ? $coord['city'] : ($coord['name'] ?: 'عمومی');
            $extracted = [];
            if ($res && ($res['status'] ?? 0) === 200 && is_array($res['data'])) {
                $extracted = $this->extractPrimaryProducts($res['data'], $limitPerCoord, $label);
            }
            if (!empty($extracted)) {
                $appendOffers($extracted);
            } else {
                $fallbackRequests[] = [
                    'key'      => $idx,
                    'endpoint' => '/mobile/v3/product-vendors/search',
                    'params'   => [
                        'query'      => $term,
                        'page'       => 0,
                        'size'       => 50,
                        'new_search' => 1,
                        'superType'  => 4,
                        'lat'        => $coord['lat'],
                        'long'       => $coord['lng'],
                    ],
                ];
            }
        }

        if (!empty($fallbackRequests)) {
            $fallbackResponses = $this->getMulti($fallbackRequests, $headers, 12, 8);
            foreach ($fallbackResponses as $idx => $res) {
                if (($res['status'] ?? 0) !== 200 || !is_array($res['data'])) {
                    continue;
                }
                $coord = $coordsList[$idx] ?? [];
                $label = trim((string) ($coord['city'] ?? $coord['name'] ?? 'عمومی')) ?: 'عمومی';
                $extracted = $this->extractFallbackProducts($res['data'], $limitPerCoord, $label);
                if (!empty($extracted)) {
                    $appendOffers($extracted);
                }
            }
        }

        return $offers;
    }

    /**
     * Fetch all live shop offers across all active clusters for a specific Snapp product ID.
     *
     * @param string $productId
     * @param string $productTitle
     * @return array<int, array<string, mixed>>
     */
    public function fetchProductAcrossAllShops(string $productId, string $productTitle): array
    {
        $productId = trim($productId);
        $cleanTitle = trim($productTitle);
        if ($productId === '' || $cleanTitle === '') {
            return [];
        }

        $filterExact = static function (array $offers) use ($productId): array {
            return array_values(array_filter($offers, static fn(array $o): bool => (string) ($o['id'] ?? '') === $productId));
        };

        $offers = $filterExact($this->searchOffers($cleanTitle, null, null, 200));

        // If full title returned no/few offers, retry with the first 3 meaningful words (handles long variant suffixes)
        if (count($offers) <= 1) {
            $words = preg_split('/\s+/u', $cleanTitle) ?: [];
            $words = array_values(array_filter($words, static fn(string $w): bool => mb_strlen($w) >= 2));
            if (count($words) > 3) {
                $shortQuery = implode(' ', array_slice($words, 0, 3));
                $extraOffers = $filterExact($this->searchOffers($shortQuery, null, null, 200));
                if (!empty($extraOffers)) {
                    $merged = [];
                    foreach (array_merge($offers, $extraOffers) as $of) {
                        $merged[$of['shop_key'] ?? uniqid('', true)] = $of;
                    }
                    $offers = array_values($merged);
                }
            }
        }

        return $offers;
    }

    /**
     * Search in explicit geographic coordinates with label metadata
     *
     * @param string $term
     * @param float $lat
     * @param float $lng
     * @param string $locationLabel
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function searchAtCoords(string $term, float $lat, float $lng, string $locationLabel = 'عمومی', int $limit = 150): array
    {
        $res = $this->queryPrimaryEndpoint($term, $lat, $lng, $limit, $locationLabel);
        if (empty($res)) {
            $res = $this->queryFallbackEndpoint($term, $lat, $lng, $limit, $locationLabel);
        }
        return $res;
    }

    /**
     * Search in a specific city/region
     *
     * @param string $term
     * @param string $cityKey
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function searchCity(string $term, string $cityKey = 'Tehran', int $limit = 150): array
    {
        $city = self::CITIES[$cityKey] ?? self::CITIES['Tehran'];
        return $this->searchAtCoords($term, (float) $city['lat'], (float) $city['lng'], (string) $city['name'], $limit);
    }

    /**
     * Search across multiple cities and return all per-shop offers (preserving vendor prices per product).
     *
     * @param string $term
     * @param array<string> $cityKeys
     * @param int $limitPerCity
     * @return array<int, array<string, mixed>>
     */
    public function searchMultiCities(string $term, array $cityKeys = [], int $limitPerCity = 150): array
    {
        $keys = !empty($cityKeys) ? $cityKeys : array_keys(self::CITIES);
        $aggregated = [];
        $seenOfferKeys = [];

        foreach ($keys as $k) {
            if (!isset(self::CITIES[$k])) {
                continue;
            }
            $items = $this->searchCity($term, $k, $limitPerCity);
            foreach ($items as $it) {
                $id = (string) ($it['id'] ?? '');
                $shopKey = (string) ($it['shop_key'] ?? ($it['vendor_name'] ?? ''));
                $dedupeKey = $id . '|' . $shopKey;
                if ($id !== '' && !isset($seenOfferKeys[$dedupeKey])) {
                    $seenOfferKeys[$dedupeKey] = true;
                    $aggregated[] = $it;
                }
            }
        }

        return $aggregated;
    }

    /**
     * Query /mobile/v3/search endpoint
     */
    private function queryPrimaryEndpoint(string $term, float $lat, float $lng, int $limit, string $cityLabel = 'عمومی'): array
    {
        $params = [
            'query' => $term,
            'page'  => 0,
            'size'  => min(max($limit, 30), 50),
            'lat'   => $lat,
            'long'  => $lng,
        ];

        $headers = HeaderRotator::getSnappHeaders();
        $res = $this->get('/mobile/v3/search', $params, $headers);

        if ($res['status'] === 200 && is_array($res['data'])) {
            return $this->extractPrimaryProducts($res['data'], $limit, $cityLabel);
        }

        return [];
    }

    /**
     * Query /mobile/v3/product-vendors/search endpoint
     */
    private function queryFallbackEndpoint(string $term, float $lat, float $lng, int $limit, string $cityLabel = 'عمومی'): array
    {
        $params = [
            'query'      => $term,
            'page'       => 0,
            'size'       => min(max($limit, 30), 50),
            'new_search' => 1,
            'superType'  => 4,
            'lat'        => $lat,
            'long'       => $lng,
        ];

        $headers = HeaderRotator::getSnappHeaders();
        $res = $this->get('/mobile/v3/product-vendors/search', $params, $headers);

        if ($res['status'] === 200 && is_array($res['data'])) {
            return $this->extractFallbackProducts($res['data'], $limit, $cityLabel);
        }

        return [];
    }

    /**
     * Extract products from primary response: data.vendor_product_variations.items[].products[]
     */
    private function extractPrimaryProducts(array $data, int $limit, string $cityLabel = 'عمومی'): array
    {
        $normalized = [];
        $items = $data['data']['vendor_product_variations']['items'] ?? [];

        if (is_array($items)) {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (isset($item['products']) && is_array($item['products'])) {
                    $vendorMeta = [
                        'id'    => $item['id'] ?? $item['vendor_id'] ?? '',
                        'code'  => $item['code'] ?? $item['vendor_code'] ?? '',
                        'title' => $item['title'] ?? $item['vendor_title'] ?? $item['vendor_name'] ?? '',
                        'city'  => $cityLabel,
                    ];
                    foreach ($item['products'] as $prod) {
                        if (!is_array($prod)) {
                            continue;
                        }
                        $normalized[] = ProductNormalizer::normalizeSnapp($prod, $vendorMeta);
                        if ($limit > 0 && count($normalized) >= $limit) {
                            break 2;
                        }
                    }
                } elseif (isset($item['id']) || isset($item['title'])) {
                    $normalized[] = ProductNormalizer::normalizeSnapp($item, ['city' => $cityLabel]);
                    if ($limit > 0 && count($normalized) >= $limit) {
                        break;
                    }
                }
            }
        }

        // Direct data.products fallback
        if (empty($normalized) && isset($data['data']['products']) && is_array($data['data']['products'])) {
            foreach ($data['data']['products'] as $prod) {
                if (!is_array($prod)) {
                    continue;
                }
                $normalized[] = ProductNormalizer::normalizeSnapp($prod, ['city' => $cityLabel]);
                if ($limit > 0 && count($normalized) >= $limit) {
                    break;
                }
            }
        }

        return $normalized;
    }

    /**
     * Extract products from fallback response: data.products or data.productList or data.items
     */
    private function extractFallbackProducts(array $data, int $limit, string $cityLabel = 'عمومی'): array
    {
        $normalized = [];
        $rawList = $data['data']['products'] ?? $data['data']['productList'] ?? $data['data']['items'] ?? [];

        if (is_array($rawList)) {
            foreach ($rawList as $prod) {
                if (!is_array($prod)) {
                    continue;
                }
                $normalized[] = ProductNormalizer::normalizeSnapp($prod, ['city' => $cityLabel]);
                if ($limit > 0 && count($normalized) >= $limit) {
                    break;
                }
            }
        }

        return $normalized;
    }
}
