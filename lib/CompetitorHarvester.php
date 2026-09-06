<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/SnappExpressAPIClient.php';
require_once __DIR__ . '/OkalaAPIClient.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/ProductNormalizer.php';
require_once __DIR__ . '/Matcher.php';

/**
 * CompetitorHarvester
 * 
 * Handles harvesting, batch syncing, and persistent storage of
 * Snapp Express and Okala products and their price histories.
 */
class CompetitorHarvester
{
    /**
     * Default high-frequency supermarket categories / keywords for Snapp harvesting
     */
    public const DEFAULT_SNAPP_KEYWORDS = [
        'روغن', 'برنج', 'شیر', 'ماست', 'پنیر', 'کره', 'خامه', 'دوغ',
        'مایع ظرفشویی', 'شوینده', 'پودر لباسشویی', 'مایع دستشویی', 'شامپو', 'صابون', 'خمیر دندان', 'دستمال کاغذی',
        'تن ماهی', 'رب گوجه', 'چای', 'ماکارونی', 'حبوبات', 'قند و شکر', 'کنسرو',
        'بیسکویت', 'کیک', 'شکلات', 'چیپس', 'پفک', 'آبمیوه', 'نوشابه', 'دلستر', 'آب معدنی',
        'سس', 'خیارشور', 'زیتون', 'مربا', 'عسل', 'قهوه', 'زعفران', 'ادویه',
        'کاله', 'میهن', 'پگاه', 'زر ماکارون', 'اویلا', 'بهار', 'روژین', 'پریل', 'پرسیل', 'سافتلن', 'اکتیو', 'سن‌ایچ', 'گلستان'
    ];

    /**
     * Stores for Okala catalog harvesting with city metadata
     */
    public const OKALA_STORES = [
        '1983'  => ['name' => 'هایپرفامیلی', 'city' => 'مشهد'],
        '10241' => ['name' => 'افق کوروش خیابان امام', 'city' => 'مشهد'],
        '1001'  => ['name' => 'افق کوروش مرکزی تهران', 'city' => 'تهران'],
    ];

    /**
     * Upsert a normalized product into competitor_products and log price change into competitor_price_history.
     *
     * @param mysqli $conn
     * @param array<string, mixed> $item Normalized product from ProductNormalizer
     * @return array{action: string, price_changed: bool, product_id: string}
     */
    public static function upsertProduct(mysqli $conn, array $item): array
    {
        $platform = (string) ($item['platform'] ?? 'snapp');
        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $productId = trim((string) ($item['id'] ?? ''));

        if ($productId === '') {
            return ['action' => 'skipped', 'price_changed' => false, 'product_id' => ''];
        }

        $title = trim((string) ($item['title'] ?? 'بدون عنوان'));
        $price = (float) ($item['price'] ?? 0);
        $discountedPrice = (float) ($item['discounted_price'] ?? $price);
        $discountPct = (int) ($item['discount_percentage'] ?? 0);
        $stockCount = isset($item['stock_count']) && $item['stock_count'] !== null ? (int) $item['stock_count'] : null;
        $imageUrl = isset($item['image']) ? (string) $item['image'] : null;
        $vendorName = isset($item['vendor_name']) ? (string) $item['vendor_name'] : null;
        $city = !empty($item['city']) ? (string) $item['city'] : 'عمومی';

        // Auto-extract brand if brand is missing or empty
        $brandName = !empty($item['brand']) ? (string) $item['brand'] : Matcher::extractBrand($title);
        $categoryName = !empty($item['category']) ? (string) $item['category'] : 'عمومی';

        // Check if product already exists
        $stmtCheck = $conn->prepare("SELECT id, price, discounted_price, discount_percentage FROM competitor_products WHERE platform = ? AND platform_product_id = ?");
        if (!$stmtCheck) {
            return ['action' => 'error', 'price_changed' => false, 'product_id' => $productId];
        }

        $stmtCheck->bind_param('ss', $platform, $productId);
        $stmtCheck->execute();
        $existing = $stmtCheck->get_result()->fetch_assoc();
        $stmtCheck->close();

        $action = 'inserted';
        $priceChanged = false;

        if ($existing) {
            $action = 'updated';
            $oldPrice = (float) $existing['price'];
            $oldDiscounted = (float) $existing['discounted_price'];
            $oldDiscountPct = (int) $existing['discount_percentage'];

            // Detect if price or discount shifted
            if (abs($oldDiscounted - $discountedPrice) > 1.0 || abs($oldPrice - $price) > 1.0 || $oldDiscountPct !== $discountPct) {
                $priceChanged = true;
            }

            // Update existing record
            $stmtUp = $conn->prepare("UPDATE competitor_products 
                SET title = ?, brand_name = ?, category_name = ?, price = ?, discounted_price = ?, 
                    discount_percentage = ?, stock_count = ?, image_url = COALESCE(?, image_url), 
                    vendor_name = COALESCE(?, vendor_name), city = COALESCE(?, city), updated_at = NOW()
                WHERE platform = ? AND platform_product_id = ?");
            if ($stmtUp) {
                $stmtUp->bind_param(
                    'sssddiisssss',
                    $title,
                    $brandName,
                    $categoryName,
                    $price,
                    $discountedPrice,
                    $discountPct,
                    $stockCount,
                    $imageUrl,
                    $vendorName,
                    $city,
                    $platform,
                    $productId
                );
                $stmtUp->execute();
                $stmtUp->close();
            }
        } else {
            // Insert new product
            $priceChanged = true; // First recorded price point
            $stmtIn = $conn->prepare("INSERT INTO competitor_products 
                (platform, platform_product_id, title, brand_name, category_name, price, discounted_price, discount_percentage, stock_count, image_url, vendor_name, city, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            if ($stmtIn) {
                $stmtIn->bind_param(
                    'sssssddiisss',
                    $platform,
                    $productId,
                    $title,
                    $brandName,
                    $categoryName,
                    $price,
                    $discountedPrice,
                    $discountPct,
                    $stockCount,
                    $imageUrl,
                    $vendorName,
                    $city
                );
                $stmtIn->execute();
                $stmtIn->close();
            }
        }

        // Record to competitor_price_history if price changed or first insertion
        if ($priceChanged && ($discountedPrice > 0 || $price > 0)) {
            $stmtHist = $conn->prepare("INSERT INTO competitor_price_history 
                (platform, platform_product_id, price, discounted_price, discount_percentage, recorded_at)
                VALUES (?, ?, ?, ?, ?, NOW())");
            if ($stmtHist) {
                $stmtHist->bind_param('ssddi', $platform, $productId, $price, $discountedPrice, $discountPct);
                $stmtHist->execute();
                $stmtHist->close();
            }
        }

        return [
            'action'        => $action,
            'price_changed' => $priceChanged,
            'product_id'    => $productId,
        ];
    }

    /**
     * Harvest products from Okala store catalog
     *
     * @param mysqli $conn
     * @param string $storeId
     * @param int $pageSize
     * @param string $cityName
     * @return array{total_fetched: int, inserted: int, updated: int, price_changes: int}
     */
    public static function harvestOkalaCatalog(mysqli $conn, string $storeId = '1983', int $pageSize = 500, string $cityName = 'مشهد'): array
    {
        $headers = HeaderRotator::getOkalaHeaders();
        $url = "https://apigateway.okala.com/api/Search/v1/Product/Search?StoreIds={$storeId}&page=1&pageSize={$pageSize}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;
        $totalFetched = 0;

        if ($httpCode === 200 && is_string($response) && $response !== '') {
            $data = json_decode($response, true);
            $entities = $data['data']['entities'] ?? $data['entities'] ?? [];

            if (is_array($entities)) {
                $storeMeta = self::OKALA_STORES[$storeId] ?? null;
                $vendorName = $storeMeta['name'] ?? (($storeId === '1983') ? 'هایپرفامیلی' : 'افق کوروش');
                $city = $storeMeta['city'] ?? $cityName;

                foreach ($entities as $entity) {
                    $normalized = ProductNormalizer::normalizeOkala($entity);
                    if (!empty($normalized['id'])) {
                        $normalized['vendor_name'] = $vendorName;
                        $normalized['city'] = $city;
                        $res = self::upsertProduct($conn, $normalized);
                        $totalFetched++;
                        if ($res['action'] === 'inserted') $inserted++;
                        elseif ($res['action'] === 'updated') $updated++;
                        if ($res['price_changed']) $priceChanges++;
                    }
                }
            }
        }

        return [
            'total_fetched' => $totalFetched,
            'inserted'      => $inserted,
            'updated'       => $updated,
            'price_changes' => $priceChanges,
        ];
    }

    /**
     * Harvest products from Okala across all configured stores/branches
     */
    public static function harvestOkalaAllStores(mysqli $conn, array $storeIds = []): array
    {
        $targetStores = [];
        if (!empty($storeIds)) {
            foreach ($storeIds as $sId) {
                $meta = self::OKALA_STORES[$sId] ?? ['name' => 'افق کوروش', 'city' => 'مشهد'];
                $targetStores[] = ['store_id' => (string) $sId, 'name' => $meta['name'] ?? 'افق کوروش', 'city' => $meta['city'] ?? 'مشهد'];
            }
        } else {
            // Query active stores dynamically from database
            require_once __DIR__ . '/DataStore.php';
            $ds = new DataStore($conn);
            $dbShops = $ds->getCompetitorShops('okala', true);
            if (!empty($dbShops)) {
                foreach ($dbShops as $s) {
                    if (!empty($s['store_id'])) {
                        $targetStores[] = [
                            'store_id' => trim((string) $s['store_id']),
                            'name'     => (string) $s['name'],
                            'city'     => (string) ($s['city'] ?? 'مشهد'),
                        ];
                    }
                }
            }
            if (empty($targetStores)) {
                foreach (self::OKALA_STORES as $sId => $meta) {
                    $targetStores[] = [
                        'store_id' => (string) $sId,
                        'name'     => $meta['name'] ?? 'افق کوروش',
                        'city'     => $meta['city'] ?? 'مشهد',
                    ];
                }
            }
        }

        $totalFetched = 0;
        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;

        foreach ($targetStores as $store) {
            $sId = $store['store_id'];
            $cityName = $store['city'];
            $res = self::harvestOkalaCatalog($conn, (string) $sId, 500, $cityName);
            $totalFetched += $res['total_fetched'];
            $inserted += $res['inserted'];
            $updated += $res['updated'];
            $priceChanges += $res['price_changes'];
        }

        return [
            'total_fetched' => $totalFetched,
            'inserted'      => $inserted,
            'updated'       => $updated,
            'price_changes' => $priceChanges,
        ];
    }

    /**
     * Harvest products from Snapp Express across multiple cities & categories
     *
     * @param mysqli $conn
     * @param array<string> $keywords
     * @param int $itemsPerKeyword
     * @param array<string> $cities
     * @return array{total_fetched: int, inserted: int, updated: int, price_changes: int}
     */
    public static function harvestSnappCatalog(mysqli $conn, array $keywords = [], int $itemsPerKeyword = 35, array $cities = []): array
    {
        $snappClient = new SnappExpressAPIClient();
        $terms = !empty($keywords) ? $keywords : self::DEFAULT_SNAPP_KEYWORDS;
        $targetCities = !empty($cities) ? $cities : ['Tehran', 'Mashhad', 'Isfahan', 'Shiraz', 'Tabriz'];

        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;
        $totalFetched = 0;
        $seenIds = [];

        foreach ($terms as $term) {
            foreach ($targetCities as $cityKey) {
                try {
                    $results = $snappClient->searchCity($term, $cityKey, $itemsPerKeyword);
                    foreach ($results as $item) {
                        $id = (string) ($item['id'] ?? '');
                        if ($id === '' || isset($seenIds[$id])) {
                            continue;
                        }
                        $seenIds[$id] = true;

                        $item['vendor_name'] = 'اسنپ اکسپرس (' . ($item['city'] ?? 'عمومی') . ')';
                        $res = self::upsertProduct($conn, $item);
                        $totalFetched++;
                        if ($res['action'] === 'inserted') $inserted++;
                        elseif ($res['action'] === 'updated') $updated++;
                        if ($res['price_changed']) $priceChanges++;
                    }
                } catch (Throwable $e) {
                    error_log("Snapp Harvest Error on '$term' in '$cityKey': " . $e->getMessage());
                }
            }
        }

        return [
            'total_fetched' => $totalFetched,
            'inserted'      => $inserted,
            'updated'       => $updated,
            'price_changes' => $priceChanges,
        ];
    }

    /**
     * Run an end-to-end automated competitor synchronization with database logging
     *
     * @param mysqli $conn
     * @param string $target 'all' | 'snapp' | 'okala'
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function runAutomatedSync(mysqli $conn, string $target = 'all', array $options = []): array
    {
        $startTime = microtime(true);
        $citiesProcessed = 'Tehran, Mashhad, Isfahan, Shiraz, Tabriz';

        // 1. Create running log
        $stmtLog = $conn->prepare("INSERT INTO competitor_sync_logs (target, status, cities_processed, started_at) VALUES (?, 'running', ?, NOW())");
        $logId = 0;
        if ($stmtLog) {
            $stmtLog->bind_param('ss', $target, $citiesProcessed);
            $stmtLog->execute();
            $logId = (int) $conn->insert_id;
            $stmtLog->close();
        }

        $okalaStats = ['total_fetched' => 0, 'inserted' => 0, 'updated' => 0, 'price_changes' => 0];
        $snappStats = ['total_fetched' => 0, 'inserted' => 0, 'updated' => 0, 'price_changes' => 0];
        $status = 'success';
        $errorMsg = null;

        try {
            if ($target === 'all' || $target === 'okala') {
                $okalaStats = self::harvestOkalaAllStores($conn);
            }

            if ($target === 'all' || $target === 'snapp') {
                $snappKeywords = $options['snapp_keywords'] ?? [];
                $snappCities = $options['snapp_cities'] ?? ['Tehran', 'Mashhad', 'Isfahan', 'Shiraz', 'Tabriz'];
                $snappStats = self::harvestSnappCatalog($conn, $snappKeywords, 35, $snappCities);
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $errorMsg = $e->getMessage();
            error_log("Competitor Sync Failed: " . $errorMsg);
        }

        $duration = (int) round(microtime(true) - $startTime);
        $totalFetched = $okalaStats['total_fetched'] + $snappStats['total_fetched'];
        $newInserted = $okalaStats['inserted'] + $snappStats['inserted'];
        $itemsUpdated = $okalaStats['updated'] + $snappStats['updated'];
        $priceChangesLogged = $okalaStats['price_changes'] + $snappStats['price_changes'];

        $details = json_encode([
            'okala'    => $okalaStats,
            'snapp'    => $snappStats,
            'duration' => $duration,
            'error'    => $errorMsg,
        ], JSON_UNESCAPED_UNICODE);

        // 2. Finalize log record
        if ($logId > 0) {
            $stmtUp = $conn->prepare("UPDATE competitor_sync_logs 
                SET completed_at = NOW(), status = ?, total_fetched = ?, new_inserted = ?, 
                    items_updated = ?, price_changes_logged = ?, duration_seconds = ?, details = ?
                WHERE id = ?");
            if ($stmtUp) {
                $stmtUp->bind_param('siiiiisi', $status, $totalFetched, $newInserted, $itemsUpdated, $priceChangesLogged, $duration, $details, $logId);
                $stmtUp->execute();
                $stmtUp->close();
            }
        }

        return [
            'log_id'               => $logId,
            'status'               => $status,
            'target'               => $target,
            'duration_seconds'     => $duration,
            'total_fetched'        => $totalFetched,
            'new_inserted'         => $newInserted,
            'items_updated'        => $itemsUpdated,
            'price_changes_logged' => $priceChangesLogged,
            'okala'                => $okalaStats,
            'snapp'                => $snappStats,
            'error'                => $errorMsg,
        ];
    }

    /**
     * Check if competitor catalogs need initial seed/sync
     *
     * @param mysqli $conn
     * @return array{snapp_count: int, okala_count: int, needs_seed: bool}
     */
    public static function checkCatalogStatus(mysqli $conn): array
    {
        $snappCount = 0;
        $okalaCount = 0;

        $resS = $conn->query("SELECT COUNT(*) FROM competitor_products WHERE platform = 'snapp'");
        if ($resS) {
            $snappCount = (int) $resS->fetch_row()[0];
        }

        $resO = $conn->query("SELECT COUNT(*) FROM competitor_products WHERE platform = 'okala'");
        if ($resO) {
            $okalaCount = (int) $resO->fetch_row()[0];
        }

        return [
            'snapp_count' => $snappCount,
            'okala_count' => $okalaCount,
            'needs_seed'  => ($snappCount === 0 || $okalaCount === 0),
        ];
    }
}
