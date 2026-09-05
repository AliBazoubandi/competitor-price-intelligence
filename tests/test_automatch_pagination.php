<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/DataStore.php';

echo "==============================================\n";
echo "   AUTOMATCH PAGINATION & HYBRID STATE TEST   \n";
echo "==============================================\n\n";

$dataStore = new DataStore();

// Test 1: Count query
$totalUnmapped = $dataStore->getUnmappedProductsCount();
echo "[1] Total unmapped count: {$totalUnmapped}\n";
assert(is_int($totalUnmapped) && $totalUnmapped >= 0, "Count must be non-negative integer");

// Test 2: Fetch first batch of 5
$batch1 = $dataStore->getUnmappedProducts(5, 0);
echo "[2] Batch 1 (limit 5, offset 0) returned: " . count($batch1) . " items\n";
assert(count($batch1) <= 5, "Batch 1 must be <= 5");

if (count($batch1) > 0) {
    $firstCode = (string)$batch1[0]['my_product_code'];
    echo "    - First product code: {$firstCode}\n";

    // Test 3: Exclude first code
    $batchWithExclude = $dataStore->getUnmappedProducts(5, 0, [$firstCode]);
    $excludedFound = false;
    foreach ($batchWithExclude as $item) {
        if ((string)$item['my_product_code'] === $firstCode) {
            $excludedFound = true;
            break;
        }
    }
    assert(!$excludedFound, "Excluded product code should not be in result");
    echo "[3] Exclusion filter test: PASSED (code {$firstCode} successfully excluded)\n";

    // Test 4: Count with exclude
    $countExcluded = $dataStore->getUnmappedProductsCount([$firstCode]);
    echo "[4] Count with 1 excluded code: {$countExcluded}\n";
    assert($countExcluded === max(0, $totalUnmapped - 1), "Count should decrease by 1 when excluding an unmapped code");
}

// Test 5: Offset progression
if ($totalUnmapped > 2) {
    $item0 = $dataStore->getUnmappedProducts(1, 0);
    $item1 = $dataStore->getUnmappedProducts(1, 1);
    assert(!empty($item0) && !empty($item1), "Both offset queries should return 1 item");
    assert($item0[0]['my_product_code'] !== $item1[0]['my_product_code'], "Different offsets must return different products");
    echo "[5] Offset test: PASSED (offset 0 and offset 1 return distinct items)\n";
}

echo "\n==============================================\n";
echo "      ALL AUTOMATCH PAGINATION TESTS PASSED!  \n";
echo "==============================================\n";
