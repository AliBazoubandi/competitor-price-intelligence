<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/ProductNormalizer.php';

$product = ProductNormalizer::normalizeOkala([
    'id' => 12345,
    'name' => 'Sample Okala product',
    'price' => 800000,
    'okPrice' => 718960,
    'discountPercent' => 10,
    'quantity' => 73,
    'imageUrl' => 'https://example.test/product.jpg',
]);

$expected = [
    'id' => '12345',
    'title' => 'Sample Okala product',
    'price' => 800000.0,
    'discounted_price' => 718960.0,
    'discount_percentage' => 10,
    'stock_count' => 73,
];

foreach ($expected as $key => $value) {
    if ($product[$key] !== $value) {
        fwrite(STDERR, "Expected {$key} to be " . var_export($value, true) . ', got ' . var_export($product[$key], true) . PHP_EOL);
        exit(1);
    }
}

echo "Okala normalizer tests passed." . PHP_EOL;
