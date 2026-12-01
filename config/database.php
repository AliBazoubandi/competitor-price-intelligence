<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/EnvLoader.php';

// Ensure .env is loaded
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    EnvLoader::load($envFile);
}

/**
 * Get MySQL connection using mysqli driver
 *
 * @return mysqli|null Returns mysqli connection instance or null on failure
 */
function get_db_connection(): ?mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        if (@$conn->ping()) {
            return $conn;
        }
        @$conn->close();
        $conn = null;
    }

    $host = env('DB_HOST', 'localhost');
    $port = (int) env('DB_PORT', 3306);
    $user = env('DB_USER', 'root');
    $pass = env('DB_PASS', '');
    $dbName = env('DB_NAME', 'ghimatha');

    // Suppress default PHP warning to handle connection error gracefully
    mysqli_report(MYSQLI_REPORT_OFF);

    // Fast connection initialization with configurable timeout (default 5s for container/network resilience)
    $conn = mysqli_init();
    if (!$conn) {
        error_log("Database initialization error: mysqli_init() failed");
        $conn = null;
        return null;
    }
    $timeout = (int) env('DB_TIMEOUT', 5);
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeout);

    if (!@$conn->real_connect($host, $user, $pass, '', $port)) {
        error_log("Database connection error: " . $conn->connect_error);
        $conn = null;
        return null;
    }

    // Set utf8mb4 encoding
    $conn->set_charset('utf8mb4');

    // Create database if not exists
    $escapedDb = str_replace('`', '``', $dbName);
    $conn->query("CREATE DATABASE IF NOT EXISTS `{$escapedDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // Select the target database
    if (!$conn->select_db($dbName)) {
        error_log("Failed to select database: " . $conn->error);
        @$conn->close();
        $conn = null;
        return null;
    }

    // Ensure database tables exist
    if (!init_database_schema($conn)) {
        @$conn->close();
        $conn = null;
        return null;
    }

    return $conn;
}

/**
 * Ensure a column exists on a table without querying INFORMATION_SCHEMA or SHOW COLUMNS.
 *
 * Uses a zero-row SELECT + result metadata because MariaDB 10.4 (bundled with XAMPP)
 * crashes with an access violation in get_column_grant() during SHOW COLUMNS if
 * mysql.columns_priv is marked as crashed.
 *
 * @param mysqli $conn
 * @param string $table
 * @param string $column
 * @param string $definition Column definition SQL fragment for ADD COLUMN
 * @return bool
 */
function ensure_table_column(mysqli $conn, string $table, string $column, string $definition): bool
{
    $escapedTable = str_replace('`', '``', $table);
    $result = $conn->query("SELECT * FROM `{$escapedTable}` LIMIT 0");
    if (!$result) {
        error_log('Database schema check failed: ' . $conn->error);
        return false;
    }

    $fields = $result->fetch_fields();
    $result->free();

    foreach ($fields as $field) {
        if (strcasecmp($field->name, $column) === 0) {
            return true;
        }
    }

    if (!$conn->query("ALTER TABLE `{$escapedTable}` ADD COLUMN {$definition}")) {
        error_log('Database schema migration failed: ' . $conn->error);
        return false;
    }

    return true;
}

/**
 * Initialize database schema if tables do not exist
 *
 * @param mysqli $conn
 * @return bool True on success, false if schema setup or migration failed
 */
function init_database_schema(mysqli $conn): bool
{
    // Increment this when changing the schema setup below.
    $schemaVersion = 3;
    $inactiveOkalaStoreIds = ['1001', '1002', '2001'];
    $currentVersion = 0;
    $versionResult = $conn->query('SELECT version FROM app_schema_version WHERE id = 1');
    if ($versionResult) {
        $versionRow = $versionResult->fetch_assoc();
        $versionResult->free();
        $currentVersion = (int) ($versionRow['version'] ?? 0);
        if ($currentVersion >= $schemaVersion) {
            return true;
        }
    } elseif ($conn->errno !== 1146) {
        error_log('Database schema version check failed: ' . $conn->error);
        return false;
    }

    // 1. Table product_mapping (Master Catalog with Product Codes)
    $queryProductMapping = "CREATE TABLE IF NOT EXISTS product_mapping (
        id INT AUTO_INCREMENT PRIMARY KEY,
        category_name VARCHAR(255) DEFAULT 'عمومی',
        product_name VARCHAR(512) NOT NULL,
        my_product_code VARCHAR(64) NOT NULL UNIQUE,
        barcode VARCHAR(64) NULL,
        brand_name VARCHAR(255) NULL,
        snap_product_code VARCHAR(64) NULL,
        okala_product_code VARCHAR(64) NULL,
        description TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_my_code (my_product_code),
        INDEX idx_barcode (barcode)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 2. Table varanegar (Company Internal Selling Prices)
    $queryVaranegar = "CREATE TABLE IF NOT EXISTS varanegar (
        id INT AUTO_INCREMENT PRIMARY KEY,
        my_product_code VARCHAR(64) NOT NULL,
        product_name VARCHAR(512) NOT NULL,
        company_price DOUBLE NOT NULL,
        consumer_price DOUBLE NULL,
        buy_price DOUBLE NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_code (my_product_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 3. Table matcher_price_history (Price History & Side-by-Side Comparison)
    $queryPriceHistory = "CREATE TABLE IF NOT EXISTS matcher_price_history (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        run_id VARCHAR(64) NULL,
        my_product_code VARCHAR(64) NOT NULL,
        query_text VARCHAR(512) NULL,
        company_price DOUBLE NULL,
        platform VARCHAR(16) NOT NULL,
        competitor_product_id VARCHAR(64) NULL,
        competitor_title VARCHAR(512) NULL,
        competitor_price DOUBLE NULL,
        competitor_discounted_price DOUBLE NULL,
        competitor_discount_percentage INT NULL,
        price_diff_amount DOUBLE NULL,
        price_diff_pct DOUBLE NULL,
        match_score DECIMAL(6,2) NULL,
        match_status VARCHAR(32) NULL,
        category VARCHAR(255) NULL,
        competitor_image VARCHAR(1024) NULL,
        extracted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_run (run_id),
        INDEX idx_code (my_product_code),
        INDEX idx_time (extracted_at),
        INDEX idx_platform (platform)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 4. Table competitor_products (Stored Catalog of Competitor Products)
    $queryCompetitorProducts = "CREATE TABLE IF NOT EXISTS competitor_products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        platform ENUM('snapp', 'okala') NOT NULL,
        platform_product_id VARCHAR(64) NOT NULL,
        title VARCHAR(512) NOT NULL,
        brand_name VARCHAR(255) NULL,
        category_name VARCHAR(255) NULL,
        price DOUBLE NOT NULL DEFAULT 0,
        discounted_price DOUBLE NOT NULL DEFAULT 0,
        discount_percentage INT NOT NULL DEFAULT 0,
        stock_count INT NULL DEFAULT NULL,
        image_url VARCHAR(1024) NULL,
        vendor_name VARCHAR(255) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY idx_plat_prod (platform, platform_product_id),
        INDEX idx_plat_updated (platform, updated_at),
        INDEX idx_plat_title (platform, title(191)),
        INDEX idx_plat_brand (platform, brand_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 5. Table competitor_price_history (Standalone Price Fluctuations Log)
    $queryCompetitorPriceHistory = "CREATE TABLE IF NOT EXISTS competitor_price_history (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        platform ENUM('snapp', 'okala') NOT NULL,
        platform_product_id VARCHAR(64) NOT NULL,
        price DOUBLE NOT NULL DEFAULT 0,
        discounted_price DOUBLE NOT NULL DEFAULT 0,
        discount_percentage INT NOT NULL DEFAULT 0,
        recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_comp_hist (platform, platform_product_id, recorded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 6. Table competitor_sync_logs (Automated Cron Synchronization Logs)
    $queryCompetitorSyncLogs = "CREATE TABLE IF NOT EXISTS competitor_sync_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME NULL,
        target ENUM('all', 'snapp', 'okala') NOT NULL DEFAULT 'all',
        status ENUM('running', 'success', 'failed') NOT NULL DEFAULT 'running',
        cities_processed VARCHAR(512) NULL,
        total_fetched INT NOT NULL DEFAULT 0,
        new_inserted INT NOT NULL DEFAULT 0,
        items_updated INT NOT NULL DEFAULT 0,
        price_changes_logged INT NOT NULL DEFAULT 0,
        duration_seconds INT NOT NULL DEFAULT 0,
        details TEXT NULL,
        INDEX idx_sync_started (started_at),
        INDEX idx_sync_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 7. Table competitor_shops (Dynamic Competitor Branches & Coordinates)
    $queryCompetitorShops = "CREATE TABLE IF NOT EXISTS competitor_shops (
        id INT AUTO_INCREMENT PRIMARY KEY,
        platform ENUM('snapp', 'okala') NOT NULL,
        name VARCHAR(255) NOT NULL,
        city VARCHAR(100) NOT NULL DEFAULT 'عمومی',
        latitude DECIMAL(10, 7) NULL,
        longitude DECIMAL(10, 7) NULL,
        store_id VARCHAR(64) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_shop_plat (platform, is_active),
        INDEX idx_shop_city (city)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    // 8. Table competitor_product_offers (Per-Shop Prices, Discounts & Vendors)
    $queryCompetitorProductOffers = "CREATE TABLE IF NOT EXISTS competitor_product_offers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        platform ENUM('snapp', 'okala') NOT NULL,
        platform_product_id VARCHAR(64) NOT NULL,
        shop_key VARCHAR(128) NOT NULL,
        vendor_name VARCHAR(255) NOT NULL,
        store_id VARCHAR(64) NULL,
        city VARCHAR(100) NULL DEFAULT 'عمومی',
        price DOUBLE NOT NULL DEFAULT 0,
        discounted_price DOUBLE NOT NULL DEFAULT 0,
        discount_percentage INT NOT NULL DEFAULT 0,
        stock_count INT NULL DEFAULT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY idx_plat_prod_shop (platform, platform_product_id, shop_key),
        INDEX idx_offer_prod (platform, platform_product_id),
        INDEX idx_offer_price (platform, discounted_price),
        INDEX idx_offer_vendor (platform, vendor_name),
        INDEX idx_offer_city (city)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    foreach ([
        $queryProductMapping,
        $queryVaranegar,
        $queryPriceHistory,
        $queryCompetitorProducts,
        $queryCompetitorPriceHistory,
        $queryCompetitorSyncLogs,
        $queryCompetitorShops,
        $queryCompetitorProductOffers,
    ] as $query) {
        if (!$conn->query($query)) {
            error_log('Database schema initialization failed: ' . $conn->error);
            return false;
        }
    }

    $requiredColumns = [
        ['varanegar', 'buy_price', '`buy_price` DOUBLE NULL AFTER `consumer_price`'],
        ['matcher_price_history', 'competitor_image', '`competitor_image` VARCHAR(1024) NULL AFTER `category`'],
        ['competitor_products', 'city', "`city` VARCHAR(100) NULL DEFAULT 'عمومی' AFTER `vendor_name`"],
        ['competitor_products', 'min_price', '`min_price` DOUBLE NOT NULL DEFAULT 0 AFTER `discount_percentage`'],
        ['competitor_products', 'max_price', '`max_price` DOUBLE NOT NULL DEFAULT 0 AFTER `min_price`'],
        ['competitor_products', 'min_base_price', '`min_base_price` DOUBLE NOT NULL DEFAULT 0 AFTER `max_price`'],
        ['competitor_products', 'max_base_price', '`max_base_price` DOUBLE NOT NULL DEFAULT 0 AFTER `min_base_price`'],
        ['competitor_products', 'max_discount_percentage', '`max_discount_percentage` INT NOT NULL DEFAULT 0 AFTER `max_base_price`'],
        ['competitor_products', 'shops_count', '`shops_count` INT NOT NULL DEFAULT 0 AFTER `max_discount_percentage`'],
        ['competitor_products', 'min_vendor_name', '`min_vendor_name` VARCHAR(255) NULL AFTER `shops_count`'],
        ['competitor_products', 'max_vendor_name', '`max_vendor_name` VARCHAR(255) NULL AFTER `min_vendor_name`'],
        ['competitor_price_history', 'vendor_name', '`vendor_name` VARCHAR(255) NULL AFTER `discount_percentage`'],
        ['competitor_price_history', 'shop_key', '`shop_key` VARCHAR(128) NULL AFTER `vendor_name`'],
    ];
    foreach ($requiredColumns as [$table, $column, $definition]) {
        if (!ensure_table_column($conn, $table, $column, $definition)) {
            return false;
        }
    }

    // Auto-seed default competitor shops if table is empty
    $shopCountRes = $conn->query("SELECT COUNT(*) AS cnt FROM competitor_shops");
    if (!$shopCountRes) {
        error_log('Database schema check failed: ' . $conn->error);
        return false;
    }
    $shopCountRow = $shopCountRes->fetch_assoc();
    $shopCountRes->free();
    $shopCount = (int) ($shopCountRow['cnt'] ?? 0);
    if ($shopCount === 0) {
        $defaultShops = [
            // Snapp clusters (coordinates)
            ['snapp', 'تهران (مرکز)', 'تهران', 35.7150, 51.4050, null],
            ['snapp', 'تهران (غرب/صادقیه)', 'تهران', 35.7202, 51.3411, null],
            ['snapp', 'تهران (شرق/تهرانپارس)', 'تهران', 35.7291, 51.5284, null],
            ['snapp', 'مشهد (مرکز/احمدآباد)', 'مشهد', 36.2970, 59.6060, null],
            ['snapp', 'مشهد (غرب/وکیل‌آباد)', 'مشهد', 36.3350, 59.5100, null],
            ['snapp', 'اصفهان', 'اصفهان', 32.6544, 51.6679, null],
            ['snapp', 'شیراز', 'شیراز', 29.5918, 52.5837, null],
            ['snapp', 'تبریز', 'تبریز', 38.0800, 46.2919, null],
            ['snapp', 'کرج', 'کرج', 35.8327, 50.9916, null],
            ['snapp', 'اهواز', 'اهواز', 31.3203, 48.6693, null],
            ['snapp', 'قم', 'قم', 34.6401, 50.8764, null],
            ['snapp', 'رشت', 'رشت', 37.2808, 49.5832, null],
            ['snapp', 'نیشابور', 'نیشابور', 36.219112, 58.791851, null],

            // Okala stores (Store IDs)
            ['okala', 'هایپرفامیلی', 'مشهد', null, null, '1983'],
            ['okala', 'افق کوروش خیابان امام', 'مشهد', null, null, '10241'],
            ['okala', 'افق کوروش مرکزی تهران', 'تهران', null, null, '1001'],
            ['okala', 'افق کوروش شعبه ۲ تهران', 'تهران', null, null, '1002'],
            ['okala', 'افق کوروش اصفهان', 'اصفهان', null, null, '2001'],
            ['okala', 'افق کوروش شیراز', 'شیراز', null, null, '2002'],
        ];

        $stmtSeed = $conn->prepare("INSERT INTO competitor_shops (platform, name, city, latitude, longitude, store_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmtSeed) {
            error_log('Database seed preparation failed: ' . $conn->error);
            return false;
        }
        foreach ($defaultShops as $s) {
            $plat = $s[0];
            $name = $s[1];
            $city = $s[2];
            $lat  = $s[3];
            $lng  = $s[4];
            $sId  = $s[5];
            $isActive = (int) !($plat === 'okala' && in_array((string) $sId, $inactiveOkalaStoreIds, true));
            $stmtSeed->bind_param('sssddsi', $plat, $name, $city, $lat, $lng, $sId, $isActive);
            if (!$stmtSeed->execute()) {
                error_log('Database seed failed: ' . $stmtSeed->error);
                $stmtSeed->close();
                return false;
            }
        }
        $stmtSeed->close();
    }

    $disableShopsStmt = $conn->prepare("UPDATE competitor_shops SET is_active = 0 WHERE platform = 'okala' AND store_id IN (?, ?, ?)");
    if (!$disableShopsStmt) {
        error_log('Okala store deactivation migration could not be prepared: ' . $conn->error);
        return false;
    }
    $inactiveOkalaStoreId1 = $inactiveOkalaStoreIds[0];
    $inactiveOkalaStoreId2 = $inactiveOkalaStoreIds[1];
    $inactiveOkalaStoreId3 = $inactiveOkalaStoreIds[2];
    $disableShopsStmt->bind_param('sss', $inactiveOkalaStoreId1, $inactiveOkalaStoreId2, $inactiveOkalaStoreId3);
    if (!$disableShopsStmt->execute()) {
        error_log('Okala store deactivation migration failed: ' . $disableShopsStmt->error);
        $disableShopsStmt->close();
        return false;
    }
    $disableShopsStmt->close();

    // Backfill multi-shop summary columns and initial offer rows for legacy catalog records
    if ($currentVersion < 3) {
        $conn->query(
            "INSERT IGNORE INTO competitor_product_offers
                (platform, platform_product_id, shop_key, vendor_name, store_id, city, price, discounted_price, discount_percentage, stock_count, updated_at)
             SELECT
                p.platform,
                p.platform_product_id,
                CONCAT('legacy_', LEFT(MD5(CONCAT(p.platform, '|', COALESCE(NULLIF(TRIM(p.vendor_name), ''), 'default'), '|', COALESCE(NULLIF(TRIM(p.city), ''), 'عمومی'))), 24)),
                COALESCE(NULLIF(TRIM(p.vendor_name), ''), IF(p.platform = 'okala', 'اکالا', 'اسنپ اکسپرس')),
                NULL,
                COALESCE(NULLIF(TRIM(p.city), ''), 'عمومی'),
                p.price,
                p.discounted_price,
                p.discount_percentage,
                p.stock_count,
                p.updated_at
             FROM competitor_products p
             WHERE p.discounted_price > 0
               AND NOT EXISTS (
                   SELECT 1 FROM competitor_product_offers o
                   WHERE o.platform = p.platform AND o.platform_product_id = p.platform_product_id
               )"
        );

        $conn->query(
            "UPDATE competitor_products
             SET
                min_price = IF(min_price <= 0, IF(discounted_price > 0, discounted_price, price), min_price),
                max_price = IF(max_price <= 0, IF(discounted_price > 0, discounted_price, price), max_price),
                min_base_price = IF(min_base_price <= 0, IF(price > 0, price, discounted_price), min_base_price),
                max_base_price = IF(max_base_price <= 0, IF(price > 0, price, discounted_price), max_base_price),
                max_discount_percentage = GREATEST(max_discount_percentage, discount_percentage),
                shops_count = IF(shops_count <= 0 AND discounted_price > 0, 1, shops_count),
                min_vendor_name = COALESCE(NULLIF(TRIM(min_vendor_name), ''), NULLIF(TRIM(vendor_name), ''), IF(platform = 'okala', 'اکالا', 'اسنپ اکسپرس')),
                max_vendor_name = COALESCE(NULLIF(TRIM(max_vendor_name), ''), NULLIF(TRIM(vendor_name), ''), IF(platform = 'okala', 'اکالا', 'اسنپ اکسپرس'))
             WHERE discounted_price > 0 OR price > 0"
        );
    }

    if (!$conn->query("CREATE TABLE IF NOT EXISTS app_schema_version (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        version INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB")) {
        error_log('Database schema version table could not be created: ' . $conn->error);
        return false;
    }

    $versionStmt = $conn->prepare('INSERT INTO app_schema_version (id, version) VALUES (1, ?) ON DUPLICATE KEY UPDATE version = VALUES(version)');
    if (!$versionStmt) {
        error_log('Database schema version update could not be prepared: ' . $conn->error);
        return false;
    }
    $versionStmt->bind_param('i', $schemaVersion);
    if (!$versionStmt->execute()) {
        error_log('Database schema version update failed: ' . $versionStmt->error);
        $versionStmt->close();
        return false;
    }
    $versionStmt->close();

    return true;
}

