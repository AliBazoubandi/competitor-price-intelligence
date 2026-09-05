<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/ErpConnector.php';

echo "==============================================\n";
echo "       ERP QUERY EXTRACTION & PARAM TEST      \n";
echo "==============================================\n\n";

// Test 1: Verify SQL_DIR constant
assert(ErpConnector::SQL_DIR === '/../sql/', "SQL_DIR constant must be '/../sql/'");
echo "[1] SQL_DIR constant check: PASSED (" . ErpConnector::SQL_DIR . ")\n";

// Test 2: Default query generation
$defaultQuery = ErpConnector::getERPQuery();
assert(!empty($defaultQuery), "Default query should not be empty");
assert(str_contains($defaultQuery, '@AccYear INT = 1405'), "Default query must have AccYear 1405");
assert(str_contains($defaultQuery, '@UserRef INT = 1'), "Default query must have UserRef 1");
assert(str_contains($defaultQuery, '@Perc DECIMAL(18,3) = 10.0'), "Default query must have Perc 10.0");
assert(str_contains($defaultQuery, 'h.StockDCRef = 14'), "Default query must have h.StockDCRef = 14");
assert(str_contains($defaultQuery, 'StockDCRef = 15 AND VocherTypeCode = 21'), "Default query must have Tamin DC 15 and voucher 21");
assert(str_contains($defaultQuery, 'CustLevelRef = 2'), "Default query must have CustLevelRef = 2");

// Verify no placeholders like :PLACEHOLDER: remain in the default query
preg_match_all('/:[A-Z0-9_]+:/', $defaultQuery, $matches);
assert(empty($matches[0]), "Default query should not contain any unreplaced placeholders, found: " . implode(', ', $matches[0]));
echo "[2] Default query placeholders replaced: PASSED (0 unreplaced tokens)\n";

// Test 3: Parameter override (without colons)
$customQuery = ErpConnector::getERPQuery([
    'ACC_YEAR'     => 1406,
    'STOCK_DC_REF' => 88,
    'USER_REF'     => 42,
]);
assert(str_contains($customQuery, '@AccYear INT = 1406'), "Custom query must reflect AccYear 1406");
assert(str_contains($customQuery, 'h.StockDCRef = 88'), "Custom query must reflect StockDCRef 88");
assert(str_contains($customQuery, '@UserRef INT = 42'), "Custom query must reflect UserRef 42");
assert(str_contains($customQuery, '@Perc DECIMAL(18,3) = 10.0'), "Unspecified parameter should keep default 10.0");
echo "[3] Parameter override without colons: PASSED\n";

// Test 4: Parameter override (with colons)
$customQueryColons = ErpConnector::getERPQuery([
    ':ACC_YEAR:' => '1407',
    ':PERC:'     => '15.5',
]);
assert(str_contains($customQueryColons, '@AccYear INT = 1407'), "Custom query must reflect AccYear 1407");
assert(str_contains($customQueryColons, '@Perc DECIMAL(18,3) = 15.5'), "Custom query must reflect Perc 15.5");
assert(str_contains($customQueryColons, 'h.StockDCRef = 14'), "Unspecified parameter should keep default 14");
echo "[4] Parameter override with colons: PASSED\n";

// Test 5: Verify query ends with proper cleanup and expected structure
assert(str_contains($defaultQuery, 'DROP TABLE #tbl_At_least_Mojoodi'), "Query must contain temp table teardown");
echo "[5] SQL structure integrity check: PASSED\n";

echo "\n==============================================\n";
echo "          ALL ERP QUERY TESTS PASSED!         \n";
echo "==============================================\n";
