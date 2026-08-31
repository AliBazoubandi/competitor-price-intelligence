<?php
/**
 * Price & Margin Intelligence Analyzer
 * Core analytics, Real Net Margin calculation, Competitor variance tracking, and KPI aggregations.
 */

class PriceAnalyzer {

    // Default financial parameters (matching FMCG retail standards)
    const DEFAULT_TAX_RATE = 10.0;     // 10% Value-Added Tax (مالیات بر ارزش افزوده)
    const DEFAULT_LOGISTICS = 1.5;     // 1.5% Distribution & Transport (هزینه حمل و ارسال)
    const DEFAULT_HOLDING = 4.5;       // 4.5% Warehouse & Holding Cost (هزینه ماندگاری و انبارداری)
    const DEFAULT_HQ_COST = 3.0;       // 3.0% Headquarters overhead (هزینه ستاد و عملیات)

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
     * @return array Enriched item with metrics, costs, margins, competitor variance, and alert flags
     */
    public static function evaluateItem(array $product, ?array $competitorPrices = null, array $options = []): array {
        $code = (string)($product['GoodsCode'] ?? $product['my_product_code'] ?? $product['code'] ?? '');
        $name = (string)($product['GoodsName'] ?? $product['name'] ?? '');
        $brand = (string)($product['Brand'] ?? $product['brand'] ?? 'عمومی');
        $category = (string)($product['Category'] ?? $product['category'] ?? 'عمومی');
        $barcode = (string)($product['Barcode'] ?? $product['barcode'] ?? '');

        $salePrice = (float)($product['SalePrice'] ?? $product['price'] ?? 0);
        $consumerPrice = (float)($product['ConsumerPrice'] ?? $product['consumer_price'] ?? 0);
        
        // Buy / Supply price fallback estimation (if ERP provides BuyPrice or estimated ~80% of consumer price)
        $buyPrice = isset($product['BuyPrice']) && (float)$product['BuyPrice'] > 0 
            ? (float)$product['BuyPrice'] 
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

        // Status / Alert Flags
        $isClampedToMrp = ($consumerPrice > 0 && $salePrice >= ($consumerPrice - 100));
        $isLossMaking = ($realProfitMargin < 0.0);
        $isSuspicious = ($consumerPrice > 0 && $buyPrice > $consumerPrice) || ($salePrice <= 0) || ($consumerPrice <= 0);
        $isHighGap = ($marginGap >= 10.0);

        // Competitor Price Analysis
        $snappPrice = (float)($competitorPrices['snapp'] ?? $product['snapp_price'] ?? 0);
        $okalaPrice = (float)($competitorPrices['okala'] ?? $product['okala_price'] ?? 0);

        $snappVariance = ($snappPrice > 0) ? (($salePrice - $snappPrice) / $snappPrice) * 100.0 : null;
        $okalaVariance = ($okalaPrice > 0) ? (($salePrice - $okalaPrice) / $okalaPrice) * 100.0 : null;

        // Classification vs Competitors
        $compStatus = self::classifyCompetitorPosition($salePrice, $snappPrice, $okalaPrice);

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
            'is_suspicious' => $isSuspicious,
            'is_high_gap' => $isHighGap,
            'snapp_price' => $snappPrice > 0 ? $snappPrice : null,
            'okala_price' => $okalaPrice > 0 ? $okalaPrice : null,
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
     * Classify competitive positioning vs competitors.
     */
    public static function classifyCompetitorPosition(float $ourPrice, float $snappPrice, float $okalaPrice): array {
        $validCompPrices = array_filter([$snappPrice, $okalaPrice], fn($p) => $p > 0);
        if (empty($validCompPrices)) {
            return ['key' => 'untracked', 'label' => 'بدون قیمت رقیب', 'badge_class' => 'badge-muted'];
        }

        $minComp = min($validCompPrices);
        $diffPercent = (($ourPrice - $minComp) / $minComp) * 100.0;

        if ($diffPercent > 2.0) {
            return [
                'key' => 'overpriced',
                'label' => sprintf('گران‌تر از رقبا (+%.1f٪)', $diffPercent),
                'badge_class' => 'badge-coral',
                'diff_percent' => round($diffPercent, 1)
            ];
        } elseif ($diffPercent < -2.0) {
            return [
                'key' => 'underpriced',
                'label' => sprintf('ارزان‌تر / رقابتی (%.1f٪)', $diffPercent),
                'badge_class' => 'badge-emerald',
                'diff_percent' => round($diffPercent, 1)
            ];
        } else {
            return [
                'key' => 'parity',
                'label' => 'هم‌قیمت با رقبا',
                'badge_class' => 'badge-amber',
                'diff_percent' => round($diffPercent, 1)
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
                'overpriced_count' => 0,
                'underpriced_count' => 0,
                'parity_count' => 0,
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
        $overpricedCount = 0;
        $underpricedCount = 0;
        $parityCount = 0;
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

            $cKey = $item['competitor_status']['key'] ?? 'untracked';
            if ($cKey === 'overpriced') $overpricedCount++;
            elseif ($cKey === 'underpriced') $underpricedCount++;
            elseif ($cKey === 'parity') $parityCount++;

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
            'overpriced_count' => $overpricedCount,
            'underpriced_count' => $underpricedCount,
            'parity_count' => $parityCount,
            'suspicious_count' => $suspiciousCount,
            'profit_histogram' => $histogram,
            'categories' => array_slice($categories, 0, 12),
            'top_gap_brands' => array_slice($topBrands, 0, 10)
        ];
    }

    /**
     * Suggest optimal target price for a given product under MRP constraints.
     *
     * @param array $product
     * @param float $targetDiscountPercent Target consumer discount (e.g. 5% off MRP)
     * @param float $desiredProfitPercent Target store profit (e.g. 15%)
     * @return array
     */
    public static function suggestOptimalPrice(array $product, float $targetDiscountPercent = 3.0, float $desiredProfitPercent = 15.0): array {
        $consumerPrice = (float)($product['ConsumerPrice'] ?? $product['consumer_price'] ?? 0);
        $buyPrice = (float)($product['BuyPrice'] ?? ($consumerPrice * 0.76));
        $taxFactor = 1.0 + (self::DEFAULT_TAX_RATE / 100.0);
        
        $chainRatio = (self::DEFAULT_LOGISTICS + self::DEFAULT_HOLDING + self::DEFAULT_HQ_COST) / 100.0;
        $coreCost = $buyPrice * (1.0 + $chainRatio);

        // Price suggested by desired profit margin formula
        $formulaPrice = $coreCost * (1.0 + ($desiredProfitPercent / 100.0)) * $taxFactor;

        // Maximum allowable price according to target discount from consumer price
        $maxDiscountedPrice = $consumerPrice > 0 ? ($consumerPrice * (1.0 - ($targetDiscountPercent / 100.0))) : $formulaPrice;

        // Final suggested price is bounded by MRP ceiling
        $suggestedPrice = ($consumerPrice > 0) ? min($formulaPrice, $maxDiscountedPrice) : $formulaPrice;
        $suggestedPrice = round($suggestedPrice / 100) * 100; // Round to nearest 100 Toman

        $realMarginAtSuggested = ($coreCost > 0) ? ((($suggestedPrice / $taxFactor) - $coreCost) / $coreCost) * 100.0 : 0.0;

        return [
            'suggested_price' => $suggestedPrice,
            'core_cost' => round($coreCost),
            'real_profit_margin' => round($realMarginAtSuggested, 2),
            'discount_from_mrp' => ($consumerPrice > 0) ? round((($consumerPrice - $suggestedPrice) / $consumerPrice) * 100, 1) : 0,
            'is_constrained_by_mrp' => ($suggestedPrice < $formulaPrice)
        ];
    }
}
