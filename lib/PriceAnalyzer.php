<?php
/**
 * Price & Margin Intelligence Analyzer
 * Core analytics, Real Net Margin calculation, Competitor variance tracking, 
 * Competitive Pricing Strategy (2% to 6% lower rule, extreme discount protection, and Mandatory Loss).
 */

class PriceAnalyzer {

    // Default financial parameters (matching FMCG retail standards)
    const DEFAULT_TAX_RATE = 10.0;     // 10% Value-Added Tax (مالیات بر ارزش افزوده)
    const DEFAULT_LOGISTICS = 1.5;     // 1.5% Distribution & Transport (هزینه حمل و ارسال)
    const DEFAULT_HOLDING = 4.5;       // 4.5% Warehouse & Holding Cost (هزینه ماندگاری و انبارداری)
    const DEFAULT_HQ_COST = 3.0;       // 3.0% Headquarters overhead (هزینه ستاد و عملیات)

    // Competitive Pricing Rules
    const TARGET_DISCOUNT_MIN = 2.0;            // Must be at least 2% less expensive than the lowest competitor
    const TARGET_DISCOUNT_MAX = 6.0;            // Must not be more than 6% less expensive than the lowest competitor
    const EXCESSIVE_DISCOUNT_THRESHOLD = 30.0;  // Threshold to detect predatory/temporary discounts (e.g. 50% off); fallback to Consumer Price

    // Distribution Histogram Bins (in decimal ratio)
    public static $PROFIT_BINS = [
        ['min' => -1000.0, 'max' => -0.0001, 'label' => 'زیان‌ده (< ۰٪)', 'color' => 'var(--c-coral)'],
        ['min' => 0.0,     'max' => 0.05,    'label' => '۰ تا ۵٪',        'color' => '#FFA19E'],
        ['min' => 0.05,    'max' => 0.10,    'label' => '۵ تا ۱۰٪',       'color' => '#FFD166'],
        ['min' => 0.10,    'max' => 0.15,    'label' => '۱۰ تا ۱۵٪',      'color' => '#E0FF4F'],
        ['min' => 0.15,    'max' => 0.20,    'label' => '۱۵ تا ۲۰٪',      'color' => '#06D6A0'],
        ['min' => 0.20,    'max' => 0.25,    'label' => '۲۰ تا ۲۵٪',      'color' => '#118AB2'],
        ['min' => 0.25,    'max' => 0.30,    'label' => '۲۵ تا ۳۰٪',      'color' => '#FF2ECC'],
        ['min' => 0.30,    'max' => 1000.0,  'label' => '+۳۰٪',          'color' => '#E879F9'],
    ];

    /**
     * Compute full analytical metrics for a single product item.
     *
     * @param array $product Raw product array (GoodsCode, GoodsName, SalePrice, ConsumerPrice, BuyPrice, Brand, Category, etc.)
     * @param array|null $competitorPrices Matched prices from Snapp & Okala ['snapp' => float, 'okala' => float]
     * @param array $options Overrides for tax, logistics, holding, and hq costs
     * @return array Enriched item with metrics, costs, margins, competitor variance, target range, and alert flags
     */
    public static function evaluateItem(array $product, ?array $competitorPrices = null, array $options = []): array {
        $code = (string)($product['GoodsCode'] ?? $product['my_product_code'] ?? $product['code'] ?? '');
        $name = (string)($product['GoodsName'] ?? $product['name'] ?? '');
        $brand = (string)($product['Brand'] ?? $product['brand'] ?? 'عمومی');
        $category = (string)($product['Category'] ?? $product['category'] ?? 'عمومی');
        $barcode = (string)($product['Barcode'] ?? $product['barcode'] ?? '');

        $salePrice = (float)($product['SalePrice'] ?? $product['company_price'] ?? $product['price'] ?? 0);
        $consumerPrice = (float)($product['ConsumerPrice'] ?? $product['consumer_price'] ?? 0);
        
        // Buy / Supply price (Tamin Price)
        $rawBuyPrice = (float)($product['BuyPrice'] ?? $product['buy_price'] ?? 0);
        $buyPrice = $rawBuyPrice > 0 
            ? $rawBuyPrice 
            : ($consumerPrice > 0 ? round($consumerPrice * 0.76) : round($salePrice * 0.85));

        $taxRate = (float)($options['tax_rate'] ?? self::DEFAULT_TAX_RATE);
        $logistics = (float)($options['logistics'] ?? self::DEFAULT_LOGISTICS);
        $holding = (float)($options['holding'] ?? self::DEFAULT_HOLDING);
        $hqCost = (float)($options['hq_cost'] ?? self::DEFAULT_HQ_COST);

        // Core cost calculation: BuyPrice * (1 + total supply chain cost ratio)
        $chainRatio = ($logistics + $holding + $hqCost) / 100.0;
        $coreCost = $buyPrice * (1.0 + $chainRatio);

        // Sale price excluding VAT
        $taxFactor = 1.0 + ($taxRate / 100.0);
        $salePricePreTax = $taxFactor > 0 ? ($salePrice / $taxFactor) : $salePrice;

        // Real profit margin % = ((SalePrice Pre-Tax - Core Cost) / Core Cost) * 100
        $realProfitMargin = ($coreCost > 0) 
            ? (($salePricePreTax - $coreCost) / $coreCost) * 100.0 
            : 0.0;

        // Nominal gross margin % = ((SalePrice - BuyPrice) / SalePrice) * 100
        $nominalMargin = ($salePrice > 0) 
            ? (($salePrice - $buyPrice) / $salePrice) * 100.0 
            : 0.0;

        // Gap between nominal margin and real realized margin
        $marginGap = $nominalMargin - $realProfitMargin;

        // Consumer Price (MRP) Discount %
        $mrpDiscountPercent = ($consumerPrice > 0 && $consumerPrice >= $salePrice) 
            ? (($consumerPrice - $salePrice) / $consumerPrice) * 100.0 
            : 0.0;

        // -------------------------------------------------------------
        // Competitor Price Analysis & Extreme Discount Protection
        // -------------------------------------------------------------
        $rawSnappPrice = (float)($competitorPrices['snapp'] ?? $product['snapp_price'] ?? 0);
        $snappOrig = (float)($competitorPrices['snapp_orig'] ?? $product['snapp_orig_price'] ?? 0);
        $snappDiscount = (float)($competitorPrices['snapp_discount_percent'] ?? $product['snapp_discount_percent'] ?? 0);
        if ($snappDiscount <= 0 && $snappOrig > 0 && $rawSnappPrice > 0 && $snappOrig > $rawSnappPrice) {
            $snappDiscount = (($snappOrig - $rawSnappPrice) / $snappOrig) * 100.0;
        }

        // Rule: If competitor puts an extreme discount (>= 30%, e.g. 50% promo), fall back to Consumer Price
        $snappIsExtremeDiscount = ($snappDiscount >= self::EXCESSIVE_DISCOUNT_THRESHOLD);
        $effectiveSnappPrice = $rawSnappPrice;
        if ($snappIsExtremeDiscount && $rawSnappPrice > 0) {
            $effectiveSnappPrice = ($consumerPrice > 0) ? $consumerPrice : ($snappOrig > 0 ? $snappOrig : $rawSnappPrice);
        }

        $rawOkalaPrice = (float)($competitorPrices['okala'] ?? $product['okala_price'] ?? 0);
        $okalaOrig = (float)($competitorPrices['okala_orig'] ?? $product['okala_orig_price'] ?? 0);
        $okalaDiscount = (float)($competitorPrices['okala_discount_percent'] ?? $product['okala_discount_percent'] ?? 0);
        if ($okalaDiscount <= 0 && $okalaOrig > 0 && $rawOkalaPrice > 0 && $okalaOrig > $rawOkalaPrice) {
            $okalaDiscount = (($okalaOrig - $rawOkalaPrice) / $okalaOrig) * 100.0;
        }

        // Rule: If competitor puts an extreme discount (>= 30%), fall back to Consumer Price
        $okalaIsExtremeDiscount = ($okalaDiscount >= self::EXCESSIVE_DISCOUNT_THRESHOLD);
        $effectiveOkalaPrice = $rawOkalaPrice;
        if ($okalaIsExtremeDiscount && $rawOkalaPrice > 0) {
            $effectiveOkalaPrice = ($consumerPrice > 0) ? $consumerPrice : ($okalaOrig > 0 ? $okalaOrig : $rawOkalaPrice);
        }

        // Find the lowest valid competitor price between Snapp & Okala
        $validCompPrices = array_filter([$effectiveSnappPrice, $effectiveOkalaPrice], fn($p) => $p > 0);
        $lowestCompetitorPrice = !empty($validCompPrices) ? min($validCompPrices) : 0.0;

        // Competitive Target Price Range (2% to 6% lower than lowest competitor)
        $targetPriceMax = null; // Upper bound (at least 2% cheaper)
        $targetPriceMin = null; // Lower bound (at most 6% cheaper)
        $targetPriceOptimal = null; // Sweet spot (4% cheaper)

        if ($lowestCompetitorPrice > 0) {
            $targetPriceMax = round($lowestCompetitorPrice * (1.0 - (self::TARGET_DISCOUNT_MIN / 100.0)));
            $targetPriceMin = round($lowestCompetitorPrice * (1.0 - (self::TARGET_DISCOUNT_MAX / 100.0)));
            $targetPriceOptimal = round($lowestCompetitorPrice * (1.0 - 0.04));
        }

        // -------------------------------------------------------------
        // Mandatory Loss ("زیان اجباری")
        // -------------------------------------------------------------
        // If our Tamin price (buy price or core cost) is higher than the competitive ceiling (2% to 6% lower than competitor),
        // we are forced to take a loss if we want to be the lowest competitor.
        $isMandatoryLoss = false;
        if ($lowestCompetitorPrice > 0 && $targetPriceMax !== null) {
            if ($buyPrice > $targetPriceMax || $coreCost > ($targetPriceMax / $taxFactor)) {
                $isMandatoryLoss = true;
            } elseif ($salePrice > 0 && $realProfitMargin < 0.0 && $salePrice <= $targetPriceMax) {
                // Currently sold at loss and compliant with competitive ceiling
                $isMandatoryLoss = true;
            }
        }

        // Status / Alert Flags
        $isClampedToMrp = ($consumerPrice > 0 && $salePrice >= ($consumerPrice - 100));
        $isLossMaking = ($realProfitMargin < 0.0);
        $isSuspicious = ($consumerPrice > 0 && $buyPrice > $consumerPrice) || ($salePrice <= 0) || ($consumerPrice <= 0);
        $isHighGap = ($marginGap >= 10.0);

        // Competitor Variances
        $snappVariance = ($effectiveSnappPrice > 0 && $salePrice > 0) ? (($salePrice - $effectiveSnappPrice) / $effectiveSnappPrice) * 100.0 : null;
        $okalaVariance = ($effectiveOkalaPrice > 0 && $salePrice > 0) ? (($salePrice - $effectiveOkalaPrice) / $effectiveOkalaPrice) * 100.0 : null;

        // Classification vs Competitors
        $compStatus = self::classifyCompetitorPosition($salePrice, $lowestCompetitorPrice, $isMandatoryLoss, $buyPrice);

        return [
            'code' => $code,
            'name' => $name,
            'brand' => $brand,
            'category' => $category,
            'barcode' => $barcode,
            'buy_price' => $buyPrice,
            'sale_price' => $salePrice,
            'consumer_price' => $consumerPrice,
            'tax_rate' => $taxRate,
            'core_cost' => round($coreCost, 2),
            'real_profit_margin' => round($realProfitMargin, 2),
            'nominal_margin' => round($nominalMargin, 2),
            'margin_gap' => round($marginGap, 2),
            'mrp_discount_percent' => round($mrpDiscountPercent, 2),
            'is_clamped_mrp' => $isClampedToMrp,
            'is_loss_making' => $isLossMaking,
            'is_mandatory_loss' => $isMandatoryLoss,
            'is_suspicious' => $isSuspicious,
            'is_high_gap' => $isHighGap,
            // Competitor Details
            'snapp_price' => $rawSnappPrice > 0 ? $rawSnappPrice : null,
            'snapp_orig_price' => $snappOrig > 0 ? $snappOrig : null,
            'snapp_discount_percent' => round($snappDiscount, 1),
            'snapp_is_extreme_discount' => $snappIsExtremeDiscount,
            'effective_snapp_price' => $effectiveSnappPrice > 0 ? $effectiveSnappPrice : null,

            'okala_price' => $rawOkalaPrice > 0 ? $rawOkalaPrice : null,
            'okala_orig_price' => $okalaOrig > 0 ? $okalaOrig : null,
            'okala_discount_percent' => round($okalaDiscount, 1),
            'okala_is_extreme_discount' => $okalaIsExtremeDiscount,
            'effective_okala_price' => $effectiveOkalaPrice > 0 ? $effectiveOkalaPrice : null,

            'lowest_competitor_price' => $lowestCompetitorPrice > 0 ? $lowestCompetitorPrice : null,
            'target_price_min' => $targetPriceMin,
            'target_price_max' => $targetPriceMax,
            'target_price_optimal' => $targetPriceOptimal,

            'snapp_variance' => $snappVariance !== null ? round($snappVariance, 2) : null,
            'okala_variance' => $okalaVariance !== null ? round($okalaVariance, 2) : null,
            'competitor_status' => $compStatus,
            'supply_chain_breakdown' => [
                'buy_price' => $buyPrice,
                'logistics_fee' => round($buyPrice * ($logistics / 100.0), 2),
                'holding_fee' => round($buyPrice * ($holding / 100.0), 2),
                'hq_cost' => round($buyPrice * ($hqCost / 100.0), 2),
                'vat_amount' => round(max(0, $salePrice - $salePricePreTax), 2),
                'net_profit_toman' => round($salePricePreTax - $coreCost, 2)
            ]
        ];
    }

    /**
     * Classify competitive positioning vs competitors with the 2% to 6% lower rule and Mandatory Loss.
     */
    public static function classifyCompetitorPosition(
        float $ourPrice, 
        float $lowestCompPrice, 
        bool $isMandatoryLoss = false, 
        float $buyPrice = 0.0
    ): array {
        if ($lowestCompPrice <= 0 || $ourPrice <= 0) {
            return [
                'key' => 'untracked',
                'label' => 'بدون قیمت رقیب',
                'badge_class' => 'badge-muted',
                'diff_percent' => null
            ];
        }

        // Percentage difference relative to lowest competitor
        $diffPercent = (($ourPrice - $lowestCompPrice) / $lowestCompPrice) * 100.0;

        // 1. Mandatory Loss Priority Check
        if ($isMandatoryLoss) {
            return [
                'key' => 'mandatory_loss',
                'label' => '⚠️ زیان اجباری',
                'badge_class' => 'badge-mandatory-loss',
                'diff_percent' => round($diffPercent, 1),
                'description' => 'قیمت تامین کالا بیشتر از سقف رقابتی (۲٪ تا ۶٪ ارزان‌تر) است.'
            ];
        }

        // 2. Optimal Zone: 2% to 6% less expensive than lowest competitor
        if ($diffPercent >= -6.0 && $diffPercent <= -2.0) {
            return [
                'key' => 'optimal',
                'label' => sprintf('🟢 بهینه رقابتی (%.1f٪-)', abs($diffPercent)),
                'badge_class' => 'badge-emerald',
                'diff_percent' => round($diffPercent, 1),
                'description' => 'قیمت ما در محدوده استاندارد ۲٪ تا ۶٪ ارزان‌تر از کمترین رقیب است.'
            ];
        } elseif ($diffPercent > -2.0) {
            // More expensive than lowest competitor, or less than 2% cheaper
            $label = $diffPercent > 0 
                ? sprintf('🔴 گران‌تر از رقبا (+%.1f٪)', $diffPercent)
                : sprintf('🔴 ناکافی (تنها %.1f٪ ارزان‌تر)', abs($diffPercent));
            return [
                'key' => 'overpriced',
                'label' => $label,
                'badge_class' => 'badge-coral',
                'diff_percent' => round($diffPercent, 1),
                'description' => 'قیمت ما حداقل ۲٪ ارزان‌تر از رقیب نیست و نیازمند کاهش است.'
            ];
        } else {
            // diffPercent < -6.0% (Excessively cheap)
            return [
                'key' => 'too_cheap',
                'label' => sprintf('🔵 بیش از ۶٪ ارزان‌تر (%.1f٪-)', abs($diffPercent)),
                'badge_class' => 'badge-okala',
                'diff_percent' => round($diffPercent, 1),
                'description' => 'قیمت ما بیش از ۶٪ ارزان‌تر است؛ امکان تعدیل به بالا برای حفظ سودآوری وجود دارد.'
            ];
        }
    }

    /**
     * Generate overall analytics aggregation, KPIs, Histograms, Category rankings, and Alerts.
     *
     * @param array $evaluatedItems List of items produced by evaluateItem()
     * @return array Aggregated summary
     */
    public static function generateSummary(array $evaluatedItems): array {
        $totalCount = count($evaluatedItems);
        if ($totalCount === 0) {
            return [
                'total_products' => 0,
                'avg_real_profit' => 0,
                'avg_nominal_margin' => 0,
                'avg_margin_gap' => 0,
                'clamped_mrp_count' => 0,
                'loss_making_count' => 0,
                'mandatory_loss_count' => 0,
                'optimal_count' => 0,
                'overpriced_count' => 0,
                'too_cheap_count' => 0,
                'untracked_count' => 0,
                'suspicious_count' => 0,
                'profit_histogram' => [],
                'categories' => [],
                'top_gap_brands' => []
            ];
        }

        $realProfits = [];
        $nominalMargins = [];
        $gaps = [];
        $clampedCount = 0;
        $lossCount = 0;
        $mandatoryLossCount = 0;
        $optimalCount = 0;
        $overpricedCount = 0;
        $tooCheapCount = 0;
        $untrackedCount = 0;
        $suspiciousCount = 0;

        $categoryMap = [];
        $brandMap = [];

        // Histogram bin counts
        $binCounts = array_fill(0, count(self::$PROFIT_BINS), 0);

        foreach ($evaluatedItems as $item) {
            $rMargin = $item['real_profit_margin'];
            $nom = $item['nominal_margin'];
            $gap = $item['margin_gap'];

            if (!$item['is_suspicious']) {
                $realProfits[] = $rMargin;
                $nominalMargins[] = $nom;
                $gaps[] = $gap;
            } else {
                $suspiciousCount++;
            }

            if ($item['is_clamped_mrp']) $clampedCount++;
            if ($item['is_loss_making']) $lossCount++;
            if ($item['is_mandatory_loss']) $mandatoryLossCount++;

            $cKey = $item['competitor_status']['key'] ?? 'untracked';
            if ($cKey === 'mandatory_loss') {
                // already counted in mandatoryLossCount
            } elseif ($cKey === 'optimal') {
                $optimalCount++;
            } elseif ($cKey === 'overpriced') {
                $overpricedCount++;
            } elseif ($cKey === 'too_cheap') {
                $tooCheapCount++;
            } else {
                $untrackedCount++;
            }

            // Histogram calculation (ratio = rMargin / 100)
            $ratio = $rMargin / 100.0;
            foreach (self::$PROFIT_BINS as $idx => $b) {
                if ($ratio >= $b['min'] && $ratio < $b['max']) {
                    $binCounts[$idx]++;
                    break;
                }
            }

            // Category Aggregation
            $cat = $item['category'] ?: 'عمومی';
            if (!isset($categoryMap[$cat])) {
                $categoryMap[$cat] = ['count' => 0, 'real_profits' => [], 'sale_sum' => 0];
            }
            $categoryMap[$cat]['count']++;
            $categoryMap[$cat]['real_profits'][] = $rMargin;
            $categoryMap[$cat]['sale_sum'] += $item['sale_price'];

            // Brand Aggregation
            $br = $item['brand'] ?: 'سایر برندها';
            if (!isset($brandMap[$br])) {
                $brandMap[$br] = ['count' => 0, 'gaps' => [], 'real_profits' => [], 'nominal' => []];
            }
            $brandMap[$br]['count']++;
            $brandMap[$br]['gaps'][] = $gap;
            $brandMap[$br]['real_profits'][] = $rMargin;
            $brandMap[$br]['nominal'][] = $nom;
        }

        // Compute Averages
        $avgRealProfit = !empty($realProfits) ? (array_sum($realProfits) / count($realProfits)) : 0.0;
        $avgNominalMargin = !empty($nominalMargins) ? (array_sum($nominalMargins) / count($nominalMargins)) : 0.0;
        $avgMarginGap = !empty($gaps) ? (array_sum($gaps) / count($gaps)) : 0.0;

        // Build Histogram representation
        $histogram = [];
        $maxBinCount = max(1, ...$binCounts);
        foreach (self::$PROFIT_BINS as $idx => $b) {
            $cnt = $binCounts[$idx];
            $pct = $totalCount > 0 ? round(($cnt / $totalCount) * 100, 1) : 0;
            $histogram[] = [
                'label' => $b['label'],
                'count' => $cnt,
                'percent' => $pct,
                'height_ratio' => round(($cnt / $maxBinCount) * 100, 1),
                'color' => $b['color']
            ];
        }

        // Format Categories summary (Sorted by product count)
        $categories = [];
        foreach ($categoryMap as $catName => $cData) {
            $catAvg = count($cData['real_profits']) ? (array_sum($cData['real_profits']) / count($cData['real_profits'])) : 0;
            $categories[] = [
                'name' => $catName,
                'count' => $cData['count'],
                'avg_profit' => round($catAvg, 2),
                'avg_sale_price' => round($cData['sale_sum'] / max(1, $cData['count']))
            ];
        }
        usort($categories, fn($a, $b) => $b['count'] <=> $a['count']);

        // Format Top Gap Brands
        $topBrands = [];
        foreach ($brandMap as $brName => $bData) {
            if ($bData['count'] >= 3) {
                $bGap = array_sum($bData['gaps']) / count($bData['gaps']);
                $bReal = array_sum($bData['real_profits']) / count($bData['real_profits']);
                $bNom = array_sum($bData['nominal']) / count($bData['nominal']);
                $topBrands[] = [
                    'name' => $brName,
                    'count' => $bData['count'],
                    'avg_gap' => round($bGap, 2),
                    'avg_real_profit' => round($bReal, 2),
                    'avg_nominal_margin' => round($bNom, 2)
                ];
            }
        }
        usort($topBrands, fn($a, $b) => $b['avg_gap'] <=> $a['avg_gap']);

        return [
            'total_products' => $totalCount,
            'avg_real_profit' => round($avgRealProfit, 2),
            'avg_nominal_margin' => round($avgNominalMargin, 2),
            'avg_margin_gap' => round($avgMarginGap, 2),
            'clamped_mrp_count' => $clampedCount,
            'clamped_mrp_percent' => round(($clampedCount / max(1, $totalCount)) * 100, 1),
            'loss_making_count' => $lossCount,
            'loss_making_percent' => round(($lossCount / max(1, $totalCount)) * 100, 1),
            'mandatory_loss_count' => $mandatoryLossCount,
            'mandatory_loss_percent' => round(($mandatoryLossCount / max(1, $totalCount)) * 100, 1),
            'optimal_count' => $optimalCount,
            'overpriced_count' => $overpricedCount,
            'too_cheap_count' => $tooCheapCount,
            'untracked_count' => $untrackedCount,
            'suspicious_count' => $suspiciousCount,
            'profit_histogram' => $histogram,
            'categories' => array_slice($categories, 0, 12),
            'top_gap_brands' => array_slice($topBrands, 0, 10)
        ];
    }

    /**
     * Suggest optimal target price for a given product under MRP constraints,
     * enforcing the 2% to 6% lower competitive rule and detecting Mandatory Loss.
     *
     * @param array $product
     * @param float $targetDiscountPercent Target consumer discount if no competitor available (e.g. 3%)
     * @param float $desiredProfitPercent Target store profit (e.g. 15%)
     * @return array
     */
    public static function suggestOptimalPrice(array $product, float $targetDiscountPercent = 3.0, float $desiredProfitPercent = 15.0): array {
        $consumerPrice = (float)($product['ConsumerPrice'] ?? $product['consumer_price'] ?? 0);
        $rawBuyPrice = (float)($product['BuyPrice'] ?? $product['buy_price'] ?? 0);
        $buyPrice = $rawBuyPrice > 0 ? $rawBuyPrice : ($consumerPrice > 0 ? round($consumerPrice * 0.76) : 0);
        $taxFactor = 1.0 + (self::DEFAULT_TAX_RATE / 100.0);
        
        $chainRatio = (self::DEFAULT_LOGISTICS + self::DEFAULT_HOLDING + self::DEFAULT_HQ_COST) / 100.0;
        $coreCost = $buyPrice * (1.0 + $chainRatio);

        // Competitor price evaluation with extreme discount protection
        $rawSnappPrice = (float)($product['snapp_price'] ?? 0);
        $snappOrig = (float)($product['snapp_orig_price'] ?? 0);
        $snappDiscount = (float)($product['snapp_discount_percent'] ?? 0);
        if ($snappDiscount <= 0 && $snappOrig > 0 && $rawSnappPrice > 0 && $snappOrig > $rawSnappPrice) {
            $snappDiscount = (($snappOrig - $rawSnappPrice) / $snappOrig) * 100.0;
        }
        $effSnapp = ($snappDiscount >= self::EXCESSIVE_DISCOUNT_THRESHOLD && $rawSnappPrice > 0)
            ? ($consumerPrice > 0 ? $consumerPrice : ($snappOrig > 0 ? $snappOrig : $rawSnappPrice))
            : $rawSnappPrice;

        $rawOkalaPrice = (float)($product['okala_price'] ?? 0);
        $okalaOrig = (float)($product['okala_orig_price'] ?? 0);
        $okalaDiscount = (float)($product['okala_discount_percent'] ?? 0);
        if ($okalaDiscount <= 0 && $okalaOrig > 0 && $rawOkalaPrice > 0 && $okalaOrig > $rawOkalaPrice) {
            $okalaDiscount = (($okalaOrig - $rawOkalaPrice) / $okalaOrig) * 100.0;
        }
        $effOkala = ($okalaDiscount >= self::EXCESSIVE_DISCOUNT_THRESHOLD && $rawOkalaPrice > 0)
            ? ($consumerPrice > 0 ? $consumerPrice : ($okalaOrig > 0 ? $okalaOrig : $rawOkalaPrice))
            : $rawOkalaPrice;

        $validComp = array_filter([$effSnapp, $effOkala], fn($p) => $p > 0);
        $lowestComp = !empty($validComp) ? min($validComp) : 0.0;

        // Competitive target pricing (2% to 6% lower)
        $targetMin = 0.0;
        $targetMax = 0.0;
        $competitivePrice = 0.0;

        if ($lowestComp > 0) {
            $targetMin = round($lowestComp * (1.0 - (self::TARGET_DISCOUNT_MAX / 100.0)));
            $targetMax = round($lowestComp * (1.0 - (self::TARGET_DISCOUNT_MIN / 100.0)));
            // Recommended target is 4% cheaper (in the middle of the 2% to 6% bracket)
            $competitivePrice = round($lowestComp * (1.0 - 0.04));
        }

        // Store formula price (cost + desired profit + tax)
        $profitFormulaPrice = $coreCost * (1.0 + ($desiredProfitPercent / 100.0)) * $taxFactor;

        // Detect Mandatory Loss: cost exceeds competitive price ceiling
        $isMandatoryLoss = false;
        if ($lowestComp > 0 && $targetMax > 0) {
            $isMandatoryLoss = ($buyPrice > $targetMax || $coreCost > ($targetMax / $taxFactor));
        }

        // Selected suggested price prioritizes competitive pricing if competitors exist
        if ($lowestComp > 0) {
            $suggested = $competitivePrice;
        } else {
            $maxDiscountedPrice = $consumerPrice > 0 ? ($consumerPrice * (1.0 - ($targetDiscountPercent / 100.0))) : $profitFormulaPrice;
            $suggested = ($consumerPrice > 0) ? min($profitFormulaPrice, $maxDiscountedPrice) : $profitFormulaPrice;
        }

        // Ensure price does not breach Consumer Price (MRP)
        if ($consumerPrice > 0 && $suggested > $consumerPrice) {
            $suggested = $consumerPrice;
        }

        $suggested = round($suggested / 100) * 100; // Round to nearest 100 Toman

        $realMarginAtSuggested = ($coreCost > 0) 
            ? ((($suggested / $taxFactor) - $coreCost) / $coreCost) * 100.0 
            : 0.0;

        return [
            'suggested_price'       => $suggested,
            'core_cost'             => round($coreCost),
            'buy_price'             => round($buyPrice),
            'lowest_competitor'     => $lowestComp > 0 ? $lowestComp : null,
            'target_price_min'      => $targetMin > 0 ? $targetMin : null,
            'target_price_max'      => $targetMax > 0 ? $targetMax : null,
            'is_mandatory_loss'     => $isMandatoryLoss,
            'real_profit_margin'    => round($realMarginAtSuggested, 2),
            'discount_from_mrp'     => ($consumerPrice > 0) ? round((($consumerPrice - $suggested) / $consumerPrice) * 100, 1) : 0,
            'discount_from_lowest'  => ($lowestComp > 0) ? round((($lowestComp - $suggested) / $lowestComp) * 100, 1) : 0,
            'is_constrained_by_mrp' => ($consumerPrice > 0 && $suggested >= $consumerPrice)
        ];
    }
}
