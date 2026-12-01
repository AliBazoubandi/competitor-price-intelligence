<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ErpConnector.php';
require_once __DIR__ . '/JalaliDate.php';
require_once __DIR__ . '/Matcher.php';

/**
 * DataStore persistence layer using native mysqli prepared statements
 * with automatic local JSON storage fallback and full pagination support.
 */
class DataStore
{
    private ?mysqli $conn;
    private string $cacheFile;

    public function __construct(?mysqli $conn = null)
    {
        $this->conn = $conn ?? get_db_connection();
        $this->cacheFile = dirname(__DIR__) . '/data/mappings_cache.json';
    }

    /**
     * Get the active database connection
     */
    public function getConnection(): ?mysqli
    {
        return $this->conn;
    }

    /**
     * Check if database connection is alive and healthy
     */
    public function isHealthy(): bool
    {
        return $this->conn !== null && @$this->conn->ping();
    }

    public function getProductCount(): ?int
    {
        if (!$this->isHealthy()) {
            return null;
        }

        $result = $this->conn->query('SELECT COUNT(*) AS cnt FROM product_mapping');
        if (!$result) {
            error_log('Failed to count internal products: ' . $this->conn->error);
            return null;
        }

        $row = $result->fetch_assoc();
        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * Ensure ERP products are synced to local database if table is empty
     */
    public function ensureDataSync(): void
    {
        if ($this->isHealthy()) {
            $res = $this->conn->query("SELECT COUNT(*) as cnt FROM product_mapping");
            $row = $res ? $res->fetch_assoc() : null;
            $count = (int) ($row['cnt'] ?? 0);

            if ($count === 0) {
                ErpConnector::syncToLocalDatabase($this->conn);
            }
        }
    }

    /**
     * Load mappings from local cache file
     *
     * @return array<string, array<string, mixed>>
     */
    private function loadLocalCache(): array
    {
        if (file_exists($this->cacheFile)) {
            $content = file_get_contents($this->cacheFile);
            if ($content !== false && $content !== '') {
                $decoded = json_decode($content, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }
        return [];
    }

    /**
     * Save mappings to local cache file
     *
     * @param array<string, array<string, mixed>> $data
     */
    private function saveLocalCache(array $data): bool
    {
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        return file_put_contents($this->cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false;
    }

    /**
     * Fetch internal company products with prices
     *
     * @param string $search Search query by name or code
     * @param int $limit Max items (0 = unlimited)
     * @return array<int, array<string, mixed>>
     */
    public function getProducts(string $search = '', int $limit = 0): array
    {
        if (!$this->isHealthy()) {
            return [];
        }

        $this->ensureDataSync();

        $search = trim($search);
        if ($search !== '') {
            $sql = "SELECT 
                        m.my_product_code,
                        m.product_name,
                        m.category_name,
                        m.barcode,
                        m.brand_name,
                        m.snap_product_code,
                        m.okala_product_code,
                        COALESCE(v.company_price, 0) as company_price,
                        COALESCE(v.consumer_price, 0) as consumer_price
                    FROM product_mapping m
                    LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                    WHERE m.product_name LIKE ? OR m.my_product_code LIKE ? OR m.barcode LIKE ? OR m.brand_name LIKE ?
                    ORDER BY m.id ASC";

            if ($limit > 0) {
                $sql .= " LIMIT ?";
            }

            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $likeParam = "%{$search}%";
                if ($limit > 0) {
                    $stmt->bind_param('ssssi', $likeParam, $likeParam, $likeParam, $likeParam, $limit);
                } else {
                    $stmt->bind_param('ssss', $likeParam, $likeParam, $likeParam, $likeParam);
                }
                $stmt->execute();
                $result = $stmt->get_result();
                $rows = $result->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
                return $rows;
            }
        }

        $sql = "SELECT 
                    m.my_product_code,
                    m.product_name,
                    m.category_name,
                    m.barcode,
                    m.brand_name,
                    m.snap_product_code,
                    m.okala_product_code,
                    COALESCE(v.company_price, 0) as company_price,
                    COALESCE(v.consumer_price, 0) as consumer_price
                FROM product_mapping m
                LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                ORDER BY m.id ASC";

        if ($limit > 0) {
            $sql .= " LIMIT ?";
        }

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            if ($limit > 0) {
                $stmt->bind_param('i', $limit);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $rows;
        }

        return [];
    }

    /**
     * Fetch paginated internal company products with totals
     *
     * @param string $search Search query
     * @param int $page Page number (1-based)
     * @param int $limit Items per page (default 50)
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, total_pages: int}
     */
    public function getProductsPaginated(string $search = '', int $page = 1, int $limit = 50): array
    {
        $page = max(1, $page);
        $limit = ($limit > 0) ? $limit : 50;
        $offset = ($page - 1) * $limit;

        if (!$this->isHealthy()) {
            $all = $this->getProducts($search, 0);
            $total = count($all);
            $slice = array_slice($all, $offset, $limit);

            return [
                'data'        => array_values($slice),
                'total'       => $total,
                'page'        => $page,
                'limit'       => $limit,
                'total_pages' => (int) ceil($total / $limit),
            ];
        }

        $this->ensureDataSync();
        $search = trim($search);

        // 1. Get Total Count
        $total = 0;
        if ($search !== '') {
            $countSql = "SELECT COUNT(*) as cnt 
                         FROM product_mapping m
                         LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                         WHERE m.product_name LIKE ? OR m.my_product_code LIKE ? OR m.barcode LIKE ? OR m.brand_name LIKE ?";
            $stmt = $this->conn->prepare($countSql);
            if ($stmt) {
                $likeParam = "%{$search}%";
                $stmt->bind_param('ssss', $likeParam, $likeParam, $likeParam, $likeParam);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $total = (int) ($row['cnt'] ?? 0);
                $stmt->close();
            }
        } else {
            $res = $this->conn->query("SELECT COUNT(*) as cnt FROM product_mapping");
            $row = $res ? $res->fetch_assoc() : null;
            $total = (int) ($row['cnt'] ?? 0);
        }

        // 2. Get Page Data
        $rows = [];
        if ($search !== '') {
            $sql = "SELECT 
                        m.my_product_code,
                        m.product_name,
                        m.category_name,
                        m.barcode,
                        m.brand_name,
                        m.snap_product_code,
                        m.okala_product_code,
                        COALESCE(v.company_price, 0) as company_price,
                        COALESCE(v.consumer_price, 0) as consumer_price
                    FROM product_mapping m
                    LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                    WHERE m.product_name LIKE ? OR m.my_product_code LIKE ? OR m.barcode LIKE ? OR m.brand_name LIKE ?
                    ORDER BY m.id ASC
                    LIMIT ? OFFSET ?";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $likeParam = "%{$search}%";
                $stmt->bind_param('ssssii', $likeParam, $likeParam, $likeParam, $likeParam, $limit, $offset);
                $stmt->execute();
                $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
            }
        } else {
            $sql = "SELECT 
                        m.my_product_code,
                        m.product_name,
                        m.category_name,
                        m.barcode,
                        m.brand_name,
                        m.snap_product_code,
                        m.okala_product_code,
                        COALESCE(v.company_price, 0) as company_price,
                        COALESCE(v.consumer_price, 0) as consumer_price
                    FROM product_mapping m
                    LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                    ORDER BY m.id ASC
                    LIMIT ? OFFSET ?";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('ii', $limit, $offset);
                $stmt->execute();
                $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
            }
        }

        return [
            'data'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => (int) ceil($total / $limit),
        ];
    }

    /**
     * Get a single product by its internal code
     *
     * @param string $code
     * @return array<string, mixed>|null
     */
    public function getProductByCode(string $code): ?array
    {
        $products = $this->getProducts('', 0);
        foreach ($products as $p) {
            if ($p['my_product_code'] === $code) {
                return $p;
            }
        }
        return null;
    }

    /**
     * Get unmapped products from catalog (missing either Snapp or Okala code)
     *
     * @param int $limit Max items to return
     * @param int $offset Offset for pagination
     * @param array<string> $excludeCodes Product codes to exclude (e.g. already evaluated)
     * @return array<int, array<string, mixed>>
     */
    public function getUnmappedProducts(int $limit = 25, int $offset = 0, array $excludeCodes = [], string $category = '', string $brand = ''): array
    {
        if (!$this->isHealthy()) {
            return [];
        }

        $where = "((m.snap_product_code IS NULL OR m.snap_product_code = '')
               OR (m.okala_product_code IS NULL OR m.okala_product_code = ''))";

        $types = '';
        $params = [];

        if (!empty($excludeCodes)) {
            $filteredCodes = array_values(array_filter(array_map('strval', $excludeCodes)));
            if (!empty($filteredCodes)) {
                $placeholders = implode(',', array_fill(0, count($filteredCodes), '?'));
                $where .= " AND m.my_product_code NOT IN ($placeholders)";
                $types .= str_repeat('s', count($filteredCodes));
                $params = array_merge($params, $filteredCodes);
            }
        }

        if ($category !== '') {
            $c1 = str_replace(['ي', 'ك'], ['ی', 'ک'], $category);
            $c2 = str_replace(['ی', 'ک'], ['ي', 'ك'], $category);
            if ($c1 === $c2) {
                $where .= " AND (m.category_name = ? OR m.category_name LIKE ?)";
                $types .= 'ss';
                $params[] = $c1;
                $params[] = $c1 . ' > %';
            } else {
                $where .= " AND (m.category_name = ? OR m.category_name = ? OR m.category_name LIKE ? OR m.category_name LIKE ?)";
                $types .= 'ssss';
                $params[] = $c1;
                $params[] = $c2;
                $params[] = $c1 . ' > %';
                $params[] = $c2 . ' > %';
            }
        }

        if ($brand !== '') {
            $b1 = str_replace(['ي', 'ك'], ['ی', 'ک'], $brand);
            $b2 = str_replace(['ی', 'ک'], ['ي', 'ك'], $brand);
            if ($b1 === $b2) {
                $where .= " AND m.brand_name = ?";
                $types .= 's';
                $params[] = $b1;
            } else {
                $where .= " AND (m.brand_name = ? OR m.brand_name = ?)";
                $types .= 'ss';
                $params[] = $b1;
                $params[] = $b2;
            }
        }

        $sql = "SELECT 
                    m.my_product_code,
                    m.product_name,
                    m.category_name,
                    m.barcode,
                    m.brand_name,
                    m.snap_product_code,
                    m.okala_product_code,
                    COALESCE(v.company_price, 0) as company_price,
                    COALESCE(v.consumer_price, 0) as consumer_price
                FROM product_mapping m
                LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                WHERE {$where}
                ORDER BY m.id ASC
                LIMIT ? OFFSET ?";

        $types .= 'ii';
        $params[] = max(1, $limit);
        $params[] = max(0, $offset);

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Get total count of unmapped products in catalog
     *
     * @param array<string> $excludeCodes Optional product codes to exclude
     * @param string $category Optional category name filter
     * @param string $brand Optional brand name filter
     * @return int
     */
    public function getUnmappedProductsCount(array $excludeCodes = [], string $category = '', string $brand = ''): int
    {
        if (!$this->isHealthy()) {
            return 0;
        }

        $where = "((m.snap_product_code IS NULL OR m.snap_product_code = '')
               OR (m.okala_product_code IS NULL OR m.okala_product_code = ''))";

        $types = '';
        $params = [];

        if (!empty($excludeCodes)) {
            $filteredCodes = array_values(array_filter(array_map('strval', $excludeCodes)));
            if (!empty($filteredCodes)) {
                $placeholders = implode(',', array_fill(0, count($filteredCodes), '?'));
                $where .= " AND m.my_product_code NOT IN ($placeholders)";
                $types .= str_repeat('s', count($filteredCodes));
                $params = array_merge($params, $filteredCodes);
            }
        }

        if ($category !== '') {
            $c1 = str_replace(['ي', 'ك'], ['ی', 'ک'], $category);
            $c2 = str_replace(['ی', 'ک'], ['ي', 'ك'], $category);
            if ($c1 === $c2) {
                $where .= " AND (m.category_name = ? OR m.category_name LIKE ?)";
                $types .= 'ss';
                $params[] = $c1;
                $params[] = $c1 . ' > %';
            } else {
                $where .= " AND (m.category_name = ? OR m.category_name = ? OR m.category_name LIKE ? OR m.category_name LIKE ?)";
                $types .= 'ssss';
                $params[] = $c1;
                $params[] = $c2;
                $params[] = $c1 . ' > %';
                $params[] = $c2 . ' > %';
            }
        }

        if ($brand !== '') {
            $b1 = str_replace(['ي', 'ك'], ['ی', 'ک'], $brand);
            $b2 = str_replace(['ی', 'ک'], ['ي', 'ك'], $brand);
            if ($b1 === $b2) {
                $where .= " AND m.brand_name = ?";
                $types .= 's';
                $params[] = $b1;
            } else {
                $where .= " AND (m.brand_name = ? OR m.brand_name = ?)";
                $types .= 'ss';
                $params[] = $b1;
                $params[] = $b2;
            }
        }

        $sql = "SELECT COUNT(*) as cnt FROM product_mapping m WHERE {$where}";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)($res['cnt'] ?? 0);
    }

    /**
     * Get unique non-empty internal brands from catalog
     *
     * @return array<string>
     */
    public function getInternalBrands(): array
    {
        if (!$this->isHealthy()) {
            return [];
        }
        $res = $this->conn->query("SELECT DISTINCT brand_name FROM product_mapping WHERE brand_name IS NOT NULL AND brand_name != '' AND brand_name != '—' ORDER BY brand_name ASC");
        if (!$res) {
            return [];
        }
        $brands = [];
        while ($row = $res->fetch_assoc()) {
            $brands[] = $row['brand_name'];
        }
        return $brands;
    }

    /**
     * Get unique non-empty internal categories from catalog
     *
     * @return array<string>
     */
    public function getInternalCategories(): array
    {
        if (!$this->isHealthy()) {
            return [];
        }
        $res = $this->conn->query("SELECT DISTINCT category_name FROM product_mapping WHERE category_name IS NOT NULL AND category_name != '' AND category_name != 'عمومی' ORDER BY category_name ASC");
        if (!$res) {
            return [];
        }
        $cats = [];
        while ($row = $res->fetch_assoc()) {
            $cats[] = $row['category_name'];
        }
        return $cats;
    }

    /**
     * Update competitor product code mappings in MySQL and local cache
     *
     * @param string $myProductCode
     * @param string|null $snapCode
     * @param string|null $okalaCode
     * @param array<string, mixed>|null $extraPriceData Optional candidate price snapshot
     * @return bool
     */
    public function updateMapping(string $myProductCode, ?string $snapCode = null, ?string $okalaCode = null, ?array $extraPriceData = null): bool
    {
        // Update local file cache
        $cache = $this->loadLocalCache();
        if (!isset($cache[$myProductCode])) {
            $cache[$myProductCode] = [
                'my_product_code'   => $myProductCode,
                'snap_product_code' => null,
                'okala_product_code'=> null,
                'updated_at'        => date('Y-m-d H:i:s'),
            ];
        }

        if ($snapCode !== null) {
            $cache[$myProductCode]['snap_product_code'] = $snapCode;
        }
        if ($okalaCode !== null) {
            $cache[$myProductCode]['okala_product_code'] = $okalaCode;
        }
        $cache[$myProductCode]['updated_at'] = date('Y-m-d H:i:s');
        $this->saveLocalCache($cache);

        // Update MySQL if connected
        if ($this->isHealthy()) {
            $sql = "UPDATE product_mapping 
                    SET snap_product_code = COALESCE(?, snap_product_code),
                        okala_product_code = COALESCE(?, okala_product_code),
                        updated_at = NOW()
                    WHERE my_product_code = ?";

            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('sss', $snapCode, $okalaCode, $myProductCode);
                $stmt->execute();
                $stmt->close();
            }

            // If candidate pricing details were supplied, record to price history
            if ($extraPriceData && !empty($extraPriceData['platform'])) {
                $platform = (string) $extraPriceData['platform'];
                $compProdId = ($platform === 'snapp') ? ($snapCode ?? '') : ($okalaCode ?? '');
                
                $prod = $this->getProductByCode($myProductCode);
                $compPrice = isset($extraPriceData['price']) ? (float) $extraPriceData['price'] : null;
                $compDiscPrice = isset($extraPriceData['discounted_price']) ? (float) $extraPriceData['discounted_price'] : $compPrice;
                $compDiscPct = isset($extraPriceData['discount_percentage']) ? (int) $extraPriceData['discount_percentage'] : 0;
                $companyPrice = (float) ($prod['company_price'] ?? 0);
                $diffAmount = ($compDiscPrice !== null && $companyPrice > 0) ? ($companyPrice - $compDiscPrice) : 0;
                $diffPct = ($compDiscPrice !== null && $compDiscPrice > 0) ? (($companyPrice - $compDiscPrice) / $compDiscPrice) * 100 : 0;

                $historyEntry = [
                    'run_id'                         => 'manual_match_' . time(),
                    'my_product_code'                => $myProductCode,
                    'query_text'                     => $prod['product_name'] ?? null,
                    'company_price'                  => $companyPrice,
                    'platform'                       => $platform,
                    'competitor_product_id'          => $compProdId,
                    'competitor_title'               => $extraPriceData['title'] ?? null,
                    'competitor_price'               => $compPrice,
                    'competitor_discounted_price'    => $compDiscPrice,
                    'competitor_discount_percentage' => $compDiscPct,
                    'price_diff_amount'              => $diffAmount,
                    'price_diff_pct'                 => $diffPct,
                    'match_score'                    => isset($extraPriceData['match_score']) ? (float) $extraPriceData['match_score'] : 100.0,
                    'match_status'                   => 'تطبیق تایید شده',
                    'category'                       => $prod['category_name'] ?? 'عمومی',
                    'competitor_image'               => $extraPriceData['image'] ?? null,
                ];
                $this->recordPriceHistory($historyEntry);
            }
        }

        return true;
    }

    /**
     * Record competitor price extraction into history
     *
     * @param array<string, mixed> $entry
     * @return bool
     */
    public function recordPriceHistory(array $entry): bool
    {
        if (!$this->isHealthy()) {
            return false;
        }

        $sql = "INSERT INTO matcher_price_history 
                (run_id, my_product_code, query_text, company_price, platform, 
                 competitor_product_id, competitor_title, competitor_price, competitor_discounted_price, 
                 competitor_discount_percentage, price_diff_amount, price_diff_pct, match_score, match_status, category, competitor_image, extracted_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $runId         = $entry['run_id'] ?? null;
            $code          = (string) ($entry['my_product_code'] ?? '');
            $queryText     = $entry['query_text'] ?? null;
            $companyPrice  = isset($entry['company_price']) ? (float) $entry['company_price'] : null;
            $platform      = (string) ($entry['platform'] ?? 'snapp');
            $compProdId    = (string) ($entry['competitor_product_id'] ?? '');
            $compTitle     = $entry['competitor_title'] ?? null;
            $compPrice     = isset($entry['competitor_price']) ? (float) $entry['competitor_price'] : null;
            $compDiscPrice = isset($entry['competitor_discounted_price']) ? (float) $entry['competitor_discounted_price'] : null;
            $compDiscPct   = isset($entry['competitor_discount_percentage']) ? (float) $entry['competitor_discount_percentage'] : null;
            $diffAmount    = isset($entry['price_diff_amount']) ? (float) $entry['price_diff_amount'] : null;
            $diffPct       = isset($entry['price_diff_pct']) ? (float) $entry['price_diff_pct'] : null;
            $matchScore    = isset($entry['match_score']) ? (float) $entry['match_score'] : null;
            $matchStatus   = $entry['match_status'] ?? null;
            $category      = $entry['category'] ?? null;
            $compImage     = $entry['competitor_image'] ?? null;

            $stmt->bind_param(
                'sssdsdsdddddsdss',
                $runId,
                $code,
                $queryText,
                $companyPrice,
                $platform,
                $compProdId,
                $compTitle,
                $compPrice,
                $compDiscPrice,
                $compDiscPct,
                $diffAmount,
                $diffPct,
                $matchScore,
                $matchStatus,
                $category,
                $compImage
            );

            $success = $stmt->execute();
            $stmt->close();
            return $success;
        }

        return false;
    }

    /**
     * Get price history snapshots for a specific internal product code.
     *
     * @param string $productCode
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getPriceHistory(string $productCode, int $limit = 30): array
    {
        if (!$this->isHealthy()) {
            return [];
        }

        $sql = "SELECT id, run_id, my_product_code, query_text, company_price, platform,
                       competitor_product_id, competitor_title, competitor_price, 
                       competitor_discounted_price, competitor_discount_percentage,
                       price_diff_amount, price_diff_pct, match_score, match_status, 
                       extracted_at as created_at
                FROM matcher_price_history
                WHERE my_product_code = ?
                ORDER BY extracted_at DESC, id DESC
                LIMIT ?";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('si', $productCode, $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            $history = [];
            while ($row = $result->fetch_assoc()) {
                $row['created_at_jalali'] = JalaliDate::format($row['created_at'] ?? null, 'Y/m/d H:i');
                $history[] = $row;
            }
            $stmt->close();
            return $history;
        }

        return [];
    }

    /**
     * Get all matched products with latest competitor prices and discount analytics
     *
     * @param string $search
     * @param string $mappingFilter 'all', 'both', 'snapp_only', 'okala_only'
     * @param string $categoryFilter
     * @param string $brandFilter
     * @param string $statusFilter
     * @param string $sortBy
     * @param string $sortDir
     * @return array<int, array<string, mixed>>
     */
    public function getMatchedProductsDetailed(
        string $search = '',
        string $mappingFilter = 'all',
        string $categoryFilter = '',
        string $brandFilter = '',
        string $statusFilter = 'all',
        string $sortBy = 'updated_at',
        string $sortDir = 'desc'
    ): array {
        if (!$this->isHealthy()) {
            return [];
        }

        $this->ensureDataSync();

        // Optimized Query joining master mappings, varanegar prices, and latest competitor history
        $sql = "SELECT 
                    m.id,
                    m.my_product_code,
                    m.product_name,
                    m.category_name,
                    m.barcode,
                    m.brand_name,
                    m.snap_product_code,
                    m.okala_product_code,
                    m.updated_at as mapping_updated_at,
                    COALESCE(v.company_price, 0) as company_price,
                    COALESCE(v.consumer_price, 0) as consumer_price,
                    -- Latest Snapp info (multi-shop catalog summary + matcher history fallback)
                    COALESCE(NULLIF(sc.min_base_price, 0), NULLIF(sc.price, 0), sh.competitor_price) as snapp_orig_price,
                    COALESCE(NULLIF(sc.min_price, 0), NULLIF(sc.discounted_price, 0), sh.competitor_discounted_price) as snapp_price,
                    COALESCE(sc.discount_percentage, sh.competitor_discount_percentage, 0) as snapp_discount_percent,
                    COALESCE(NULLIF(sc.min_price, 0), NULLIF(sc.discounted_price, 0), sh.competitor_discounted_price, 0) as snapp_min_price,
                    COALESCE(NULLIF(sc.max_price, 0), NULLIF(sc.min_price, 0), NULLIF(sc.discounted_price, 0), sh.competitor_discounted_price, 0) as snapp_max_price,
                    GREATEST(COALESCE(sc.max_discount_percentage, 0), COALESCE(sc.discount_percentage, 0), COALESCE(sh.competitor_discount_percentage, 0)) as snapp_max_discount_percent,
                    COALESCE(sc.shops_count, IF(sh.competitor_discounted_price > 0, 1, 0)) as snapp_shops_count,
                    COALESCE(sc.min_vendor_name, sc.vendor_name) as snapp_min_vendor,
                    COALESCE(sc.max_vendor_name, sc.vendor_name) as snapp_max_vendor,
                    COALESCE(sc.title, sh.competitor_title) as snapp_title,
                    COALESCE(sc.image_url, sh.competitor_image) as snapp_image,
                    COALESCE(sc.updated_at, sh.extracted_at) as snapp_updated_at,
                    -- Latest Okala info (multi-shop catalog summary + matcher history fallback)
                    COALESCE(NULLIF(oc.min_base_price, 0), NULLIF(oc.price, 0), oh.competitor_price) as okala_orig_price,
                    COALESCE(NULLIF(oc.min_price, 0), NULLIF(oc.discounted_price, 0), oh.competitor_discounted_price) as okala_price,
                    COALESCE(oc.discount_percentage, oh.competitor_discount_percentage, 0) as okala_discount_percent,
                    COALESCE(NULLIF(oc.min_price, 0), NULLIF(oc.discounted_price, 0), oh.competitor_discounted_price, 0) as okala_min_price,
                    COALESCE(NULLIF(oc.max_price, 0), NULLIF(oc.min_price, 0), NULLIF(oc.discounted_price, 0), oh.competitor_discounted_price, 0) as okala_max_price,
                    GREATEST(COALESCE(oc.max_discount_percentage, 0), COALESCE(oc.discount_percentage, 0), COALESCE(oh.competitor_discount_percentage, 0)) as okala_max_discount_percent,
                    COALESCE(oc.shops_count, IF(oh.competitor_discounted_price > 0, 1, 0)) as okala_shops_count,
                    COALESCE(oc.min_vendor_name, oc.vendor_name) as okala_min_vendor,
                    COALESCE(oc.max_vendor_name, oc.vendor_name) as okala_max_vendor,
                    COALESCE(oc.title, oh.competitor_title) as okala_title,
                    COALESCE(oc.image_url, oh.competitor_image) as okala_image,
                    COALESCE(oc.updated_at, oh.extracted_at) as okala_updated_at
                FROM product_mapping m
                LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                LEFT JOIN competitor_products sc ON sc.platform = 'snapp' AND sc.platform_product_id = m.snap_product_code
                LEFT JOIN competitor_products oc ON oc.platform = 'okala' AND oc.platform_product_id = m.okala_product_code
                LEFT JOIN (
                    SELECT h1.* FROM matcher_price_history h1
                    INNER JOIN (
                        SELECT my_product_code, platform, MAX(id) as max_id
                        FROM matcher_price_history
                        WHERE platform = 'snapp'
                        GROUP BY my_product_code, platform
                    ) h2 ON h1.id = h2.max_id
                ) sh ON m.my_product_code = sh.my_product_code
                LEFT JOIN (
                    SELECT h1.* FROM matcher_price_history h1
                    INNER JOIN (
                        SELECT my_product_code, platform, MAX(id) as max_id
                        FROM matcher_price_history
                        WHERE platform = 'okala'
                        GROUP BY my_product_code, platform
                    ) h2 ON h1.id = h2.max_id
                ) oh ON m.my_product_code = oh.my_product_code
                WHERE ((m.snap_product_code IS NOT NULL AND m.snap_product_code != '') 
                    OR (m.okala_product_code IS NOT NULL AND m.okala_product_code != ''))
                ORDER BY m.updated_at DESC, m.id DESC";

        $res = $this->conn->query($sql);
        if (!$res) {
            return [];
        }

        $items = [];
        $searchLower = trim(mb_strtolower($search, 'UTF-8'));

        while ($row = $res->fetch_assoc()) {
            $companyPrice = (float) $row['company_price'];
            $consumerPrice = (float) $row['consumer_price'];

            // Our discount % from consumer price
            $ourDiscountPercent = ($consumerPrice > 0 && $consumerPrice > $companyPrice)
                ? round((($consumerPrice - $companyPrice) / $consumerPrice) * 100, 1)
                : 0.0;

            $snappPrice = $row['snapp_price'] !== null ? (float) $row['snapp_price'] : null;
            $snappOrigPrice = $row['snapp_orig_price'] !== null ? (float) $row['snapp_orig_price'] : null;
            $snappDiscount = $row['snapp_discount_percent'] !== null ? (int) $row['snapp_discount_percent'] : 0;

            if ($snappDiscount > 0 && $snappPrice !== null && $snappPrice > 0) {
                if ($snappOrigPrice === null || $snappOrigPrice <= $snappPrice) {
                    $snappOrigPrice = $snappPrice;
                    $snappPrice = round($snappOrigPrice * (1.0 - ($snappDiscount / 100.0)));
                }
            }

            $okalaPrice = $row['okala_price'] !== null ? (float) $row['okala_price'] : null;
            $okalaOrigPrice = $row['okala_orig_price'] !== null ? (float) $row['okala_orig_price'] : null;
            $okalaDiscount = $row['okala_discount_percent'] !== null ? (int) $row['okala_discount_percent'] : 0;

            if ($okalaDiscount > 0 && $okalaPrice !== null && $okalaPrice > 0) {
                if ($okalaOrigPrice === null || $okalaOrigPrice <= $okalaPrice) {
                    $okalaOrigPrice = $okalaPrice;
                    $okalaPrice = round($okalaOrigPrice * (1.0 - ($okalaDiscount / 100.0)));
                }
            }

            // Compute competitor comparison status & variance
            $validCompPrices = array_filter([$snappPrice, $okalaPrice], fn($p) => $p !== null && $p > 0);
            $minCompPrice = !empty($validCompPrices) ? min($validCompPrices) : null;
            
            $compStatusKey = 'untracked';
            $compStatusLabel = 'استعلام اولیه';
            $priceDiffAmount = 0.0;
            $priceDiffPct = 0.0;

            if ($minCompPrice !== null && $companyPrice > 0) {
                $priceDiffAmount = round($companyPrice - $minCompPrice, 2);
                $priceDiffPct = round((($companyPrice - $minCompPrice) / $minCompPrice) * 100, 1);

                if ($priceDiffPct > 2.0) {
                    $compStatusKey = 'overpriced';
                    $compStatusLabel = "گران‌تر از رقبا (+{$priceDiffPct}٪)";
                } elseif ($priceDiffPct < -2.0) {
                    $absDiff = abs($priceDiffPct);
                    $compStatusKey = 'underpriced';
                    $compStatusLabel = "ارزان‌تر از رقبا (-{$absDiff}٪)";
                } else {
                    $compStatusKey = 'parity';
                    $compStatusLabel = 'هم‌قیمت با رقبا';
                }
            } elseif ($minCompPrice === null && (!empty($row['snap_product_code']) || !empty($row['okala_product_code']))) {
                $compStatusKey = 'ready_for_check';
                $compStatusLabel = 'آماده استعلام زنده';
            }

            $hasSnapp = !empty($row['snap_product_code']);
            $hasOkala = !empty($row['okala_product_code']);
            $hasBoth = $hasSnapp && $hasOkala;

            // Apply Search Filtering
            if ($searchLower !== '') {
                $matchName = mb_stripos($row['product_name'] ?? '', $searchLower) !== false;
                $matchCode = mb_stripos($row['my_product_code'] ?? '', $searchLower) !== false;
                $matchBrand = mb_stripos($row['brand_name'] ?? '', $searchLower) !== false;
                $matchBarcode = mb_stripos($row['barcode'] ?? '', $searchLower) !== false;
                $matchSnapCode = mb_stripos((string)$row['snap_product_code'], $searchLower) !== false;
                $matchOkalaCode = mb_stripos((string)$row['okala_product_code'], $searchLower) !== false;

                if (!$matchName && !$matchCode && !$matchBrand && !$matchBarcode && !$matchSnapCode && !$matchOkalaCode) {
                    continue;
                }
            }

            // Apply Mapping Filter
            if ($mappingFilter === 'both' && !$hasBoth) continue;
            if ($mappingFilter === 'snapp_only' && !$hasSnapp) continue;
            if ($mappingFilter === 'okala_only' && !$hasOkala) continue;

            // Apply Category Filter
            if ($categoryFilter !== '' && ($row['category_name'] ?? '') !== $categoryFilter) continue;

            // Apply Brand Filter
            if ($brandFilter !== '' && ($row['brand_name'] ?? '') !== $brandFilter) continue;

            // Apply Competitor Status Filter
            if ($statusFilter === 'overpriced' && $compStatusKey !== 'overpriced') continue;
            if ($statusFilter === 'underpriced' && $compStatusKey !== 'underpriced') continue;
            if ($statusFilter === 'parity' && $compStatusKey !== 'parity') continue;
            $maxSnappDisc = max($snappDiscount, (int) ($row['snapp_max_discount_percent'] ?? 0));
            $maxOkalaDisc = max($okalaDiscount, (int) ($row['okala_max_discount_percent'] ?? 0));
            $bestCompDisc = max($maxSnappDisc, $maxOkalaDisc);
            if ($statusFilter === 'has_discount' && $bestCompDisc <= 0 && $ourDiscountPercent <= 0) continue;
            if ($statusFilter === 'our_discount_higher' && ($ourDiscountPercent <= $bestCompDisc)) continue;
            if ($statusFilter === 'comp_discount_higher' && ($bestCompDisc <= $ourDiscountPercent)) continue;

            $items[] = [
                'id'                      => (int) $row['id'],
                'my_product_code'         => (string) $row['my_product_code'],
                'product_name'            => (string) $row['product_name'],
                'category_name'           => (string) ($row['category_name'] ?: 'عمومی'),
                'barcode'                 => (string) ($row['barcode'] ?: '—'),
                'brand_name'              => (string) ($row['brand_name'] ?: '—'),
                'snap_product_code'       => $row['snap_product_code'] ?: null,
                'okala_product_code'      => $row['okala_product_code'] ?: null,
                'company_price'           => $companyPrice,
                'consumer_price'          => $consumerPrice,
                'our_discount_percent'    => $ourDiscountPercent,
                'snapp_orig_price'           => $snappOrigPrice,
                'snapp_price'                => $snappPrice,
                'snapp_discount_percent'     => $snappDiscount,
                'snapp_min_price'            => (float) ($row['snapp_min_price'] ?? 0),
                'snapp_max_price'            => (float) ($row['snapp_max_price'] ?? 0),
                'snapp_max_discount_percent' => (int) ($row['snapp_max_discount_percent'] ?? $snappDiscount),
                'snapp_shops_count'          => (int) ($row['snapp_shops_count'] ?? 0),
                'snapp_min_vendor'           => $row['snapp_min_vendor'] ?: null,
                'snapp_max_vendor'           => $row['snapp_max_vendor'] ?: null,
                'snapp_title'                => $row['snapp_title'] ?: null,
                'snapp_image'                => $row['snapp_image'] ?: null,
                'snapp_updated_at'           => $row['snapp_updated_at'] ?: null,
                'okala_orig_price'           => $okalaOrigPrice,
                'okala_price'                => $okalaPrice,
                'okala_discount_percent'     => $okalaDiscount,
                'okala_min_price'            => (float) ($row['okala_min_price'] ?? 0),
                'okala_max_price'            => (float) ($row['okala_max_price'] ?? 0),
                'okala_max_discount_percent' => (int) ($row['okala_max_discount_percent'] ?? $okalaDiscount),
                'okala_shops_count'          => (int) ($row['okala_shops_count'] ?? 0),
                'okala_min_vendor'           => $row['okala_min_vendor'] ?: null,
                'okala_max_vendor'           => $row['okala_max_vendor'] ?: null,
                'okala_title'                => $row['okala_title'] ?: null,
                'okala_image'                => $row['okala_image'] ?: null,
                'okala_updated_at'           => $row['okala_updated_at'] ?: null,
                'competitor_status_key'   => $compStatusKey,
                'competitor_status_label' => $compStatusLabel,
                'price_diff_amount'       => $priceDiffAmount,
                'price_diff_pct'          => $priceDiffPct,
                'mapping_updated_at'      => $row['mapping_updated_at'] ?: date('Y-m-d H:i:s')
            ];
        }

        // Sorting
        $dirMult = (strtolower($sortDir) === 'asc') ? 1 : -1;
        usort($items, function ($a, $b) use ($sortBy, $dirMult) {
            $valA = $a[$sortBy] ?? $a['mapping_updated_at'] ?? 0;
            $valB = $b[$sortBy] ?? $b['mapping_updated_at'] ?? 0;
            if (is_string($valA)) return strcmp((string)$valA, (string)$valB) * $dirMult;
            return ($valA <=> $valB) * $dirMult;
        });

        return $items;
    }

    /**
     * Get all active products with mappings for analytical processing.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getProductsForAnalytics(): array
    {
        if (!$this->isHealthy()) {
            return [];
        }

        $this->ensureDataSync();

        $sql = "SELECT 
                    m.my_product_code as GoodsCode,
                    m.product_name as GoodsName,
                    m.category_name as Category,
                    m.barcode as Barcode,
                    m.brand_name as Brand,
                    m.snap_product_code,
                    m.okala_product_code,
                    COALESCE(v.company_price, 0) as SalePrice,
                    COALESCE(v.consumer_price, 0) as ConsumerPrice,
                    COALESCE(v.buy_price, 0) as BuyPrice,
                    sh.competitor_price as snapp_orig_price,
                    sh.competitor_discounted_price as snapp_price,
                    sh.competitor_discount_percentage as snapp_discount_percent,
                    oh.competitor_price as okala_orig_price,
                    oh.competitor_discounted_price as okala_price,
                    oh.competitor_discount_percentage as okala_discount_percent
                FROM product_mapping m
                LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                LEFT JOIN (
                    SELECT h1.* FROM matcher_price_history h1
                    INNER JOIN (
                        SELECT my_product_code, platform, MAX(id) as max_id
                        FROM matcher_price_history
                        WHERE platform = 'snapp'
                        GROUP BY my_product_code, platform
                    ) h2 ON h1.id = h2.max_id
                ) sh ON m.my_product_code = sh.my_product_code
                LEFT JOIN (
                    SELECT h1.* FROM matcher_price_history h1
                    INNER JOIN (
                        SELECT my_product_code, platform, MAX(id) as max_id
                        FROM matcher_price_history
                        WHERE platform = 'okala'
                        GROUP BY my_product_code, platform
                    ) h2 ON h1.id = h2.max_id
                ) oh ON m.my_product_code = oh.my_product_code
                ORDER BY m.id ASC";

        $result = $this->conn->query($sql);
        $products = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['SalePrice'] = (float) $row['SalePrice'];
                $row['ConsumerPrice'] = (float) $row['ConsumerPrice'];
                $row['BuyPrice'] = (float) $row['BuyPrice'];
                $row['snapp_price'] = $row['snapp_price'] !== null ? (float) $row['snapp_price'] : null;
                $row['snapp_orig_price'] = $row['snapp_orig_price'] !== null ? (float) $row['snapp_orig_price'] : null;
                $row['snapp_discount_percent'] = $row['snapp_discount_percent'] !== null ? (float) $row['snapp_discount_percent'] : 0.0;

                if ($row['snapp_discount_percent'] > 0 && $row['snapp_price'] !== null && $row['snapp_price'] > 0) {
                    if ($row['snapp_orig_price'] === null || $row['snapp_orig_price'] <= $row['snapp_price']) {
                        $row['snapp_orig_price'] = $row['snapp_price'];
                        $row['snapp_price'] = round($row['snapp_orig_price'] * (1.0 - ($row['snapp_discount_percent'] / 100.0)));
                    }
                }

                $row['okala_price'] = $row['okala_price'] !== null ? (float) $row['okala_price'] : null;
                $row['okala_orig_price'] = $row['okala_orig_price'] !== null ? (float) $row['okala_orig_price'] : null;
                $row['okala_discount_percent'] = $row['okala_discount_percent'] !== null ? (float) $row['okala_discount_percent'] : 0.0;

                if ($row['okala_discount_percent'] > 0 && $row['okala_price'] !== null && $row['okala_price'] > 0) {
                    if ($row['okala_orig_price'] === null || $row['okala_orig_price'] <= $row['okala_price']) {
                        $row['okala_orig_price'] = $row['okala_price'];
                        $row['okala_price'] = round($row['okala_orig_price'] * (1.0 - ($row['okala_discount_percent'] / 100.0)));
                    }
                }

                $products[] = $row;
            }
        }

        return $products;
    }

    /**
     * Get paginated competitor products for Snapp or Okala
     *
     * @param string $platform 'snapp' or 'okala'
     * @param string $search Search term
     * @param string $category Category filter
     * @param string $brand Brand filter
     * @param string $discountFilter 'all', 'discounted', 'high_discount', 'in_stock'
     * @param int $page 1-based page
     * @param int $limit Items per page
     * @param string $sortBy Column to sort by
     * @param string $sortDir 'asc' or 'desc'
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, total_pages: int}
     */
    public function getCompetitorProductsPaginated(
        string $platform,
        string $search = '',
        string $category = '',
        string $brand = '',
        string $discountFilter = 'all',
        int $page = 1,
        int $limit = 50,
        string $sortBy = 'updated_at',
        string $sortDir = 'desc',
        string $vendor = ''
    ): array {
        $page = max(1, $page);
        $limit = ($limit > 0) ? min(200, $limit) : 50;
        $offset = ($page - 1) * $limit;

        if (!$this->isHealthy()) {
            return [
                'data'        => [],
                'total'       => 0,
                'page'        => $page,
                'limit'       => $limit,
                'total_pages' => 0,
            ];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $where = ["platform = ?"];
        $types = "s";
        $params = [$platform];

        // Search Filter
        $search = trim($search);
        if ($search !== '') {
            $where[] = "(title LIKE ? OR platform_product_id LIKE ? OR brand_name LIKE ? OR category_name LIKE ? OR vendor_name LIKE ?)";
            $like = "%{$search}%";
            $types .= "sssss";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        // Category Filter
        if ($category !== '') {
            $where[] = "category_name = ?";
            $types .= "s";
            $params[] = $category;
        }

        // Brand Filter
        if ($brand !== '') {
            $where[] = "brand_name = ?";
            $types .= "s";
            $params[] = $brand;
        }

        // Supplier / Vendor Filter (matches across all per-shop offers in competitor_product_offers)
        $vendor = trim($vendor);
        if ($vendor !== '') {
            $where[] = "(vendor_name = ? OR EXISTS (SELECT 1 FROM competitor_product_offers o WHERE o.platform = competitor_products.platform AND o.platform_product_id = competitor_products.platform_product_id AND o.vendor_name = ?))";
            $types .= "ss";
            $params[] = $vendor;
            $params[] = $vendor;
        }

        // Discount Filter (checks max discount across all shops as well as primary offer)
        if ($discountFilter === 'discounted') {
            $where[] = "(discount_percentage > 0 OR max_discount_percentage > 0)";
        } elseif ($discountFilter === 'high_discount') {
            $where[] = "GREATEST(discount_percentage, max_discount_percentage) >= 20";
        } elseif ($discountFilter === 'in_stock') {
            $where[] = "(stock_count IS NULL OR stock_count > 0)";
        }

        $whereClause = implode(" AND ", $where);

        // 1. Get Total Count
        $countSql = "SELECT COUNT(*) as cnt FROM competitor_products WHERE {$whereClause}";
        $stmtCount = $this->conn->prepare($countSql);
        $total = 0;
        if ($stmtCount) {
            $stmtCount->bind_param($types, ...$params);
            $stmtCount->execute();
            $res = $stmtCount->get_result();
            if ($row = $res->fetch_assoc()) {
                $total = (int) $row['cnt'];
            }
            $stmtCount->close();
        }

        // 2. Validate sort columns
        $validSorts = [
            'updated_at'              => 'updated_at',
            'created_at'              => 'created_at',
            'price'                   => 'price',
            'discounted_price'        => 'discounted_price',
            'min_price'               => 'min_price',
            'max_price'               => 'max_price',
            'discount_percentage'     => 'max_discount_percentage',
            'max_discount_percentage' => 'max_discount_percentage',
            'shops_count'             => 'shops_count',
            'title'                   => 'title',
            'platform_product_id'     => 'platform_product_id',
        ];
        $sortColumn = $validSorts[$sortBy] ?? 'updated_at';
        $sortDirection = (strtolower($sortDir) === 'asc') ? 'ASC' : 'DESC';

        // 3. Fetch Page Rows
        $sql = "SELECT id, platform, platform_product_id, title, brand_name, category_name,
                       price, discounted_price, discount_percentage,
                       min_price, max_price, min_base_price, max_base_price, max_discount_percentage,
                       shops_count, min_vendor_name, max_vendor_name,
                       stock_count, image_url, vendor_name, city, created_at, updated_at
                FROM competitor_products 
                WHERE {$whereClause}
                ORDER BY {$sortColumn} {$sortDirection}
                LIMIT ? OFFSET ?";

        $typesWithLimit = $types . "ii";
        $paramsWithLimit = array_merge($params, [$limit, $offset]);

        $rows = [];
        $pagePids = [];
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($typesWithLimit, ...$paramsWithLimit);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $row['price'] = (float) $row['price'];
                $row['discounted_price'] = (float) $row['discounted_price'];
                $row['discount_percentage'] = (int) $row['discount_percentage'];
                $row['min_price'] = (float) ($row['min_price'] > 0 ? $row['min_price'] : $row['discounted_price']);
                $row['max_price'] = (float) ($row['max_price'] > 0 ? $row['max_price'] : $row['discounted_price']);
                $row['min_base_price'] = (float) ($row['min_base_price'] > 0 ? $row['min_base_price'] : $row['price']);
                $row['max_base_price'] = (float) ($row['max_base_price'] > 0 ? $row['max_base_price'] : $row['price']);
                $row['max_discount_percentage'] = max((int) ($row['max_discount_percentage'] ?? 0), $row['discount_percentage']);
                $row['shops_count'] = (int) ($row['shops_count'] ?? 0);
                $rows[] = $row;
                $pagePids[] = (string) $row['platform_product_id'];
            }
            $stmt->close();
        }

        // Batch-load per-shop offers for this page cleanly (1 query instead of N+1)
        $offersMap = $this->getProductOffersBatch($platform, $pagePids);
        foreach ($rows as &$r) {
            $pid = (string) $r['platform_product_id'];
            $offers = $offersMap[$pid] ?? [];
            $r['offers'] = $offers;
            if ($r['shops_count'] <= 0 && !empty($offers)) {
                $r['shops_count'] = count($offers);
            } elseif ($r['shops_count'] <= 0 && $r['discounted_price'] > 0) {
                $r['shops_count'] = 1;
            }
        }
        unset($r);

        return [
            'data'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => (int) ceil($total / $limit),
        ];
    }

    /**
     * Batch-load all per-shop offers for a list of product IDs on a platform.
     *
     * @param string $platform
     * @param array<int, string> $productIds
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getProductOffersBatch(string $platform, array $productIds): array
    {
        if (!$this->isHealthy() || $productIds === []) {
            return [];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $uniqueIds = array_values(array_unique(array_filter(array_map('strval', $productIds), static fn(string $v): bool => $v !== '')));
        if ($uniqueIds === []) {
            return [];
        }

        $offersByPid = [];
        foreach (array_chunk($uniqueIds, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $sql = "SELECT platform_product_id, shop_key, vendor_name, store_id, city,
                           price, discounted_price, discount_percentage, stock_count, updated_at
                    FROM competitor_product_offers
                    WHERE platform = ? AND platform_product_id IN ({$placeholders})
                    ORDER BY CASE WHEN discounted_price > 0 THEN 0 ELSE 1 END ASC,
                             discounted_price ASC,
                             discount_percentage DESC,
                             vendor_name ASC";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                continue;
            }
            $types = 's' . str_repeat('s', count($chunk));
            $params = array_merge([$platform], $chunk);
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res) {
                    while ($row = $res->fetch_assoc()) {
                        $pid = (string) $row['platform_product_id'];
                        $offersByPid[$pid][] = [
                            'shop_key'            => (string) $row['shop_key'],
                            'vendor_name'         => (string) $row['vendor_name'],
                            'store_id'            => $row['store_id'] !== null ? (string) $row['store_id'] : null,
                            'city'                => (string) ($row['city'] ?: 'عمومی'),
                            'price'               => (float) $row['price'],
                            'discounted_price'    => (float) $row['discounted_price'],
                            'discount_percentage' => (int) $row['discount_percentage'],
                            'stock_count'         => $row['stock_count'] !== null ? (int) $row['stock_count'] : null,
                            'updated_at'          => (string) $row['updated_at'],
                            'updated_at_jalali'   => JalaliDate::format($row['updated_at'] ?? null, 'Y/m/d H:i'),
                        ];
                    }
                    $res->free();
                }
            }
            $stmt->close();
        }

        return $offersByPid;
    }

    /**
     * Load all per-shop offers for a single product.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getProductOffers(string $platform, string $productId): array
    {
        $map = $this->getProductOffersBatch($platform, [$productId]);
        return $map[$productId] ?? [];
    }

    /**
     * Get summary KPI stats for a competitor platform
     *
     * @param string $platform 'snapp' or 'okala'
     * @return array<string, mixed>
     */
    public function getCompetitorCatalogStats(string $platform): array
    {
        if (!$this->isHealthy()) {
            return [
                'total_products'      => 0,
                'discounted_products' => 0,
                'avg_discount_pct'    => 0,
                'in_stock_products'   => 0,
                'total_offers'        => 0,
                'multi_shop_products' => 0,
                'last_updated'        => null,
            ];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $sql = "SELECT 
                    COUNT(*) as total_products,
                    SUM(CASE WHEN GREATEST(discount_percentage, max_discount_percentage) > 0 THEN 1 ELSE 0 END) as discounted_products,
                    ROUND(AVG(CASE WHEN GREATEST(discount_percentage, max_discount_percentage) > 0 THEN GREATEST(discount_percentage, max_discount_percentage) ELSE NULL END), 1) as avg_discount_pct,
                    SUM(CASE WHEN stock_count IS NULL OR stock_count > 0 THEN 1 ELSE 0 END) as in_stock_products,
                    SUM(CASE WHEN shops_count > 1 THEN 1 ELSE 0 END) as multi_shop_products,
                    MAX(updated_at) as last_updated
                FROM competitor_products
                WHERE platform = ?";

        $totalOffers = 0;
        $stmtOffers = $this->conn->prepare("SELECT COUNT(*) as cnt FROM competitor_product_offers WHERE platform = ?");
        if ($stmtOffers) {
            $stmtOffers->bind_param('s', $platform);
            $stmtOffers->execute();
            $rowO = $stmtOffers->get_result()->fetch_assoc();
            $totalOffers = (int) ($rowO['cnt'] ?? 0);
            $stmtOffers->close();
        }

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('s', $platform);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                return [
                    'total_products'      => (int) ($row['total_products'] ?? 0),
                    'discounted_products' => (int) ($row['discounted_products'] ?? 0),
                    'avg_discount_pct'    => (float) ($row['avg_discount_pct'] ?? 0),
                    'in_stock_products'   => (int) ($row['in_stock_products'] ?? 0),
                    'total_offers'        => $totalOffers,
                    'multi_shop_products' => (int) ($row['multi_shop_products'] ?? 0),
                    'last_updated'        => $row['last_updated'] ?? null,
                    'last_updated_jalali' => JalaliDate::format($row['last_updated'] ?? null, 'Y/m/d H:i'),
                ];
            }
        }

        return [
            'total_products'      => 0,
            'discounted_products' => 0,
            'avg_discount_pct'    => 0,
            'in_stock_products'   => 0,
            'total_offers'        => 0,
            'multi_shop_products' => 0,
            'last_updated'        => null,
            'last_updated_jalali' => '—',
        ];
    }

    /**
     * Get detailed price history and per-shop offers for a specific competitor product
     *
     * @param string $platform 'snapp' or 'okala'
     * @param string $productId Platform product ID
     * @param int $limit
     * @return array{product: array<string, mixed>|null, offers: array<int, array<string, mixed>>, history: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    public function getCompetitorDetailedPriceHistory(string $platform, string $productId, int $limit = 60): array
    {
        if (!$this->isHealthy()) {
            return ['product' => null, 'offers' => [], 'history' => [], 'stats' => []];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $productId = trim($productId);

        // Fetch product info
        $prodInfo = null;
        $stmtProd = $this->conn->prepare(
            "SELECT platform, platform_product_id, title, brand_name, category_name,
                    price, discounted_price, discount_percentage,
                    min_price, max_price, min_base_price, max_base_price, max_discount_percentage,
                    shops_count, min_vendor_name, max_vendor_name,
                    image_url, vendor_name, city, updated_at
             FROM competitor_products
             WHERE platform = ? AND platform_product_id = ?"
        );
        if ($stmtProd) {
            $stmtProd->bind_param('ss', $platform, $productId);
            $stmtProd->execute();
            $prodInfo = $stmtProd->get_result()->fetch_assoc();
            $stmtProd->close();
        }

        $offers = $this->getProductOffers($platform, $productId);
        if ($prodInfo) {
            $prodInfo['price'] = (float) $prodInfo['price'];
            $prodInfo['discounted_price'] = (float) $prodInfo['discounted_price'];
            $prodInfo['discount_percentage'] = (int) $prodInfo['discount_percentage'];
            $prodInfo['min_price'] = (float) ($prodInfo['min_price'] > 0 ? $prodInfo['min_price'] : $prodInfo['discounted_price']);
            $prodInfo['max_price'] = (float) ($prodInfo['max_price'] > 0 ? $prodInfo['max_price'] : $prodInfo['discounted_price']);
            $prodInfo['max_discount_percentage'] = max((int) ($prodInfo['max_discount_percentage'] ?? 0), $prodInfo['discount_percentage']);
            $prodInfo['shops_count'] = max((int) ($prodInfo['shops_count'] ?? 0), count($offers));
            $prodInfo['updated_at_jalali'] = JalaliDate::format($prodInfo['updated_at'] ?? null, 'Y/m/d H:i');
        }

        // Fetch history points
        $sql = "SELECT id, platform, platform_product_id, price, discounted_price, discount_percentage, vendor_name, shop_key, recorded_at
                FROM competitor_price_history
                WHERE platform = ? AND platform_product_id = ?
                ORDER BY recorded_at ASC";

        $historyPoints = [];
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('ss', $platform, $productId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $row['price'] = (float) $row['price'];
                $row['discounted_price'] = (float) $row['discounted_price'];
                $row['discount_percentage'] = (int) $row['discount_percentage'];
                $row['recorded_at_jalali'] = JalaliDate::format($row['recorded_at'] ?? null, 'Y/m/d H:i:s');
                $historyPoints[] = $row;
            }
            $stmt->close();
        }

        // Calculate deltas between consecutive points
        $enriched = [];
        $prevPoint = null;
        $prices = [];

        foreach ($historyPoints as $point) {
            $diffAmount = 0.0;
            $diffPct = 0.0;
            if ($prevPoint !== null) {
                $prevPrice = (float) $prevPoint['discounted_price'];
                $currPrice = (float) $point['discounted_price'];
                if ($prevPrice > 0) {
                    $diffAmount = $currPrice - $prevPrice;
                    $diffPct = round((($currPrice - $prevPrice) / $prevPrice) * 100, 1);
                }
            }

            $prices[] = (float) $point['discounted_price'];
            $enriched[] = array_merge($point, [
                'diff_amount' => $diffAmount,
                'diff_pct'    => $diffPct,
            ]);
            $prevPoint = $point;
        }

        // Return most recent first
        $reversed = array_reverse($enriched);
        if ($limit > 0) {
            $reversed = array_slice($reversed, 0, $limit);
        }

        // Cross-shop live range + history min/max
        $offerPrices = array_values(array_filter(array_map(static fn(array $o): float => (float) ($o['discounted_price'] ?? 0), $offers), static fn(float $p): bool => $p > 0));
        $shopMinPrice = !empty($offerPrices) ? min($offerPrices) : (float) ($prodInfo['min_price'] ?? $prodInfo['discounted_price'] ?? 0);
        $shopMaxPrice = !empty($offerPrices) ? max($offerPrices) : (float) ($prodInfo['max_price'] ?? $prodInfo['discounted_price'] ?? 0);
        $minPrice = !empty($offerPrices) ? $shopMinPrice : (!empty($prices) ? min($prices) : (float) ($prodInfo['discounted_price'] ?? 0));
        $maxPrice = !empty($offerPrices) ? $shopMaxPrice : (!empty($prices) ? max($prices) : (float) ($prodInfo['discounted_price'] ?? 0));
        $avgPrice = !empty($offerPrices)
            ? round(array_sum($offerPrices) / count($offerPrices))
            : (!empty($prices) ? round(array_sum($prices) / count($prices)) : (float) ($prodInfo['discounted_price'] ?? 0));
        $firstPrice = !empty($prices) ? $prices[0] : (float) ($prodInfo['discounted_price'] ?? 0);
        $latestPrice = !empty($prices) ? end($prices) : (float) ($prodInfo['discounted_price'] ?? 0);

        $overallChangeAmount = round($latestPrice - $firstPrice);
        $overallChangePct = ($firstPrice > 0) ? round((($latestPrice - $firstPrice) / $firstPrice) * 100, 1) : 0.0;

        return [
            'product' => $prodInfo,
            'offers'  => $offers,
            'history' => $reversed,
            'stats'   => [
                'total_records'          => count($historyPoints),
                'shops_count'            => max(count($offers), (int) ($prodInfo['shops_count'] ?? 0)),
                'current_price'          => $latestPrice,
                'initial_price'          => $firstPrice,
                'min_price'              => $minPrice,
                'max_price'              => $maxPrice,
                'avg_price'              => $avgPrice,
                'max_discount_pct'       => (int) ($prodInfo['max_discount_percentage'] ?? 0),
                'overall_change_amount'  => $overallChangeAmount,
                'overall_change_pct'     => $overallChangePct,
            ],
        ];
    }

    /**
     * Get unique categories and brands for filter dropdowns
     *
     * @param string $platform 'snapp' or 'okala'
     * @return array{categories: array<string>, brands: array<string>}
     */
    public function getCompetitorFilterOptions(string $platform): array
    {
        if (!$this->isHealthy()) {
            return ['categories' => [], 'brands' => [], 'suppliers' => [], 'vendors' => []];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';

        $categories = [];
        $resCat = $this->conn->query("SELECT DISTINCT category_name FROM competitor_products WHERE platform = '{$platform}' AND category_name IS NOT NULL AND category_name != '' AND category_name != 'عمومی' ORDER BY category_name ASC");
        if ($resCat) {
            while ($r = $resCat->fetch_row()) {
                $categories[] = $r[0];
            }
        }

        $brands = [];
        $resBr = $this->conn->query("SELECT DISTINCT brand_name FROM competitor_products WHERE platform = '{$platform}' AND brand_name IS NOT NULL AND brand_name != '' AND brand_name != '—' ORDER BY brand_name ASC");
        if ($resBr) {
            while ($r = $resBr->fetch_row()) {
                $brands[] = $r[0];
            }
        }

        $suppliers = [];
        $resSup = $this->conn->query(
            "SELECT DISTINCT vendor_name FROM (
                SELECT vendor_name FROM competitor_product_offers WHERE platform = '{$platform}' AND vendor_name IS NOT NULL AND vendor_name != ''
                UNION
                SELECT vendor_name FROM competitor_products WHERE platform = '{$platform}' AND vendor_name IS NOT NULL AND vendor_name != ''
            ) v ORDER BY vendor_name ASC"
        );
        if ($resSup) {
            while ($r = $resSup->fetch_row()) {
                $suppliers[] = $r[0];
            }
        }

        return [
            'categories' => $categories,
            'brands'     => $brands,
            'suppliers'  => $suppliers,
            'vendors'    => $suppliers,
        ];
    }

    /**
     * Search competitor candidate products from local database for intelligent matching
     *
     * @param string $platform 'snapp' or 'okala'
     * @param string $query Product title or search query
     * @param string|null $brand Optional brand name
     * @param int $limit Maximum candidates to fetch from DB
     * @return array<int, array<string, mixed>>
     */
    public function searchCompetitorCandidates(string $platform, string $query, ?string $brand = null, int $limit = 50): array
    {
        if (!$this->isHealthy()) {
            return [];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        
        $brand = ($brand !== null && trim($brand) !== '') ? trim($brand) : Matcher::extractBrand($query);
        $clean = Matcher::cleanProductName($query);
        $stopWords = ['کارتن', 'بسته', 'جعبه', 'کیلو', 'گرم', 'لیتر', 'میلی', 'عددی', 'تایی', 'عدد', 'پت', 'قوطی', 'دبه', 'در', 'با', 'ای', 'های', 'شده', 'بل'];
        $words = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY);
        $filtered = array_values(array_filter($words, function($w) use ($stopWords, $brand) {
            if ($brand && mb_stripos($w, $brand) !== false) return false;
            return mb_strlen($w, 'UTF-8') >= 2 && !in_array($w, $stopWords, true);
        }));

        $keywords = array_slice($filtered, 0, 4);

        $whereClauses = ["platform = ?"];
        $types = "s";
        $params = [$platform];

        // 1. If brand exists, prioritize brand matching
        if ($brand) {
            $whereClauses[] = "(brand_name LIKE ? OR title LIKE ?)";
            $types .= "ss";
            $bLike = "%{$brand}%";
            $params[] = $bLike;
            $params[] = $bLike;
        }

        if (!empty($keywords)) {
            $kwClauses = [];
            foreach ($keywords as $kw) {
                $kwClauses[] = "title LIKE ?";
                $types .= "s";
                $params[] = "%{$kw}%";
            }
            $whereClauses[] = "(" . implode(" OR ", $kwClauses) . ")";
        }

        $whereSql = implode(" AND ", $whereClauses);
        $limit = max(10, min(100, $limit));

        $sql = "SELECT id, platform, platform_product_id, title, brand_name, category_name,
                       price, discounted_price, discount_percentage, stock_count, 
                       image_url, vendor_name, city, updated_at
                FROM competitor_products
                WHERE {$whereSql}
                LIMIT {$limit}";

        $stmt = $this->conn->prepare($sql);
        $candidates = [];
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $candidates[] = [
                    'id'                  => (string) $r['platform_product_id'],
                    'platform_product_id' => (string) $r['platform_product_id'],
                    'db_id'               => (int) $r['id'],
                    'title'               => (string) $r['title'],
                    'price'               => (float) $r['price'],
                    'discounted_price'    => (float) $r['discounted_price'],
                    'discount_percentage' => (int) $r['discount_percentage'],
                    'image'               => (string) ($r['image_url'] ?? ''),
                    'image_url'           => (string) ($r['image_url'] ?? ''),
                    'brand'               => (string) ($r['brand_name'] ?? ''),
                    'brand_name'          => (string) ($r['brand_name'] ?? ''),
                    'category'            => (string) ($r['category_name'] ?? ''),
                    'vendor'              => (string) ($r['vendor_name'] ?? ''),
                    'vendor_name'         => (string) ($r['vendor_name'] ?? ''),
                    'platform'            => $r['platform'],
                    'city'                => (string) ($r['city'] ?? ''),
                    'stock'               => ($r['stock_count'] !== null) ? (int) $r['stock_count'] : 1,
                    'source'              => 'database',
                ];
            }
            $stmt->close();
        }

        // 2. If specific brand query returned fewer than 3 candidates, run generic keyword fallback
        if (count($candidates) < 3 && !empty($keywords)) {
            $existingIds = array_column($candidates, 'id');
            $typesFb = "s";
            $paramsFb = [$platform];
            $fbClauses = [];
            foreach ($keywords as $kw) {
                $fbClauses[] = "title LIKE ? OR brand_name LIKE ?";
                $typesFb .= "ss";
                $paramsFb[] = "%{$kw}%";
                $paramsFb[] = "%{$kw}%";
            }
            $sqlFb = "SELECT id, platform, platform_product_id, title, brand_name, category_name,
                             price, discounted_price, discount_percentage, stock_count, 
                             image_url, vendor_name, city, updated_at
                      FROM competitor_products
                      WHERE platform = ? AND (" . implode(" OR ", $fbClauses) . ")
                      LIMIT 40";
            $stmtFb = $this->conn->prepare($sqlFb);
            if ($stmtFb) {
                $stmtFb->bind_param($typesFb, ...$paramsFb);
                $stmtFb->execute();
                $resFb = $stmtFb->get_result();
                while ($rf = $resFb->fetch_assoc()) {
                    $pid = (string) $rf['platform_product_id'];
                    if (in_array($pid, $existingIds, true)) continue;
                    $candidates[] = [
                        'id'                  => $pid,
                        'platform_product_id' => $pid,
                        'db_id'               => (int) $rf['id'],
                        'title'               => (string) $rf['title'],
                        'price'               => (float) $rf['price'],
                        'discounted_price'    => (float) $rf['discounted_price'],
                        'discount_percentage' => (int) $rf['discount_percentage'],
                        'image'               => (string) ($rf['image_url'] ?? ''),
                        'image_url'           => (string) ($rf['image_url'] ?? ''),
                        'brand'               => (string) ($rf['brand_name'] ?? ''),
                        'brand_name'          => (string) ($rf['brand_name'] ?? ''),
                        'category'            => (string) ($rf['category_name'] ?? ''),
                        'vendor'              => (string) ($rf['vendor_name'] ?? ''),
                        'vendor_name'         => (string) ($rf['vendor_name'] ?? ''),
                        'platform'            => $rf['platform'],
                        'city'                => (string) ($rf['city'] ?? ''),
                        'stock'               => ($rf['stock_count'] !== null) ? (int) $rf['stock_count'] : 1,
                        'source'              => 'database',
                    ];
                }
                $stmtFb->close();
            }
        }

        return $candidates;
    }

    /**
     * Get competitor shops (all or filtered by platform, active state)
     *
     * @param string|null $platform 'snapp' | 'okala' | null
     * @param bool $onlyActive
     * @return array<int, array<string, mixed>>
     */
    public function getCompetitorShops(?string $platform = null, bool $onlyActive = false): array
    {
        if (!$this->isHealthy()) {
            return [];
        }

        $sql = "SELECT id, platform, name, city, latitude, longitude, store_id, is_active, created_at, updated_at
                FROM competitor_shops WHERE 1=1";
        $types = "";
        $params = [];

        if ($platform !== null && in_array($platform, ['snapp', 'okala'], true)) {
            $sql .= " AND platform = ?";
            $types .= "s";
            $params[] = $platform;
        }

        if ($onlyActive) {
            $sql .= " AND is_active = 1";
        }

        $sql .= " ORDER BY platform ASC, city ASC, id ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $res = $stmt->get_result();
        $shops = [];
        while ($row = $res->fetch_assoc()) {
            $shops[] = [
                'id'         => (int) $row['id'],
                'platform'   => (string) $row['platform'],
                'name'       => (string) $row['name'],
                'city'       => (string) $row['city'],
                'latitude'   => $row['latitude'] !== null ? (float) $row['latitude'] : null,
                'longitude'  => $row['longitude'] !== null ? (float) $row['longitude'] : null,
                'store_id'   => $row['store_id'] !== null ? (string) $row['store_id'] : null,
                'is_active'  => (int) $row['is_active'] === 1,
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
            ];
        }
        $stmt->close();

        return $shops;
    }

    /**
     * Get a competitor shop by ID
     */
    public function getCompetitorShopById(int $id): ?array
    {
        if (!$this->isHealthy() || $id <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare("SELECT id, platform, name, city, latitude, longitude, store_id, is_active, created_at, updated_at FROM competitor_shops WHERE id = ?");
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'platform'   => (string) $row['platform'],
            'name'       => (string) $row['name'],
            'city'       => (string) $row['city'],
            'latitude'   => $row['latitude'] !== null ? (float) $row['latitude'] : null,
            'longitude'  => $row['longitude'] !== null ? (float) $row['longitude'] : null,
            'store_id'   => $row['store_id'] !== null ? (string) $row['store_id'] : null,
            'is_active'  => (int) $row['is_active'] === 1,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    /**
     * Find a competitor shop by platform and store_id / vendor code
     */
    public function findCompetitorShopByStoreId(string $platform, string $storeId, int $excludeId = 0): ?array
    {
        if (!$this->isHealthy()) {
            return null;
        }
        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $storeId = trim($storeId);
        if ($storeId === '') {
            return null;
        }

        $sql = "SELECT id, platform, name, city, latitude, longitude, store_id, is_active, created_at, updated_at
                FROM competitor_shops WHERE platform = ? AND store_id = ?";
        if ($excludeId > 0) {
            $sql .= " AND id <> ?";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        if ($excludeId > 0) {
            $stmt->bind_param('ssi', $platform, $storeId, $excludeId);
        } else {
            $stmt->bind_param('ss', $platform, $storeId);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'platform'   => (string) $row['platform'],
            'name'       => (string) $row['name'],
            'city'       => (string) $row['city'],
            'latitude'   => $row['latitude'] !== null ? (float) $row['latitude'] : null,
            'longitude'  => $row['longitude'] !== null ? (float) $row['longitude'] : null,
            'store_id'   => $row['store_id'] !== null ? (string) $row['store_id'] : null,
            'is_active'  => (int) $row['is_active'] === 1,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    /**
     * Add a new competitor shop/coordinate
     */
    public function addCompetitorShop(array $data): int
    {
        if (!$this->isHealthy()) {
            return 0;
        }

        $platform = (string) ($data['platform'] ?? 'snapp');
        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $name = trim((string) ($data['name'] ?? ''));
        $city = trim((string) ($data['city'] ?? 'عمومی'));
        if ($city === '') $city = 'عمومی';

        $latitude = isset($data['latitude']) && $data['latitude'] !== '' ? (float) $data['latitude'] : null;
        $longitude = isset($data['longitude']) && $data['longitude'] !== '' ? (float) $data['longitude'] : null;
        $storeId = isset($data['store_id']) && trim((string) $data['store_id']) !== '' ? trim((string) $data['store_id']) : null;
        $isActive = isset($data['is_active']) ? ((bool) $data['is_active'] ? 1 : 0) : 1;

        if ($name === '') {
            return 0;
        }

        $stmt = $this->conn->prepare("INSERT INTO competitor_shops (platform, name, city, latitude, longitude, store_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            return 0;
        }

        $stmt->bind_param('sssddsi', $platform, $name, $city, $latitude, $longitude, $storeId, $isActive);
        $res = $stmt->execute();
        $newId = $res ? (int) $this->conn->insert_id : 0;
        $stmt->close();

        return $newId;
    }

    /**
     * Update an existing competitor shop
     */
    public function updateCompetitorShop(int $id, array $data): bool
    {
        if (!$this->isHealthy() || $id <= 0) {
            return false;
        }

        $existing = $this->getCompetitorShopById($id);
        if (!$existing) {
            return false;
        }

        $platform = isset($data['platform']) ? (($data['platform'] === 'okala') ? 'okala' : 'snapp') : $existing['platform'];
        $name = isset($data['name']) ? trim((string) $data['name']) : $existing['name'];
        $city = isset($data['city']) ? trim((string) $data['city']) : $existing['city'];
        if ($city === '') $city = 'عمومی';

        $latitude = array_key_exists('latitude', $data)
            ? ($data['latitude'] !== null && $data['latitude'] !== '' ? (float) $data['latitude'] : null)
            : $existing['latitude'];

        $longitude = array_key_exists('longitude', $data)
            ? ($data['longitude'] !== null && $data['longitude'] !== '' ? (float) $data['longitude'] : null)
            : $existing['longitude'];

        $storeId = array_key_exists('store_id', $data)
            ? ($data['store_id'] !== null && trim((string) $data['store_id']) !== '' ? trim((string) $data['store_id']) : null)
            : $existing['store_id'];

        $isActive = array_key_exists('is_active', $data)
            ? ((bool) $data['is_active'] ? 1 : 0)
            : ($existing['is_active'] ? 1 : 0);

        $stmt = $this->conn->prepare("UPDATE competitor_shops SET platform = ?, name = ?, city = ?, latitude = ?, longitude = ?, store_id = ?, is_active = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('sssddsii', $platform, $name, $city, $latitude, $longitude, $storeId, $isActive, $id);
        $res = $stmt->execute();
        $stmt->close();

        return $res;
    }

    /**
     * Delete a competitor shop by ID
     */
    public function deleteCompetitorShop(int $id): bool
    {
        if (!$this->isHealthy() || $id <= 0) {
            return false;
        }

        $stmt = $this->conn->prepare("DELETE FROM competitor_shops WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('i', $id);
        $res = $stmt->execute();
        $stmt->close();

        return $res;
    }

    /**
     * Toggle a competitor shop's active status
     */
    public function toggleCompetitorShop(int $id): bool
    {
        if (!$this->isHealthy() || $id <= 0) {
            return false;
        }

        $stmt = $this->conn->prepare("UPDATE competitor_shops SET is_active = 1 - is_active WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('i', $id);
        $res = $stmt->execute();
        $stmt->close();

        return $res;
    }

    /**
     * Find an existing competitor product by platform and platform product code.
     *
     * @return array<string, mixed>|null
     */
    public function findCompetitorProductByCode(string $platform, string $productCode): ?array
    {
        if (!$this->isHealthy()) {
            return null;
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $productCode = trim($productCode);
        if ($productCode === '') {
            return null;
        }

        $stmt = $this->conn->prepare(
            "SELECT id, platform, platform_product_id, title, brand_name, category_name,
                    price, discounted_price, discount_percentage,
                    min_price, max_price, min_base_price, max_base_price, max_discount_percentage,
                    shops_count, min_vendor_name, max_vendor_name,
                    stock_count, image_url, vendor_name, city, updated_at
             FROM competitor_products
             WHERE platform = ? AND platform_product_id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('ss', $platform, $productCode);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        if ($res) {
            $res->free();
        }
        $stmt->close();

        if (!$row) {
            return null;
        }

        $offers = $this->getProductOffers($platform, $productCode);

        return [
            'id'                      => (int) $row['id'],
            'platform'                => (string) $row['platform'],
            'platform_product_id'     => (string) $row['platform_product_id'],
            'title'                   => (string) $row['title'],
            'brand_name'              => $row['brand_name'] !== null ? (string) $row['brand_name'] : null,
            'category_name'           => $row['category_name'] !== null ? (string) $row['category_name'] : null,
            'price'                   => (float) $row['price'],
            'discounted_price'        => (float) $row['discounted_price'],
            'discount_percentage'     => (int) $row['discount_percentage'],
            'min_price'               => (float) ($row['min_price'] > 0 ? $row['min_price'] : $row['discounted_price']),
            'max_price'               => (float) ($row['max_price'] > 0 ? $row['max_price'] : $row['discounted_price']),
            'max_discount_percentage' => max((int) ($row['max_discount_percentage'] ?? 0), (int) $row['discount_percentage']),
            'shops_count'             => max((int) ($row['shops_count'] ?? 0), count($offers)),
            'min_vendor_name'         => $row['min_vendor_name'] !== null ? (string) $row['min_vendor_name'] : ($row['vendor_name'] !== null ? (string) $row['vendor_name'] : null),
            'max_vendor_name'         => $row['max_vendor_name'] !== null ? (string) $row['max_vendor_name'] : ($row['vendor_name'] !== null ? (string) $row['vendor_name'] : null),
            'stock_count'             => $row['stock_count'] !== null ? (int) $row['stock_count'] : null,
            'image_url'               => $row['image_url'] !== null ? (string) $row['image_url'] : null,
            'vendor_name'             => $row['vendor_name'] !== null ? (string) $row['vendor_name'] : null,
            'city'                    => $row['city'] !== null ? (string) $row['city'] : null,
            'updated_at'              => (string) $row['updated_at'],
            'offers'                  => $offers,
        ];
    }

    /**
     * Insert a manually entered competitor product, rejecting duplicate product codes on the same platform.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createManualCompetitorProduct(array $data): array
    {
        if (!$this->isHealthy()) {
            return ['success' => false, 'code' => 'DB_ERROR', 'message' => 'اتصال به پایگاه داده برقرار نیست.'];
        }

        $rawPlatform = strtolower(trim((string) ($data['platform'] ?? '')));
        if (!in_array($rawPlatform, ['snapp', 'okala'], true)) {
            return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'پلتفرم نامعتبر است.'];
        }

        $productCode = trim((string) ($data['platform_product_id'] ?? $data['code'] ?? ''));
        if ($productCode === '') {
            return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'کد کالا الزامی است.'];
        }
        if (mb_strlen($productCode) > 64) {
            return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'کد کالا نباید بیشتر از ۶۴ کاراکتر باشد.'];
        }

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'نام کالا الزامی است.'];
        }
        $title = mb_substr($title, 0, 512);

        $price = isset($data['price']) && is_numeric($data['price']) ? (float) $data['price'] : 0.0;
        if ($price <= 0) {
            return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'قیمت پایه باید بزرگ‌تر از صفر باشد.'];
        }

        $hasDiscounted = isset($data['discounted_price']) && $data['discounted_price'] !== '' && $data['discounted_price'] !== null;
        $discountedPrice = $hasDiscounted && is_numeric($data['discounted_price'])
            ? (float) $data['discounted_price']
            : $price;
        if ($discountedPrice <= 0) {
            $discountedPrice = $price;
        }
        if ($discountedPrice > $price) {
            return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'قیمت نهایی نمی‌تواند بیشتر از قیمت پایه باشد.'];
        }

        $discountPct = ($price > 0 && $discountedPrice < $price)
            ? (int) round((($price - $discountedPrice) / $price) * 100)
            : 0;

        $city = trim((string) ($data['city'] ?? ''));
        if ($city === '') {
            $city = 'عمومی';
        }
        $city = mb_substr($city, 0, 100);

        $brandName = trim((string) ($data['brand_name'] ?? ''));
        if ($brandName === '') {
            $brandName = (string) (Matcher::extractBrand($title) ?? 'عمومی');
        }
        $brandName = mb_substr($brandName, 0, 255);

        $categoryName = trim((string) ($data['category_name'] ?? ''));
        if ($categoryName === '') {
            $categoryName = 'عمومی';
        }
        $categoryName = mb_substr($categoryName, 0, 255);

        $vendorName = trim((string) ($data['vendor_name'] ?? ''));
        if ($vendorName === '') {
            $baseLabel = $rawPlatform === 'okala' ? 'اکالا' : 'اسنپ اکسپرس';
            $vendorName = $city !== 'عمومی' ? "{$baseLabel} ({$city} - دستی)" : "{$baseLabel} (ثبت دستی)";
        }
        $vendorName = mb_substr($vendorName, 0, 255);

        $stockRaw = $data['stock_count'] ?? null;
        $stockCount = null;
        if ($stockRaw !== null && $stockRaw !== '') {
            if (!is_numeric($stockRaw) || (int) $stockRaw < 0) {
                return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'تعداد موجودی باید عدد صحیح نامنفی باشد.'];
            }
            $stockCount = (int) $stockRaw;
        }

        $imageRaw = trim((string) ($data['image_url'] ?? ''));
        $imageUrl = null;
        if ($imageRaw !== '') {
            if (!preg_match('#^https?://#i', $imageRaw)) {
                return ['success' => false, 'code' => 'VALIDATION_ERROR', 'message' => 'لینک تصویر باید با http:// یا https:// شروع شود.'];
            }
            $imageUrl = mb_substr($imageRaw, 0, 1024);
        }

        // Enforce duplicate code check before inserting
        $existing = $this->findCompetitorProductByCode($rawPlatform, $productCode);
        if ($existing !== null) {
            return [
                'success'  => false,
                'code'     => 'DUPLICATE_CODE',
                'message'  => "کد کالا «{$productCode}» قبلاً برای محصول «{$existing['title']}» در این پلتفرم ثبت شده است.",
                'existing' => $existing,
            ];
        }

        $this->conn->begin_transaction();
        try {
            $shopKey = $rawPlatform . '_manual_' . substr(md5(mb_strtolower($vendorName . '|' . $city)), 0, 16);
            $shopsCount = 1;

            $stmtIn = $this->conn->prepare(
                "INSERT INTO competitor_products
                    (platform, platform_product_id, title, brand_name, category_name, price, discounted_price, discount_percentage, min_price, max_price, min_base_price, max_base_price, max_discount_percentage, shops_count, min_vendor_name, max_vendor_name, stock_count, image_url, vendor_name, city, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
            );
            if (!$stmtIn) {
                throw new RuntimeException('Insert prepare failed: ' . $this->conn->error);
            }

            $stmtIn->bind_param(
                'sssssddiddddiississs',
                $rawPlatform,
                $productCode,
                $title,
                $brandName,
                $categoryName,
                $price,
                $discountedPrice,
                $discountPct,
                $discountedPrice,
                $discountedPrice,
                $price,
                $price,
                $discountPct,
                $shopsCount,
                $vendorName,
                $vendorName,
                $stockCount,
                $imageUrl,
                $vendorName,
                $city
            );

            if (!$stmtIn->execute()) {
                $errno = $stmtIn->errno;
                $err = $stmtIn->error;
                $stmtIn->close();
                if ($errno === 1062) {
                    $this->conn->rollback();
                    $conflict = $this->findCompetitorProductByCode($rawPlatform, $productCode);
                    $conflictTitle = $conflict ? $conflict['title'] : $productCode;
                    return [
                        'success'  => false,
                        'code'     => 'DUPLICATE_CODE',
                        'message'  => "کد کالا «{$productCode}» قبلاً برای محصول «{$conflictTitle}» ثبت شده است.",
                        'existing' => $conflict,
                    ];
                }
                throw new RuntimeException('Insert failed: ' . $err);
            }
            $stmtIn->close();

            $stmtOffer = $this->conn->prepare(
                "INSERT INTO competitor_product_offers
                    (platform, platform_product_id, shop_key, vendor_name, store_id, city, price, discounted_price, discount_percentage, stock_count, updated_at)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, NOW())"
            );
            if ($stmtOffer) {
                $stmtOffer->bind_param('sssssddii', $rawPlatform, $productCode, $shopKey, $vendorName, $city, $price, $discountedPrice, $discountPct, $stockCount);
                $stmtOffer->execute();
                $stmtOffer->close();
            }

            $stmtHist = $this->conn->prepare(
                "INSERT INTO competitor_price_history
                    (platform, platform_product_id, price, discounted_price, discount_percentage, vendor_name, shop_key, recorded_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            if ($stmtHist) {
                $stmtHist->bind_param('ssddiss', $rawPlatform, $productCode, $price, $discountedPrice, $discountPct, $vendorName, $shopKey);
                $stmtHist->execute();
                $stmtHist->close();
            }

            $this->conn->commit();
            $created = $this->findCompetitorProductByCode($rawPlatform, $productCode);
            return [
                'success' => true,
                'message' => 'کالای جدید با موفقیت در کاتالوگ ثبت شد.',
                'product' => $created,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Manual competitor product creation failed: ' . $e->getMessage());
            return ['success' => false, 'code' => 'DB_ERROR', 'message' => 'خطا در ذخیره‌سازی کالا در پایگاه داده.'];
        }
    }
}
