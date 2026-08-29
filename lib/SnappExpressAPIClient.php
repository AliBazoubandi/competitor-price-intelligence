<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseApiClient.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/ProductNormalizer.php';
require_once __DIR__ . '/EnvLoader.php';

/**
 * Snapp Express / Snapp Market API Client with City Fallbacks
 */
class SnappExpressAPIClient extends BaseApiClient
{
    /**
     * Fallback city coordinates (lat, long)
     */
    private const FALLBACK_CITIES = [
        'Tehran'   => ['lat' => 35.699700, 'lng' => 51.338100],
        'Mashhad'  => ['lat' => 36.297000, 'lng' => 59.606000],
        'Isfahan'  => ['lat' => 32.654400, 'lng' => 51.667900],
        'Shiraz'   => ['lat' => 29.591800, 'lng' => 52.583700],
        'Tabriz'   => ['lat' => 38.080000, 'lng' => 46.291900],
        'Nishabur' => ['lat' => 36.219112, 'lng' => 58.791851],
    ];

    public function __construct(?string $baseUrl = null)
    {
        $url = $baseUrl ?? env('SNAPP_EXPRESS_BASE_URL', 'https://svc.snapp.market');
        parent::__construct($url, 'snapp', 12);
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
    public function search(string $term, ?float $customLat = null, ?float $customLng = null, int $limit = 10): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        // Build list of coordinates to attempt
        $coordsList = [];
        if ($customLat !== null && $customLng !== null) {
            $coordsList[] = ['lat' => $customLat, 'lng' => $customLng];
        }
        foreach (self::FALLBACK_CITIES as $cityCoords) {
            $coordsList[] = $cityCoords;
        }

        foreach ($coordsList as $coord) {
            // 1. Try Primary Endpoint: /mobile/v3/search
            $primaryResults = $this->queryPrimaryEndpoint($term, $coord['lat'], $coord['lng'], $limit);
            if (!empty($primaryResults)) {
                return $primaryResults;
            }

            // 2. Try Fallback Endpoint: /mobile/v3/product-vendors/search
            $fallbackResults = $this->queryFallbackEndpoint($term, $coord['lat'], $coord['lng'], $limit);
            if (!empty($fallbackResults)) {
                return $fallbackResults;
            }
        }

        return [];
    }

    /**
     * Query /mobile/v3/search endpoint
     */
    private function queryPrimaryEndpoint(string $term, float $lat, float $lng, int $limit): array
    {
        $params = [
            'query' => $term,
            'page'  => 0,
            'size'  => min($limit, 10),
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
            'size'       => min($limit, 10),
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
