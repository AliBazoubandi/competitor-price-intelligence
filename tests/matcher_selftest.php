<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/TokenSetRatio.php';
require_once __DIR__ . '/../lib/Matcher.php';

echo "==============================================\n";
echo "      PHASE 2 MATCHER ENGINE SELF-TEST        \n";
echo "==============================================\n\n";

$testsPassed = 0;
$totalTests = 0;

function assertCondition(string $name, bool $condition, string $detail = ''): void {
    global $testsPassed, $totalTests;
    $totalTests++;
    if ($condition) {
        $testsPassed++;
        echo " [PASS] {$name}" . ($detail ? " ({$detail})" : "") . "\n";
    } else {
        echo " [FAIL] {$name}" . ($detail ? " ({$detail})" : "") . "\n";
    }
}

// Test 1: TokenSetRatio exact & permuted strings
$s1 = "روغن مایع سرخ کردنی بهار 810 گرم";
$s2 = "روغن سرخ کردنی بهار ۸۱۰ گرمی";
$ratio = TokenSetRatio::calculate($s1, $s2);
assertCondition("TokenSetRatio High Similarity", $ratio >= 75.0, "Score: {$ratio}%");

// Test 2: Text Cleaning & Noise Stripping
$rawText = "روغن سرخ کردنی بهار پت کارتنی 810گرم";
$cleaned = Matcher::cleanProductName($rawText);
assertCondition("Packaging Noise Stripping", !str_contains($cleaned, 'پت') && !str_contains($cleaned, 'کارتنی') && str_contains($cleaned, '810 گرم'), "Cleaned: '{$cleaned}'");

// Test 3: Brand Extraction
$b1 = Matcher::extractBrand("روغن سرخ کردنی بهار الماس 1.35 لیتری");
assertCondition("Brand Extraction: بهار", $b1 === 'بهار', "Brand: {$b1}");

$b2 = Matcher::extractBrand("ماست همزده سون کاله 900 گرم");
assertCondition("Brand Extraction: کاله", $b2 === 'کاله', "Brand: {$b2}");

$b3 = Matcher::extractBrand("مایع ظرفشویی پریل لیمو");
assertCondition("Brand Extraction: پریل", $b3 === 'پریل', "Brand: {$b3}");

// Test 4: Quantity Extraction
$q1 = Matcher::extractQuantities("روغن بهار 1.35 لیتری");
assertCondition("Volume Extraction (L to ml)", $q1['volume_ml'] === 1350.0, "Volume: {$q1['volume_ml']}ml");

$q2 = Matcher::extractQuantities("رب گوجه فرنگی روژین 800 گرم قوطی");
assertCondition("Mass Extraction (g)", $q2['mass_g'] === 800.0, "Mass: {$q2['mass_g']}g");

$q3 = Matcher::extractQuantities("دستمال توالت 4 لایه پاپیا بسته 4 عددی");
assertCondition("Pack Size Extraction", $q3['pack_size'] === 4, "Pack: {$q3['pack_size']}");

// Test 5: Matcher Composite Score - Exact Match (Should be >= 80% Matched)
$matchExact = Matcher::scoreMatch("روغن مایع سرخ کردنی بهار 810 گرم", "روغن سرخ کردنی بدون پالم الماس بهار 810 میلی لیتری");
assertCondition("High Match Score (>= 80%)", $matchExact['final_score'] >= 80.0 && $matchExact['status'] === 'Matched', "Score: {$matchExact['final_score']}% | Status: {$matchExact['status']}");

// Test 6: Hard-Cap Constraint on Brand Conflict (Must be <= 45.0%)
// "روغن بهار" vs "روغن اویلا" -> Brand mismatch (بهار vs اویلا)
$matchConflict = Matcher::scoreMatch("روغن سرخ کردنی بهار 810 گرم", "روغن سرخ کردنی اویلا 810 گرم");
assertCondition("Brand Conflict Hard-Cap (<= 45.0%)", $matchConflict['final_score'] <= 45.0 && $matchConflict['hard_cap_applied'] === true, "Score: {$matchConflict['final_score']}% | HardCap: " . ($matchConflict['hard_cap_applied'] ? 'YES' : 'NO'));

// Test 7: Review Required Range (55% - 79.9%)
// Same brand, but different product line or missing volume
$matchReview = Matcher::scoreMatch("شیر کم چرب کاله 1 لیتر", "ماست کم چرب کاله 900 گرم");
assertCondition("Category/Product Variation Penalized", $matchReview['final_score'] < 80.0, "Score: {$matchReview['final_score']}% | Status: {$matchReview['status']}");

echo "\n==============================================\n";
echo " RESULT: {$testsPassed} / {$totalTests} tests passed.\n";
echo "==============================================\n";

if ($testsPassed === $totalTests) {
    echo " ALL MATCHER UNIT TESTS PASSED SUCCESSFULLY!\n";
    exit(0);
} else {
    echo " SOME TESTS FAILED!\n";
    exit(1);
}
