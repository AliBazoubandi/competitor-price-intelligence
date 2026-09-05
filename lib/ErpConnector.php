<?php

declare(strict_types=1);

require_once __DIR__ . '/EnvLoader.php';

/**
 * SQL Server ERP Database Connector & Synchronizer
 */
class ErpConnector
{
    /**
     * Path to SQL directory relative to this file's directory
     */
    public const SQL_DIR = '/../sql/';

    /**
     * Default placeholder values matching the original ERP stock query
     *
     * @var array<string, string>
     */
    private const DEFAULT_PARAMS = [
        ':ACC_YEAR:'             => '1405',
        ':USER_REF:'             => '1',
        ':PERC:'                 => '10.0',
        ':ALL_STOCK_DC_REFS:'    => "90, 85, 87, 82, 104, 106, 110, 115, 137, 143, 147,\n\t\t\t\t\t\t89, 83, 86, 78, 103, 105,\t109, 114, 136, 142, 146,\t\t\n\t\t\t\t\t\t14, 64, 15",
        ':DETAIL_STOCK_DC_REFS:' => '14, 64, 15, 77, 88',
        ':STOCK_DC_REF:'         => '14',
        ':TAMIN_DC_REF:'         => '15',
        ':VOCHER_TYPE_CODE:'     => '21',
        ':CUST_LEVEL_REF:'       => '2',
    ];

    /**
     * Load ERP query from external SQL file with parameterized replacements
     *
     * @param array<string, mixed> $params Key-value pairs for placeholders (e.g. ['ACC_YEAR' => 1405] or [':ACC_YEAR:' => '1405'])
     * @return string Processed SQL query string ready for execution
     * @throws RuntimeException If SQL template file is missing or unreadable
     */
    public static function getERPQuery(array $params = []): string
    {
        $filePath = __DIR__ . self::SQL_DIR . 'erp_stock_query.sql';
        if (!file_exists($filePath)) {
            $filePath = dirname(__DIR__) . '/sql/erp_stock_query.sql';
        }

        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("ERP stock query SQL file not found or unreadable at [{$filePath}]");
        }

        $sql = file_get_contents($filePath);
        if ($sql === false) {
            throw new RuntimeException("Failed to read ERP stock query from [{$filePath}]");
        }

        // Normalize caller params to match :PLACEHOLDER: syntax
        $normalizedParams = [];
        foreach ($params as $key => $value) {
            $k = trim((string) $key);
            if (!str_starts_with($k, ':')) {
                $k = ':' . $k;
            }
            if (!str_ends_with($k, ':')) {
                $k = $k . ':';
            }
            $normalizedParams[$k] = (string) $value;
        }

        $replacements = array_merge(self::DEFAULT_PARAMS, $normalizedParams);

        return strtr($sql, $replacements);
    }

    /**
     * Fetch products from SQL Server ERP
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fetchErpProducts(): array
    {
        $host = env('ERP_DB_HOST', 'localhost');
        $port = env('ERP_DB_PORT', '');
        $user = env('ERP_DB_USER', 'sa');
        $pass = env('ERP_DB_PASS', '');
        $dbName = env('ERP_DB_NAME', '');

        // If credentials are empty or default placeholder, return empty list
        if (empty($dbName) || $dbName === 'YourErpDatabase') {
            return [];
        }

        $results = [];

        // Build server name - NO port appended if $port is empty
        $serverName = (!empty($port) && is_numeric($port)) ? "{$host},{$port}" : $host;

        // Check if sqlsrv extension is available
        if (function_exists('sqlsrv_connect')) {
            $connectionInfo = [
                "Database"               => $dbName,
                "UID"                    => $user,
                "PWD"                    => $pass,
                "CharacterSet"           => "UTF-8",
                "TrustServerCertificate" => true,
                "Encrypt"                => false,
                "LoginTimeout"           => 10
            ];

            $conn = @sqlsrv_connect($serverName, $connectionInfo);
            if ($conn) {
                $stmt = @sqlsrv_query($conn, self::getERPQuery());
                if ($stmt) {
                    // Fast-forward through any intermediate result sets until the final SELECT
                    do {
                        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                            if (isset($row['GoodsCode'])) {
                                $results[] = self::mapErpRow($row);
                            }
                        }
                    } while (sqlsrv_next_result($stmt));
                    sqlsrv_free_stmt($stmt);
                } else {
                    error_log("SQL Server Query Error: " . json_encode(sqlsrv_errors(), JSON_UNESCAPED_UNICODE));
                }
                sqlsrv_close($conn);
            } else {
                error_log("SQL Server Connection Error to [{$serverName}]: " . json_encode(sqlsrv_errors(), JSON_UNESCAPED_UNICODE));
            }
        } elseif (extension_loaded('pdo_sqlsrv')) {
            try {
                $dsn = "sqlsrv:Server={$serverName};Database={$dbName};TrustServerCertificate=true;Encrypt=false";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $stmt = $pdo->query(self::getERPQuery());
                while ($row = $stmt->fetch()) {
                    if (isset($row['GoodsCode'])) {
                        $results[] = self::mapErpRow($row);
                    }
                }
            } catch (Throwable $e) {
                error_log("PDO SQL Server Error: " . $e->getMessage());
            }
        }

        return $results;
    }

    /**
     * Map raw ERP SQL Server row to standardized field structure
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function mapErpRow(array $row): array
    {
        $buyPrice = (float) ($row['SelectedPriceWithoutVat_Last'] ?? $row['TaminLastPriceWithoutVat'] ?? $row['ElamiehWithoutVat'] ?? $row['قیمت تامین'] ?? 0);
        return [
            'my_product_code' => (string) ($row['GoodsCode'] ?? $row['کد کالا'] ?? ''),
            'product_name'    => (string) ($row['GoodsName'] ?? $row['نام کالا'] ?? ''),
            'company_price'   => (float)  ($row['OrderSaleVithVat'] ?? $row['قیمت فروش پیشنهادی با مالیات'] ?? 0),
            'consumer_price'  => (float)  ($row['UserPriceWithVat'] ?? $row['قیمت مصرف کننده با مالیات'] ?? 0),
            'buy_price'       => $buyPrice,
            'barcode'         => (string) ($row['BarCode'] ?? $row['بارکد 123 پیش فرض'] ?? ''),
            'brand_name'      => (string) ($row['BrandName'] ?? $row['نام برند'] ?? ''),
            'category_name'   => (string) ($row['GoodsGroupPath'] ?? $row['گروه کالایی'] ?? 'عمومی'),
        ];
    }

    /**
     * Sync ERP products into local MySQL database
     *
     * @param mysqli $conn
     * @return array{synced: int, errors: int}
     */
    public static function syncToLocalDatabase(mysqli $conn): array
    {
        $products = self::fetchErpProducts();
        $synced = 0;
        $errors = 0;

        // Prepared statement for product_mapping
        $sqlMapping = "INSERT INTO product_mapping 
            (my_product_code, product_name, category_name, barcode, brand_name)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                product_name = VALUES(product_name),
                category_name = VALUES(category_name),
                barcode = VALUES(barcode),
                brand_name = VALUES(brand_name);";

        $stmtMapping = $conn->prepare($sqlMapping);

        // Prepared statement for varanegar
        $sqlVaranegar = "INSERT INTO varanegar 
            (my_product_code, product_name, company_price, consumer_price, buy_price)
            VALUES (?, ?, ?, ?, ?);";

        $stmtVaranegar = $conn->prepare($sqlVaranegar);

        // Clear existing varanegar table before refreshing latest prices
        $conn->query("TRUNCATE TABLE varanegar");

        foreach ($products as $p) {
            $code     = $p['my_product_code'];
            $name     = $p['product_name'];
            $category = $p['category_name'] ?? 'عمومی';
            $barcode  = $p['barcode'] ?? '';
            $brand    = $p['brand_name'] ?? '';
            $compPr   = (float) ($p['company_price'] ?? 0);
            $consPr   = (float) ($p['consumer_price'] ?? 0);
            $buyPr    = (float) ($p['buy_price'] ?? 0);

            if ($stmtMapping) {
                $stmtMapping->bind_param('sssss', $code, $name, $category, $barcode, $brand);
                $stmtMapping->execute();
            }

            if ($stmtVaranegar) {
                $stmtVaranegar->bind_param('ssddd', $code, $name, $compPr, $consPr, $buyPr);
                if ($stmtVaranegar->execute()) {
                    $synced++;
                } else {
                    $errors++;
                }
            }
        }

        if ($stmtMapping) {
            $stmtMapping->close();
        }
        if ($stmtVaranegar) {
            $stmtVaranegar->close();
        }

        return ['synced' => $synced, 'errors' => $errors];
    }
}
