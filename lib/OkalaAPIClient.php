<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseApiClient.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/ProductNormalizer.php';
require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/DataStore.php';

/**
 * Okala API Client with Store Rotation & Client-Side Token Filtering
 */
class OkalaAPIClient extends BaseApiClient
{
    /**
     * Fallback store IDs
     */
    public const STORE_IDS = [
        '1983',  // HyperFamily
        '10241', // Ofoq Khayaban Imam
        '1001',
        '1002',
        '2001',
        '2002'
    ];

    public function __construct(?string $baseUrl = null)
    {
        $url = $baseUrl ?? env('OKALA_BASE_URL', 'https://apigateway.okala.com/api');
        parent::__construct($url, 'okala', 12);
    }

    /**
     * Get active Okala store IDs dynamically from database, falling back to STORE_IDS
     *
     * @return array<string>
     */
    public function getActiveStoreIds(): array
    {
        try {
            $ds = new DataStore();
            $dbShops = $ds->getCompetitorShops('okala', true);
            if (!empty($dbShops)) {
                $ids = [];
                foreach ($dbShops as $s) {
                    if (!empty($s['store_id'])) {
                        $ids[] = trim((string) $s['store_id']);
                    }
                }
                if (!empty($ids)) {
                    return array_values(array_unique($ids));
                }
            }
        } catch (Throwable $e) {
            error_log("Failed to fetch dynamic Okala stores: " . $e->getMessage());
        }

        return self::STORE_IDS;
    }

    /**
     * Search Okala catalog with store fallbacks and client-side token filtering
     *
     * @param string $term Search query
     * @param int $limit Max items to return
     * @return array<int, array<string, mixed>> Normalized products
     */
    public function search(string $term, int $limit = 10): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $headers = HeaderRotator::getOkalaHeaders();

        foreach ($this->getActiveStoreIds() as $storeId) {
            $params = [
                'StoreIds'   => $storeId,
                'searchTerm' => $term,
                'page'       => 1,
                'pageSize'   => 500,
            ];

            $res = $this->get('/Search/v1/Product/Search', $params, $headers);

            if ($res['status'] === 200 && is_array($res['data'])) {
                $rawItems = $this->extractRawEntities($res['data']);
                if (!empty($rawItems)) {
                    // Apply client-side local token filtering because Okala API often returns full store catalog
                    $filtered = $this->filterByQueryTokens($rawItems, $term);
                    
                    if (!empty($filtered)) {
                        $normalized = [];
                        foreach (array_slice($filtered, 0, $limit) as $item) {
                            $normalized[] = ProductNormalizer::normalizeOkala($item);
                        }
                        return $normalized;
                    }
                }
            }
        }

        return [];
    }

    /**
     * Extract raw product entities from response
     */
    private function extractRawEntities(array $data): array
    {
        $entities = $data['data']['entities'] ?? $data['entities'] ?? $data['data'] ?? [];
        $products = [];

        if (is_array($entities)) {
            foreach ($entities as $entity) {
                if (isset($entity['products']) && is_array($entity['products'])) {
                    foreach ($entity['products'] as $prod) {
                        $products[] = $prod;
                    }
                } elseif (isset($entity['id']) || isset($entity['productId']) || isset($entity['title']) || isset($entity['productName'])) {
                    $products[] = $entity;
                }
            }
        }

        return $products;
    }

    /**
     * Client-side token filtering on Okala products
     *
     * @param array<int, array<string, mixed>> $items
     * @param string $query
     * @return array<int, array<string, mixed>>
     */
    private function filterByQueryTokens(array $items, string $query): array
    {
        // Normalize search tokens
        $tokens = preg_split('/[\s\-_,.]+/', mb_strtolower($this->cleanPersianChars($query)));
        $tokens = array_filter($tokens, fn($t) => mb_strlen($t) >= 2);

        if (empty($tokens)) {
            return $items;
        }

        $scored = [];
        foreach ($items as $item) {
            $title = (string) ($item['title'] ?? $item['productName'] ?? $item['name'] ?? '');
            $cleanTitle = mb_strtolower($this->cleanPersianChars($title));

            $matchCount = 0;
            foreach ($tokens as $token) {
                if (str_contains($cleanTitle, $token)) {
                    $matchCount++;
                }
            }

            if ($matchCount > 0) {
                $score = $matchCount / count($tokens);
                $scored[] = [
                    'item'  => $item,
                    'score' => $score,
                ];
            }
        }

        // Sort descending by token match score
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn($entry) => $entry['item'], $scored);
    }

    /**
     * Normalize Persian characters for comparison
     */
    private function cleanPersianChars(string $text): string
    {
        $find = ['ي', 'ك', 'ة', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '٠', "\xE2\x80\x8C"];
        $replace = ['ی', 'ک', 'ه', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', ' '];
        return str_replace($find, $replace, $text);
    }
}
