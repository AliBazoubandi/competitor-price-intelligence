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
     * Get unmapped products from catalog (missing either Snapp or Okala code)
     */
    public function getUnmappedProducts(int $limit = 25): array
    {
        if (!$this->isHealthy()) return [];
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
                WHERE (m.snap_product_code IS NULL OR m.snap_product_code = '')
                   OR (m.okala_product_code IS NULL OR m.okala_product_code = '')
                ORDER BY m.id ASC
                LIMIT ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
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
}
