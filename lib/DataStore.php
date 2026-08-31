<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ErpConnector.php';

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
     * Update competitor product code mappings in MySQL and local cache
     *
     * @param string $myProductCode
     * @param string|null $snapCode
     * @param string|null $okalaCode
     * @return bool
     */
    public function updateMapping(string $myProductCode, ?string $snapCode = null, ?string $okalaCode = null): bool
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
                        okala_product_code = COALESCE(?, okala_product_code)
                    WHERE my_product_code = ?";

            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('sss', $snapCode, $okalaCode, $myProductCode);
                $stmt->execute();
                $stmt->close();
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
                 competitor_discount_percentage, price_diff_amount, price_diff_pct, match_score, match_status, category)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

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

            $stmt->bind_param(
                'sssdsdsdddddsds',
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
                $category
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
                       created_at
                FROM matcher_price_history
                WHERE my_product_code = ?
                ORDER BY created_at DESC
                LIMIT ?";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('si', $productCode, $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            $history = [];
            while ($row = $result->fetch_assoc()) {
                $history[] = $row;
            }
            $stmt->close();
            return $history;
        }

        return [];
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
                    COALESCE(v.consumer_price, 0) as ConsumerPrice
                FROM product_mapping m
                LEFT JOIN varanegar v ON m.my_product_code = v.my_product_code
                ORDER BY m.id ASC";

        $result = $this->conn->query($sql);
        $products = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['SalePrice'] = (float) $row['SalePrice'];
                $row['ConsumerPrice'] = (float) $row['ConsumerPrice'];
                $products[] = $row;
            }
        }

        return $products;
    }
}
