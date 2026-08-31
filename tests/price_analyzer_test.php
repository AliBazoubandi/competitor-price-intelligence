<?php
/**
 * Test Suite for PriceAnalyzer Library
 */

require_once __DIR__ . '/../lib/PriceAnalyzer.php';

function assertTest(string $name, bool $condition, string $detail = '') {
    if ($condition) {
        echo "✅ PASS: $name\n";
    } else {
        echo "❌ FAIL: $name ($detail)\n";
        exit(1);
    }
}

echo "=== Running PriceAnalyzer Unit Tests ===\n\n";

// Test 1: Real profit calculation
$prod1 = [
    'GoodsCode' => 'P1001',
    'GoodsName' => 'روغن مایع سرخ کردنی بهار 810 گرم',
    'SalePrice' => 100000,
    'ConsumerPrice' => 120000,
    'BuyPrice' => 80000,
    'Brand' => 'بهار',
    'Category' => 'روغن'
];

$res1 = PriceAnalyzer::evaluateItem($prod1, ['snapp' => 95000, 'okala' => 102000]);

// Core cost = 80,000 * (1 + (1.5 + 4.5 + 3.0)/100) = 80,000 * 1.09 = 87,200
assertTest('Core cost calculation', abs($res1['core_cost'] - 87200) < 1, "Got: " . $res1['core_cost']);

// Pre-tax sale price = 100,000 / 1.10 = 90,909.09
// Real profit = (90,909.09 - 87,200) / 87,200 = 3,709.09 / 87,200 = 4.25%
assertTest('Real profit margin calculation', abs($res1['real_profit_margin'] - 4.25) < 0.1, "Got: " . $res1['real_profit_margin']);

// Competitor status vs Snapp (95,000): (100,000 - 95,000)/95,000 = +5.26% -> Overpriced
assertTest('Overpriced detection vs Snapp', $res1['competitor_status']['key'] === 'overpriced', "Got: " . $res1['competitor_status']['key']);

// Test 2: Loss making detection
$prod2 = [
    'GoodsCode' => 'P1002',
    'GoodsName' => 'رب گوجه فرنگی روژین 800 گرم',
    'SalePrice' => 85000,
    'ConsumerPrice' => 90000,
    'BuyPrice' => 82000
];
$res2 = PriceAnalyzer::evaluateItem($prod2);
// Core cost = 82,000 * 1.09 = 89,380
// Pre-tax = 85,000 / 1.10 = 77,272.72
// Profit = (77,272.72 - 89,380) / 89,380 = -13.55%
assertTest('Loss making item flag', $res2['is_loss_making'] === true, "Got: " . ($res2['is_loss_making'] ? 'true' : 'false'));

// Test 3: Clamped to MRP ceiling
$prod3 = [
    'GoodsCode' => 'P1003',
    'GoodsName' => 'شیر کم چرب کاله 1 لیتر',
    'SalePrice' => 45000,
    'ConsumerPrice' => 45000,
    'BuyPrice' => 35000
];
$res3 = PriceAnalyzer::evaluateItem($prod3);
assertTest('Clamped to MRP flag', $res3['is_clamped_mrp'] === true, "Got: " . ($res3['is_clamped_mrp'] ? 'true' : 'false'));

// Test 4: Optimal price suggestion
$sugg = PriceAnalyzer::suggestOptimalPrice($prod1, 5.0, 15.0);
assertTest('Suggested price calculated', $sugg['suggested_price'] > 0 && $sugg['suggested_price'] <= 120000, "Got: " . $sugg['suggested_price']);

// Test 5: Summary & Histogram generation
$summary = PriceAnalyzer::generateSummary([$res1, $res2, $res3]);
assertTest('Summary total products', $summary['total_products'] === 3, "Got: " . $summary['total_products']);
assertTest('Summary histogram bins', count($summary['profit_histogram']) === 8, "Got: " . count($summary['profit_histogram']));

echo "\n✨ All PriceAnalyzer tests passed successfully!\n";
