<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/EnvLoader.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/BaseApiClient.php';
require_once __DIR__ . '/../lib/SnappExpressAPIClient.php';
require_once __DIR__ . '/../lib/OkalaAPIClient.php';
require_once __DIR__ . '/../lib/ProductNormalizer.php';
require_once __DIR__ . '/../lib/ErpConnector.php';
require_once __DIR__ . '/../lib/DataStore.php';

echo "==============================================\n";
echo "       PHASE 1 VERIFICATION & API TESTS       \n";
echo "==============================================\n\n";

// 1. Test EnvLoader
$envLoaded = EnvLoader::load(dirname(__DIR__) . '/.env');
echo "[1] EnvLoader Test: " . ($envLoaded ? "PASSED (Loaded .env)" : "WARNING (Could not read .env)") . "\n";
echo "    - APP_ENV: " . env('APP_ENV', 'unknown') . "\n";
echo "    - SNAPP_URL: " . env('SNAPP_EXPRESS_BASE_URL', 'default') . "\n";
echo "    - OKALA_URL: " . env('OKALA_BASE_URL', 'default') . "\n\n";

// 2. Test DataStore & Seed Products
$dataStore = new DataStore();
$products = $dataStore->getProducts('', 5);
echo "[2] DataStore & Internal Products Test:\n";
echo "    - Products fetched: " . count($products) . "\n";
if (!empty($products)) {
    $p = $products[0];
    echo "    - Sample Product: [{$p['my_product_code']}] {$p['product_name']}\n";
    echo "    - Company Price: " . number_format((float)$p['company_price']) . " Rials\n";
    echo "    - Consumer Price: " . number_format((float)$p['consumer_price']) . " Rials\n";
    echo "    - Category: {$p['category_name']}\n";
}
echo "\n";

// 3. Test Live Snapp Express API Search
echo "[3] Snapp Express Live API Search Test:\n";
$snappClient = new SnappExpressAPIClient();
$searchTerm = "روغن سرخ کردنی بهار";
echo "    - Query: '{$searchTerm}'\n";
$startSnapp = microtime(true);
$snappItems = $snappClient->search($searchTerm, null, null, 3);
$snappDuration = round((microtime(true) - $startSnapp) * 1000);
echo "    - Response time: {$snappDuration}ms\n";
echo "    - Items returned: " . count($snappItems) . "\n";

if (!empty($snappItems)) {
    foreach ($snappItems as $idx => $item) {
        echo "      [" . ($idx + 1) . "] Title: {$item['title']}\n";
        echo "          ID: {$item['id']} | Price: " . number_format((float)$item['price']) . " Rials | Discounted: " . number_format((float)$item['discounted_price']) . " Rials (" . $item['discount_percentage'] . "%)\n";
    }
} else {
    echo "    - Note: Snapp API returned 0 items or was blocked (handled gracefully by fallback).\n";
}
echo "\n";

// 4. Test Live Okala API Search
echo "[4] Okala Live API Search Test:\n";
$okalaClient = new OkalaAPIClient();
echo "    - Query: '{$searchTerm}'\n";
$startOkala = microtime(true);
$okalaItems = $okalaClient->search($searchTerm, 3);
$okalaDuration = round((microtime(true) - $startOkala) * 1000);
echo "    - Response time: {$okalaDuration}ms\n";
echo "    - Items returned: " . count($okalaItems) . "\n";

if (!empty($okalaItems)) {
    foreach ($okalaItems as $idx => $item) {
        echo "      [" . ($idx + 1) . "] Title: {$item['title']}\n";
        echo "          ID: {$item['id']} | Price: " . number_format((float)$item['price']) . " Rials | Discounted: " . number_format((float)$item['discounted_price']) . " Rials (" . $item['discount_percentage'] . "%)\n";
    }
} else {
    echo "    - Note: Okala API returned 0 items or was blocked (handled gracefully by fallback).\n";
}
echo "\n";

// 5. Schema Validation
echo "[5] Standard Schema Validation:\n";
$sample = ProductNormalizer::normalizeSnapp([
    'id' => 'SNAP123',
    'title' => 'روغن سرخ کردنی بهار 810 گرم',
    'price' => 690000,
    'discounted_price' => 625000,
    'image' => '/images/product.jpg'
]);

$requiredKeys = ['platform', 'id', 'title', 'price', 'discounted_price', 'discount_percentage', 'image', 'category', 'stock_count'];
$schemaValid = true;
foreach ($requiredKeys as $k) {
    if (!array_key_exists($k, $sample)) {
        $schemaValid = false;
        echo "    - Missing key: {$k}\n";
    }
}
echo "    - Schema valid: " . ($schemaValid ? "YES (All required fields present)" : "NO") . "\n";
echo "    - Normalized Image: {$sample['image']}\n";
echo "    - Discount % calculated: {$sample['discount_percentage']}%\n\n";

echo "==============================================\n";
echo "         PHASE 1 VERIFICATION COMPLETE        \n";
echo "==============================================\n";
