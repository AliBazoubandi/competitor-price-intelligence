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
     * @param array<string, mixed> $vendorMeta Optional vendor/city context
     * @return array<string, mixed> Unified standard product item
     */
    public static function normalizeSnapp(array $item, array $vendorMeta = []): array
    {
        $id = (string) ($item['id'] ?? $item['product_id'] ?? $item['bundle_id'] ?? '');
        $title = trim((string) ($item['title'] ?? $item['product_title'] ?? $item['name'] ?? ''));

        // Extract price & discount (supports both nested array and scalar price + discountRatio/discount)
        $basePrice = 0.0;
        $discountedPrice = 0.0;
        $discountPct = (int) ($item['discountRatio'] ?? $item['discount_percent'] ?? $item['discount_percentage'] ?? 0);
        $discountAmount = (isset($item['discount']) && is_numeric($item['discount'])) ? (float) $item['discount'] : 0.0;

        if (isset($item['price'])) {
            if (is_array($item['price'])) {
                $basePrice = (float) ($item['price']['price'] ?? $item['price']['original_price'] ?? 0);
                $discountedPrice = (float) ($item['price']['discounted_price'] ?? $item['price']['discount'] ?? $basePrice);
                if ($discountPct <= 0) {
                    $discountPct = (int) ($item['price']['discount_percent'] ?? $item['price']['discountRatio'] ?? 0);
                }
            } else {
                $basePrice = (float) $item['price'];
                if (isset($item['discounted_price']) && is_numeric($item['discounted_price'])) {
                    $discountedPrice = (float) $item['discounted_price'];
                } elseif (isset($item['special_price']) && is_numeric($item['special_price']) && (float) $item['special_price'] > 0) {
                    $discountedPrice = (float) $item['special_price'];
                } elseif ($discountAmount > 0 && $discountAmount < $basePrice) {
                    $discountedPrice = $basePrice - $discountAmount;
                } elseif ($discountPct > 0 && $discountPct < 100 && $basePrice > 0) {
                    $discountedPrice = round($basePrice * (1.0 - ($discountPct / 100.0)));
                } else {
                    $discountedPrice = $basePrice;
                }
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

        if ($discountPct > 0 && $discountPct < 100 && $basePrice > 0 && $discountedPrice >= $basePrice) {
            $discountedPrice = round($basePrice * (1.0 - ($discountPct / 100.0)));
        } elseif ($discountPct > 0 && $discountPct < 100 && $discountedPrice > 0 && $basePrice <= $discountedPrice) {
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

        // Brand, Category & Stock
        $brand = trim((string) ($item['brand'] ?? $item['brand_title'] ?? $item['brandName'] ?? ''));
        $category = trim((string) ($item['menu_category_title'] ?? $item['root_category_title'] ?? $item['category']['title'] ?? $item['category_title'] ?? $item['category'] ?? ''));
        $stock = isset($item['stock']) ? (int) $item['stock'] : (isset($item['capacity']) ? (int) $item['capacity'] : null);

        // Vendor / Shop context
        $vendorId = trim((string) ($vendorMeta['id'] ?? $item['vendor_id'] ?? $item['vendor']['id'] ?? ''));
        $vendorCode = trim((string) ($vendorMeta['code'] ?? $item['vendor_code'] ?? $item['vendor']['code'] ?? ''));
        $vendorTitle = trim((string) ($vendorMeta['title'] ?? $item['vendor_name'] ?? $item['vendor_title'] ?? $item['vendor']['title'] ?? ''));
        $city = trim((string) ($vendorMeta['city'] ?? $item['city'] ?? ''));

        if ($vendorTitle !== '' && $city !== '' && $city !== 'عمومی' && !str_contains($vendorTitle, $city)) {
            $vendorName = $vendorTitle . ' (' . $city . ')';
        } elseif ($vendorTitle !== '') {
            $vendorName = $vendorTitle;
        } elseif ($city !== '' && $city !== 'عمومی') {
            $vendorName = 'اسنپ اکسپرس (' . $city . ')';
        } else {
            $vendorName = 'اسنپ اکسپرس';
        }

        $storeId = $vendorCode !== '' ? $vendorCode : $vendorId;
        $shopKey = $storeId !== ''
            ? 'snapp_' . $storeId
            : 'snapp_' . substr(md5(mb_strtolower($vendorName . '|' . ($city !== '' ? $city : 'عمومی'))), 0, 20);

        return [
            'platform'            => 'snapp',
            'id'                  => $id !== '' ? $id : null,
            'title'               => $title !== '' ? $title : null,
            'brand'               => $brand !== '' ? $brand : null,
            'price'               => $basePrice,
            'discounted_price'    => $discountedPrice,
            'discount_percentage' => $discountPct,
            'image'               => $image !== '' ? $image : null,
            'category'            => $category !== '' ? $category : null,
            'stock_count'         => $stock,
            'vendor_id'           => $vendorId !== '' ? $vendorId : null,
            'vendor_code'         => $vendorCode !== '' ? $vendorCode : null,
            'store_id'            => $storeId !== '' ? $storeId : null,
            'vendor_name'         => $vendorName,
            'shop_key'            => $shopKey,
            'city'                => $city !== '' ? $city : 'عمومی',
        ];
    }

    /**
     * Normalize a raw Okala product array into Unified Standard Schema
     *
     * @param array<string, mixed> $item Raw Okala product data
     * @param array<string, mixed> $storeMeta Optional store/city metadata
     * @return array<string, mixed> Unified standard product item
     */
    public static function normalizeOkala(array $item, array $storeMeta = []): array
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
            $discountedPrice = (float) ($item['okPrice'] ?? $item['finalPrice'] ?? $item['discountedPrice'] ?? $basePrice);
            $discountPct = (int) ($item['discountPercent'] ?? 0);
        }

        if ($basePrice <= 0 && $discountedPrice > 0) {
            $basePrice = $discountedPrice;
        }
        if ($discountedPrice <= 0 && $basePrice > 0) {
            $discountedPrice = $basePrice;
        }

        // Fix: If competitor reports discount percentage, compute true discounted price
        if ($discountPct > 0 && $discountPct < 100 && $basePrice > 0 && $discountedPrice >= $basePrice) {
            $discountedPrice = round($basePrice * (1.0 - ($discountPct / 100.0)));
        } elseif ($discountPct > 0 && $discountPct < 100 && $discountedPrice > 0 && $basePrice <= $discountedPrice) {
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

        // Brand, Category & Stock
        $brand = trim((string) ($item['brandName'] ?? $item['brand'] ?? ''));
        $category = trim((string) ($item['categoryName'] ?? $item['category']['title'] ?? $item['category'] ?? ''));
        $stock = isset($item['quantity'])
            ? (int) $item['quantity']
            : (isset($item['availableStock']) ? (int) $item['availableStock'] : (isset($item['stock']) ? (int) $item['stock'] : null));

        // Store / Shop metadata
        $storeId = trim((string) ($item['storeId'] ?? $storeMeta['store_id'] ?? ''));
        $city = trim((string) ($storeMeta['city'] ?? $item['city'] ?? ''));
        $rawStoreName = trim((string) ($storeMeta['name'] ?? $item['storeName'] ?? $item['vendor_name'] ?? ''));

        if ($rawStoreName !== '' && $city !== '' && $city !== 'عمومی' && !str_contains($rawStoreName, $city)) {
            $vendorName = $rawStoreName . ' (' . $city . ')';
        } elseif ($rawStoreName !== '') {
            $vendorName = $rawStoreName;
        } elseif ($city !== '' && $city !== 'عمومی') {
            $vendorName = 'اکالا (' . $city . ')';
        } elseif ($storeId !== '') {
            $vendorName = 'اکالا (شعبه ' . $storeId . ')';
        } else {
            $vendorName = 'اکالا';
        }

        $shopKey = $storeId !== ''
            ? 'okala_' . $storeId
            : 'okala_' . substr(md5(mb_strtolower($vendorName . '|' . ($city !== '' ? $city : 'عمومی'))), 0, 20);

        $masterProductId = trim((string) ($item['masterProductId'] ?? ''));

        return [
            'platform'            => 'okala',
            'id'                  => $id !== '' ? $id : null,
            'title'               => $title !== '' ? $title : null,
            'brand'               => $brand !== '' ? $brand : null,
            'price'               => $basePrice,
            'discounted_price'    => $discountedPrice,
            'discount_percentage' => $discountPct,
            'image'               => $image !== '' ? $image : null,
            'category'            => $category !== '' ? $category : null,
            'stock_count'         => $stock,
            'store_id'            => $storeId !== '' ? $storeId : null,
            'vendor_name'         => $vendorName,
            'shop_key'            => $shopKey,
            'city'                => $city !== '' ? $city : 'عمومی',
            'master_product_id'   => $masterProductId !== '' ? $masterProductId : null,
        ];
    }

    /**
     * Aggregate an array of per-shop normalized offers into per-product summaries
     * containing min/max prices, best discount, shop count, and nested offers[].
     *
     * @param array<int, array<string, mixed>> $offers
     * @param int $limit Max aggregated products to return (0 = unlimited)
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateProductOffers(array $offers, int $limit = 0): array
    {
        $byProduct = [];
        foreach ($offers as $offer) {
            if (!is_array($offer)) {
                continue;
            }
            $id = trim((string) ($offer['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $platform = ((string) ($offer['platform'] ?? 'snapp') === 'okala') ? 'okala' : 'snapp';
            $groupKey = $platform . ':' . $id;
            $shopKey = trim((string) ($offer['shop_key'] ?? ''));
            if ($shopKey === '') {
                $vendor = trim((string) ($offer['vendor_name'] ?? ''));
                $city = trim((string) ($offer['city'] ?? 'عمومی'));
                $shopKey = $platform . '_' . substr(md5(mb_strtolower($vendor . '|' . $city)), 0, 20);
                $offer['shop_key'] = $shopKey;
            }

            if (!isset($byProduct[$groupKey])) {
                $byProduct[$groupKey] = [
                    'base'   => $offer,
                    'offers' => [],
                ];
            }
            $existingOffer = $byProduct[$groupKey]['offers'][$shopKey] ?? null;
            $newPrice = (float) ($offer['discounted_price'] ?? $offer['price'] ?? 0);
            if ($existingOffer === null || ($newPrice > 0 && ((float) ($existingOffer['discounted_price'] ?? 0) <= 0 || $newPrice < (float) $existingOffer['discounted_price']))) {
                $byProduct[$groupKey]['offers'][$shopKey] = $offer;
            }

            // Enrich canonical fields if first seen lacked image/brand/category
            if (empty($byProduct[$groupKey]['base']['image']) && !empty($offer['image'])) {
                $byProduct[$groupKey]['base']['image'] = $offer['image'];
            }
            if (empty($byProduct[$groupKey]['base']['brand']) && !empty($offer['brand'])) {
                $byProduct[$groupKey]['base']['brand'] = $offer['brand'];
            }
            if (empty($byProduct[$groupKey]['base']['category']) && !empty($offer['category'])) {
                $byProduct[$groupKey]['base']['category'] = $offer['category'];
            }
        }

        $aggregated = [];
        foreach ($byProduct as $entry) {
            $base = $entry['base'];
            $shopOffers = array_values($entry['offers']);

            usort($shopOffers, static function (array $a, array $b): int {
                $pa = (float) ($a['discounted_price'] ?? $a['price'] ?? 0);
                $pb = (float) ($b['discounted_price'] ?? $b['price'] ?? 0);
                if ($pa <= 0 && $pb > 0) {
                    return 1;
                }
                if ($pb <= 0 && $pa > 0) {
                    return -1;
                }
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }
                return ((int) ($b['discount_percentage'] ?? 0)) <=> ((int) ($a['discount_percentage'] ?? 0));
            });

            $pricedOffers = array_values(array_filter($shopOffers, static function (array $o): bool {
                return (float) ($o['discounted_price'] ?? $o['price'] ?? 0) > 0;
            }));
            $evalOffers = !empty($pricedOffers) ? $pricedOffers : $shopOffers;

            $minOffer = $evalOffers[0];
            $maxOffer = $evalOffers[count($evalOffers) - 1];

            $minPrice = (float) ($minOffer['discounted_price'] ?? $minOffer['price'] ?? 0);
            $maxPrice = (float) ($maxOffer['discounted_price'] ?? $maxOffer['price'] ?? 0);
            $minBasePrice = (float) ($minOffer['price'] ?? $minPrice);
            $maxBasePrice = (float) ($maxOffer['price'] ?? $maxPrice);
            $maxDiscount = 0;
            foreach ($shopOffers as $so) {
                $d = (int) ($so['discount_percentage'] ?? 0);
                if ($d > $maxDiscount) {
                    $maxDiscount = $d;
                }
            }

            $base['price'] = $minBasePrice > 0 ? $minBasePrice : $minPrice;
            $base['discounted_price'] = $minPrice;
            $base['discount_percentage'] = (int) ($minOffer['discount_percentage'] ?? 0);
            $base['vendor_name'] = (string) ($minOffer['vendor_name'] ?? $base['vendor_name'] ?? '');
            $base['city'] = (string) ($minOffer['city'] ?? $base['city'] ?? 'عمومی');
            $base['store_id'] = $minOffer['store_id'] ?? $base['store_id'] ?? null;
            $base['stock_count'] = $minOffer['stock_count'] ?? $base['stock_count'] ?? null;
            $base['min_price'] = $minPrice;
            $base['max_price'] = $maxPrice;
            $base['min_base_price'] = $minBasePrice;
            $base['max_base_price'] = $maxBasePrice;
            $base['max_discount_percentage'] = $maxDiscount;
            $base['shops_count'] = count($shopOffers);
            $base['min_vendor_name'] = (string) ($minOffer['vendor_name'] ?? '');
            $base['max_vendor_name'] = (string) ($maxOffer['vendor_name'] ?? '');
            $base['offers'] = array_map(static function (array $o): array {
                return [
                    'shop_key'            => (string) ($o['shop_key'] ?? ''),
                    'vendor_name'         => (string) ($o['vendor_name'] ?? ''),
                    'store_id'            => $o['store_id'] ?? null,
                    'city'                => (string) ($o['city'] ?? 'عمومی'),
                    'price'               => (float) ($o['price'] ?? 0),
                    'discounted_price'    => (float) ($o['discounted_price'] ?? $o['price'] ?? 0),
                    'discount_percentage' => (int) ($o['discount_percentage'] ?? 0),
                    'stock_count'         => $o['stock_count'] ?? null,
                ];
            }, $shopOffers);

            $aggregated[] = $base;
            if ($limit > 0 && count($aggregated) >= $limit) {
                break;
            }
        }

        return $aggregated;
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
