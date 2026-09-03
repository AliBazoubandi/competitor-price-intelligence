<?php
declare(strict_types=1);

/**
 * Standardizes competitor payloads from Snapp Express and Okala
 */
class ProductNormalizer
{
    /**
     * Normalize a raw Snapp Express product array into Unified Standard Schema
     *
     * @param array<string, mixed> $item Raw Snapp product data
     * @return array<string, mixed> Unified standard product item
     */
    public static function normalizeSnapp(array $item): array
    {
        $id = (string) ($item['id'] ?? $item['product_id'] ?? $item['bundle_id'] ?? '');
        $title = trim((string) ($item['title'] ?? $item['product_title'] ?? $item['name'] ?? ''));

        // Extract price & discount
        $basePrice = 0.0;
        $discountedPrice = 0.0;
        $discountPct = 0;

        if (isset($item['price'])) {
            if (is_array($item['price'])) {
                $basePrice = (float) ($item['price']['price'] ?? $item['price']['original_price'] ?? 0);
                $discountedPrice = (float) ($item['price']['discounted_price'] ?? $item['price']['discount'] ?? $basePrice);
                $discountPct = (int) ($item['price']['discount_percent'] ?? 0);
            } else {
                $basePrice = (float) $item['price'];
                $discountedPrice = isset($item['discounted_price']) ? (float) $item['discounted_price'] : $basePrice;
            }
        } elseif (isset($item['price_without_discount'])) {
            $basePrice = (float) $item['price_without_discount'];
            $discountedPrice = (float) ($item['price_with_discount'] ?? $item['price'] ?? $basePrice);
        }

        if ($basePrice <= 0 && $discountedPrice > 0) {
            $basePrice = $discountedPrice;
        }
        if ($discountedPrice <= 0 && $basePrice > 0) {
            $discountedPrice = $basePrice;
        }

        if ($discountPct > 0 && $basePrice > 0 && $discountedPrice >= $basePrice) {
            $discountedPrice = round($basePrice * (1.0 - ($discountPct / 100.0)));
        } elseif ($discountPct > 0 && $discountedPrice > 0 && $basePrice <= $discountedPrice) {
            $basePrice = round($discountedPrice / (1.0 - ($discountPct / 100.0)));
        }

        if ($discountPct <= 0 && $basePrice > 0 && $discountedPrice < $basePrice) {
            $discountPct = (int) round((($basePrice - $discountedPrice) / $basePrice) * 100);
        }

        // Snapp Express API returns prices in Tomans (e.g. 122100 Tomans).
        // Convert to standard Rials (x10) to unify with ERP (Varanegar) and Okala (both in Rials).
        $basePrice = $basePrice * 10.0;
        $discountedPrice = $discountedPrice * 10.0;

        // Image URL normalization
        $image = self::extractImageUrl($item['image'] ?? $item['images'] ?? $item['default_image'] ?? null);
        if ($image !== '') {
            if (str_starts_with($image, '//')) {
                $image = 'https:' . $image;
            } elseif (str_starts_with($image, '/')) {
                $image = 'https://snapp.market' . $image;
            }
        }

        // Category & Stock
        $category = (string) ($item['category']['title'] ?? $item['category_title'] ?? $item['category'] ?? '');
        $stock = isset($item['stock']) ? (int) $item['stock'] : (isset($item['capacity']) ? (int) $item['capacity'] : null);

        return [
            'platform'            => 'snapp',
            'id'                  => $id !== '' ? $id : null,
            'title'               => $title !== '' ? $title : null,
            'price'               => $basePrice,
            'discounted_price'    => $discountedPrice,
            'discount_percentage' => $discountPct,
            'image'               => $image !== '' ? $image : null,
            'category'            => $category !== '' ? $category : null,
            'stock_count'         => $stock,
        ];
    }

    /**
     * Normalize a raw Okala product array into Unified Standard Schema
     *
     * @param array<string, mixed> $item Raw Okala product data
     * @return array<string, mixed> Unified standard product item
     */
    public static function normalizeOkala(array $item): array
    {
        $id = (string) ($item['id'] ?? $item['productId'] ?? $item['productCode'] ?? $item['code'] ?? '');
        $title = trim((string) ($item['title'] ?? $item['productName'] ?? $item['name'] ?? ''));

        // Extract nested Okala price structure
        $basePrice = 0.0;
        $discountedPrice = 0.0;
        $discountPct = 0;

        if (isset($item['price']) && is_array($item['price'])) {
            $basePrice = (float) ($item['price']['value'] ?? $item['price']['rrp'] ?? $item['price']['regularPrice'] ?? 0);
            $discountedPrice = (float) ($item['price']['discountedValue'] ?? $item['price']['finalValue'] ?? $item['price']['salesPrice'] ?? $basePrice);
            $discountPct = (int) ($item['price']['discountPercent'] ?? $item['price']['discount'] ?? 0);
        } else {
            $basePrice = (float) ($item['price'] ?? $item['regularPrice'] ?? $item['priceValue'] ?? 0);
            $discountedPrice = (float) ($item['finalPrice'] ?? $item['discountedPrice'] ?? $basePrice);
            $discountPct = (int) ($item['discountPercent'] ?? 0);
        }

        if ($basePrice <= 0 && $discountedPrice > 0) {
            $basePrice = $discountedPrice;
        }
        if ($discountedPrice <= 0 && $basePrice > 0) {
            $discountedPrice = $basePrice;
        }

        // Fix: If competitor reports discount percentage, compute true discounted price
        if ($discountPct > 0 && $basePrice > 0 && $discountedPrice >= $basePrice) {
            $discountedPrice = round($basePrice * (1.0 - ($discountPct / 100.0)));
        } elseif ($discountPct > 0 && $discountedPrice > 0 && $basePrice <= $discountedPrice) {
            $basePrice = round($discountedPrice / (1.0 - ($discountPct / 100.0)));
        }

        if ($discountPct <= 0 && $basePrice > 0 && $discountedPrice < $basePrice) {
            $discountPct = (int) round((($basePrice - $discountedPrice) / $basePrice) * 100);
        }

        // Image URL normalization
        $image = self::extractImageUrl($item['image'] ?? $item['imageUrl'] ?? $item['pictureUrl'] ?? $item['imagePath'] ?? null);
        if ($image !== '') {
            if (str_starts_with($image, '//')) {
                $image = 'https:' . $image;
            } elseif (!str_starts_with($image, 'http://') && !str_starts_with($image, 'https://')) {
                $image = 'https://cdn.okala.com/' . ltrim($image, '/');
            }
        }

        // Category & Stock
        $category = (string) ($item['categoryName'] ?? $item['category']['title'] ?? $item['category'] ?? '');
        $stock = isset($item['availableStock']) ? (int) $item['availableStock'] : (isset($item['stock']) ? (int) $item['stock'] : null);

        return [
            'platform'            => 'okala',
            'id'                  => $id !== '' ? $id : null,
            'title'               => $title !== '' ? $title : null,
            'price'               => $basePrice,
            'discounted_price'    => $discountedPrice,
            'discount_percentage' => $discountPct,
            'image'               => $image !== '' ? $image : null,
            'category'            => $category !== '' ? $category : null,
            'stock_count'         => $stock,
        ];
    }

    /**
     * Safely extract image URL from various API data formats
     */
    public static function extractImageUrl(mixed $raw): string
    {
        if (is_string($raw)) {
            return trim($raw);
        }
        if (is_array($raw)) {
            if (isset($raw['main']) && is_string($raw['main'])) {
                return trim($raw['main']);
            }
            if (isset($raw['image']) && is_string($raw['image'])) {
                return trim($raw['image']);
            }
            if (isset($raw['url']) && is_string($raw['url'])) {
                return trim($raw['url']);
            }
            if (isset($raw[0])) {
                return self::extractImageUrl($raw[0]);
            }
        }
        return '';
    }
}
