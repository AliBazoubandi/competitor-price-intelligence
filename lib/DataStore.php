<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ErpConnector.php';
require_once __DIR__ . '/JalaliDate.php';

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
                    -- Latest Snapp info
                    sh.competitor_price as snapp_orig_price,
                    sh.competitor_discounted_price as snapp_price,
                    sh.competitor_discount_percentage as snapp_discount_percent,
                    sh.competitor_title as snapp_title,
                    sh.competitor_image as snapp_image,
                    sh.extracted_at as snapp_updated_at,
                    -- Latest Okala info
                    oh.competitor_price as okala_orig_price,
                    oh.competitor_discounted_price as okala_price,
                    oh.competitor_discount_percentage as okala_discount_percent,
                    oh.competitor_title as okala_title,
                    oh.competitor_image as okala_image,
                    oh.extracted_at as okala_updated_at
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
            if ($statusFilter === 'has_discount' && $snappDiscount <= 0 && $okalaDiscount <= 0 && $ourDiscountPercent <= 0) continue;
            if ($statusFilter === 'our_discount_higher' && ($ourDiscountPercent <= max($snappDiscount, $okalaDiscount))) continue;
            if ($statusFilter === 'comp_discount_higher' && (max($snappDiscount, $okalaDiscount) <= $ourDiscountPercent)) continue;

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
                'snapp_orig_price'        => $snappOrigPrice,
                'snapp_price'             => $snappPrice,
                'snapp_discount_percent'  => $snappDiscount,
                'snapp_title'             => $row['snapp_title'] ?: null,
                'snapp_image'             => $row['snapp_image'] ?: null,
                'snapp_updated_at'        => $row['snapp_updated_at'] ?: null,
                'okala_orig_price'        => $okalaOrigPrice,
                'okala_price'             => $okalaPrice,
                'okala_discount_percent'  => $okalaDiscount,
                'okala_title'             => $row['okala_title'] ?: null,
                'okala_image'             => $row['okala_image'] ?: null,
                'okala_updated_at'        => $row['okala_updated_at'] ?: null,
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

        // Supplier / Vendor Filter
        $vendor = trim($vendor);
        if ($vendor !== '') {
            $where[] = "vendor_name = ?";
            $types .= "s";
            $params[] = $vendor;
        }

        // Discount Filter
        if ($discountFilter === 'discounted') {
            $where[] = "discount_percentage > 0";
        } elseif ($discountFilter === 'high_discount') {
            $where[] = "discount_percentage >= 20";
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
            'updated_at'          => 'updated_at',
            'created_at'          => 'created_at',
            'price'               => 'price',
            'discounted_price'    => 'discounted_price',
            'discount_percentage' => 'discount_percentage',
            'title'               => 'title',
            'platform_product_id' => 'platform_product_id',
        ];
        $sortColumn = $validSorts[$sortBy] ?? 'updated_at';
        $sortDirection = (strtolower($sortDir) === 'asc') ? 'ASC' : 'DESC';

        // 3. Fetch Page Rows
        $sql = "SELECT id, platform, platform_product_id, title, brand_name, category_name,
                       price, discounted_price, discount_percentage, stock_count, 
                       image_url, vendor_name, created_at, updated_at
                FROM competitor_products 
                WHERE {$whereClause}
                ORDER BY {$sortColumn} {$sortDirection}
                LIMIT ? OFFSET ?";

        $typesWithLimit = $types . "ii";
        $paramsWithLimit = array_merge($params, [$limit, $offset]);

        $rows = [];
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($typesWithLimit, ...$paramsWithLimit);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $row['price'] = (float) $row['price'];
                $row['discounted_price'] = (float) $row['discounted_price'];
                $row['discount_percentage'] = (int) $row['discount_percentage'];
                $rows[] = $row;
            }
            $stmt->close();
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
                'last_updated'        => null,
            ];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $sql = "SELECT 
                    COUNT(*) as total_products,
                    SUM(CASE WHEN discount_percentage > 0 THEN 1 ELSE 0 END) as discounted_products,
                    ROUND(AVG(CASE WHEN discount_percentage > 0 THEN discount_percentage ELSE NULL END), 1) as avg_discount_pct,
                    SUM(CASE WHEN stock_count IS NULL OR stock_count > 0 THEN 1 ELSE 0 END) as in_stock_products,
                    MAX(updated_at) as last_updated
                FROM competitor_products
                WHERE platform = ?";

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
            'last_updated'        => null,
            'last_updated_jalali' => '—',
        ];
    }

    /**
     * Get detailed price history for a specific competitor product
     *
     * @param string $platform 'snapp' or 'okala'
     * @param string $productId Platform product ID
     * @param int $limit
     * @return array{history: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    public function getCompetitorDetailedPriceHistory(string $platform, string $productId, int $limit = 60): array
    {
        if (!$this->isHealthy()) {
            return ['history' => [], 'stats' => []];
        }

        $platform = ($platform === 'okala') ? 'okala' : 'snapp';
        $productId = trim($productId);

        // Fetch product info
        $prodInfo = null;
        $stmtProd = $this->conn->prepare("SELECT platform, platform_product_id, title, brand_name, category_name, price, discounted_price, discount_percentage, image_url, vendor_name, updated_at FROM competitor_products WHERE platform = ? AND platform_product_id = ?");
        if ($stmtProd) {
            $stmtProd->bind_param('ss', $platform, $productId);
            $stmtProd->execute();
            $prodInfo = $stmtProd->get_result()->fetch_assoc();
            $stmtProd->close();
        }

        // Fetch history points
        $sql = "SELECT id, platform, platform_product_id, price, discounted_price, discount_percentage, recorded_at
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

        // Calculate summary statistics
        $minPrice = !empty($prices) ? min($prices) : (float)($prodInfo['discounted_price'] ?? 0);
        $maxPrice = !empty($prices) ? max($prices) : (float)($prodInfo['discounted_price'] ?? 0);
        $avgPrice = !empty($prices) ? round(array_sum($prices) / count($prices)) : (float)($prodInfo['discounted_price'] ?? 0);
        $firstPrice = !empty($prices) ? $prices[0] : (float)($prodInfo['discounted_price'] ?? 0);
        $latestPrice = !empty($prices) ? end($prices) : (float)($prodInfo['discounted_price'] ?? 0);

        $overallChangeAmount = round($latestPrice - $firstPrice);
        $overallChangePct = ($firstPrice > 0) ? round((($latestPrice - $firstPrice) / $firstPrice) * 100, 1) : 0.0;

        return [
            'product' => $prodInfo,
            'history' => $reversed,
            'stats'   => [
                'total_records'          => count($historyPoints),
                'current_price'          => $latestPrice,
                'initial_price'          => $firstPrice,
                'min_price'              => $minPrice,
                'max_price'              => $maxPrice,
                'avg_price'              => $avgPrice,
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
        $resSup = $this->conn->query("SELECT DISTINCT vendor_name FROM competitor_products WHERE platform = '{$platform}' AND vendor_name IS NOT NULL AND vendor_name != '' ORDER BY vendor_name ASC");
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
}
