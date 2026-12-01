<?php
declare(strict_types=1);

// Set JSON and CORS response headers
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    if (!headers_sent()) {
        http_response_code(200);
    }
    exit;
}

require_once __DIR__ . '/../lib/EnvLoader.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/DataStore.php';
require_once __DIR__ . '/../lib/SnappExpressAPIClient.php';
require_once __DIR__ . '/../lib/OkalaAPIClient.php';
require_once __DIR__ . '/../lib/ErpConnector.php';
require_once __DIR__ . '/../lib/TokenSetRatio.php';
require_once __DIR__ . '/../lib/Matcher.php';
require_once __DIR__ . '/../lib/PriceAnalyzer.php';
require_once __DIR__ . '/../lib/BatchMatcher.php';
require_once __DIR__ . '/../lib/CompetitorHarvester.php';
require_once __DIR__ . '/../lib/BranchDiscoveryService.php';
require_once __DIR__ . '/../lib/JalaliDate.php';

// Load .env
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    EnvLoader::load($envFile);
}

$route = $_GET['route'] ?? $_POST['route'] ?? 'health';

// Parse incoming JSON body for POST requests if provided
$requestData = [];
if ($method === 'POST') {
    $rawInput = file_get_contents('php://input');
    if ($rawInput !== false && $rawInput !== '') {
        $decoded = json_decode($rawInput, true);
        if (is_array($decoded)) {
            $requestData = $decoded;
        }
    }
    $requestData = array_merge($_POST, $requestData);
}

$dataStore = new DataStore();

try {
    switch ($route) {
        // ==========================================
        // Route: health
        // ==========================================
        case 'health':
            $dbHealthy = $dataStore->isHealthy();
            echo json_encode([
                'status'    => 'ok',
                'timestamp' => date('Y-m-d H:i:s'),
                'php'       => PHP_VERSION,
                'database'  => [
                    'connected' => $dbHealthy,
                    'driver'    => 'mysqli',
                    'name'      => env('DB_NAME', 'ghimatha'),
                ],
                'catalog_count' => $dbHealthy ? $dataStore->getProductCount() : null,
                'apis' => [
                    'snapp' => env('SNAPP_EXPRESS_BASE_URL', 'https://svc.snapp.market'),
                    'okala' => env('OKALA_BASE_URL', 'https://apigateway.okala.com/api'),
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: framework-products (Internal catalog)
        // ==========================================
        case 'framework-products':
            $search = (string) ($_GET['search'] ?? $requestData['search'] ?? '');
            $hasPage = isset($_GET['page']) || isset($requestData['page']);
            $page   = (int)    ($_GET['page']   ?? $requestData['page'] ?? 1);
            $limit  = isset($_GET['limit']) || isset($requestData['limit']) ? (int) ($_GET['limit'] ?? $requestData['limit']) : 50;
            $all    = isset($_GET['all']) || isset($requestData['all']) || ($limit === 0);

            if ($all) {
                $products = $dataStore->getProducts($search, 0);
                echo json_encode([
                    'status' => 'success',
                    'count'  => count($products),
                    'total'  => count($products),
                    'data'   => $products,
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            } else {
                $paginated = $dataStore->getProductsPaginated($search, $page, $limit);
                echo json_encode([
                    'status'      => 'success',
                    'count'       => count($paginated['data']),
                    'total'       => $paginated['total'],
                    'page'        => $paginated['page'],
                    'limit'       => $paginated['limit'],
                    'total_pages' => $paginated['total_pages'],
                    'data'        => $paginated['data'],
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            }
            break;

        // ==========================================
        // Route: snapp-search (Dedicated Snapp Express Search)
        // ==========================================
        case 'snapp-search':
            $rawTerm = (string) ($requestData['query'] ?? $_GET['query'] ?? '');
            $rawTerm = trim($rawTerm);

            if ($rawTerm === '') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Query is required',
                    'data'    => []
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $term = Matcher::cleanProductName($rawTerm);
            $snappClient = new SnappExpressAPIClient();
            $items = $snappClient->search($term, null, null, 20);

            // Auto-persist multi-shop offers & aggregated summary to competitor catalog
            $conn = $dataStore->getConnection();
            if ($conn && !empty($items)) {
                CompetitorHarvester::upsertProductsBatch($conn, $items);
            }

            echo json_encode([
                'status' => 'success',
                'query'  => $term,
                'count'  => count($items),
                'data'   => $items,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: okala-search (Dedicated Okala Search)
        // ==========================================
        case 'okala-search':
            $rawTerm = (string) ($requestData['query'] ?? $_GET['query'] ?? '');
            $rawTerm = trim($rawTerm);

            if ($rawTerm === '') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Query is required',
                    'data'    => []
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $term = Matcher::cleanProductName($rawTerm);
            $okalaClient = new OkalaAPIClient();
            $items = $okalaClient->search($term, 20);

            // Auto-persist multi-shop offers & aggregated summary to competitor catalog
            $conn = $dataStore->getConnection();
            if ($conn && !empty($items)) {
                CompetitorHarvester::upsertProductsBatch($conn, $items);
            }

            echo json_encode([
                'status' => 'success',
                'query'  => $term,
                'count'  => count($items),
                'data'   => $items,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: competitor-products (Stored Snapp/Okala Catalog with Pagination)
        // ==========================================
        case 'competitor-products':
            $platform       = strtolower(trim((string) ($_GET['platform'] ?? $requestData['platform'] ?? 'snapp')));
            $platform       = ($platform === 'okala') ? 'okala' : 'snapp';
            $search         = trim((string) ($_GET['search'] ?? $requestData['search'] ?? ''));
            $category       = trim((string) ($_GET['category'] ?? $requestData['category'] ?? ''));
            $brand          = trim((string) ($_GET['brand'] ?? $requestData['brand'] ?? ''));
            $supplier       = trim((string) ($_GET['supplier'] ?? $_GET['vendor'] ?? $requestData['supplier'] ?? $requestData['vendor'] ?? ''));
            $discountFilter = trim((string) ($_GET['discount_filter'] ?? $requestData['discount_filter'] ?? 'all'));
            $page           = max(1, (int) ($_GET['page'] ?? $requestData['page'] ?? 1));
            $limit          = isset($_GET['limit']) || isset($requestData['limit']) ? (int) ($_GET['limit'] ?? $requestData['limit']) : 50;
            $sortBy         = trim((string) ($_GET['sort_by'] ?? $requestData['sort_by'] ?? 'updated_at'));
            $sortDir        = trim((string) ($_GET['sort_dir'] ?? $requestData['sort_dir'] ?? 'desc'));

            $paginated = $dataStore->getCompetitorProductsPaginated(
                $platform,
                $search,
                $category,
                $brand,
                $discountFilter,
                $page,
                $limit,
                $sortBy,
                $sortDir,
                $supplier
            );

            $stats = $dataStore->getCompetitorCatalogStats($platform);
            $filterOptions = $dataStore->getCompetitorFilterOptions($platform);

            echo json_encode([
                'status'      => 'success',
                'platform'    => $platform,
                'stats'       => $stats,
                'categories'  => $filterOptions['categories'] ?? [],
                'brands'      => $filterOptions['brands'] ?? [],
                'suppliers'   => $filterOptions['suppliers'] ?? [],
                'vendors'     => $filterOptions['vendors'] ?? [],
                'total'       => $paginated['total'],
                'page'        => $paginated['page'],
                'limit'       => $paginated['limit'],
                'total_pages' => $paginated['total_pages'],
                'count'       => count($paginated['data']),
                'data'        => $paginated['data'],
                'products'    => $paginated['data'],
                'pagination'  => [
                    'total_records' => $paginated['total'],
                    'page'          => $paginated['page'],
                    'limit'         => $paginated['limit'],
                    'total_pages'   => $paginated['total_pages'],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: competitor-price-history (Price Fluctuation History & Stats)
        // ==========================================
        case 'competitor-price-history':
            $platform  = strtolower(trim((string) ($_GET['platform'] ?? $requestData['platform'] ?? 'snapp')));
            $platform  = ($platform === 'okala') ? 'okala' : 'snapp';
            $productId = trim((string) ($_GET['product_id'] ?? $requestData['product_id'] ?? ''));

            if ($productId === '') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'product_id parameter is required',
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $historyData = $dataStore->getCompetitorDetailedPriceHistory($platform, $productId, 60);

            echo json_encode([
                'status'   => 'success',
                'platform' => $platform,
                'product'  => $historyData['product'],
                'offers'   => $historyData['offers'] ?? [],
                'stats'    => $historyData['stats'],
                'history'  => $historyData['history'],
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: sync-competitor-catalog (Batch Harvesting of Snapp/Okala)
        // ==========================================
        case 'sync-competitor-catalog':
            set_time_limit(1800);
            $platform = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'all')));
            $conn = $dataStore->getConnection();

            if (!$conn) {
                echo json_encode(['status' => 'error', 'message' => 'Database connection failed'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $results = [
                'snapp' => ['total_fetched' => 0, 'inserted' => 0, 'updated' => 0, 'price_changes' => 0, 'errors' => []],
                'okala' => ['total_fetched' => 0, 'inserted' => 0, 'updated' => 0, 'price_changes' => 0, 'errors' => []],
            ];

            if ($platform === 'okala' || $platform === 'all') {
                $results['okala'] = CompetitorHarvester::harvestOkalaAllStores($conn);
            }

            if ($platform === 'snapp' || $platform === 'all') {
                $results['snapp'] = CompetitorHarvester::harvestSnappCatalog($conn);
            }

            $snappStats = $dataStore->getCompetitorCatalogStats('snapp');
            $okalaStats = $dataStore->getCompetitorCatalogStats('okala');
            $allErrors = array_merge($results['okala']['errors'] ?? [], $results['snapp']['errors'] ?? []);
            $totalFetched = ($results['okala']['total_fetched'] ?? 0) + ($results['snapp']['total_fetched'] ?? 0);

            if ($totalFetched === 0 && !empty($allErrors)) {
                $syncStatus = 'error';
                $syncMessage = 'خطا در دریافت اطلاعات: ' . implode(' | ', array_slice($allErrors, 0, 5));
            } elseif (!empty($allErrors)) {
                $syncStatus = 'success';
                $syncMessage = 'همگام‌سازی انجام شد (' . count($allErrors) . ' مورد خطا/هشدار داشت)';
            } else {
                $syncStatus = 'success';
                $syncMessage = 'همگام‌سازی کاتالوگ با موفقیت انجام شد';
            }

            echo json_encode([
                'status'   => $syncStatus,
                'message'  => $syncMessage,
                'warnings' => $allErrors,
                'results'  => $results,
                'stats'    => [
                    'snapp' => $snappStats,
                    'okala' => $okalaStats,
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: sync-plan (Build Chunked Tasks for Progressive UI Sync)
        // ==========================================
        case 'sync-plan':
            set_time_limit(300);
            $platform = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'all')));
            $quick = filter_var($requestData['quick'] ?? $_GET['quick'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $recordLog = filter_var($requestData['record_log'] ?? $_GET['record_log'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $conn = $dataStore->getConnection();

            if (!$conn) {
                echo json_encode(['status' => 'error', 'message' => 'اتصال دیتابیس برقرار نشد'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $plan = CompetitorHarvester::buildSyncPlan($conn, $platform, $quick);
            $logId = 0;
            if ($recordLog && !empty($plan['tasks'])) {
                $logTarget = in_array($platform, ['okala', 'snapp', 'all'], true) ? $platform : 'all';
                $logId = CompetitorHarvester::startSyncLog($conn, $logTarget);
            }

            echo json_encode([
                'status'   => (!empty($plan['tasks']) || empty($plan['warnings'])) ? 'success' : 'error',
                'log_id'   => $logId,
                'tasks'    => $plan['tasks'],
                'warnings' => $plan['warnings'],
                'message'  => empty($plan['tasks']) && !empty($plan['warnings'])
                    ? implode(' | ', $plan['warnings'])
                    : 'برنامه همگام‌سازی آماده شد',
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: sync-chunk (Execute One Chunked Sync Task)
        // ==========================================
        case 'sync-chunk':
            set_time_limit(300);
            $conn = $dataStore->getConnection();

            if (!$conn) {
                echo json_encode(['status' => 'error', 'message' => 'اتصال دیتابیس برقرار نشد'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $task = is_array($requestData['task'] ?? null) ? $requestData['task'] : $requestData;
            $chunkRes = CompetitorHarvester::runSyncChunk($conn, $task);

            echo json_encode($chunkRes, JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: sync-finalize (Record Chunked Sync Completion & Return Stats)
        // ==========================================
        case 'sync-finalize':
            $conn = $dataStore->getConnection();

            if (!$conn) {
                echo json_encode(['status' => 'error', 'message' => 'اتصال دیتابیس برقرار نشد'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $logId = (int) ($requestData['log_id'] ?? 0);
            $platform = strtolower(trim((string) ($requestData['platform'] ?? 'all')));
            $duration = max(0, (int) ($requestData['duration_seconds'] ?? 0));
            $totalFetched = max(0, (int) ($requestData['total_fetched'] ?? 0));
            $newInserted = max(0, (int) ($requestData['new_inserted'] ?? 0));
            $itemsUpdated = max(0, (int) ($requestData['items_updated'] ?? 0));
            $priceChanges = max(0, (int) ($requestData['price_changes_logged'] ?? 0));
            $warnings = is_array($requestData['warnings'] ?? null) ? $requestData['warnings'] : [];

            $finalStatus = ($totalFetched === 0 && !empty($warnings)) ? 'failed' : 'success';
            if ($logId > 0) {
                CompetitorHarvester::finishSyncLog(
                    $conn,
                    $logId,
                    $finalStatus,
                    [
                        'total_fetched'        => $totalFetched,
                        'new_inserted'         => $newInserted,
                        'items_updated'        => $itemsUpdated,
                        'price_changes_logged' => $priceChanges,
                    ],
                    $duration,
                    [
                        'platform' => $platform,
                        'duration' => $duration,
                        'warnings' => array_slice($warnings, 0, 50),
                        'error'    => !empty($warnings) ? implode('; ', array_slice($warnings, 0, 10)) : null,
                    ]
                );
            }

            echo json_encode([
                'status'   => $finalStatus,
                'warnings' => $warnings,
                'stats'    => [
                    'snapp' => $dataStore->getCompetitorCatalogStats('snapp'),
                    'okala' => $dataStore->getCompetitorCatalogStats('okala'),
                ],
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: refresh-competitor-item (Live Multi-Shop Check of a Single Competitor Product)
        // ==========================================
        case 'refresh-competitor-item':
            $platform  = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'snapp')));
            $platform  = ($platform === 'okala') ? 'okala' : 'snapp';
            $productId = trim((string) ($requestData['product_id'] ?? $_GET['product_id'] ?? ''));
            $title     = trim((string) ($requestData['title'] ?? $_GET['title'] ?? ''));

            if ($productId === '') {
                echo json_encode(['status' => 'error', 'message' => 'product_id is required'], JSON_UNESCAPED_UNICODE);
                break;
            }

            if ($title === '') {
                $existingProd = $dataStore->findCompetitorProductByCode($platform, $productId);
                if ($existingProd && !empty($existingProd['title'])) {
                    $title = (string) $existingProd['title'];
                }
            }

            $query = ($title !== '') ? Matcher::cleanProductName($title) : $productId;
            $conn = $dataStore->getConnection();
            $foundOffers = [];

            if ($platform === 'snapp') {
                $snappClient = new SnappExpressAPIClient();
                $foundOffers = $snappClient->fetchProductAcrossAllShops($productId, $query);
                if (empty($foundOffers)) {
                    $items = $snappClient->search($query, null, null, 15);
                    foreach ($items as $it) {
                        if ((string) ($it['id'] ?? '') === $productId) {
                            $foundOffers = !empty($it['offers']) ? [$it] : [$it];
                            break;
                        }
                    }
                    if (empty($foundOffers) && !empty($items)) {
                        foreach ($items as $it) {
                            if (mb_stripos((string) ($it['title'] ?? ''), $query) !== false) {
                                $foundOffers[] = $it;
                                break;
                            }
                        }
                    }
                }
            } else {
                $okalaClient = new OkalaAPIClient();
                $foundOffers = $okalaClient->fetchProductAcrossAllStores($productId);
                if (empty($foundOffers) && $query !== $productId) {
                    $items = $okalaClient->search($query, 15);
                    foreach ($items as $it) {
                        if ((string) ($it['id'] ?? '') === $productId || mb_stripos((string) ($it['title'] ?? ''), $query) !== false) {
                            $foundOffers[] = $it;
                            break;
                        }
                    }
                }
            }

            if ($conn && !empty($foundOffers)) {
                CompetitorHarvester::upsertProductsBatch($conn, $foundOffers);
            }

            $historyData = $dataStore->getCompetitorDetailedPriceHistory($platform, $productId, 60);
            $updatedItem = $dataStore->findCompetitorProductByCode($platform, $productId);
            $shopsFound = count($historyData['offers'] ?? []);

            echo json_encode([
                'status'       => 'success',
                'message'      => !empty($foundOffers)
                    ? "قیمت و تخفیف کالا از {$shopsFound} فروشگاه فعال بروزرسانی شد"
                    : 'کالا در استعلام زنده یافت نشد، آخرین وضعیت ثبت‌شده حفظ شد',
                'updated_item' => $updatedItem,
                'shops_found'  => $shopsFound,
                'history_data' => $historyData,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: competitor-product-offers (Per-Shop Prices Breakdown)
        // ==========================================
        case 'competitor-product-offers':
            $platform  = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'snapp')));
            $platform  = ($platform === 'okala') ? 'okala' : 'snapp';
            $productId = trim((string) ($requestData['product_id'] ?? $_GET['product_id'] ?? ''));

            if ($productId === '') {
                echo json_encode(['status' => 'error', 'message' => 'product_id is required'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $product = $dataStore->findCompetitorProductByCode($platform, $productId);
            $offers = $dataStore->getProductOffers($platform, $productId);

            echo json_encode([
                'status'  => 'success',
                'product' => $product,
                'count'   => count($offers),
                'offers'  => $offers,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: competitor-catalog-stats (Dashboard Counts)
        // ==========================================
        case 'competitor-catalog-stats':
            $snappStats = $dataStore->getCompetitorCatalogStats('snapp');
            $okalaStats = $dataStore->getCompetitorCatalogStats('okala');

            echo json_encode([
                'status' => 'success',
                'stats'  => [
                    'snapp' => $snappStats,
                    'okala' => $okalaStats,
                ],
                'snapp'  => $snappStats,
                'okala'  => $okalaStats,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: trigger-cron-sync (Manual / Web Trigger for Cron Synchronization)
        // ==========================================
        case 'trigger-cron-sync':
            set_time_limit(1800);
            $target = strtolower(trim((string) ($requestData['target'] ?? $_GET['target'] ?? 'all')));
            $conn = $dataStore->getConnection();

            if (!$conn) {
                echo json_encode(['status' => 'error', 'message' => 'اتصال دیتابیس برقرار نشد'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $syncRes = CompetitorHarvester::runAutomatedSync($conn, $target);

            echo json_encode([
                'status'  => $syncRes['status'],
                'message' => ($syncRes['status'] === 'success')
                    ? 'همگام‌سازی چندشهری با موفقیت به پایان رسید'
                    : ('خطا در همگام‌سازی: ' . ($syncRes['error'] ?? 'خطای نامشخص')),
                'data'    => $syncRes,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: competitor-sync-status (Get Last Cron Execution Logs)
        // ==========================================
        case 'competitor-sync-status':
            $conn = $dataStore->getConnection();
            $recentLogs = [];
            $lastRun = null;

            if ($conn) {
                $q = $conn->query("SELECT id, started_at, completed_at, target, status, cities_processed, total_fetched, new_inserted, items_updated, price_changes_logged, duration_seconds, details FROM competitor_sync_logs ORDER BY id DESC LIMIT 5");
                if ($q) {
                    while ($row = $q->fetch_assoc()) {
                        if ($row['details']) {
                            $row['details'] = json_decode($row['details'], true);
                        }
                        $row['started_at_jalali'] = JalaliDate::format($row['started_at'] ?? null, 'Y/m/d H:i');
                        $row['completed_at_jalali'] = JalaliDate::format($row['completed_at'] ?? null, 'Y/m/d H:i');
                        $row['relative_time'] = JalaliDate::toRelative($row['completed_at'] ?: ($row['started_at'] ?? null));
                        $recentLogs[] = $row;
                    }
                }
                if (!empty($recentLogs)) {
                    $lastRun = $recentLogs[0];
                }
            }

            $schedule = CompetitorHarvester::getSyncSchedule(dirname(__DIR__));
            $schedule['summary_snapp'] = CompetitorHarvester::formatSyncScheduleSummary($schedule, 'snapp');
            $schedule['summary_okala'] = CompetitorHarvester::formatSyncScheduleSummary($schedule, 'okala');

            echo json_encode([
                'status'           => 'success',
                'last_run'         => $lastRun,
                'recent_logs'      => $recentLogs,
                'schedule'         => $schedule,
                'supported_cities' => array_keys(SnappExpressAPIClient::CITIES),
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: live-search (Dual Competitor Search)
        // ==========================================
        case 'live-search':
            $rawTerm = (string) ($requestData['query'] ?? $_GET['query'] ?? '');
            $rawTerm = trim($rawTerm);

            if ($rawTerm === '') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Search query parameter (query) is required',
                    'data'    => ['snapp' => [], 'okala' => []]
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $term = Matcher::cleanProductName($rawTerm);
            $snappClient = new SnappExpressAPIClient();
            $okalaClient = new OkalaAPIClient();

            // Fetch from Snapp Express
            $snappResults = [];
            try {
                $snappResults = $snappClient->search($term, null, null, 10);
            } catch (Throwable $e) {
                error_log("Snapp Search Error: " . $e->getMessage());
            }

            // Fetch from Okala
            $okalaResults = [];
            try {
                $okalaResults = $okalaClient->search($term, 10);
            } catch (Throwable $e) {
                error_log("Okala Search Error: " . $e->getMessage());
            }

            // Persist live multi-shop results to competitor catalog & offers table
            $conn = $dataStore->getConnection();
            if ($conn && (!empty($snappResults) || !empty($okalaResults))) {
                CompetitorHarvester::upsertProductsBatch($conn, array_merge($snappResults, $okalaResults));
            }

            echo json_encode([
                'status' => 'success',
                'query'  => $term,
                'data'   => [
                    'snapp' => [
                        'count' => count($snappResults),
                        'items' => $snappResults,
                    ],
                    'okala' => [
                        'count' => count($okalaResults),
                        'items' => $okalaResults,
                    ]
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: match-product (Multi-Criteria Matcher)
        // ==========================================
        case 'match-product':
            $myProductCode = (string) ($requestData['my_product_code'] ?? $_GET['my_product_code'] ?? '');
            $customQuery   = (string) ($requestData['query'] ?? $_GET['query'] ?? '');

            $targetProduct = null;

            if ($myProductCode !== '') {
                $targetProduct = $dataStore->getProductByCode($myProductCode);
            }

            if (!$targetProduct && $customQuery !== '') {
                $targetProduct = [
                    'my_product_code' => $myProductCode ?: 'CUSTOM',
                    'product_name'    => $customQuery,
                    'brand_name'      => Matcher::extractBrand($customQuery),
                    'category_name'   => 'عمومی',
                    'company_price'   => (float) ($requestData['company_price'] ?? 0),
                    'consumer_price'  => (float) ($requestData['consumer_price'] ?? 0),
                    'barcode'         => '',
                    'snap_product_code' => null,
                    'okala_product_code' => null,
                ];
            }

            if (!$targetProduct) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Internal product not found or query missing',
                    'data'    => null
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $forceLive = !empty($_POST['force_live']) || !empty($_GET['force_live']) || !empty($requestData['force_live']);
            $startMatchTime = microtime(true);

            $snappCandidates = [];
            $snappSource = 'database';
            $okalaCandidates = [];
            $okalaSource = 'database';

            if (!$forceLive) {
                // Search local database first (Database-First)
                $dbSnapp = $dataStore->searchCompetitorCandidates('snapp', $targetProduct['product_name'], $targetProduct['brand_name'] ?? null, 40);
                if (!empty($dbSnapp)) {
                    $snappCandidates = Matcher::evaluateCandidates($targetProduct, $dbSnapp);
                }

                $dbOkala = $dataStore->searchCompetitorCandidates('okala', $targetProduct['product_name'], $targetProduct['brand_name'] ?? null, 40);
                if (!empty($dbOkala)) {
                    $okalaCandidates = Matcher::evaluateCandidates($targetProduct, $dbOkala);
                }
            }

            $bestSnapp = !empty($snappCandidates) ? $snappCandidates[0] : null;
            $bestOkala = !empty($okalaCandidates) ? $okalaCandidates[0] : null;

            // If no match in DB or force_live requested, fallback to live external API
            $needLiveSnapp = $forceLive || empty($snappCandidates) || ($bestSnapp && ($bestSnapp['match_score'] ?? 0) < 45.0);
            $needLiveOkala = $forceLive || empty($okalaCandidates) || ($bestOkala && ($bestOkala['match_score'] ?? 0) < 45.0);

            if ($needLiveSnapp || $needLiveOkala) {
                require_once __DIR__ . '/../lib/CompetitorHarvester.php';
                $searchTerm = Matcher::generateSearchQuery($targetProduct['product_name'], $targetProduct['brand_name'] ?? null);

                if ($needLiveSnapp) {
                    try {
                        $snappClient = new SnappExpressAPIClient();
                        $rawSnapp = $snappClient->search($searchTerm, null, null, 15);
                        if (!empty($rawSnapp)) {
                            $liveSnappCandidates = Matcher::evaluateCandidates($targetProduct, $rawSnapp);
                            if (!empty($liveSnappCandidates)) {
                                $snappCandidates = $liveSnappCandidates;
                                $snappSource = 'live_api';
                                // Upsert newly discovered candidates into competitor_products
                                foreach ($rawSnapp as $item) {
                                    CompetitorHarvester::upsertProduct($conn, $item);
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        error_log("Matcher Live Snapp Error: " . $e->getMessage());
                    }
                }

                if ($needLiveOkala) {
                    try {
                        $okalaClient = new OkalaAPIClient();
                        $rawOkala = $okalaClient->search($searchTerm, 15);
                        if (!empty($rawOkala)) {
                            $liveOkalaCandidates = Matcher::evaluateCandidates($targetProduct, $rawOkala);
                            if (!empty($liveOkalaCandidates)) {
                                $okalaCandidates = $liveOkalaCandidates;
                                $okalaSource = 'live_api';
                                // Upsert newly discovered candidates into competitor_products
                                foreach ($rawOkala as $item) {
                                    CompetitorHarvester::upsertProduct($conn, $item);
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        error_log("Matcher Live Okala Error: " . $e->getMessage());
                    }
                }
            }

            $bestSnapp = !empty($snappCandidates) ? $snappCandidates[0] : null;
            $bestOkala = !empty($okalaCandidates) ? $okalaCandidates[0] : null;
            $durationMs = round((microtime(true) - $startMatchTime) * 1000, 1);

            echo json_encode([
                'status'           => 'success',
                'internal_product' => $targetProduct,
                'sources'          => [
                    'snapp' => $snappSource,
                    'okala' => $okalaSource,
                ],
                'duration_ms'      => $durationMs,
                'best_matches'     => [
                    'snapp' => $bestSnapp,
                    'okala' => $bestOkala,
                ],
                'candidates'       => [
                    'snapp' => $snappCandidates,
                    'okala' => $okalaCandidates,
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: download-matcher-template (Excel template)
        // ==========================================
        case 'download-matcher-template':
            BatchMatcher::streamBlankTemplate();
            break;

        // ==========================================
        // Route: download-matcher-catalog (Full catalog with current mappings)
        // ==========================================
        case 'download-matcher-catalog':
            BatchMatcher::streamCatalogWithMappings($dataStore);
            break;

        // ==========================================
        // Route: upload-batch-matching (Bulk Excel/CSV upload)
        // ==========================================
        case 'upload-batch-matching':
            if ($method !== 'POST') {
                echo json_encode(['status' => 'error', 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                echo json_encode(['status' => 'error', 'message' => 'لطفاً یک فایل معتبر اکسل (.xlsx / .xls) یا CSV انتخاب کنید.'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $tmpPath = $_FILES['file']['tmp_name'];
            $origName = $_FILES['file']['name'];

            $parsedRows = BatchMatcher::parseUploadedFile($tmpPath, $origName);
            if (empty($parsedRows)) {
                echo json_encode([
                    'status' => 'error', 
                    'message' => 'فرمت فایل معتبر نیست یا هیچ ردیف اطلاعاتی قابل استخراج در فایل یافت نشد. لطفاً از فایل نمونه استفاده کنید.'
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn = $dataStore->getConnection() ?? get_db_connection();
            $result = BatchMatcher::applyBatchMatches($parsedRows, $conn);
            echo json_encode(array_merge([
                'status' => $result['success'] ? 'success' : 'error'
            ], $result), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: run-batch-automatch (Intelligent Auto-Matcher with Review Queue)
        // ==========================================
        case 'run-batch-automatch':
            $batchLimit    = max(1, min(100, (int) ($_GET['limit'] ?? $requestData['limit'] ?? 10)));
            $offset        = max(0, (int) ($_GET['offset'] ?? $requestData['offset'] ?? 0));
            $excludeCodes  = is_array($requestData['exclude_codes'] ?? null) ? $requestData['exclude_codes'] : [];
            $specificCodes = $requestData['product_codes'] ?? null;
            $category      = trim((string) ($requestData['category'] ?? $_GET['category'] ?? ''));
            $brand         = trim((string) ($requestData['brand'] ?? $_GET['brand'] ?? ''));
            $infoOnly      = isset($_GET['info']) || !empty($requestData['info']);

            $totalUnmapped = $dataStore->getUnmappedProductsCount($excludeCodes, $category, $brand);

            if ($infoOnly) {
                echo json_encode([
                    'status'         => 'success',
                    'total_unmapped' => $totalUnmapped,
                    'offset'         => $offset,
                    'limit'          => $batchLimit,
                    'category'       => $category,
                    'brand'          => $brand,
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                break;
            }

            $targetProducts = [];
            if (is_array($specificCodes) && !empty($specificCodes)) {
                foreach ($specificCodes as $c) {
                    $p = $dataStore->getProductByCode((string)$c);
                    if ($p) {
                        $targetProducts[] = $p;
                    }
                }
            } else {
                $targetProducts = $dataStore->getUnmappedProducts($batchLimit, $offset, $excludeCodes, $category, $brand);
            }

            if (empty($targetProducts)) {
                echo json_encode([
                    'status'             => 'success',
                    'message'            => 'تمام کالاهای کاتالوگ تطبیق یافته‌اند یا کالای دیگری برای بررسی در این موقعیت یافت نشد.',
                    'total_evaluated'    => 0,
                    'offset'             => $offset,
                    'limit'              => $batchLimit,
                    'category'           => $category,
                    'brand'              => $brand,
                    'total_unmapped'     => $totalUnmapped,
                    'has_more'           => false,
                    'next_offset'        => $offset,
                    'auto_matched_count' => 0,
                    'review_required_count' => 0,
                    'not_found_count'    => 0,
                    'auto_matched'       => [],
                    'review_required'    => [],
                    'not_found'          => [],
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                break;
            }

            $autoResults = BatchMatcher::runAutoMatchBatch($targetProducts, $dataStore);

            $countInBatch = count($targetProducts);
            $nextOffset = $offset + $countInBatch;
            $remaining = max(0, $totalUnmapped - $nextOffset);
            $hasMore = ($countInBatch === $batchLimit && $remaining > 0);

            echo json_encode(array_merge([
                'status'             => 'success',
                'message'            => 'ارزیابی خودکار دسته‌جمعی با موفقیت به پایان رسید.',
                'offset'             => $offset,
                'limit'              => $batchLimit,
                'category'           => $category,
                'brand'              => $brand,
                'total_unmapped'     => $totalUnmapped,
                'evaluated_in_batch' => $countInBatch,
                'next_offset'        => $nextOffset,
                'has_more'           => $hasMore,
            ], $autoResults), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: automatch-filters (Brand & Category options for Auto-Matcher)
        // ==========================================
        case 'automatch-filters':
            $brands = $dataStore->getInternalBrands();
            $categories = $dataStore->getInternalCategories();
            $category = trim((string)($_GET['category'] ?? $requestData['category'] ?? ''));
            $brand = trim((string)($_GET['brand'] ?? $requestData['brand'] ?? ''));
            $totalUnmapped = $dataStore->getUnmappedProductsCount([], $category, $brand);

            echo json_encode([
                'status'         => 'success',
                'brands'         => $brands,
                'categories'     => $categories,
                'total_unmapped' => $totalUnmapped,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: matched-products (Comparison Table)
        // ==========================================
        case 'matched-products':
            $search        = trim((string) ($_GET['search'] ?? $requestData['search'] ?? ''));
            $mappingFilter = trim((string) ($_GET['mapping_filter'] ?? $requestData['mapping_filter'] ?? 'all'));
            $category      = trim((string) ($_GET['category'] ?? $requestData['category'] ?? ''));
            $brand         = trim((string) ($_GET['brand'] ?? $requestData['brand'] ?? ''));
            $status        = trim((string) ($_GET['status'] ?? $requestData['status'] ?? 'all'));
            $sortBy        = trim((string) ($_GET['sort_by'] ?? $requestData['sort_by'] ?? 'mapping_updated_at'));
            $sortDir       = trim((string) ($_GET['sort_dir'] ?? $requestData['sort_dir'] ?? 'desc'));
            $page          = max(1, (int) ($_GET['page'] ?? $requestData['page'] ?? 1));
            $limit         = isset($_GET['limit']) || isset($requestData['limit']) ? (int) ($_GET['limit'] ?? $requestData['limit']) : 50;

            $allMatched = $dataStore->getMatchedProductsDetailed(
                $search,
                $mappingFilter,
                $category,
                $brand,
                $status,
                $sortBy,
                $sortDir
            );

            // Extract unique categories and brands for dropdown filters
            $rawAll = $dataStore->getMatchedProductsDetailed('', 'all', '', '', 'all', 'product_name', 'asc');
            $categoriesSet = [];
            $brandsSet = [];
            $stats = [
                'total_matched'     => count($rawAll),
                'snapp_matched'     => 0,
                'okala_matched'     => 0,
                'both_matched'      => 0,
                'overpriced_count'  => 0,
                'underpriced_count' => 0,
                'parity_count'      => 0,
            ];

            foreach ($rawAll as $item) {
                if (!empty($item['category_name']) && $item['category_name'] !== 'عمومی') {
                    $categoriesSet[$item['category_name']] = true;
                }
                if (!empty($item['brand_name']) && $item['brand_name'] !== '—') {
                    $brandsSet[$item['brand_name']] = true;
                }
                if (!empty($item['snap_product_code'])) $stats['snapp_matched']++;
                if (!empty($item['okala_product_code'])) $stats['okala_matched']++;
                if (!empty($item['snap_product_code']) && !empty($item['okala_product_code'])) $stats['both_matched']++;
                if ($item['competitor_status_key'] === 'overpriced') $stats['overpriced_count']++;
                if ($item['competitor_status_key'] === 'underpriced') $stats['underpriced_count']++;
                if ($item['competitor_status_key'] === 'parity') $stats['parity_count']++;
            }

            $total = count($allMatched);
            $totalPages = $limit > 0 ? (int) ceil($total / $limit) : 1;
            $offset = ($page - 1) * ($limit > 0 ? $limit : $total);
            $pageData = ($limit > 0) ? array_slice($allMatched, $offset, $limit) : $allMatched;

            echo json_encode([
                'status'      => 'success',
                'stats'       => $stats,
                'categories'  => array_values(array_keys($categoriesSet)),
                'brands'      => array_values(array_keys($brandsSet)),
                'total'       => $total,
                'page'        => $page,
                'limit'       => $limit,
                'total_pages' => $totalPages,
                'count'       => count($pageData),
                'data'        => $pageData
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: refresh-competitor-price (Live Price Re-fetch)
        // ==========================================
        case 'refresh-competitor-price':
            $myProductCode = (string) ($requestData['my_product_code'] ?? $_GET['my_product_code'] ?? '');
            if ($myProductCode === '') {
                echo json_encode(['status' => 'error', 'message' => 'my_product_code is required'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $prod = $dataStore->getProductByCode($myProductCode);
            if (!$prod) {
                echo json_encode(['status' => 'error', 'message' => 'Product not found'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $searchTerm = Matcher::generateSearchQuery($prod['product_name'], $prod['brand_name'] ?? null);
            $snappClient = new SnappExpressAPIClient();
            $okalaClient = new OkalaAPIClient();
            $conn = $dataStore->getConnection();

            $updatedSnapp = null;
            $updatedOkala = null;

            // Fetch live multi-shop offers from Snapp
            try {
                $snapCode = trim((string) ($prod['snap_product_code'] ?? ''));
                $best = null;
                if ($snapCode !== '') {
                    $snappProd = $dataStore->findCompetitorProductByCode('snapp', $snapCode);
                    $snapQuery = ($snappProd && !empty($snappProd['title']))
                        ? Matcher::cleanProductName((string) $snappProd['title'])
                        : $searchTerm;
                    $offers = $snappClient->fetchProductAcrossAllShops($snapCode, $snapQuery);
                    if (!empty($offers)) {
                        if ($conn) {
                            CompetitorHarvester::upsertProductsBatch($conn, $offers);
                        }
                        $agg = ProductNormalizer::aggregateProductOffers($offers, 1);
                        if (!empty($agg)) {
                            $best = $agg[0];
                            $best['match_score'] = 100.0;
                        }
                    }
                }
                if ($best === null) {
                    $rawSnapp = $snappClient->search($searchTerm, null, null, 10);
                    if ($conn && !empty($rawSnapp)) {
                        CompetitorHarvester::upsertProductsBatch($conn, $rawSnapp);
                    }
                    $snappCandidates = Matcher::evaluateCandidates($prod, $rawSnapp);
                    if (!empty($snappCandidates)) {
                        $best = $snappCandidates[0];
                    }
                }
                if ($best !== null) {
                    $dataStore->recordPriceHistory([
                        'run_id'                         => 'live_refresh_' . time(),
                        'my_product_code'                => $myProductCode,
                        'query_text'                     => $searchTerm,
                        'company_price'                  => (float) $prod['company_price'],
                        'platform'                       => 'snapp',
                        'competitor_product_id'          => (string) $best['id'],
                        'competitor_title'               => $best['title'] ?? null,
                        'competitor_price'               => (float) ($best['price'] ?? 0),
                        'competitor_discounted_price'    => (float) ($best['discounted_price'] ?? 0),
                        'competitor_discount_percentage' => (int) ($best['discount_percentage'] ?? 0),
                        'price_diff_amount'              => (float) ($prod['company_price'] - $best['discounted_price']),
                        'price_diff_pct'                 => (float) ((($prod['company_price'] - $best['discounted_price']) / max(1, $best['discounted_price'])) * 100),
                        'match_score'                    => (float) ($best['match_score'] ?? 100),
                        'match_status'                   => 'بروزرسانی زنده',
                        'category'                       => $prod['category_name'] ?? 'عمومی',
                        'competitor_image'               => $best['image'] ?? null,
                    ]);
                    $updatedSnapp = $best;
                }
            } catch (Throwable $e) {
                error_log("Refresh Snapp Error: " . $e->getMessage());
            }

            // Fetch live multi-shop offers from Okala
            try {
                $okalaCode = trim((string) ($prod['okala_product_code'] ?? ''));
                $best = null;
                if ($okalaCode !== '') {
                    $offers = $okalaClient->fetchProductAcrossAllStores($okalaCode);
                    if (!empty($offers)) {
                        if ($conn) {
                            CompetitorHarvester::upsertProductsBatch($conn, $offers);
                        }
                        $agg = ProductNormalizer::aggregateProductOffers($offers, 1);
                        if (!empty($agg)) {
                            $best = $agg[0];
                            $best['match_score'] = 100.0;
                        }
                    }
                }
                if ($best === null) {
                    $rawOkala = $okalaClient->search($searchTerm, 10);
                    if ($conn && !empty($rawOkala)) {
                        CompetitorHarvester::upsertProductsBatch($conn, $rawOkala);
                    }
                    $okalaCandidates = Matcher::evaluateCandidates($prod, $rawOkala);
                    if (!empty($okalaCandidates)) {
                        $best = $okalaCandidates[0];
                    }
                }
                if ($best !== null) {
                    $dataStore->recordPriceHistory([
                        'run_id'                         => 'live_refresh_' . time(),
                        'my_product_code'                => $myProductCode,
                        'query_text'                     => $searchTerm,
                        'company_price'                  => (float) $prod['company_price'],
                        'platform'                       => 'okala',
                        'competitor_product_id'          => (string) $best['id'],
                        'competitor_title'               => $best['title'] ?? null,
                        'competitor_price'               => (float) ($best['price'] ?? 0),
                        'competitor_discounted_price'    => (float) ($best['discounted_price'] ?? 0),
                        'competitor_discount_percentage' => (int) ($best['discount_percentage'] ?? 0),
                        'price_diff_amount'              => (float) ($prod['company_price'] - $best['discounted_price']),
                        'price_diff_pct'                 => (float) ((($prod['company_price'] - $best['discounted_price']) / max(1, $best['discounted_price'])) * 100),
                        'match_score'                    => (float) ($best['match_score'] ?? 100),
                        'match_status'                   => 'بروزرسانی زنده',
                        'category'                       => $prod['category_name'] ?? 'عمومی',
                        'competitor_image'               => $best['image'] ?? null,
                    ]);
                    $updatedOkala = $best;
                }
            } catch (Throwable $e) {
                error_log("Refresh Okala Error: " . $e->getMessage());
            }

            $updatedDetails = $dataStore->getMatchedProductsDetailed($myProductCode, 'all');
            $refreshedItem = !empty($updatedDetails) ? $updatedDetails[0] : null;

            echo json_encode([
                'status'  => 'success',
                'message' => 'قیمت‌های زنده با موفقیت بازخوانی و ثبت شدند',
                'item'    => $refreshedItem,
                'snapp'   => $updatedSnapp,
                'okala'   => $updatedOkala
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: save-mapping (Master Mapping Persistence)
        // ==========================================
        case 'save-mapping':
            $myProductCode = (string) ($requestData['my_product_code'] ?? '');
            $snapCode      = isset($requestData['snap_product_code']) && $requestData['snap_product_code'] !== '' ? (string) $requestData['snap_product_code'] : null;
            $okalaCode     = isset($requestData['okala_product_code']) && $requestData['okala_product_code'] !== '' ? (string) $requestData['okala_product_code'] : null;

            if ($myProductCode === '') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'my_product_code is required',
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            // Extract optional candidate pricing data
            $extraPriceData = null;
            if (isset($requestData['candidate']) && is_array($requestData['candidate'])) {
                $cand = $requestData['candidate'];
                $extraPriceData = [
                    'platform'            => $requestData['platform'] ?? ($snapCode ? 'snapp' : 'okala'),
                    'title'               => $cand['title'] ?? null,
                    'price'               => $cand['price'] ?? null,
                    'discounted_price'    => $cand['discounted_price'] ?? null,
                    'discount_percentage' => $cand['discount_percentage'] ?? 0,
                    'match_score'         => $cand['match_score'] ?? 100,
                    'image'               => $cand['image'] ?? null,
                ];
            }

            $saved = $dataStore->updateMapping($myProductCode, $snapCode, $okalaCode, $extraPriceData);

            if ($saved) {
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'کد محصول رقیب و اطلاعات قیمت با موفقیت در کاتالوگ ذخیره شد',
                    'data'    => [
                        'my_product_code'   => $myProductCode,
                        'snap_product_code' => $snapCode,
                        'okala_product_code'=> $okalaCode,
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            } else {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'خطا در ذخیره سازی تطبیق در پایگاه داده',
                ], JSON_UNESCAPED_UNICODE);
            }
            break;

        // ==========================================
        // Route: sync-erp (Sync from SQL Server ERP)
        // ==========================================
        case 'sync-erp':
            $conn = $dataStore->getConnection();
            if (!$conn) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Database connection unavailable',
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $syncResult = ErpConnector::syncToLocalDatabase($conn);
            echo json_encode([
                'status'  => 'success',
                'message' => 'ERP synchronization completed',
                'result'  => $syncResult,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: init-db (Initialize DB & Seeds)
        // ==========================================
        case 'init-db':
            $conn = $dataStore->getConnection();
            if ($conn && init_database_schema($conn)) {
                $syncResult = ErpConnector::syncToLocalDatabase($conn);
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'Database tables and seed data initialized',
                    'sync'    => $syncResult
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Failed to connect to MySQL database or initialize schema',
                ], JSON_UNESCAPED_UNICODE);
            }
            break;

        // ==========================================
        // Route: analytics-summary (Analytics Dashboard)
        // ==========================================
        case 'analytics-summary':
            $products = $dataStore->getProductsForAnalytics();
            $evaluated = [];
            foreach ($products as $p) {
                $evaluated[] = PriceAnalyzer::evaluateItem($p);
            }
            $summary = PriceAnalyzer::generateSummary($evaluated);
            echo json_encode([
                'status'  => 'success',
                'summary' => $summary,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: analytics-products (Paginated & Filtered)
        // ==========================================
        case 'analytics-products':
            $products = $dataStore->getProductsForAnalytics();
            $search   = trim((string)($_GET['search'] ?? ''));
            $category = trim((string)($_GET['category'] ?? ''));
            $brand    = trim((string)($_GET['brand'] ?? ''));
            $filter   = trim((string)($_GET['filter'] ?? 'all')); // 'overpriced', 'underpriced', 'parity', 'clamped', 'loss', 'suspicious'
            $sortBy   = trim((string)($_GET['sort_by'] ?? 'code'));
            $sortDir  = strtolower((string)($_GET['sort_dir'] ?? 'asc')) === 'desc' ? -1 : 1;
            $page     = max(1, (int)($_GET['page'] ?? 1));
            $limit    = max(1, min(200, (int)($_GET['limit'] ?? 50)));

            $filtered = [];
            foreach ($products as $p) {
                $item = PriceAnalyzer::evaluateItem($p);

                // Search query filter
                if ($search !== '') {
                    $sNorm = mb_strtolower($search, 'UTF-8');
                    $matchName = mb_stripos($item['name'], $sNorm) !== false;
                    $matchCode = mb_stripos($item['code'], $sNorm) !== false;
                    $matchBrand = mb_stripos($item['brand'], $sNorm) !== false;
                    if (!$matchName && !$matchCode && !$matchBrand) {
                        continue;
                    }
                }

                // Category filter
                if ($category !== '' && $item['category'] !== $category) {
                    continue;
                }

                // Brand filter
                if ($brand !== '' && $item['brand'] !== $brand) {
                    continue;
                }

                // Status filter
                if ($filter === 'mandatory_loss' && !$item['is_mandatory_loss']) continue;
                if ($filter === 'optimal' && ($item['competitor_status']['key'] ?? '') !== 'optimal') continue;
                if ($filter === 'overpriced' && ($item['competitor_status']['key'] ?? '') !== 'overpriced') continue;
                if ($filter === 'too_cheap' && ($item['competitor_status']['key'] ?? '') !== 'too_cheap') continue;
                if ($filter === 'underpriced' && ($item['competitor_status']['key'] ?? '') !== 'optimal' && ($item['competitor_status']['key'] ?? '') !== 'too_cheap') continue;
                if ($filter === 'parity' && ($item['competitor_status']['key'] ?? '') !== 'parity') continue;
                if ($filter === 'clamped' && !$item['is_clamped_mrp']) continue;
                if ($filter === 'loss' && !$item['is_loss_making']) continue;
                if ($filter === 'suspicious' && !$item['is_suspicious']) continue;
                if ($filter === 'high_gap' && !$item['is_high_gap']) continue;

                $filtered[] = $item;
            }

            // Sorting
            usort($filtered, function ($a, $b) use ($sortBy, $sortDir) {
                $valA = $a[$sortBy] ?? ($a['competitor_status'][$sortBy] ?? 0);
                $valB = $b[$sortBy] ?? ($b['competitor_status'][$sortBy] ?? 0);
                if (is_string($valA)) return strcmp((string)$valA, (string)$valB) * $sortDir;
                return ($valA <=> $valB) * $sortDir;
            });

            $total = count($filtered);
            $totalPages = (int)ceil($total / $limit);
            $offset = ($page - 1) * $limit;
            $pageData = array_slice($filtered, $offset, $limit);

            echo json_encode([
                'status'      => 'success',
                'total'       => $total,
                'page'        => $page,
                'limit'       => $limit,
                'total_pages' => $totalPages,
                'count'       => count($pageData),
                'data'        => $pageData
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: price-history
        // ==========================================
        case 'price-history':
            $code = (string)($_GET['code'] ?? $requestData['code'] ?? '');
            if ($code === '') {
                echo json_encode(['status' => 'error', 'message' => 'Product code is required'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $history = $dataStore->getPriceHistory($code, 50);
            echo json_encode([
                'status'  => 'success',
                'code'    => $code,
                'count'   => count($history),
                'history' => $history
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: simulate-price
        // ==========================================
        case 'simulate-price':
            $code = (string)($requestData['code'] ?? $_GET['code'] ?? '');
            $targetDiscount = (float)($requestData['target_discount'] ?? 3.0);
            $desiredProfit  = (float)($requestData['desired_profit'] ?? 15.0);

            $products = $dataStore->getProductsForAnalytics();
            $targetProduct = null;
            foreach ($products as $p) {
                if ((string)$p['GoodsCode'] === $code) {
                    $targetProduct = $p;
                    break;
                }
            }

            if (!$targetProduct) {
                echo json_encode(['status' => 'error', 'message' => 'Product not found'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $currentEval = PriceAnalyzer::evaluateItem($targetProduct);
            $suggestion  = PriceAnalyzer::suggestOptimalPrice($targetProduct, $targetDiscount, $desiredProfit);

            echo json_encode([
                'status'       => 'success',
                'current'      => $currentEval,
                'simulation'   => $suggestion
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            break;

        // ==========================================
        // Route: export-analytics-csv / export-analytics-excel (Styled Excel Export)
        // ==========================================
        case 'export-analytics-excel':
        case 'export-analytics-csv':
            $products = $dataStore->getProductsForAnalytics();
            $evaluated = [];
            foreach ($products as $p) {
                $evaluated[] = PriceAnalyzer::evaluateItem($p);
            }
            $summary = PriceAnalyzer::generateSummary($evaluated);
            $filename = 'گزارش_تحلیل_قیمت_و_سود_' . JalaliDate::format(date('Y-m-d_H-i'), 'Y-m-d_H-i', false) . '.xls';

            header('Content-Type: application/vnd.ms-excel; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: max-age=0');

            echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
            echo '<head>';
            echo '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">';
            echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>اتاق تحلیل قیمت</x:Name><x:WorksheetOptions><x:DisplayRightToLeft/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
            echo '<style>';
            echo 'body, table, td, th { font-family: Tahoma, "Vazirmatn", Arial, sans-serif; font-size: 10pt; }';
            echo '.header-title { background-color: #001C24; color: #E0FF4F; font-size: 14pt; font-weight: bold; text-align: center; height: 44px; vertical-align: middle; border: 1px solid #001418; }';
            echo '.header-sub { background-color: #002B36; color: #E2E8F0; font-size: 10pt; text-align: center; height: 28px; vertical-align: middle; border: 1px solid #001418; }';
            echo '.kpi-th { background-color: #0A3641; color: #FFFFFF; font-weight: bold; text-align: center; font-size: 9.5pt; height: 26px; border: 1px solid #475569; }';
            echo '.kpi-td { background-color: #F8FAFC; color: #0F172A; font-weight: bold; text-align: center; font-size: 11pt; height: 32px; border: 1px solid #CBD5E1; }';
            echo '.th-cell { background-color: #0A3641; color: #FFFFFF; font-weight: bold; text-align: center; vertical-align: middle; height: 38px; border: 1px solid #475569; font-size: 10pt; }';
            echo '.td-cell { border: 1px solid #CBD5E1; padding: 6px 8px; vertical-align: middle; }';
            echo '.td-num { text-align: left; direction: ltr; font-family: Consolas, monospace; }';
            echo '.td-center { text-align: center; }';
            echo '.row-even { background-color: #FFFFFF; }';
            echo '.row-odd { background-color: #F8FAFC; }';
            echo '.badge-overpriced { background-color: #FEE2E2; color: #991B1B; font-weight: bold; text-align: center; }';
            echo '.badge-underpriced { background-color: #E6F9F4; color: #068A65; font-weight: bold; text-align: center; }';
            echo '.badge-optimal { background-color: #ECFDF5; color: #047857; font-weight: bold; text-align: center; }';
            echo '.badge-too-cheap { background-color: #EFF6FF; color: #1D4ED8; font-weight: bold; text-align: center; }';
            echo '.badge-mandatory-loss { background-color: #FEE2E2; color: #DC2626; font-weight: bold; text-align: center; border: 1px solid #DC2626; }';
            echo '.badge-parity { background-color: #FEF3C7; color: #B45309; text-align: center; }';
            echo '.badge-clamped { background-color: #F3E8FF; color: #7E22CE; font-weight: bold; text-align: center; }';
            echo '.badge-loss { background-color: #FEE2E2; color: #DC2626; font-weight: bold; text-align: center; }';
            echo '.profit-high { background-color: #ECFDF5; color: #047857; font-weight: bold; text-align: center; }';
            echo '.profit-loss { background-color: #FEF2F2; color: #B91C1C; font-weight: bold; text-align: center; }';
            echo '</style>';
            echo '</head>';
            echo '<body dir="rtl">';

            echo '<table border="1" cellpadding="5" cellspacing="0" style="border-collapse: collapse;">';

            // Title Banner
            echo '<tr>';
            echo '<th colspan="18" class="header-title">📊 سامانه هوشمند رصد، تحلیل سود و مقایسه قیمت کالاها (اتاق قیمت)</th>';
            echo '</tr>';
            echo '<tr>';
            echo '<td colspan="18" class="header-sub">استراتژی قیمت‌گذاری: همیشه ارزان‌ترین رقیب (۲٪ تا ۶٪ ارزان‌تر از کمترین رقیب) با پایش زیان اجباری | تاریخ گزارش: ' . JalaliDate::format(date('Y-m-d H:i:s'), 'j F Y، ساعت H:i') . '</td>';
            echo '</tr>';

            // Spacer
            echo '<tr><td colspan="18" style="height: 10px; background-color: #FFFFFF; border: none;"></td></tr>';

            // Executive Summary KPIs Block
            echo '<tr>';
            echo '<th colspan="2" class="kpi-th">کل کالاها</th>';
            echo '<th colspan="3" class="kpi-th">میانگین سود واقعی</th>';
            echo '<th colspan="3" class="kpi-th">اقلام زیان اجباری</th>';
            echo '<th colspan="3" class="kpi-th">محدوده بهینه (۲٪ تا ۶٪)</th>';
            echo '<th colspan="3" class="kpi-th">گران‌تر از هدف رقابتی</th>';
            echo '<th colspan="2" class="kpi-th">چسبیده به سقف MRP</th>';
            echo '<th colspan="2" class="kpi-th">اقلام زیان‌ده خالص</th>';
            echo '</tr>';

            echo '<tr>';
            echo '<td colspan="2" class="kpi-td">' . number_format($summary['total_products']) . '</td>';
            echo '<td colspan="3" class="kpi-td" style="color: #047857;">' . $summary['avg_real_profit'] . '٪</td>';
            echo '<td colspan="3" class="kpi-td" style="color: #DC2626; font-weight: bold;">' . number_format($summary['mandatory_loss_count'] ?? 0) . ' کالا</td>';
            echo '<td colspan="3" class="kpi-td" style="color: #047857; font-weight: bold;">' . number_format($summary['optimal_count'] ?? 0) . ' کالا</td>';
            echo '<td colspan="3" class="kpi-td" style="color: #B45309;">' . number_format($summary['overpriced_count']) . ' کالا</td>';
            echo '<td colspan="2" class="kpi-td" style="color: #7E22CE;">' . number_format($summary['clamped_mrp_count']) . ' کالا</td>';
            echo '<td colspan="2" class="kpi-td" style="color: #B91C1C;">' . number_format($summary['loss_making_count']) . ' کالا</td>';
            echo '</tr>';

            // Spacer
            echo '<tr><td colspan="18" style="height: 12px; background-color: #FFFFFF; border: none;"></td></tr>';

            // Table Column Headers
            echo '<tr>';
            echo '<th class="th-cell" style="width: 40px;">ردیف</th>';
            echo '<th class="th-cell" style="width: 80px;">کد کالا</th>';
            echo '<th class="th-cell" style="width: 250px;">نام کالا</th>';
            echo '<th class="th-cell" style="width: 90px;">برند</th>';
            echo '<th class="th-cell" style="width: 150px;">گروه کالایی</th>';
            echo '<th class="th-cell" style="width: 110px;">قیمت فروش ما (تومان)</th>';
            echo '<th class="th-cell" style="width: 105px;">قیمت مصرف‌کننده (تومان)</th>';
            echo '<th class="th-cell" style="width: 95px;">بهای تامین (تومان)</th>';
            echo '<th class="th-cell" style="width: 80px;">سود واقعی</th>';
            echo '<th class="th-cell" style="width: 90px;">قیمت اسنپ (تومان)</th>';
            echo '<th class="th-cell" style="width: 90px;">قیمت اکالا (تومان)</th>';
            echo '<th class="th-cell" style="width: 100px;">کمترین رقیب (تومان)</th>';
            echo '<th class="th-cell" style="width: 130px;">هدف رقابتی (۲٪ تا ۶٪-)</th>';
            echo '<th class="th-cell" style="width: 130px;">وضعیت رقابتی</th>';
            echo '<th class="th-cell" style="width: 85px;">زیان اجباری</th>';
            echo '<th class="th-cell" style="width: 85px;">سقف MRP</th>';
            echo '</tr>';

            // Rows Loop
            $rowIndex = 1;
            foreach ($evaluated as $eval) {
                $rowClass = ($rowIndex % 2 === 0) ? 'row-even' : 'row-odd';
                $statusKey = $eval['competitor_status']['key'] ?? 'untracked';
                $compClass = 'td-center';
                if ($statusKey === 'mandatory_loss') $compClass = 'badge-mandatory-loss';
                elseif ($statusKey === 'optimal') $compClass = 'badge-optimal';
                elseif ($statusKey === 'overpriced') $compClass = 'badge-overpriced';
                elseif ($statusKey === 'too_cheap') $compClass = 'badge-too-cheap';

                $profitClass = 'td-center';
                if ($eval['real_profit_margin'] < 0) $profitClass = 'profit-loss';
                elseif ($eval['real_profit_margin'] >= 15) $profitClass = 'profit-high';

                $targetText = ($eval['target_price_min'] && $eval['target_price_max'])
                    ? number_format($eval['target_price_min']) . ' تا ' . number_format($eval['target_price_max'])
                    : '—';

                echo "<tr class='{$rowClass}'>";
                echo "<td class='td-cell td-center'>" . $rowIndex++ . "</td>";
                echo "<td class='td-cell td-center' style='font-family: monospace; font-weight: bold;'>" . htmlspecialchars((string)$eval['code']) . "</td>";
                echo "<td class='td-cell' style='font-weight: bold;'>" . htmlspecialchars((string)$eval['name']) . "</td>";
                echo "<td class='td-cell td-center'>" . htmlspecialchars((string)($eval['brand'] ?: '—')) . "</td>";
                echo "<td class='td-cell' style='font-size: 8.5pt; color: #475569;'>" . htmlspecialchars((string)$eval['category']) . "</td>";
                echo "<td class='td-cell td-num' style='font-weight: bold; color: #0284C7;'>" . number_format($eval['sale_price']) . "</td>";
                echo "<td class='td-cell td-num'>" . ($eval['consumer_price'] > 0 ? number_format($eval['consumer_price']) : '—') . "</td>";
                echo "<td class='td-cell td-num' style='color: #64748B;'>" . number_format($eval['buy_price']) . "</td>";
                echo "<td class='td-cell {$profitClass}'>" . $eval['real_profit_margin'] . "٪</td>";
                echo "<td class='td-cell td-num'>" . ($eval['snapp_price'] ? number_format($eval['snapp_price']) : '—') . "</td>";
                echo "<td class='td-cell td-num'>" . ($eval['okala_price'] ? number_format($eval['okala_price']) : '—') . "</td>";
                echo "<td class='td-cell td-num' style='font-weight: bold;'>" . ($eval['lowest_competitor_price'] ? number_format($eval['lowest_competitor_price']) : '—') . "</td>";
                echo "<td class='td-cell td-center' style='font-family: Consolas, monospace; font-size: 8.5pt;'>" . $targetText . "</td>";
                echo "<td class='td-cell {$compClass}'>" . htmlspecialchars((string)($eval['competitor_status']['label'] ?? '—')) . "</td>";
                echo "<td class='td-cell td-center' " . ($eval['is_mandatory_loss'] ? "style='background-color: #FEE2E2; color: #DC2626; font-weight: bold;'" : "") . ">" . ($eval['is_mandatory_loss'] ? '⚠️ بله' : 'خیر') . "</td>";
                echo "<td class='td-cell td-center' " . ($eval['is_clamped_mrp'] ? "style='background-color: #F3E8FF; color: #7E22CE; font-weight: bold;'" : "") . ">" . ($eval['is_clamped_mrp'] ? 'سقف خورده' : 'عادی') . "</td>";
                echo "</tr>";
            }

            echo '</table>';
            echo '</body>';
            echo '</html>';
            exit;

        // ==========================================
        // Route: competitor-shops (List competitor shops & coordinates)
        // ==========================================
        case 'competitor-shops':
            $plat = $_GET['platform'] ?? null;
            if ($plat !== null && !in_array($plat, ['snapp', 'okala'], true)) {
                $plat = null;
            }
            $onlyActive = isset($_GET['only_active']) && (int) $_GET['only_active'] === 1;
            $shops = $dataStore->getCompetitorShops($plat, $onlyActive);
            echo json_encode([
                'status' => 'success',
                'count'  => count($shops),
                'shops'  => $shops,
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: add-competitor-shop (Add a new branch/shop)
        // ==========================================
        case 'add-competitor-shop':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
                break;
            }
            $name = trim((string) ($requestData['name'] ?? ''));
            $platform = (string) ($requestData['platform'] ?? 'snapp');
            $platform = ($platform === 'okala') ? 'okala' : 'snapp';
            if ($name === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'نام فروشگاه/شعبه الزامی است']);
                break;
            }
            $storeId = trim((string) ($requestData['store_id'] ?? ''));
            if ($platform === 'snapp') {
                $lat = $requestData['latitude'] ?? null;
                $lng = $requestData['longitude'] ?? null;
                if ($lat === null || $lng === null || $lat === '' || $lng === '') {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'عرض و طول جغرافیایی (Latitude & Longitude) برای اسنپ الزامی است']);
                    break;
                }
            } else {
                if ($storeId === '') {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'شناسه فروشگاه (Store ID) برای اکالا الزامی است']);
                    break;
                }
            }

            if ($storeId !== '') {
                $duplicate = $dataStore->findCompetitorShopByStoreId($platform, $storeId);
                if ($duplicate !== null) {
                    http_response_code(409);
                    echo json_encode([
                        'status'   => 'error',
                        'code'     => 'DUPLICATE_STORE_ID',
                        'message'  => "شعبه‌ای با کد «{$storeId}» قبلاً با نام «{$duplicate['name']}» ثبت شده است",
                        'existing' => $duplicate,
                    ], JSON_UNESCAPED_UNICODE);
                    break;
                }
            }

            $newId = $dataStore->addCompetitorShop($requestData);
            if ($newId > 0) {
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'فروشگاه/شعبه با موفقیت ثبت شد',
                    'id'      => $newId,
                ], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'خطا در ثبت شعبه در پایگاه داده']);
            }
            break;

        // ==========================================
        // Route: update-competitor-shop (Edit an existing shop)
        // ==========================================
        case 'update-competitor-shop':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
                break;
            }
            $shopId = (int) ($requestData['id'] ?? 0);
            if ($shopId <= 0) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'شناسه معتبر شعبه الزامی است']);
                break;
            }
            $name = trim((string) ($requestData['name'] ?? ''));
            if ($name === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'نام فروشگاه/شعبه الزامی است']);
                break;
            }
            $existingShop = $dataStore->getCompetitorShopById($shopId);
            if (!$existingShop) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'شعبه مورد نظر یافت نشد'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $targetPlat = isset($requestData['platform'])
                ? (($requestData['platform'] === 'okala') ? 'okala' : 'snapp')
                : $existingShop['platform'];
            $targetStoreId = array_key_exists('store_id', $requestData)
                ? trim((string) ($requestData['store_id'] ?? ''))
                : trim((string) ($existingShop['store_id'] ?? ''));

            if ($targetStoreId !== '') {
                $duplicate = $dataStore->findCompetitorShopByStoreId($targetPlat, $targetStoreId, $shopId);
                if ($duplicate !== null) {
                    http_response_code(409);
                    echo json_encode([
                        'status'   => 'error',
                        'code'     => 'DUPLICATE_STORE_ID',
                        'message'  => "شعبه دیگری با کد «{$targetStoreId}» («{$duplicate['name']}») از قبل وجود دارد",
                        'existing' => $duplicate,
                    ], JSON_UNESCAPED_UNICODE);
                    break;
                }
            }

            $ok = $dataStore->updateCompetitorShop($shopId, $requestData);
            if ($ok) {
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'اطلاعات شعبه با موفقیت بروزرسانی شد',
                ], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'خطا در ویرایش شعبه']);
            }
            break;

        // ==========================================
        // Route: add-competitor-shops-bulk (Add multiple discovered shops)
        // ==========================================
        case 'add-competitor-shops-bulk':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
                break;
            }
            $items = is_array($requestData['shops'] ?? null) ? $requestData['shops'] : [];
            if ($items === []) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'هیچ شعبه‌ای برای افزودن انتخاب نشده است'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $addedCount = 0;
            $skippedCount = 0;
            $addedIds = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    $skippedCount++;
                    continue;
                }
                $plat = (($item['platform'] ?? 'snapp') === 'okala') ? 'okala' : 'snapp';
                $sName = trim((string) ($item['name'] ?? ''));
                $sId = trim((string) ($item['store_id'] ?? ''));
                $lat = $item['latitude'] ?? null;
                $lng = $item['longitude'] ?? null;

                if ($sName === '') {
                    $skippedCount++;
                    continue;
                }
                if ($plat === 'okala' && $sId === '') {
                    $skippedCount++;
                    continue;
                }
                if ($plat === 'snapp' && ($lat === null || $lng === null || $lat === '' || $lng === '')) {
                    $skippedCount++;
                    continue;
                }

                if ($sId !== '' && $dataStore->findCompetitorShopByStoreId($plat, $sId) !== null) {
                    $skippedCount++;
                    continue;
                }

                $newId = $dataStore->addCompetitorShop([
                    'platform'  => $plat,
                    'name'      => $sName,
                    'city'      => (string) ($item['city'] ?? 'عمومی'),
                    'latitude'  => $lat,
                    'longitude' => $lng,
                    'store_id'  => $sId !== '' ? $sId : null,
                    'is_active' => isset($item['is_active']) ? (int) $item['is_active'] : 1,
                ]);
                if ($newId > 0) {
                    $addedCount++;
                    $addedIds[] = $newId;
                } else {
                    $skippedCount++;
                }
            }

            echo json_encode([
                'status'  => 'success',
                'added'   => $addedCount,
                'skipped' => $skippedCount,
                'ids'     => $addedIds,
                'message' => "{$addedCount} شعبه جدید اضافه شد" . ($skippedCount > 0 ? " ({$skippedCount} مورد تکراری/نامعتبر رد شد)" : ''),
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: discovery-cities (Supported cities & optional place search)
        // ==========================================
        case 'discovery-cities':
            $plat = isset($_GET['platform']) ? strtolower(trim((string) $_GET['platform'])) : null;
            if (!in_array($plat, ['snapp', 'okala'], true)) {
                $plat = null;
            }
            $placeQ = trim((string) ($_GET['q'] ?? $_GET['query'] ?? ''));
            $cityFilter = trim((string) ($_GET['city'] ?? ''));
            $refresh = filter_var($_GET['refresh'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $cities = BranchDiscoveryService::getCities($plat, $refresh);
            $places = $placeQ !== '' ? BranchDiscoveryService::searchPlaces($placeQ, $cityFilter) : [];

            echo json_encode([
                'status' => 'success',
                'count'  => count($cities),
                'cities' => $cities,
                'places' => $places,
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: discover-branches (Auto or city/neighborhood discovery)
        // ==========================================
        case 'discover-branches':
            set_time_limit(90);
            $plat = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'all')));
            if (!in_array($plat, ['okala', 'snapp', 'all'], true)) {
                $plat = 'all';
            }
            $mode = strtolower(trim((string) ($requestData['mode'] ?? $_GET['mode'] ?? 'city')));
            $cityInput = trim((string) ($requestData['city'] ?? $_GET['city'] ?? ''));
            $placeQuery = trim((string) ($requestData['place_query'] ?? $_GET['place_query'] ?? ''));
            $groceryOnly = filter_var($requestData['grocery_only'] ?? $_GET['grocery_only'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $limit = max(4, min(30, (int) ($requestData['limit'] ?? $_GET['limit'] ?? 12)));

            $latRaw = $requestData['latitude'] ?? $requestData['lat'] ?? $_GET['lat'] ?? null;
            $lngRaw = $requestData['longitude'] ?? $requestData['lng'] ?? $_GET['lng'] ?? null;
            $hasExplicitCoords = ($latRaw !== null && $lngRaw !== null && $latRaw !== '' && $lngRaw !== '' && is_numeric($latRaw) && is_numeric($lngRaw));

            $existingShops = $dataStore->getCompetitorShops();

            if ($mode === 'auto') {
                $autoRes = BranchDiscoveryService::autoDiscoverRecommended($existingShops, $plat, $limit, $groceryOnly);
                echo json_encode([
                    'status'         => 'success',
                    'mode'           => 'auto',
                    'stores'         => $autoRes['stores'],
                    'cities_scanned' => $autoRes['cities_scanned'],
                    'okala_count'    => $autoRes['okala_count'],
                    'snapp_count'    => $autoRes['snapp_count'],
                    'warnings'       => $autoRes['warnings'],
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $searchLat = $hasExplicitCoords ? (float) $latRaw : null;
            $searchLng = $hasExplicitCoords ? (float) $lngRaw : null;
            $resolvedCityName = $cityInput;
            $matchedPlaces = [];

            if ($placeQuery !== '' && !$hasExplicitCoords) {
                $matchedPlaces = BranchDiscoveryService::searchPlaces($placeQuery, $cityInput);
                if (!empty($matchedPlaces[0])) {
                    $searchLat = (float) $matchedPlaces[0]['lat'];
                    $searchLng = (float) $matchedPlaces[0]['lng'];
                    if (!empty($matchedPlaces[0]['city'])) {
                        $resolvedCityName = (string) $matchedPlaces[0]['city'];
                    }
                }
            }

            if ($searchLat === null || $searchLng === null) {
                $cityMeta = BranchDiscoveryService::resolveCityCoordinates($cityInput !== '' ? $cityInput : 'تهران');
                $searchLat = $cityMeta !== null ? (float) $cityMeta['lat'] : 35.7150;
                $searchLng = $cityMeta !== null ? (float) $cityMeta['lng'] : 51.4050;
                $resolvedCityName = $cityMeta !== null ? (string) $cityMeta['name'] : ($cityInput !== '' ? $cityInput : 'تهران');
            }

            $stores = [];
            $warnings = [];

            if ($plat === 'all' || $plat === 'okala') {
                $okRes = BranchDiscoveryService::discoverOkalaStores($searchLat, $searchLng, $resolvedCityName, $groceryOnly);
                if ($okRes['error'] !== null) {
                    $warnings[] = $okRes['error'];
                } else {
                    $stores = array_merge($stores, $okRes['stores']);
                }
            }

            if ($plat === 'all' || $plat === 'snapp') {
                $snRes = BranchDiscoveryService::discoverSnappVendors($searchLat, $searchLng, $resolvedCityName, $groceryOnly, 24);
                if ($snRes['error'] !== null) {
                    $warnings[] = $snRes['error'];
                } else {
                    $stores = array_merge($stores, $snRes['stores']);
                }
            }

            $stores = BranchDiscoveryService::annotateExistingStatus($stores, $existingShops);

            echo json_encode([
                'status'         => 'success',
                'mode'           => $mode,
                'city'           => $resolvedCityName !== '' ? $resolvedCityName : 'نامشخص',
                'latitude'       => $searchLat,
                'longitude'      => $searchLng,
                'matched_places' => $matchedPlaces,
                'count'          => count($stores),
                'stores'         => $stores,
                'warnings'       => $warnings,
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: validate-competitor-shop (Verify code/coords & find alternatives)
        // ==========================================
        case 'validate-competitor-shop':
            set_time_limit(60);
            $plat = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'okala')));
            $plat = ($plat === 'snapp') ? 'snapp' : 'okala';
            $storeId = trim((string) ($requestData['store_id'] ?? $_GET['store_id'] ?? ''));
            $cityHint = trim((string) ($requestData['city'] ?? $_GET['city'] ?? ''));
            $withAlts = filter_var($requestData['suggest_alternatives'] ?? $_GET['suggest_alternatives'] ?? true, FILTER_VALIDATE_BOOLEAN);

            $latRaw = $requestData['latitude'] ?? $requestData['lat'] ?? $_GET['lat'] ?? null;
            $lngRaw = $requestData['longitude'] ?? $requestData['lng'] ?? $_GET['lng'] ?? null;
            $lat = ($latRaw !== null && $latRaw !== '' && is_numeric($latRaw)) ? (float) $latRaw : null;
            $lng = ($lngRaw !== null && $lngRaw !== '' && is_numeric($lngRaw)) ? (float) $lngRaw : null;

            $existingShops = $dataStore->getCompetitorShops();

            if ($plat === 'okala') {
                $res = BranchDiscoveryService::validateOkalaStoreCode($storeId, $lat, $lng, $cityHint, $withAlts);
            } else {
                $res = BranchDiscoveryService::validateSnappBranch($storeId !== '' ? $storeId : null, $lat, $lng, $cityHint, $withAlts);
            }

            if (!empty($res['alternatives'])) {
                $res['alternatives'] = BranchDiscoveryService::annotateExistingStatus($res['alternatives'], $existingShops);
            }
            $res['already_in_db'] = $storeId !== '' ? $dataStore->findCompetitorShopByStoreId($plat, $storeId) : null;
            $res['status'] = 'success';

            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: check-saved-shops (Health check saved branches & propose replacements)
        // ==========================================
        case 'check-saved-shops':
            set_time_limit(180);
            $plat = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'all')));
            if (!in_array($plat, ['okala', 'snapp', 'all'], true)) {
                $plat = 'all';
            }
            $shops = $dataStore->getCompetitorShops();
            $checkRes = BranchDiscoveryService::checkSavedShops($shops, $plat);

            echo json_encode([
                'status'  => 'success',
                'summary' => $checkRes['summary'],
                'results' => $checkRes['results'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: delete-competitor-shop (Delete a shop)
        // ==========================================
        case 'delete-competitor-shop':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
                break;
            }
            $shopId = (int) ($requestData['id'] ?? 0);
            if ($shopId <= 0) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'شناسه معتبر شعبه الزامی است']);
                break;
            }

            $ok = $dataStore->deleteCompetitorShop($shopId);
            if ($ok) {
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'شعبه با موفقیت حذف شد',
                ], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'خطا در حذف شعبه']);
            }
            break;

        // ==========================================
        // Route: toggle-competitor-shop (Toggle active/inactive status)
        // ==========================================
        case 'toggle-competitor-shop':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
                break;
            }
            $shopId = (int) ($requestData['id'] ?? 0);
            if ($shopId <= 0) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'شناسه معتبر شعبه الزامی است']);
                break;
            }

            $ok = $dataStore->toggleCompetitorShop($shopId);
            if ($ok) {
                $updatedShop = $dataStore->getCompetitorShopById($shopId);
                echo json_encode([
                    'status'    => 'success',
                    'message'   => 'وضعیت فعال‌بودن شعبه تغییر یافت',
                    'is_active' => $updatedShop ? $updatedShop['is_active'] : null,
                ], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'خطا در تغییر وضعیت شعبه']);
            }
            break;

        // ==========================================
        // Route: check-competitor-product-code (Check Duplicate Code on Platform)
        // ==========================================
        case 'check-competitor-product-code':
            $platform = strtolower(trim((string) ($requestData['platform'] ?? $_GET['platform'] ?? 'snapp')));
            $platform = ($platform === 'okala') ? 'okala' : 'snapp';
            $code = trim((string) ($requestData['code'] ?? $_GET['code'] ?? $requestData['platform_product_id'] ?? $_GET['platform_product_id'] ?? ''));

            if ($code === '') {
                echo json_encode([
                    'status'   => 'success',
                    'exists'   => false,
                    'existing' => null,
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $existing = $dataStore->findCompetitorProductByCode($platform, $code);
            echo json_encode([
                'status'   => 'success',
                'exists'   => $existing !== null,
                'existing' => $existing,
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ==========================================
        // Route: add-competitor-product (Manually Add Snapp/Okala Product)
        // ==========================================
        case 'add-competitor-product':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $result = $dataStore->createManualCompetitorProduct($requestData);
            if (empty($result['success'])) {
                $errCode = (string) ($result['code'] ?? 'DB_ERROR');
                if ($errCode === 'DUPLICATE_CODE') {
                    http_response_code(409);
                } elseif ($errCode === 'VALIDATION_ERROR') {
                    http_response_code(400);
                } else {
                    http_response_code(500);
                }
                echo json_encode([
                    'status'   => 'error',
                    'code'     => $errCode,
                    'message'  => $result['message'] ?? 'خطا در ثبت کالا',
                    'existing' => $result['existing'] ?? null,
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $addedPlatform = (string) ($result['product']['platform'] ?? 'snapp');
            echo json_encode([
                'status'  => 'success',
                'message' => $result['message'],
                'product' => $result['product'],
                'stats'   => $dataStore->getCompetitorCatalogStats($addedPlatform),
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(404);
            echo json_encode([
                'status'  => 'error',
                'message' => "Route '{$route}' not found",
            ], JSON_UNESCAPED_UNICODE);
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Internal server error: ' . $e->getMessage(),
        'file'    => basename($e->getFile()),
        'line'    => $e->getLine(),
    ], JSON_UNESCAPED_UNICODE);
}
