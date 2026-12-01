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
        '2002'
    ];

    public function __construct(?string $baseUrl = null)
    {
        $url = $baseUrl ?? env('OKALA_BASE_URL', 'https://apigateway.okala.com/api');
        parent::__construct($url, 'okala', 20);
    }

    /**
     * Default Okala store metadata fallback
     *
     * @var array<int, array{store_id: string, name: string, city: string}>
     */
    private const DEFAULT_STORES = [
        ['store_id' => '1983', 'name' => 'هایپرفامیلی', 'city' => 'مشهد'],
        ['store_id' => '10241', 'name' => 'افق کوروش خیابان امام', 'city' => 'مشهد'],
        ['store_id' => '2002', 'name' => 'افق کوروش شیراز', 'city' => 'شیراز'],
    ];

    /**
     * Get active Okala stores dynamically from database with metadata, falling back to DEFAULT_STORES.
     *
     * @return array<int, array{store_id: string, name: string, city: string}>
     */
    public function getActiveStores(): array
    {
        try {
            $ds = new DataStore();
            $dbShops = $ds->getCompetitorShops('okala', true);
            if (!empty($dbShops)) {
                $stores = [];
                $seen = [];
                foreach ($dbShops as $s) {
                    $sid = trim((string) ($s['store_id'] ?? ''));
                    if ($sid === '' || isset($seen[$sid])) {
                        continue;
                    }
                    $seen[$sid] = true;
                    $stores[] = [
                        'store_id' => $sid,
                        'name'     => trim((string) ($s['name'] ?? ('شعبه ' . $sid))),
                        'city'     => trim((string) ($s['city'] ?? 'عمومی')),
                    ];
                }
                if (!empty($stores)) {
                    return $stores;
                }
            }
        } catch (Throwable $e) {
            error_log('Failed to fetch dynamic Okala stores: ' . $e->getMessage());
        }

        return self::DEFAULT_STORES;
    }

    /**
     * Get active Okala store IDs dynamically from database, falling back to STORE_IDS
     *
     * @return array<string>
     */
    public function getActiveStoreIds(): array
    {
        return array_values(array_map(static fn(array $s): string => $s['store_id'], $this->getActiveStores()));
    }

    /**
     * Build display/metadata map indexed by store_id.
     *
     * @return array<string, array{store_id: string, name: string, city: string}>
     */
    private function getStoreMap(): array
    {
        $map = [];
        foreach ($this->getActiveStores() as $store) {
            $map[$store['store_id']] = $store;
        }
        return $map;
    }

    /**
     * Search Okala across all active stores, returning one offer per (product_id, store_id).
     *
     * @param string $term Search query
     * @param int $limit Max matched product IDs to keep per store query
     * @return array<int, array<string, mixed>> Normalized per-store offers
     */
    public function searchOffers(string $term, int $limit = 40): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $stores = $this->getActiveStores();
        if (empty($stores)) {
            return [];
        }

        $storeMap = [];
        foreach ($stores as $s) {
            $storeMap[$s['store_id']] = $s;
        }

        $headers = HeaderRotator::getOkalaHeaders();
        $requests = [];
        // Query each active store concurrently via SearchByStoreGrouping (API returns only 1 store if multiple storeIds are passed in one call)
        foreach ($storeMap as $sid => $storeMeta) {
            $requests[] = [
                'key'      => (string) $sid,
                'endpoint' => '/Search/v1/Product/SearchByStoreGrouping',
                'params'   => [
                    'q'        => $term,
                    'storeIds' => (string) $sid,
                ],
            ];
        }

        $responses = $this->getMulti($requests, $headers, 15, 8);
        $rawOffers = [];
        $seenOfferKeys = [];

        foreach ($responses as $res) {
            if (($res['status'] ?? 0) !== 200 || !is_array($res['data'])) {
                continue;
            }
            $entities = $res['data']['entities'] ?? $res['data']['data']['entities'] ?? [];
            if (!is_array($entities)) {
                continue;
            }

            foreach ($entities as $entity) {
                if (!is_array($entity)) {
                    continue;
                }
                $storeId = trim((string) ($entity['storeId'] ?? ''));
                $storeMeta = $storeMap[$storeId] ?? [
                    'store_id' => $storeId,
                    'name'     => trim((string) ($entity['storeName'] ?? '')),
                    'city'     => 'عمومی',
                ];
                if (($storeMeta['name'] ?? '') === '' && !empty($entity['storeName'])) {
                    $storeMeta['name'] = trim((string) $entity['storeName']);
                }

                $products = $entity['products'] ?? [];
                if (!is_array($products)) {
                    continue;
                }

                foreach ($products as $prod) {
                    if (!is_array($prod)) {
                        continue;
                    }
                    $norm = ProductNormalizer::normalizeOkala($prod, $storeMeta);
                    $pid = (string) ($norm['id'] ?? '');
                    if ($pid === '') {
                        continue;
                    }
                    $dedupeKey = $pid . '|' . ($norm['shop_key'] ?? $storeId);
                    if (isset($seenOfferKeys[$dedupeKey])) {
                        continue;
                    }
                    $seenOfferKeys[$dedupeKey] = true;
                    $rawOffers[] = $norm;
                }
            }
        }

        if (empty($rawOffers)) {
            return [];
        }

        $filtered = $this->filterByQueryTokens($rawOffers, $term);
        if ($limit > 0) {
            // Preserve all store offers for the top matched product IDs
            $allowedIds = [];
            foreach ($filtered as $offer) {
                $pid = (string) ($offer['id'] ?? '');
                if ($pid !== '' && !isset($allowedIds[$pid])) {
                    if (count($allowedIds) >= $limit) {
                        continue;
                    }
                    $allowedIds[$pid] = true;
                }
            }
            $filtered = array_values(array_filter($filtered, static fn(array $o): bool => isset($allowedIds[(string) ($o['id'] ?? '')])));
        }

        return $filtered;
    }

    /**
     * Fetch a specific Okala product ID directly across ALL active stores using Unicorn catalog/pdp.
     *
     * @param string $productId
     * @return array<int, array<string, mixed>> Per-store offers
     */
    public function fetchProductAcrossAllStores(string $productId): array
    {
        $productId = trim($productId);
        if ($productId === '' || !ctype_digit($productId)) {
            return [];
        }

        $stores = $this->getActiveStores();
        if (empty($stores)) {
            return [];
        }

        $requests = [];
        $storeMap = [];
        foreach ($stores as $store) {
            $sid = $store['store_id'];
            $storeMap[$sid] = $store;
            $requests[] = [
                'key'      => $sid,
                'endpoint' => '/Unicorn/v1/catalog/pdp',
                'params'   => ['pId' => $productId, 'sId' => $sid],
            ];
        }

        $responses = $this->getMulti($requests, HeaderRotator::getOkalaHeaders(), 12, 8);
        $offers = [];
        foreach ($responses as $sid => $res) {
            if (($res['status'] ?? 0) !== 200 || !is_array($res['data'])) {
                continue;
            }
            $payload = $res['data'];
            if (empty($payload['id']) && empty($payload['name'])) {
                continue;
            }
            $norm = ProductNormalizer::normalizeOkala($payload, $storeMap[(string) $sid] ?? ['store_id' => (string) $sid]);
            if (!empty($norm['id']) && (float) ($norm['discounted_price'] ?? 0) > 0) {
                $offers[] = $norm;
            }
        }

        return $offers;
    }

    /**
     * Enrich top matched products with direct Unicorn/v1/catalog/pdp pricing across all active stores
     * in a single concurrent batch so cross-store min/max/discount is complete even when search omits stores.
     *
     * @param array<int, array<string, mixed>> $offers
     * @param int $maxProducts
     * @return array<int, array<string, mixed>>
     */
    private function enrichTopProductOffers(array $offers, int $maxProducts = 6): array
    {
        if (empty($offers)) {
            return [];
        }

        $stores = $this->getActiveStores();
        if (count($stores) <= 1) {
            return $offers;
        }

        $storeMap = [];
        foreach ($stores as $s) {
            $storeMap[$s['store_id']] = $s;
        }

        $seenKeys = [];
        $presentStoresByPid = [];
        $topPids = [];
        foreach ($offers as $of) {
            $pid = trim((string) ($of['id'] ?? ''));
            $sid = trim((string) ($of['store_id'] ?? ''));
            if ($pid === '') {
                continue;
            }
            $seenKeys[$pid . '|' . ($of['shop_key'] ?? $sid)] = true;
            if ($sid !== '') {
                $presentStoresByPid[$pid][$sid] = true;
            }
            if (!in_array($pid, $topPids, true) && count($topPids) < $maxProducts) {
                $topPids[] = $pid;
            }
        }

        $requests = [];
        foreach ($topPids as $pid) {
            if (!ctype_digit($pid)) {
                continue;
            }
            foreach ($storeMap as $sid => $meta) {
                if (isset($presentStoresByPid[$pid][$sid])) {
                    continue;
                }
                $requests[] = [
                    'key'      => $pid . '|' . $sid,
                    'endpoint' => '/Unicorn/v1/catalog/pdp',
                    'params'   => ['pId' => $pid, 'sId' => $sid],
                ];
            }
        }

        if ($requests !== []) {
            $responses = $this->getMulti($requests, HeaderRotator::getOkalaHeaders(), 10, 12);
            foreach ($responses as $key => $res) {
                if (($res['status'] ?? 0) !== 200 || !is_array($res['data'])) {
                    continue;
                }
                $payload = $res['data'];
                if (empty($payload['id']) && empty($payload['name'])) {
                    continue;
                }
                [, $sid] = explode('|', (string) $key, 2);
                $norm = ProductNormalizer::normalizeOkala($payload, $storeMap[$sid] ?? ['store_id' => $sid]);
                $dedupeKey = ((string) ($norm['id'] ?? '')) . '|' . ($norm['shop_key'] ?? $sid);
                if (!empty($norm['id']) && (float) ($norm['discounted_price'] ?? 0) > 0 && !isset($seenKeys[$dedupeKey])) {
                    $seenKeys[$dedupeKey] = true;
                    $offers[] = $norm;
                }
            }
        }

        return $offers;
    }

    /**
     * Search Okala catalog across all active stores and aggregate min/max/discount & per-shop offers.
     *
     * @param string $term Search query
     * @param int $limit Max items to return
     * @return array<int, array<string, mixed>> Aggregated products with offers[]
     */
    public function search(string $term, int $limit = 10): array
    {
        $offers = $this->searchOffers($term, max($limit, 25));
        if (empty($offers)) {
            return [];
        }

        $offers = $this->enrichTopProductOffers($offers, min(max($limit, 5), 8));
        return ProductNormalizer::aggregateProductOffers($offers, $limit);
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
