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
        if ($conn->ping()) {
            return $conn;
        }
    }

    $host = env('DB_HOST', 'localhost');
    $port = (int) env('DB_PORT', 3306);
    $user = env('DB_USER', 'root');
    $pass = env('DB_PASS', '');
    $dbName = env('DB_NAME', 'ghimatha');

    // Suppress default PHP warning to handle connection error gracefully
    mysqli_report(MYSQLI_REPORT_OFF);

    // Fast connection initialization with 1-second timeout to prevent lag
    $conn = mysqli_init();
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 1);

    if (!@$conn->real_connect($host, $user, $pass, '', $port)) {
        error_log("Database connection error: " . $conn->connect_error);
        return null;
    }

    // Set utf8mb4 encoding
    $conn->set_charset('utf8mb4');

    // Create database if not exists
    $escapedDb = $conn->real_escape_string($dbName);
    $conn->query("CREATE DATABASE IF NOT EXISTS `{$escapedDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // Select the target database
    if (!$conn->select_db($dbName)) {
        error_log("Failed to select database: " . $conn->error);
        return null;
    }

    // Ensure database tables exist
    init_database_schema($conn);

    return $conn;
}

/**
 * Initialize database schema if tables do not exist
 *
 * @param mysqli $conn
 * @return void
 */
function init_database_schema(mysqli $conn): void
{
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

    $conn->query($queryProductMapping);
    $conn->query($queryVaranegar);
    $conn->query($queryPriceHistory);
    $conn->query($queryCompetitorProducts);
    $conn->query($queryCompetitorPriceHistory);
    $conn->query($queryCompetitorSyncLogs);

    // Ensure buy_price column exists in varanegar table
    $buyColCheck = $conn->query("SHOW COLUMNS FROM `varanegar` LIKE 'buy_price'");
    if ($buyColCheck && $buyColCheck->num_rows === 0) {
        $conn->query("ALTER TABLE `varanegar` ADD COLUMN `buy_price` DOUBLE NULL AFTER `consumer_price`");
    }

    // Ensure competitor_image column exists in existing deployments
    $colCheck = $conn->query("SHOW COLUMNS FROM `matcher_price_history` LIKE 'competitor_image'");
    if ($colCheck && $colCheck->num_rows === 0) {
        $conn->query("ALTER TABLE `matcher_price_history` ADD COLUMN `competitor_image` VARCHAR(1024) NULL AFTER `category`");
    }

    // Ensure city column exists in competitor_products table
    $cityColCheck = $conn->query("SHOW COLUMNS FROM `competitor_products` LIKE 'city'");
    if ($cityColCheck && $cityColCheck->num_rows === 0) {
        $conn->query("ALTER TABLE `competitor_products` ADD COLUMN `city` VARCHAR(100) NULL DEFAULT 'عمومی' AFTER `vendor_name`");
    }
}
