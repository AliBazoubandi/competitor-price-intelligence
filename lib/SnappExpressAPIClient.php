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
        parent::__construct($url, 'snapp', 12);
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
     * Search products with primary endpoint and geographic city fallback
     *
     * @param string $term Search query
     * @param float|null $customLat Optional custom latitude
     * @param float|null $customLng Optional custom longitude
     * @param int $limit Max items to return
     * @return array<int, array<string, mixed>> Normalized products
     */
    public function search(string $term, ?float $customLat = null, ?float $customLng = null, int $limit = 40): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        // Build list of coordinates to attempt
        $coordsList = [];
        if ($customLat !== null && $customLng !== null) {
            $coordsList[] = ['lat' => $customLat, 'lng' => $customLng, 'name' => 'سفارشی', 'city' => 'سفارشی'];
        }
        foreach ($this->getActiveShops() as $c) {
            $coordsList[] = $c;
        }

        foreach ($coordsList as $coord) {
            $primaryResults = $this->queryPrimaryEndpoint($term, $coord['lat'], $coord['lng'], $limit);
            if (!empty($primaryResults)) {
                foreach ($primaryResults as &$it) {
                    $it['city'] = $coord['name'] ?? 'عمومی';
                }
                return $primaryResults;
            }

            $fallbackResults = $this->queryFallbackEndpoint($term, $coord['lat'], $coord['lng'], $limit);
            if (!empty($fallbackResults)) {
                foreach ($fallbackResults as &$it) {
                    $it['city'] = $coord['name'] ?? 'عمومی';
                }
                return $fallbackResults;
            }
        }

        return [];
    }

    /**
     * Search in a specific city/region
     *
     * @param string $term
     * @param string $cityKey
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function searchCity(string $term, string $cityKey = 'Tehran', int $limit = 40): array
    {
        $city = self::CITIES[$cityKey] ?? self::CITIES['Tehran'];
        $res = $this->queryPrimaryEndpoint($term, $city['lat'], $city['lng'], $limit);
        if (empty($res)) {
            $res = $this->queryFallbackEndpoint($term, $city['lat'], $city['lng'], $limit);
        }
        foreach ($res as &$item) {
            $item['city'] = $city['name'];
        }
        return $res;
    }

    /**
     * Search across multiple cities and aggregate unique products
     *
     * @param string $term
     * @param array<string> $cityKeys
     * @param int $limitPerCity
     * @return array<int, array<string, mixed>>
     */
    public function searchMultiCities(string $term, array $cityKeys = [], int $limitPerCity = 35): array
    {
        $keys = !empty($cityKeys) ? $cityKeys : array_keys(self::CITIES);
        $aggregated = [];
        $seenIds = [];

        foreach ($keys as $k) {
            if (!isset(self::CITIES[$k])) continue;
            $items = $this->searchCity($term, $k, $limitPerCity);
            foreach ($items as $it) {
                $id = (string) ($it['id'] ?? '');
                if ($id !== '' && !isset($seenIds[$id])) {
                    $seenIds[$id] = true;
                    $aggregated[] = $it;
                }
            }
        }

        return $aggregated;
    }

    /**
     * Query /mobile/v3/search endpoint
     */
    private function queryPrimaryEndpoint(string $term, float $lat, float $lng, int $limit): array
    {
        $params = [
            'query' => $term,
            'page'  => 0,
            'size'  => min($limit, 50),
            'lat'   => $lat,
            'long'  => $lng,
        ];

        $headers = HeaderRotator::getSnappHeaders();
        $res = $this->get('/mobile/v3/search', $params, $headers);

        if ($res['status'] === 200 && is_array($res['data'])) {
            return $this->extractPrimaryProducts($res['data'], $limit);
        }

        return [];
    }

    /**
     * Query /mobile/v3/product-vendors/search endpoint
     */
    private function queryFallbackEndpoint(string $term, float $lat, float $lng, int $limit): array
    {
        $params = [
            'query'      => $term,
            'page'       => 0,
            'size'       => min($limit, 50),
            'new_search' => 1,
            'superType'  => 4,
            'lat'        => $lat,
            'long'       => $lng,
        ];

        $headers = HeaderRotator::getSnappHeaders();
        $res = $this->get('/mobile/v3/product-vendors/search', $params, $headers);

        if ($res['status'] === 200 && is_array($res['data'])) {
            return $this->extractFallbackProducts($res['data'], $limit);
        }

        return [];
    }

    /**
     * Extract products from primary response: data.vendor_product_variations.items[].products[]
     */
    private function extractPrimaryProducts(array $data, int $limit): array
    {
        $normalized = [];
        $items = $data['data']['vendor_product_variations']['items'] ?? [];

        if (is_array($items)) {
            foreach ($items as $item) {
                if (isset($item['products']) && is_array($item['products'])) {
                    foreach ($item['products'] as $prod) {
                        $normalized[] = ProductNormalizer::normalizeSnapp($prod);
                        if (count($normalized) >= $limit) {
                            break 2;
                        }
                    }
                } elseif (isset($item['id']) || isset($item['title'])) {
                    $normalized[] = ProductNormalizer::normalizeSnapp($item);
                    if (count($normalized) >= $limit) {
                        break;
                    }
                }
            }
        }

        // Direct data.products fallback
        if (empty($normalized) && isset($data['data']['products']) && is_array($data['data']['products'])) {
            foreach ($data['data']['products'] as $prod) {
                $normalized[] = ProductNormalizer::normalizeSnapp($prod);
                if (count($normalized) >= $limit) {
                    break;
                }
            }
        }

        return $normalized;
    }

    /**
     * Extract products from fallback response: data.products or data.productList or data.items
     */
    private function extractFallbackProducts(array $data, int $limit): array
    {
        $normalized = [];
        $rawList = $data['data']['products'] ?? $data['data']['productList'] ?? $data['data']['items'] ?? [];

        if (is_array($rawList)) {
            foreach ($rawList as $prod) {
                $normalized[] = ProductNormalizer::normalizeSnapp($prod);
                if (count($normalized) >= $limit) {
                    break;
                }
            }
        }

        return $normalized;
    }
}
