<?php
declare(strict_types=1);

// Set JSON and CORS response headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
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

// Load .env
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    EnvLoader::load($envFile);
}

$route = $_GET['route'] ?? $_POST['route'] ?? 'health';
$method = $_SERVER['REQUEST_METHOD'];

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

            echo json_encode([
                'status' => 'success',
                'query'  => $term,
                'count'  => count($items),
                'data'   => $items,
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
        // Route: match-product (Phase 2 Multi-Criteria Matcher)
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

            // Generate clean query with Persian character normalization and packaging noise stripping
            $searchTerm = Matcher::generateSearchQuery($targetProduct['product_name'], $targetProduct['brand_name'] ?? null);
            $snappClient = new SnappExpressAPIClient();
            $okalaClient = new OkalaAPIClient();

            // Fetch live candidates from Snapp
            $snappCandidates = [];
            try {
                $rawSnapp = $snappClient->search($searchTerm, null, null, 15);
                $snappCandidates = Matcher::evaluateCandidates($targetProduct, $rawSnapp);
            } catch (Throwable $e) {
                error_log("Matcher Snapp Error: " . $e->getMessage());
            }

            // Fetch live candidates from Okala
            $okalaCandidates = [];
            try {
                $rawOkala = $okalaClient->search($searchTerm, 15);
                $okalaCandidates = Matcher::evaluateCandidates($targetProduct, $rawOkala);
            } catch (Throwable $e) {
                error_log("Matcher Okala Error: " . $e->getMessage());
            }

            $bestSnapp = !empty($snappCandidates) ? $snappCandidates[0] : null;
            $bestOkala = !empty($okalaCandidates) ? $okalaCandidates[0] : null;

            echo json_encode([
                'status'           => 'success',
                'internal_product' => $targetProduct,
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
        // Route: save-mapping (Phase 2 Master Mapping Persistence)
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

            $saved = $dataStore->updateMapping($myProductCode, $snapCode, $okalaCode);

            if ($saved) {
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'کد محصول رقیب با موفقیت در کاتالوگ ذخیره شد',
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
            if ($conn) {
                init_database_schema($conn);
                $syncResult = ErpConnector::syncToLocalDatabase($conn);
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'Database tables and seed data initialized',
                    'sync'    => $syncResult
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Failed to connect to MySQL database',
                ], JSON_UNESCAPED_UNICODE);
            }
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
