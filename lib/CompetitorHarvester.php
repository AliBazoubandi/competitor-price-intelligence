<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/SnappExpressAPIClient.php';
require_once __DIR__ . '/OkalaAPIClient.php';
require_once __DIR__ . '/HeaderRotator.php';
require_once __DIR__ . '/RateLimiter.php';
require_once __DIR__ . '/ProductNormalizer.php';
require_once __DIR__ . '/Matcher.php';
require_once __DIR__ . '/JalaliDate.php';

/**
 * CompetitorHarvester
 * 
 * Handles harvesting, batch syncing, and persistent storage of
 * Snapp Express and Okala products and their price histories.
 */
class CompetitorHarvester
{
    /**
     * Default high-frequency supermarket categories / keywords for Snapp harvesting
     */
    public const DEFAULT_SNAPP_KEYWORDS = [
        'روغن', 'برنج', 'شیر', 'ماست', 'پنیر', 'کره', 'خامه', 'دوغ',
        'مایع ظرفشویی', 'شوینده', 'پودر لباسشویی', 'مایع دستشویی', 'شامپو', 'صابون', 'خمیر دندان', 'دستمال کاغذی',
        'تن ماهی', 'رب گوجه', 'چای', 'ماکارونی', 'حبوبات', 'قند و شکر', 'کنسرو',
        'بیسکویت', 'کیک', 'شکلات', 'چیپس', 'پفک', 'آبمیوه', 'نوشابه', 'دلستر', 'آب معدنی',
        'سس', 'خیارشور', 'زیتون', 'مربا', 'عسل', 'قهوه', 'زعفران', 'ادویه',
        'کاله', 'میهن', 'پگاه', 'زر ماکارون', 'اویلا', 'بهار', 'روژین', 'پریل', 'پرسیل', 'سافتلن', 'اکتیو', 'سن‌ایچ', 'گلستان'
    ];

    /**
     * Stores for Okala catalog harvesting with city metadata
     */
    public const OKALA_STORES = [
        '1983'  => ['name' => 'هایپرفامیلی', 'city' => 'مشهد'],
        '10241' => ['name' => 'افق کوروش خیابان امام', 'city' => 'مشهد'],
    ];

    private const BATCH_UPSERT_CHUNK_SIZE = 150;

    /**
     * Prepare a normalized product array for database persistence.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    private static function prepareUpsertRow(array $item): ?array
    {
        $platform = ((string) ($item['platform'] ?? 'snapp') === 'okala') ? 'okala' : 'snapp';
        $productId = mb_substr(trim((string) ($item['id'] ?? '')), 0, 64);
        if ($productId === '') {
            return null;
        }

        $title = trim((string) ($item['title'] ?? 'بدون عنوان'));
        if ($title === '') {
            $title = 'بدون عنوان';
        }
        $title = mb_substr($title, 0, 512);

        $price = (float) ($item['price'] ?? 0);
        $discountedPrice = (float) ($item['discounted_price'] ?? $price);
        $discountPct = (int) ($item['discount_percentage'] ?? 0);
        $stockCount = isset($item['stock_count']) && $item['stock_count'] !== null ? (int) $item['stock_count'] : null;

        $imageRaw = isset($item['image']) ? trim((string) $item['image']) : '';
        $imageUrl = $imageRaw !== '' ? mb_substr($imageRaw, 0, 1024) : null;

        $vendorRaw = isset($item['vendor_name']) ? trim((string) $item['vendor_name']) : '';
        $vendorName = $vendorRaw !== '' ? mb_substr($vendorRaw, 0, 255) : ($platform === 'okala' ? 'اکالا' : 'اسنپ اکسپرس');

        $cityRaw = !empty($item['city']) ? trim((string) $item['city']) : 'عمومی';
        $city = mb_substr($cityRaw !== '' ? $cityRaw : 'عمومی', 0, 100);

        $storeIdRaw = isset($item['store_id']) ? trim((string) $item['store_id']) : (isset($item['vendor_code']) ? trim((string) $item['vendor_code']) : '');
        $storeId = $storeIdRaw !== '' ? mb_substr($storeIdRaw, 0, 64) : null;

        $shopKeyRaw = isset($item['shop_key']) ? trim((string) $item['shop_key']) : '';
        if ($shopKeyRaw === '') {
            $shopKeyRaw = $storeId !== null
                ? $platform . '_' . $storeId
                : $platform . '_' . substr(md5(mb_strtolower($vendorName . '|' . $city)), 0, 20);
        }
        $shopKey = mb_substr($shopKeyRaw, 0, 128);

        $brandRaw = !empty($item['brand'])
            ? trim((string) $item['brand'])
            : trim((string) (Matcher::extractBrand($title) ?? ''));
        $brandName = $brandRaw !== '' ? mb_substr($brandRaw, 0, 255) : null;

        $categoryRaw = !empty($item['category']) ? trim((string) $item['category']) : 'عمومی';
        $categoryName = mb_substr($categoryRaw !== '' ? $categoryRaw : 'عمومی', 0, 255);

        return [
            'platform'            => $platform,
            'platform_product_id' => $productId,
            'title'               => $title,
            'brand_name'          => $brandName,
            'category_name'       => $categoryName,
            'price'               => $price,
            'discounted_price'    => $discountedPrice,
            'discount_percentage' => $discountPct,
            'stock_count'         => $stockCount,
            'image_url'           => $imageUrl,
            'vendor_name'         => $vendorName,
            'city'                => $city,
            'store_id'            => $storeId,
            'shop_key'            => $shopKey,
        ];
    }

    /**
     * Flatten items (expanding any nested offers[]) into individual shop-offer rows.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private static function expandOfferItems(array $items): array
    {
        $flat = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($item['offers']) && is_array($item['offers'])) {
                foreach ($item['offers'] as $offer) {
                    if (!is_array($offer)) {
                        continue;
                    }
                    $merged = $offer;
                    foreach (['platform', 'id', 'title', 'brand', 'category', 'image'] as $field) {
                        if (empty($merged[$field]) && !empty($item[$field])) {
                            $merged[$field] = $item[$field];
                        }
                    }
                    $flat[] = $merged;
                }
            } else {
                $flat[] = $item;
            }
        }
        return $flat;
    }

    /**
     * Summarize a list of offer rows for a single product into canonical min/max/discount metrics.
     *
     * @param array<int, array<string, mixed>> $offers
     * @param array<string, mixed> $fallbackMeta
     * @return array<string, mixed>
     */
    public static function summarizeProductOffers(array $offers, array $fallbackMeta): array
    {
        usort($offers, static function (array $a, array $b): int {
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

        $priced = array_values(array_filter($offers, static function (array $o): bool {
            return (float) ($o['discounted_price'] ?? $o['price'] ?? 0) > 0;
        }));
        $eval = !empty($priced) ? $priced : $offers;
        $minOffer = $eval[0] ?? $fallbackMeta;
        $maxOffer = $eval[count($eval) - 1] ?? $minOffer;

        $minPrice = (float) ($minOffer['discounted_price'] ?? $minOffer['price'] ?? 0);
        $maxPrice = (float) ($maxOffer['discounted_price'] ?? $maxOffer['price'] ?? $minPrice);
        $minBase = (float) ($minOffer['price'] ?? $minPrice);
        if ($minBase <= 0 && $minPrice > 0) {
            $minBase = $minPrice;
        }
        $maxBase = (float) ($maxOffer['price'] ?? $maxPrice);
        if ($maxBase <= 0 && $maxPrice > 0) {
            $maxBase = $maxPrice;
        }

        $maxDiscount = 0;
        foreach ($offers as $o) {
            $d = (int) ($o['discount_percentage'] ?? 0);
            if ($d > $maxDiscount) {
                $maxDiscount = $d;
            }
        }

        return [
            'platform'                => $fallbackMeta['platform'],
            'platform_product_id'     => $fallbackMeta['platform_product_id'],
            'title'                   => $fallbackMeta['title'],
            'brand_name'              => $fallbackMeta['brand_name'],
            'category_name'           => $fallbackMeta['category_name'],
            'price'                   => $minBase,
            'discounted_price'        => $minPrice,
            'discount_percentage'     => (int) ($minOffer['discount_percentage'] ?? 0),
            'min_price'               => $minPrice,
            'max_price'               => $maxPrice,
            'min_base_price'          => $minBase,
            'max_base_price'          => $maxBase,
            'max_discount_percentage' => $maxDiscount,
            'shops_count'             => count($offers),
            'min_vendor_name'         => mb_substr((string) ($minOffer['vendor_name'] ?? $fallbackMeta['vendor_name']), 0, 255),
            'max_vendor_name'         => mb_substr((string) ($maxOffer['vendor_name'] ?? $fallbackMeta['vendor_name']), 0, 255),
            'stock_count'             => $minOffer['stock_count'] ?? $fallbackMeta['stock_count'],
            'image_url'               => $fallbackMeta['image_url'],
            'vendor_name'             => mb_substr((string) ($minOffer['vendor_name'] ?? $fallbackMeta['vendor_name']), 0, 255),
            'city'                    => mb_substr((string) ($minOffer['city'] ?? $fallbackMeta['city']), 0, 100),
        ];
    }

    /**
     * Upsert a batch of normalized shop offers into competitor_product_offers and recompute
     * min/max/discount/shops_count summaries in competitor_products + per-shop history logs.
     *
     * @param mysqli $conn
     * @param array<int, array<string, mixed>> $items
     * @return array{fetched: int, inserted: int, updated: int, price_changes: int, skipped: int, first_action: string, first_product_id: string}
     */
    public static function upsertProductsBatch(mysqli $conn, array $items): array
    {
        $expanded = self::expandOfferItems($items);
        $grouped = [];
        $skipped = 0;
        $firstProductId = '';

        foreach ($expanded as $item) {
            if (!is_array($item)) {
                $skipped++;
                continue;
            }
            $row = self::prepareUpsertRow($item);
            if ($row === null) {
                $skipped++;
                continue;
            }
            if ($firstProductId === '') {
                $firstProductId = $row['platform_product_id'];
            }
            $grouped[$row['platform']][$row['platform_product_id']][$row['shop_key']] = $row;
        }

        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;
        $fetched = 0;
        $firstAction = 'skipped';

        foreach ($grouped as $platform => $offersByProduct) {
            foreach (array_chunk(array_keys($offersByProduct), self::BATCH_UPSERT_CHUNK_SIZE) as $chunkIds) {
                $placeholders = implode(', ', array_fill(0, count($chunkIds), '?'));
                $checkTypes = 's' . str_repeat('s', count($chunkIds));
                $checkParams = array_merge([$platform], $chunkIds);

                // Load existing summary rows to track insert/update counts and preserve canonical metadata
                $existingProdMap = [];
                $stmtCheck = $conn->prepare(
                    "SELECT platform_product_id, title, brand_name, category_name, image_url, price, discounted_price, discount_percentage
                     FROM competitor_products
                     WHERE platform = ? AND platform_product_id IN ({$placeholders})"
                );
                if (!$stmtCheck) {
                    error_log('Batch competitor lookup prepare failed: ' . $conn->error);
                    continue;
                }
                $stmtCheck->bind_param($checkTypes, ...$checkParams);
                if ($stmtCheck->execute()) {
                    $res = $stmtCheck->get_result();
                    if ($res) {
                        while ($existing = $res->fetch_assoc()) {
                            $existingProdMap[(string) $existing['platform_product_id']] = $existing;
                        }
                        $res->free();
                    }
                }
                $stmtCheck->close();

                // Load existing per-shop offers to detect exact per-shop price/discount changes
                $existingOfferMap = [];
                $stmtOldOffers = $conn->prepare(
                    "SELECT platform_product_id, shop_key, price, discounted_price, discount_percentage
                     FROM competitor_product_offers
                     WHERE platform = ? AND platform_product_id IN ({$placeholders})"
                );
                if ($stmtOldOffers) {
                    $stmtOldOffers->bind_param($checkTypes, ...$checkParams);
                    if ($stmtOldOffers->execute()) {
                        $res = $stmtOldOffers->get_result();
                        if ($res) {
                            while ($eo = $res->fetch_assoc()) {
                                $existingOfferMap[(string) $eo['platform_product_id'] . '|' . (string) $eo['shop_key']] = $eo;
                            }
                            $res->free();
                        }
                    }
                    $stmtOldOffers->close();
                }

                $offerRows = [];
                $historyRows = [];
                $metaByPid = [];
                $realOfferPids = [];

                foreach ($chunkIds as $pid) {
                    $pidOffers = $offersByProduct[$pid] ?? [];
                    foreach ($pidOffers as $shopKey => $row) {
                        $offerRows[] = $row;
                        if (!str_starts_with($shopKey, 'legacy_')) {
                            $realOfferPids[$pid] = true;
                        }

                        if (!isset($metaByPid[$pid])) {
                            $ex = $existingProdMap[$pid] ?? null;
                            $metaByPid[$pid] = [
                                'platform'            => $platform,
                                'platform_product_id' => $pid,
                                'title'               => $row['title'] !== 'بدون عنوان' ? $row['title'] : ((string) ($ex['title'] ?? 'بدون عنوان')),
                                'brand_name'          => $row['brand_name'] ?? ($ex['brand_name'] ?? null),
                                'category_name'       => $row['category_name'] !== 'عمومی' ? $row['category_name'] : ((string) ($ex['category_name'] ?? 'عمومی')),
                                'image_url'           => $row['image_url'] ?? ($ex['image_url'] ?? null),
                                'vendor_name'         => $row['vendor_name'],
                                'city'                => $row['city'],
                                'stock_count'         => $row['stock_count'],
                            ];
                        } elseif (empty($metaByPid[$pid]['image_url']) && !empty($row['image_url'])) {
                            $metaByPid[$pid]['image_url'] = $row['image_url'];
                        }

                        $oldOffer = $existingOfferMap[$pid . '|' . $shopKey] ?? null;
                        $offerChanged = ($oldOffer === null)
                            || abs((float) $oldOffer['discounted_price'] - $row['discounted_price']) > 1.0
                            || abs((float) $oldOffer['price'] - $row['price']) > 1.0
                            || (int) $oldOffer['discount_percentage'] !== $row['discount_percentage'];

                        if ($offerChanged && ($row['discounted_price'] > 0 || $row['price'] > 0)) {
                            $historyRows[] = $row;
                        }
                    }
                }

                if (empty($offerRows)) {
                    continue;
                }

                $conn->begin_transaction();
                try {
                    // Remove legacy seed offers when real shop offers arrive for those products
                    if ($realOfferPids !== []) {
                        $realIds = array_keys($realOfferPids);
                        $realPlaceholders = implode(', ', array_fill(0, count($realIds), '?'));
                        $stmtDelLegacy = $conn->prepare(
                            "DELETE FROM competitor_product_offers
                             WHERE platform = ? AND platform_product_id IN ({$realPlaceholders}) AND shop_key LIKE 'legacy_%'"
                        );
                        if ($stmtDelLegacy) {
                            $delTypes = 's' . str_repeat('s', count($realIds));
                            $delParams = array_merge([$platform], $realIds);
                            $stmtDelLegacy->bind_param($delTypes, ...$delParams);
                            $stmtDelLegacy->execute();
                            $stmtDelLegacy->close();
                        }
                    }

                    // 1. Upsert all per-shop offers
                    $offerPlaceholders = implode(', ', array_fill(0, count($offerRows), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'));
                    $offerSql = "INSERT INTO competitor_product_offers
                        (platform, platform_product_id, shop_key, vendor_name, store_id, city, price, discounted_price, discount_percentage, stock_count, updated_at)
                        VALUES {$offerPlaceholders}
                        ON DUPLICATE KEY UPDATE
                            vendor_name = VALUES(vendor_name),
                            store_id = COALESCE(VALUES(store_id), store_id),
                            city = COALESCE(NULLIF(VALUES(city), 'عمومی'), city),
                            price = VALUES(price),
                            discounted_price = VALUES(discounted_price),
                            discount_percentage = VALUES(discount_percentage),
                            stock_count = VALUES(stock_count),
                            updated_at = NOW()";
                    $stmtOffer = $conn->prepare($offerSql);
                    if (!$stmtOffer) {
                        throw new RuntimeException('Offer batch prepare failed: ' . $conn->error);
                    }
                    $offerTypes = str_repeat('ssssssddii', count($offerRows));
                    $offerParams = [];
                    foreach ($offerRows as $o) {
                        $offerParams[] = $o['platform'];
                        $offerParams[] = $o['platform_product_id'];
                        $offerParams[] = $o['shop_key'];
                        $offerParams[] = $o['vendor_name'];
                        $offerParams[] = $o['store_id'];
                        $offerParams[] = $o['city'];
                        $offerParams[] = $o['price'];
                        $offerParams[] = $o['discounted_price'];
                        $offerParams[] = $o['discount_percentage'];
                        $offerParams[] = $o['stock_count'];
                    }
                    $stmtOffer->bind_param($offerTypes, ...$offerParams);
                    if (!$stmtOffer->execute()) {
                        $err = $stmtOffer->error;
                        $stmtOffer->close();
                        throw new RuntimeException('Offer batch execute failed: ' . $err);
                    }
                    $stmtOffer->close();

                    // 2. Re-read complete stored offers per product in chunk to compute cross-shop min/max/discount summaries
                    $storedByPid = [];
                    $stmtAllOffers = $conn->prepare(
                        "SELECT platform_product_id, shop_key, vendor_name, store_id, city, price, discounted_price, discount_percentage, stock_count
                         FROM competitor_product_offers
                         WHERE platform = ? AND platform_product_id IN ({$placeholders})"
                    );
                    if (!$stmtAllOffers) {
                        throw new RuntimeException('Offer readback prepare failed: ' . $conn->error);
                    }
                    $stmtAllOffers->bind_param($checkTypes, ...$checkParams);
                    $stmtAllOffers->execute();
                    $resAll = $stmtAllOffers->get_result();
                    if ($resAll) {
                        while ($so = $resAll->fetch_assoc()) {
                            $storedByPid[(string) $so['platform_product_id']][] = $so;
                        }
                        $resAll->free();
                    }
                    $stmtAllOffers->close();

                    $summaryChunk = [];
                    $chunkInserted = 0;
                    $chunkUpdated = 0;
                    foreach ($chunkIds as $pid) {
                        $meta = $metaByPid[$pid];
                        $allPidOffers = $storedByPid[$pid] ?? array_values($offersByProduct[$pid] ?? []);
                        $sumRow = self::summarizeProductOffers($allPidOffers, $meta);
                        $summaryChunk[] = $sumRow;

                        if (isset($existingProdMap[$pid])) {
                            $chunkUpdated++;
                            if ($firstAction === 'skipped') {
                                $firstAction = 'updated';
                            }
                        } else {
                            $chunkInserted++;
                            if ($firstAction === 'skipped') {
                                $firstAction = 'inserted';
                            }
                        }
                    }

                    // 3. Upsert canonical summary rows into competitor_products
                    $rowPlaceholders = implode(', ', array_fill(0, count($summaryChunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'));
                    $upsertSql = "INSERT INTO competitor_products
                        (platform, platform_product_id, title, brand_name, category_name, price, discounted_price, discount_percentage, min_price, max_price, min_base_price, max_base_price, max_discount_percentage, shops_count, min_vendor_name, max_vendor_name, stock_count, image_url, vendor_name, city, created_at, updated_at)
                        VALUES {$rowPlaceholders}
                        ON DUPLICATE KEY UPDATE
                            title = VALUES(title),
                            brand_name = VALUES(brand_name),
                            category_name = VALUES(category_name),
                            price = VALUES(price),
                            discounted_price = VALUES(discounted_price),
                            discount_percentage = VALUES(discount_percentage),
                            min_price = VALUES(min_price),
                            max_price = VALUES(max_price),
                            min_base_price = VALUES(min_base_price),
                            max_base_price = VALUES(max_base_price),
                            max_discount_percentage = VALUES(max_discount_percentage),
                            shops_count = VALUES(shops_count),
                            min_vendor_name = VALUES(min_vendor_name),
                            max_vendor_name = VALUES(max_vendor_name),
                            stock_count = VALUES(stock_count),
                            image_url = COALESCE(VALUES(image_url), image_url),
                            vendor_name = COALESCE(VALUES(vendor_name), vendor_name),
                            city = COALESCE(VALUES(city), city),
                            updated_at = NOW()";

                    $stmtUpsert = $conn->prepare($upsertSql);
                    if (!$stmtUpsert) {
                        throw new RuntimeException('Batch upsert prepare failed: ' . $conn->error);
                    }

                    $upsertTypes = str_repeat('sssssddiddddiississs', count($summaryChunk));
                    $upsertParams = [];
                    foreach ($summaryChunk as $row) {
                        $upsertParams[] = $row['platform'];
                        $upsertParams[] = $row['platform_product_id'];
                        $upsertParams[] = $row['title'];
                        $upsertParams[] = $row['brand_name'];
                        $upsertParams[] = $row['category_name'];
                        $upsertParams[] = $row['price'];
                        $upsertParams[] = $row['discounted_price'];
                        $upsertParams[] = $row['discount_percentage'];
                        $upsertParams[] = $row['min_price'];
                        $upsertParams[] = $row['max_price'];
                        $upsertParams[] = $row['min_base_price'];
                        $upsertParams[] = $row['max_base_price'];
                        $upsertParams[] = $row['max_discount_percentage'];
                        $upsertParams[] = $row['shops_count'];
                        $upsertParams[] = $row['min_vendor_name'];
                        $upsertParams[] = $row['max_vendor_name'];
                        $upsertParams[] = $row['stock_count'];
                        $upsertParams[] = $row['image_url'];
                        $upsertParams[] = $row['vendor_name'];
                        $upsertParams[] = $row['city'];
                    }

                    $stmtUpsert->bind_param($upsertTypes, ...$upsertParams);
                    if (!$stmtUpsert->execute()) {
                        $err = $stmtUpsert->error;
                        $stmtUpsert->close();
                        throw new RuntimeException('Batch upsert execute failed: ' . $err);
                    }
                    $stmtUpsert->close();

                    // 4. Record per-shop price history changes
                    if ($historyRows !== []) {
                        $histPlaceholders = implode(', ', array_fill(0, count($historyRows), '(?, ?, ?, ?, ?, ?, ?, NOW())'));
                        $histSql = "INSERT INTO competitor_price_history
                            (platform, platform_product_id, price, discounted_price, discount_percentage, vendor_name, shop_key, recorded_at)
                            VALUES {$histPlaceholders}";
                        $stmtHist = $conn->prepare($histSql);
                        if (!$stmtHist) {
                            throw new RuntimeException('Batch price history prepare failed: ' . $conn->error);
                        }

                        $histTypes = str_repeat('ssddiss', count($historyRows));
                        $histParams = [];
                        foreach ($historyRows as $row) {
                            $histParams[] = $row['platform'];
                            $histParams[] = $row['platform_product_id'];
                            $histParams[] = $row['price'];
                            $histParams[] = $row['discounted_price'];
                            $histParams[] = $row['discount_percentage'];
                            $histParams[] = $row['vendor_name'];
                            $histParams[] = $row['shop_key'];
                        }
                        $stmtHist->bind_param($histTypes, ...$histParams);
                        if (!$stmtHist->execute()) {
                            $err = $stmtHist->error;
                            $stmtHist->close();
                            throw new RuntimeException('Batch price history execute failed: ' . $err);
                        }
                        $stmtHist->close();
                    }

                    $conn->commit();
                    $inserted += $chunkInserted;
                    $updated += $chunkUpdated;
                    $priceChanges += count($historyRows);
                    $fetched += count($offerRows);
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log($e->getMessage());
                }
            }
        }

        return [
            'fetched'          => $fetched,
            'inserted'         => $inserted,
            'updated'          => $updated,
            'price_changes'    => $priceChanges,
            'skipped'          => $skipped,
            'first_action'     => $firstAction,
            'first_product_id' => $firstProductId,
        ];
    }

    /**
     * Upsert a normalized product into competitor_products and log price change into competitor_price_history.
     *
     * @param mysqli $conn
     * @param array<string, mixed> $item Normalized product from ProductNormalizer
     * @return array{action: string, price_changed: bool, product_id: string}
     */
    public static function upsertProduct(mysqli $conn, array $item): array
    {
        $batch = self::upsertProductsBatch($conn, [$item]);
        if ($batch['fetched'] === 0 && $batch['skipped'] === 0) {
            return [
                'action'        => 'error',
                'price_changed' => false,
                'product_id'    => $batch['first_product_id'],
            ];
        }

        return [
            'action'        => $batch['first_action'],
            'price_changed' => $batch['price_changes'] > 0,
            'product_id'    => $batch['first_product_id'],
        ];
    }

    /**
     * Resolve active Okala stores from competitor_shops or explicit store IDs.
     *
     * @return array<int, array{store_id: string, name: string, city: string}>
     */
    public static function getOkalaActiveStores(mysqli $conn, array $storeIds = []): array
    {
        $targetStores = [];
        if (!empty($storeIds)) {
            foreach ($storeIds as $sId) {
                $sId = trim((string) $sId);
                if ($sId === '') {
                    continue;
                }
                $meta = self::OKALA_STORES[$sId] ?? ['name' => 'افق کوروش', 'city' => 'مشهد'];
                $targetStores[] = [
                    'store_id' => $sId,
                    'name'     => (string) ($meta['name'] ?? 'افق کوروش'),
                    'city'     => (string) ($meta['city'] ?? 'مشهد'),
                ];
            }
            return $targetStores;
        }

        require_once __DIR__ . '/DataStore.php';
        $ds = new DataStore($conn);
        $dbShops = $ds->getCompetitorShops('okala', true);
        foreach ($dbShops as $s) {
            $sId = trim((string) ($s['store_id'] ?? ''));
            if ($sId !== '') {
                $targetStores[] = [
                    'store_id' => $sId,
                    'name'     => (string) $s['name'],
                    'city'     => (string) ($s['city'] ?? 'مشهد'),
                ];
            }
        }

        return $targetStores;
    }

    /**
     * Strip Okala category tree nodes down to minimal fields needed for harvesting/chunking.
     *
     * @param array<int, mixed> $nodes
     * @return array<int, array<string, mixed>>
     */
    private static function simplifyOkalaCategories(array $nodes): array
    {
        $simplified = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $id = trim((string) ($node['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $children = isset($node['children']) && is_array($node['children'])
                ? self::simplifyOkalaCategories($node['children'])
                : [];
            $simplified[] = [
                'id'       => $id,
                'name'     => (string) ($node['name'] ?? $id),
                'children' => $children,
            ];
        }
        return $simplified;
    }

    /**
     * Fetch Okala store category tree with retries.
     *
     * @return array{categories: array<int, array<string, mixed>>, error: string|null}
     */
    public static function fetchOkalaCategories(string $storeId): array
    {
        $baseUrl = rtrim((string) env('OKALA_BASE_URL', 'https://apigateway.okala.com/api'), '/');
        $storeId = trim($storeId);
        $categoryTimeout = max(15, (int) env('OKALA_CATEGORY_TIMEOUT', 45));

        $categoryResult = self::requestOkalaJson(
            $baseUrl . '/unicorn/v3/categories/nearby?' . http_build_query(['sId' => $storeId, 'ch' => 'false']),
            HeaderRotator::getOkalaHeaders(),
            4,
            $categoryTimeout
        );
        if ($categoryResult['error'] !== null) {
            return ['categories' => [], 'error' => 'Unable to load store categories: ' . $categoryResult['error']];
        }

        $categories = $categoryResult['data']['data']['categories'] ?? null;
        if (!is_array($categories) || $categories === []) {
            return ['categories' => [], 'error' => 'Okala returned no store categories'];
        }

        return ['categories' => self::simplifyOkalaCategories($categories), 'error' => null];
    }

    /**
     * Fetch and persist products for a single Okala store category.
     *
     * @param array<string, bool> $seenProductIds
     * @return array{fetched: int, inserted: int, updated: int, price_changes: int, error: string|null, should_expand: bool}
     */
    public static function fetchOkalaCategoryProducts(
        mysqli $conn,
        string $storeId,
        string $storeName,
        string $cityName,
        string $categoryId,
        string $categoryName,
        bool $hasChildren = false,
        array &$seenProductIds = []
    ): array {
        $baseUrl = rtrim((string) env('OKALA_BASE_URL', 'https://apigateway.okala.com/api'), '/');
        $storeId = trim($storeId);
        $categoryId = trim($categoryId);

        // Parent categories can be huge; fail fast and drill down into smaller child categories.
        $maxAttempts = $hasChildren ? 1 : max(2, (int) env('OKALA_MAX_RETRIES', 4));
        $timeoutSeconds = $hasChildren
            ? max(15, (int) env('OKALA_PARENT_TIMEOUT', 35))
            : max(30, (int) env('OKALA_REQUEST_TIMEOUT', 120));

        $productResult = self::requestOkalaJson(
            $baseUrl . '/unicorn/v2/products/store/' . rawurlencode($storeId) . '?' . http_build_query(['cId' => $categoryId]),
            HeaderRotator::getOkalaHeaders(),
            $maxAttempts,
            $timeoutSeconds
        );
        if ($productResult['error'] !== null) {
            return [
                'fetched'       => 0,
                'inserted'      => 0,
                'updated'       => 0,
                'price_changes' => 0,
                'error'         => "{$categoryName} ({$categoryId}): " . $productResult['error'],
                'should_expand' => $hasChildren,
            ];
        }

        $products = $productResult['data']['data'] ?? null;
        if (!is_array($products)) {
            return [
                'fetched'       => 0,
                'inserted'      => 0,
                'updated'       => 0,
                'price_changes' => 0,
                'error'         => "{$categoryName} ({$categoryId}): Okala response did not contain a product list",
                'should_expand' => $hasChildren,
            ];
        }

        $storeMeta = self::OKALA_STORES[$storeId] ?? null;
        $rawStoreName = $storeName !== '' ? $storeName : ($storeMeta['name'] ?? (($storeId === '1983') ? 'هایپرفامیلی' : 'افق کوروش'));
        $city = $cityName !== '' ? $cityName : ($storeMeta['city'] ?? 'مشهد');

        $batch = [];
        foreach ($products as $product) {
            if (!is_array($product)) {
                continue;
            }
            $normalized = ProductNormalizer::normalizeOkala($product, [
                'store_id' => $storeId,
                'name'     => $rawStoreName,
                'city'     => $city,
            ]);
            $productId = (string) ($normalized['id'] ?? '');
            $dedupeKey = $productId . '|' . ($normalized['shop_key'] ?? $storeId);
            if ($productId === '' || isset($seenProductIds[$dedupeKey])) {
                continue;
            }
            $seenProductIds[$dedupeKey] = true;
            if (empty($normalized['category'])) {
                $normalized['category'] = $categoryName !== '' ? $categoryName : null;
            }
            $batch[] = $normalized;
        }

        if ($batch === []) {
            return [
                'fetched'       => 0,
                'inserted'      => 0,
                'updated'       => 0,
                'price_changes' => 0,
                'error'         => null,
                'should_expand' => false,
            ];
        }

        $upsertRes = self::upsertProductsBatch($conn, $batch);
        return [
            'fetched'       => $upsertRes['fetched'],
            'inserted'      => $upsertRes['inserted'],
            'updated'       => $upsertRes['updated'],
            'price_changes' => $upsertRes['price_changes'],
            'error'         => null,
            'should_expand' => false,
        ];
    }

    /**
     * Harvest products from Okala store catalog with automatic child-category drill-down on large/failing categories.
     *
     * @param mysqli $conn
     * @param string $storeId
     * @param string $cityName
     * @return array{total_fetched: int, inserted: int, updated: int, price_changes: int, error?: string}
     */
    public static function harvestOkalaCatalog(mysqli $conn, string $storeId = '1983', string $cityName = 'مشهد', string $storeName = ''): array
    {
        $storeId = trim($storeId);
        $storeMeta = self::OKALA_STORES[$storeId] ?? null;
        if ($storeName === '') {
            $storeName = $storeMeta['name'] ?? (($storeId === '1983') ? 'هایپرفامیلی' : 'افق کوروش');
        }
        if ($cityName === '') {
            $cityName = $storeMeta['city'] ?? 'مشهد';
        }

        $catFetch = self::fetchOkalaCategories($storeId);
        if ($catFetch['error'] !== null) {
            error_log("Okala harvest failed for store {$storeId}: " . $catFetch['error']);
            return [
                'total_fetched' => 0,
                'inserted'      => 0,
                'updated'       => 0,
                'price_changes' => 0,
                'error'         => $catFetch['error'],
            ];
        }

        $queue = $catFetch['categories'];
        $seenCategoryIds = [];
        $seenProductIds = [];
        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;
        $totalFetched = 0;
        $errors = [];
        $consecutiveLeafFailures = 0;

        while ($queue !== []) {
            $node = array_shift($queue);
            $categoryId = (string) ($node['id'] ?? '');
            if ($categoryId === '' || isset($seenCategoryIds[$categoryId])) {
                continue;
            }
            $seenCategoryIds[$categoryId] = true;

            $categoryName = (string) ($node['name'] ?? $categoryId);
            $children = is_array($node['children'] ?? null) ? $node['children'] : [];
            $hasChildren = $children !== [];

            $res = self::fetchOkalaCategoryProducts(
                $conn,
                $storeId,
                $storeName,
                $cityName,
                $categoryId,
                $categoryName,
                $hasChildren,
                $seenProductIds
            );

            if ($res['error'] !== null) {
                if ($res['should_expand'] && $children !== []) {
                    // Split oversized/timed-out parent category into smaller subcategories immediately.
                    $queue = array_merge($children, $queue);
                    continue;
                }

                $errors[] = $res['error'];
                if (str_contains($res['error'], 'cURL error')) {
                    $consecutiveLeafFailures++;
                    if ($consecutiveLeafFailures >= 8) {
                        break;
                    }
                }
                continue;
            }

            $consecutiveLeafFailures = 0;
            $totalFetched += $res['fetched'];
            $inserted += $res['inserted'];
            $updated += $res['updated'];
            $priceChanges += $res['price_changes'];
        }

        $result = [
            'total_fetched' => $totalFetched,
            'inserted'      => $inserted,
            'updated'       => $updated,
            'price_changes' => $priceChanges,
        ];
        if ($totalFetched === 0 && $errors === []) {
            $errors[] = 'Okala returned zero products across ' . count($catFetch['categories']) . ' categories';
        }
        if ($errors !== []) {
            $result['error'] = implode('; ', $errors);
            error_log("Okala harvest had category errors for store {$storeId}: " . $result['error']);
        }

        return $result;
    }

    private static function resolveCaBundlePath(): ?string
    {
        $candidates = [
            (string) ini_get('curl.cainfo'),
            (string) ini_get('openssl.cafile'),
            dirname(PHP_BINARY) . '/../apache/bin/curl-ca-bundle.crt',
            'C:/xampp/apache/bin/curl-ca-bundle.crt',
        ];
        foreach ($candidates as $path) {
            $path = trim($path);
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Fetch and validate a JSON response from the Okala API.
     *
     * @param array<string, string> $headers
     * @return array{data: array<string, mixed>|null, error: string|null}
     */
    private static function requestOkalaJson(string $url, array $headers, int $maxAttempts = 4, ?int $timeoutSeconds = null): array
    {
        $maxAttempts = max(1, $maxAttempts);
        $connectTimeout = max(5, (int) env('OKALA_CONNECT_TIMEOUT', 15));
        $requestTimeout = $timeoutSeconds ?? max(30, (int) env('OKALA_REQUEST_TIMEOUT', 120));
        $throttleMs = max(0, (int) env('OKALA_THROTTLE_MS', 250));
        $verifySsl = filter_var(env('OKALA_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN);
        $caBundle = $verifySsl ? self::resolveCaBundlePath() : null;

        $lastError = 'Okala request failed';

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            if ($throttleMs > 0) {
                RateLimiter::throttle('okala', $throttleMs);
            }

            $attemptHeaders = ($attempt === 1) ? $headers : HeaderRotator::getOkalaHeaders();
            $formattedHeaders = [];
            foreach ($attemptHeaders as $name => $value) {
                $formattedHeaders[] = "{$name}: {$value}";
            }

            $ch = curl_init($url);
            if ($ch === false) {
                return ['data' => null, 'error' => 'Unable to initialize cURL'];
            }

            $curlOptions = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_HTTPHEADER     => $formattedHeaders,
                CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                CURLOPT_TIMEOUT        => $requestTimeout,
                CURLOPT_LOW_SPEED_LIMIT => 1024,
                CURLOPT_LOW_SPEED_TIME  => 30,
                CURLOPT_ENCODING       => '',
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_SSLVERSION     => CURL_SSLVERSION_TLSv1_2 | CURL_SSLVERSION_MAX_TLSv1_2,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            ];
            if ($caBundle !== null) {
                $curlOptions[CURLOPT_CAINFO] = $caBundle;
            }
            curl_setopt_array($ch, $curlOptions);

            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrno = curl_errno($ch);
            $curlError = curl_error($ch);
            curl_close($ch);

            RateLimiter::handleBackoff('okala', $httpCode);

            if ($curlErrno === 0 && $response !== false && $httpCode >= 200 && $httpCode < 300) {
                $data = json_decode($response, true);
                if (!is_array($data)) {
                    $lastError = 'Okala returned invalid JSON: ' . json_last_error_msg();
                    if ($attempt < $maxAttempts) {
                        sleep(min(6, 1 << ($attempt - 1)));
                        continue;
                    }
                    return ['data' => null, 'error' => $lastError];
                }
                if (($data['success'] ?? true) === false) {
                    $message = (string) ($data['errorMessage'] ?? 'Okala rejected the request');
                    $tags = $data['tags'] ?? [];
                    if (is_array($tags) && $tags !== []) {
                        $tagDetails = [];
                        foreach ($tags as $tag) {
                            if (is_array($tag) && isset($tag['key'])) {
                                $tagDetails[] = $tag['key'] . '=' . ($tag['value'] ?? '');
                            }
                        }
                        if ($tagDetails !== []) {
                            $message .= ' (' . implode(', ', $tagDetails) . ')';
                        }
                    }
                    return ['data' => null, 'error' => $message];
                }

                return ['data' => $data, 'error' => null];
            }

            $lastError = $curlErrno !== 0
                ? "cURL error {$curlErrno}: {$curlError}"
                : "Okala returned HTTP {$httpCode}";
            if ($curlErrno === 60 || $curlErrno === 77) {
                $lastError .= ' (check curl.cainfo in php.ini or set OKALA_SSL_VERIFY=false in .env)';
            }

            $retryable = ($curlErrno !== 0 && $curlErrno !== 60 && $curlErrno !== 77) || $httpCode === 429 || $httpCode >= 500;
            if (!$retryable || $attempt >= $maxAttempts) {
                return ['data' => null, 'error' => $lastError];
            }

            sleep(min(8, 1 << ($attempt - 1)));
        }

        return ['data' => null, 'error' => $lastError];
    }

    /**
     * Harvest products from Okala across all configured stores/branches.
     *
     * @return array{total_fetched: int, inserted: int, updated: int, price_changes: int, errors: array<int, string>, stores_attempted: int}
     */
    public static function harvestOkalaAllStores(mysqli $conn, array $storeIds = []): array
    {
        $targetStores = self::getOkalaActiveStores($conn, $storeIds);

        $totalFetched = 0;
        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;
        $errors = [];
        $storesAttempted = 0;

        foreach ($targetStores as $store) {
            $storesAttempted++;
            $sId = $store['store_id'];
            $cityName = $store['city'];
            $res = self::harvestOkalaCatalog($conn, (string) $sId, $cityName, $store['name']);
            $totalFetched += $res['total_fetched'];
            $inserted += $res['inserted'];
            $updated += $res['updated'];
            $priceChanges += $res['price_changes'];
            if (!empty($res['error'])) {
                $errors[] = $store['name'] . " ({$sId}): " . $res['error'];
            }
        }

        return [
            'total_fetched'    => $totalFetched,
            'inserted'         => $inserted,
            'updated'          => $updated,
            'price_changes'    => $priceChanges,
            'errors'           => $errors,
            'stores_attempted' => $storesAttempted,
        ];
    }

    /**
     * Resolve active Snapp Express locations dynamically from competitor_shops or city keys.
     *
     * @param mysqli $conn
     * @param bool $quick
     * @param array<int, string> $cityKeys
     * @return array<int, array{name: string, city: string, lat: float, lng: float, city_key: ?string}>
     */
    public static function getSnappActiveLocations(mysqli $conn, bool $quick = false, array $cityKeys = []): array
    {
        $locations = [];
        if ($cityKeys !== []) {
            foreach ($cityKeys as $cityKey) {
                $cityKey = trim((string) $cityKey);
                if (isset(SnappExpressAPIClient::CITIES[$cityKey])) {
                    $c = SnappExpressAPIClient::CITIES[$cityKey];
                    $locations[] = [
                        'name'     => (string) $c['name'],
                        'city'     => (string) $c['name'],
                        'lat'      => (float) $c['lat'],
                        'lng'      => (float) $c['lng'],
                        'city_key' => $cityKey,
                    ];
                }
            }
            return $locations;
        }

        require_once __DIR__ . '/DataStore.php';
        $ds = new DataStore($conn);
        $dbShops = $ds->getCompetitorShops('snapp', true);
        $seenCoords = [];
        foreach ($dbShops as $s) {
            if ($s['latitude'] === null || $s['longitude'] === null) {
                continue;
            }
            $lat = (float) $s['latitude'];
            $lng = (float) $s['longitude'];
            $coordKey = round($lat, 4) . ':' . round($lng, 4);
            if (isset($seenCoords[$coordKey])) {
                continue;
            }
            $seenCoords[$coordKey] = true;
            $locations[] = [
                'name'     => (string) $s['name'],
                'city'     => (string) ($s['city'] ?? 'عمومی'),
                'lat'      => $lat,
                'lng'      => $lng,
                'city_key' => null,
            ];
        }

        if ($locations === []) {
            $fallbackKeys = $quick ? ['Tehran', 'Mashhad'] : ['Tehran', 'Mashhad', 'Isfahan', 'Shiraz', 'Tabriz'];
            foreach ($fallbackKeys as $k) {
                if (isset(SnappExpressAPIClient::CITIES[$k])) {
                    $c = SnappExpressAPIClient::CITIES[$k];
                    $locations[] = [
                        'name'     => (string) $c['name'],
                        'city'     => (string) $c['name'],
                        'lat'      => (float) $c['lat'],
                        'lng'      => (float) $c['lng'],
                        'city_key' => $k,
                    ];
                }
            }
        } elseif ($quick && count($locations) > 2) {
            $locations = array_slice($locations, 0, 2);
        }

        return $locations;
    }

    /**
     * Harvest a single Snapp Express (location + keyword subset) chunk using batch DB upserts.
     *
     * @param array<int, string> $keywords
     * @param array<string, bool> $seenIds
     * @param array{lat?: float, lng?: float, name?: string}|null $coords
     * @return array{fetched: int, inserted: int, updated: int, price_changes: int, warnings: array<int, string>}
     */
    public static function harvestSnappChunk(
        mysqli $conn,
        array $keywords,
        string $cityKey = 'Tehran',
        int $itemsPerKeyword = 35,
        array &$seenIds = [],
        ?array $coords = null
    ): array {
        $snappClient = new SnappExpressAPIClient();
        $batch = [];
        $warnings = [];
        $hasExplicitCoords = ($coords !== null && isset($coords['lat'], $coords['lng']));
        $locationLabel = $hasExplicitCoords
            ? (string) ($coords['name'] ?? $cityKey)
            : $cityKey;

        foreach ($keywords as $term) {
            $term = trim((string) $term);
            if ($term === '') {
                continue;
            }
            try {
                $extractLimit = max(200, $itemsPerKeyword * 4);
                $results = $hasExplicitCoords
                    ? $snappClient->searchAtCoords($term, (float) $coords['lat'], (float) $coords['lng'], $locationLabel, $extractLimit)
                    : $snappClient->searchCity($term, $cityKey, $extractLimit);
                if ($results === []) {
                    $clientError = $snappClient->getLastError();
                    if ($clientError !== null) {
                        $warnings[] = "{$locationLabel} / {$term}: {$clientError}";
                    }
                }
                foreach ($results as $item) {
                    $id = (string) ($item['id'] ?? '');
                    if ($id === '') {
                        continue;
                    }
                    $shopKey = (string) ($item['shop_key'] ?? ($item['vendor_name'] ?? 'default'));
                    $dedupeKey = $id . '|' . $shopKey;
                    if (isset($seenIds[$dedupeKey])) {
                        continue;
                    }
                    $seenIds[$dedupeKey] = true;
                    $batch[] = $item;
                }
            } catch (Throwable $e) {
                $warnings[] = "{$locationLabel} / {$term}: " . $e->getMessage();
                error_log("Snapp Harvest Error on '$term' at '$locationLabel': " . $e->getMessage());
            }
        }

        if ($batch === []) {
            return [
                'fetched'       => 0,
                'inserted'      => 0,
                'updated'       => 0,
                'price_changes' => 0,
                'warnings'      => $warnings,
            ];
        }

        $upsertRes = self::upsertProductsBatch($conn, $batch);
        return [
            'fetched'       => $upsertRes['fetched'],
            'inserted'      => $upsertRes['inserted'],
            'updated'       => $upsertRes['updated'],
            'price_changes' => $upsertRes['price_changes'],
            'warnings'      => $warnings,
        ];
    }

    /**
     * Harvest products from Snapp Express across active shops/cities & categories
     *
     * @param mysqli $conn
     * @param array<string> $keywords
     * @param int $itemsPerKeyword
     * @param array<string> $cities Optional explicit SnappExpressAPIClient::CITIES keys; empty = use active competitor_shops
     * @return array{total_fetched: int, inserted: int, updated: int, price_changes: int, errors: array<int, string>}
     */
    public static function harvestSnappCatalog(mysqli $conn, array $keywords = [], int $itemsPerKeyword = 35, array $cities = [], bool $quick = false): array
    {
        $terms = !empty($keywords) ? $keywords : self::DEFAULT_SNAPP_KEYWORDS;
        $locations = self::getSnappActiveLocations($conn, $quick, $cities);

        $inserted = 0;
        $updated = 0;
        $priceChanges = 0;
        $totalFetched = 0;
        $errors = [];
        $seenIds = [];

        foreach ($locations as $loc) {
            $coords = ['lat' => $loc['lat'], 'lng' => $loc['lng'], 'name' => $loc['name']];
            $cityKey = (string) ($loc['city_key'] ?? $loc['name']);
            foreach (array_chunk($terms, 5) as $keywordChunk) {
                $res = self::harvestSnappChunk($conn, $keywordChunk, $cityKey, $itemsPerKeyword, $seenIds, $coords);
                $totalFetched += $res['fetched'];
                $inserted += $res['inserted'];
                $updated += $res['updated'];
                $priceChanges += $res['price_changes'];
                foreach ($res['warnings'] as $warning) {
                    if (count($errors) < 25) {
                        $errors[] = $warning;
                    }
                }
            }
        }

        return [
            'total_fetched' => $totalFetched,
            'inserted'      => $inserted,
            'updated'       => $updated,
            'price_changes' => $priceChanges,
            'errors'        => $errors,
        ];
    }

    /**
     * Build a chunked sync task plan for progressive browser-driven harvesting.
     *
     * @return array{tasks: array<int, array<string, mixed>>, warnings: array<int, string>}
     */
    public static function buildSyncPlan(mysqli $conn, string $platform = 'all', bool $quick = false): array
    {
        $tasks = [];
        $warnings = [];
        $platform = strtolower(trim($platform));

        if ($platform === 'okala' || $platform === 'all') {
            $stores = self::getOkalaActiveStores($conn);
            if ($stores === []) {
                $warnings[] = 'هیچ فروشگاه فعال اکالا در تنظیمات یافت نشد.';
            }
            foreach ($stores as $store) {
                $catFetch = self::fetchOkalaCategories($store['store_id']);
                if ($catFetch['error'] !== null) {
                    $warnings[] = $store['name'] . " ({$store['store_id']}): " . $catFetch['error'];
                    continue;
                }
                foreach ($catFetch['categories'] as $cat) {
                    $tasks[] = [
                        'platform'      => 'okala',
                        'store_id'      => $store['store_id'],
                        'store_name'    => $store['name'],
                        'city'          => $store['city'],
                        'category_id'   => $cat['id'],
                        'category_name' => $cat['name'],
                        'children'      => $cat['children'],
                        'label'         => $store['name'] . ' — ' . $cat['name'],
                    ];
                }
            }
        }

        if ($platform === 'snapp' || $platform === 'all') {
            $terms = $quick
                ? ['روغن', 'برنج', 'شیر', 'پنیر', 'شوینده', 'تن ماهی', 'رب گوجه', 'چای', 'ماکارونی', 'کاله', 'میهن']
                : self::DEFAULT_SNAPP_KEYWORDS;
            $locations = self::getSnappActiveLocations($conn, $quick);

            foreach ($locations as $loc) {
                $locLabel = (string) $loc['name'];
                foreach (array_chunk($terms, 5) as $keywordChunk) {
                    $tasks[] = [
                        'platform'          => 'snapp',
                        'city_key'          => (string) ($loc['city_key'] ?? $locLabel),
                        'city_name'         => $locLabel,
                        'lat'               => (float) $loc['lat'],
                        'lng'               => (float) $loc['lng'],
                        'keywords'          => $keywordChunk,
                        'items_per_keyword' => 35,
                        'label'             => $locLabel . ' (' . implode('، ', array_slice($keywordChunk, 0, 2)) . '…)',
                    ];
                }
            }
        }

        return [
            'tasks'    => $tasks,
            'warnings' => $warnings,
        ];
    }

    /**
     * Execute a single chunk task from buildSyncPlan().
     *
     * @param array<string, mixed> $task
     * @return array<string, mixed>
     */
    public static function runSyncChunk(mysqli $conn, array $task): array
    {
        $platform = strtolower(trim((string) ($task['platform'] ?? '')));

        if ($platform === 'okala') {
            $storeId = trim((string) ($task['store_id'] ?? ''));
            $storeName = trim((string) ($task['store_name'] ?? ''));
            $city = trim((string) ($task['city'] ?? 'مشهد'));
            $categoryId = trim((string) ($task['category_id'] ?? ''));
            $categoryName = trim((string) ($task['category_name'] ?? $categoryId));
            $hasChildren = (bool) ($task['has_children'] ?? false);

            if ($storeId === '' || $categoryId === '') {
                return [
                    'status'        => 'warning',
                    'fetched'       => 0,
                    'inserted'      => 0,
                    'updated'       => 0,
                    'price_changes' => 0,
                    'error'         => 'Invalid Okala chunk parameters',
                ];
            }

            $seen = [];
            $res = self::fetchOkalaCategoryProducts($conn, $storeId, $storeName, $city, $categoryId, $categoryName, $hasChildren, $seen);
            if ($res['error'] !== null) {
                return [
                    'status'        => $res['should_expand'] ? 'expand' : 'warning',
                    'fetched'       => 0,
                    'inserted'      => 0,
                    'updated'       => 0,
                    'price_changes' => 0,
                    'error'         => $storeName . " ({$storeId}) - " . $res['error'],
                ];
            }

            return [
                'status'        => 'success',
                'fetched'       => $res['fetched'],
                'inserted'      => $res['inserted'],
                'updated'       => $res['updated'],
                'price_changes' => $res['price_changes'],
                'error'         => null,
            ];
        }

        if ($platform === 'snapp') {
            $cityKey = trim((string) ($task['city_key'] ?? 'Tehran'));
            $cityName = trim((string) ($task['city_name'] ?? $cityKey));
            $coords = (isset($task['lat'], $task['lng']) && is_numeric($task['lat']) && is_numeric($task['lng']))
                ? ['lat' => (float) $task['lat'], 'lng' => (float) $task['lng'], 'name' => $cityName]
                : null;
            $keywords = is_array($task['keywords'] ?? null) ? $task['keywords'] : [];
            $itemsPerKeyword = max(1, min(50, (int) ($task['items_per_keyword'] ?? 35)));
            if ($keywords === []) {
                return [
                    'status'        => 'warning',
                    'fetched'       => 0,
                    'inserted'      => 0,
                    'updated'       => 0,
                    'price_changes' => 0,
                    'error'         => 'Empty Snapp keyword chunk',
                ];
            }

            $seen = [];
            $res = self::harvestSnappChunk($conn, $keywords, $cityKey, $itemsPerKeyword, $seen, $coords);
            return [
                'status'        => ($res['fetched'] === 0 && $res['warnings'] !== []) ? 'warning' : 'success',
                'fetched'       => $res['fetched'],
                'inserted'      => $res['inserted'],
                'updated'       => $res['updated'],
                'price_changes' => $res['price_changes'],
                'error'         => $res['warnings'] !== [] ? implode('; ', $res['warnings']) : null,
            ];
        }

        return [
            'status'        => 'warning',
            'fetched'       => 0,
            'inserted'      => 0,
            'updated'       => 0,
            'price_changes' => 0,
            'error'         => 'Unknown platform in sync chunk',
        ];
    }

    public static function startSyncLog(mysqli $conn, string $target, string $citiesProcessed = 'Tehran, Mashhad, Isfahan, Shiraz, Tabriz'): int
    {
        $stmtLog = $conn->prepare("INSERT INTO competitor_sync_logs (target, status, cities_processed, started_at) VALUES (?, 'running', ?, NOW())");
        if (!$stmtLog) {
            return 0;
        }
        $target = in_array($target, ['all', 'snapp', 'okala'], true) ? $target : 'all';
        $stmtLog->bind_param('ss', $target, $citiesProcessed);
        $stmtLog->execute();
        $logId = (int) $conn->insert_id;
        $stmtLog->close();
        return $logId;
    }

    /**
     * @param array{total_fetched: int, new_inserted: int, items_updated: int, price_changes_logged: int} $totals
     * @param array<string, mixed> $details
     */
    public static function finishSyncLog(mysqli $conn, int $logId, string $status, array $totals, int $duration, array $details): void
    {
        if ($logId <= 0) {
            return;
        }
        $status = in_array($status, ['running', 'success', 'failed'], true) ? $status : 'failed';
        $totalFetched = (int) ($totals['total_fetched'] ?? 0);
        $newInserted = (int) ($totals['new_inserted'] ?? 0);
        $itemsUpdated = (int) ($totals['items_updated'] ?? 0);
        $priceChangesLogged = (int) ($totals['price_changes_logged'] ?? 0);
        $encodedDetails = json_encode($details, JSON_UNESCAPED_UNICODE);

        $stmtUp = $conn->prepare("UPDATE competitor_sync_logs
            SET completed_at = NOW(), status = ?, total_fetched = ?, new_inserted = ?,
                items_updated = ?, price_changes_logged = ?, duration_seconds = ?, details = ?
            WHERE id = ?");
        if ($stmtUp) {
            $stmtUp->bind_param('siiiiisi', $status, $totalFetched, $newInserted, $itemsUpdated, $priceChangesLogged, $duration, $encodedDetails, $logId);
            $stmtUp->execute();
            $stmtUp->close();
        }
    }

    /**
     * Run an end-to-end automated competitor synchronization with database logging
     *
     * @param mysqli $conn
     * @param string $target 'all' | 'snapp' | 'okala'
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function runAutomatedSync(mysqli $conn, string $target = 'all', array $options = []): array
    {
        $startTime = microtime(true);
        $citiesProcessed = 'Tehran, Mashhad, Isfahan, Shiraz, Tabriz';
        $logId = self::startSyncLog($conn, $target, $citiesProcessed);

        $okalaStats = ['total_fetched' => 0, 'inserted' => 0, 'updated' => 0, 'price_changes' => 0];
        $snappStats = ['total_fetched' => 0, 'inserted' => 0, 'updated' => 0, 'price_changes' => 0];
        $status = 'success';
        $errorMsg = null;
        $warnings = [];

        try {
            if ($target === 'all' || $target === 'okala') {
                $okalaStats = self::harvestOkalaAllStores($conn);
                if (!empty($okalaStats['errors'])) {
                    $warnings = array_merge($warnings, $okalaStats['errors']);
                }
            }

            if ($target === 'all' || $target === 'snapp') {
                $snappKeywords = $options['snapp_keywords'] ?? [];
                $snappCities = $options['snapp_cities'] ?? [];
                $snappQuick = (bool) ($options['quick'] ?? false);
                $snappStats = self::harvestSnappCatalog($conn, $snappKeywords, 35, $snappCities, $snappQuick);
                if (!empty($snappStats['errors'])) {
                    $warnings = array_merge($warnings, $snappStats['errors']);
                }
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $errorMsg = $e->getMessage();
            error_log("Competitor Sync Failed: " . $errorMsg);
        }

        $duration = (int) round(microtime(true) - $startTime);
        $totalFetched = $okalaStats['total_fetched'] + $snappStats['total_fetched'];
        $newInserted = $okalaStats['inserted'] + $snappStats['inserted'];
        $itemsUpdated = $okalaStats['updated'] + $snappStats['updated'];
        $priceChangesLogged = $okalaStats['price_changes'] + $snappStats['price_changes'];

        if ($totalFetched === 0 && $warnings !== []) {
            $status = 'failed';
            $errorMsg = implode('; ', $warnings);
        } elseif ($warnings !== []) {
            $errorMsg = implode('; ', $warnings);
        }

        self::finishSyncLog(
            $conn,
            $logId,
            $status,
            [
                'total_fetched'        => $totalFetched,
                'new_inserted'         => $newInserted,
                'items_updated'        => $itemsUpdated,
                'price_changes_logged' => $priceChangesLogged,
            ],
            $duration,
            [
                'okala'    => $okalaStats,
                'snapp'    => $snappStats,
                'duration' => $duration,
                'error'    => $errorMsg,
                'warnings' => $warnings,
            ]
        );

        return [
            'log_id'               => $logId,
            'status'               => $status,
            'target'               => $target,
            'duration_seconds'     => $duration,
            'total_fetched'        => $totalFetched,
            'new_inserted'         => $newInserted,
            'items_updated'        => $itemsUpdated,
            'price_changes_logged' => $priceChangesLogged,
            'okala'                => $okalaStats,
            'snapp'                => $snappStats,
            'warnings'             => $warnings,
            'error'                => $errorMsg,
        ];
    }

    /**
     * Check if competitor catalogs need initial seed/sync
     *
     * @param mysqli $conn
     * @return array{snapp_count: int, okala_count: int, needs_seed: bool}
     */
    public static function checkCatalogStatus(mysqli $conn): array
    {
        $snappCount = 0;
        $okalaCount = 0;

        $resS = $conn->query("SELECT COUNT(*) FROM competitor_products WHERE platform = 'snapp'");
        if ($resS) {
            $snappCount = (int) $resS->fetch_row()[0];
        }

        $resO = $conn->query("SELECT COUNT(*) FROM competitor_products WHERE platform = 'okala'");
        if ($resO) {
            $okalaCount = (int) $resO->fetch_row()[0];
        }

        return [
            'snapp_count' => $snappCount,
            'okala_count' => $okalaCount,
            'needs_seed'  => ($snappCount === 0 || $okalaCount === 0),
        ];
    }

    /**
     * Load the configured automated sync schedule from data/sync_schedule.json.
     *
     * @return array<string, mixed>
     */
    public static function getSyncSchedule(?string $baseDir = null): array
    {
        $root = $baseDir !== null && $baseDir !== '' ? rtrim($baseDir, '\\/') : dirname(__DIR__);
        $schedulePath = $root . '/data/sync_schedule.json';

        $default = [
            'configured'   => false,
            'enabled'      => false,
            'task_name'    => 'PriceCompetitorSyncDaily',
            'target'       => 'all',
            'mode'         => 'full',
            'times'        => [],
            'runs_per_day' => 0,
            'timezone'     => 'Asia/Tehran',
            'run_as'       => null,
            'updated_at'   => null,
        ];

        if (!is_file($schedulePath) || !is_readable($schedulePath)) {
            return $default;
        }

        $raw = file_get_contents($schedulePath);
        if ($raw === false || $raw === '') {
            return $default;
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $default;
        }

        $times = [];
        foreach ((array) ($decoded['times'] ?? []) as $t) {
            if (preg_match('/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*$/', (string) $t, $m)) {
                $times[] = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
            }
        }
        $times = array_values(array_unique($times));
        sort($times);

        $target = strtolower(trim((string) ($decoded['target'] ?? 'all')));
        if (!in_array($target, ['all', 'snapp', 'okala'], true)) {
            $target = 'all';
        }
        $mode = strtolower(trim((string) ($decoded['mode'] ?? 'full')));
        if (!in_array($mode, ['full', 'quick'], true)) {
            $mode = 'full';
        }
        $enabled = (bool) ($decoded['enabled'] ?? false) && $times !== [];

        return [
            'configured'   => true,
            'enabled'      => $enabled,
            'task_name'    => (string) ($decoded['task_name'] ?? 'PriceCompetitorSyncDaily'),
            'target'       => $target,
            'mode'         => $mode,
            'times'        => $times,
            'runs_per_day' => count($times),
            'timezone'     => (string) ($decoded['timezone'] ?? 'Asia/Tehran'),
            'run_as'       => $decoded['run_as'] ?? null,
            'updated_at'   => $decoded['updated_at'] ?? null,
        ];
    }

    /**
     * Format a human-readable Persian summary of the active schedule for the UI banner.
     *
     * @param array<string, mixed> $schedule
     */
    public static function formatSyncScheduleSummary(array $schedule, string $platform = 'all'): string
    {
        if (empty($schedule['configured'])) {
            return 'زمان‌بندی خودکار تنظیم نشده است (اجرای scripts\\setup_cron_task.bat)';
        }

        if (empty($schedule['enabled']) || empty($schedule['times'])) {
            return 'زمان‌بندی خودکار غیرفعال است';
        }

        $target = (string) ($schedule['target'] ?? 'all');
        if ($platform !== 'all' && $target !== 'all' && $target !== $platform) {
            return 'زمان‌بندی خودکار برای این پلتفرم غیرفعال است';
        }

        $timesFa = array_map(
            static fn (string $t): string => JalaliDate::toPersianDigits($t),
            (array) $schedule['times']
        );
        $count = count($timesFa);
        $modeLabel = (($schedule['mode'] ?? 'full') === 'quick') ? ' — حالت سریع' : '';

        if ($count === 1) {
            return 'زمان‌بندی خودکار فعال است (روزانه ساعت ' . $timesFa[0] . $modeLabel . ')';
        }

        $countFa = JalaliDate::toPersianDigits((string) $count);
        return 'زمان‌بندی خودکار فعال است (' . $countFa . ' نوبت در روز: ' . implode('، ', $timesFa) . $modeLabel . ')';
    }
}
