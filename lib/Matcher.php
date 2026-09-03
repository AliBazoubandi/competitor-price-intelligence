<?php
declare(strict_types=1);

require_once __DIR__ . '/TokenSetRatio.php';

/**
 * Multi-Criteria Intelligent Product Matching & Scoring Engine
 */
class Matcher
{
    /**
     * Scoring Weights requested by user:
     * - Text Similarity: 60%
     * - Brand Match: 25%
     * - Quantity / Volume / Mass: 10%
     * - Pack Size / Count: 5%
     */
    public const WEIGHT_TEXT     = 0.60;
    public const WEIGHT_BRAND    = 0.25;
    public const WEIGHT_QUANTITY = 0.10;
    public const WEIGHT_PACK     = 0.05;

    public const THRESHOLD_MATCHED = 90.0;
    public const THRESHOLD_REVIEW  = 60.0;
    public const HARD_CAP_BRAND_MISMATCH = 45.0;

    /**
     * Canonical Brand Dictionary & Aliases
     */
    private const BRANDS = [
        'بهار'       => ['بهار', 'الماس بهار', 'روغن بهار', 'بهار الماس'],
        'کاله'       => ['کاله', 'سون کاله', 'ماست سون', 'پمینا', 'چوپان', 'کاله پرو'],
        'میهن'       => ['میهن', 'میرکس', 'هایلی', 'پاندا'],
        'روژین'      => ['روژین', 'روژین تاک'],
        'پریل'       => ['پریل', 'pril'],
        'پرسیل'      => ['پرسیل', 'persil'],
        'اکتیو'      => ['اکتیو', 'active'],
        'شیلتون'     => ['شیلتون', 'shilton'],
        'گلستان'     => ['گلستان', 'golestan', 'هاتی کارا'],
        'پگاه'       => ['پگاه', 'pegah'],
        'زر ماکارون' => ['زر ماکارون', 'زر', 'zar macaron', 'زرماکارون'],
        'اویلا'      => ['اویلا', 'oila'],
        'فامیلا'     => ['فامیلا', 'famila'],
        'طبیعت'      => ['طبیعت', 'tabiat'],
        'سن‌ایچ'     => ['سن ایچ', 'سن‌ایچ', 'سن ایچ', 'sunich'],
        'دامداران'   => ['دامداران', 'damdaran'],
        'هراز'       => ['هراز', 'haraz'],
        'پاک'        => ['پاک', 'pak'],
        'کوکاکولا'   => ['کوکاکولا', 'کوکا کولا', 'coca cola', 'cocacola', 'کوکا'],
        'پپسی'       => ['پپسی', 'pepsi'],
        'پاپیا'      => ['پاپیا', 'papia'],
        'سافتلن'     => ['سافتلن', 'softlan'],
        'شیرین عسل'  => ['شیرین عسل', 'shirin asal'],
        'شانا'       => ['شانا', 'shana'],
        'باربیکن'    => ['باربیکن', 'barbican'],
        'دریان دشت'  => ['دریان دشت'],
        'سمن'        => ['سمن'],
        'توسکا'      => ['توسکا'],
        'تبرک'       => ['تبرک', 'tabarok'],
        'یک و یک'    => ['یک و یک', '1&1', '۱ و ۱', 'یک و۱'],
        'مهیار'      => ['مهیار'],
        'مهرام'      => ['مهرام', 'mahram'],
        'دلپذیر'     => ['دلپذیر', 'delpazir'],
        'تک ماکارون' => ['تک ماکارون', 'تک', 'tak macaron'],
        'مکنزی'      => ['مکنزی', 'mckenzy'],
        'چای دوغزال' => ['دوغزال', 'دو غزال'],
        'احمد'       => ['چای احمد', 'احمد'],
        'محمود'      => ['چای محمود', 'محمود'],
        'دنت'        => ['دنت', 'danette'],
        'صباح'       => ['صباح', 'sabah'],
        'رامک'       => ['رامک', 'ramak'],
        'عالیس'      => ['عالیس', 'alis'],
        'داماش'      => ['داماش', 'damash'],
        'تاژ'        => ['تاژ', 'tage'],
        'صحت'        => ['صحت', 'sehat'],
        'شامپو شبنم'  => ['شبنم', 'shabnam'],
        'مای'        => ['مای', 'my'],
        'تنو'        => ['تنو', 'teno'],
    ];

    /**
     * Packaging and generic noise words to strip
     */
    private const PACKAGING_NOISE = [
        'پت', 'پت دار', 'کارتنی', 'دبه', 'دبه ای', 'bl', 'پاکتی', 'تتراپک', 'تترا پک', 
        'قوطی', 'قوطی کلیددار', 'آسان بازشو', 'کلیددار', 'شیشه', 'شیشه ای', 'شیشه ای بلند',
        'بطری', 'سلفون', 'سلفونی', 'وکیوم', 'دستی', 'اتوماتیک', 'متالایزی', 'سوپر', 'ویژه'
    ];

    /**
     * Clean and normalize Persian product titles
     *
     * @param string $name
     * @return string
     */
    public static function cleanProductName(string $name): string
    {
        // 1. Character Unifications
        $find = ['ي', 'ك', 'ة', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '٠', "\xE2\x80\x8C", '‌'];
        $replace = ['ی', 'ک', 'ه', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', ' ', ' '];
        $cleaned = str_replace($find, $replace, $name);

        // 2. Normalize decimal points (e.g. 1/5 -> 1.5)
        $cleaned = preg_replace('/(\d+)\/(\d+)/', '$1.$2', $cleaned);

        // 3. Normalize unit suffixes (گرمی -> گرم, لیتری -> لیتر, کیلویی -> کیلو)
        $cleaned = preg_replace('/(\d+(?:\.\d+)?)\s*گرمی\b/u', '$1 گرم', $cleaned);
        $cleaned = preg_replace('/(\d+(?:\.\d+)?)\s*لیتری\b/u', '$1 لیتر', $cleaned);
        $cleaned = preg_replace('/(\d+(?:\.\d+)?)\s*کیلویی\b/u', '$1 کیلو', $cleaned);
        $cleaned = preg_replace('/(\d+(?:\.\d+)?)\s*کیلوگرمی\b/u', '$1 کیلوگرم', $cleaned);
        $cleaned = preg_replace('/(\d+(?:\.\d+)?)\s*میلی\s*لیتری\b/u', '$1 میلی لیتر', $cleaned);

        // 4. Spacing around units
        $cleaned = preg_replace('/(\d+(?:\.\d+)?)\s*(گرم|کیلوگرم|کیلو|میلی\s*لیتر|لیتر|سی\s*سی|عددی|تایی|عدد)/u', '$1 $2', $cleaned);

        // 5. Strip packaging noise words
        foreach (self::PACKAGING_NOISE as $noise) {
            $cleaned = preg_replace('/\b' . preg_quote($noise, '/') . '\b/ui', ' ', $cleaned);
        }

        // 6. Remove symbols and compress spaces
        $cleaned = preg_replace('/[^\p{L}\p{N}\.]+/u', ' ', (string) $cleaned);
        return trim((string) preg_replace('/\s+/u', ' ', (string) $cleaned));
    }

    /**
     * Generate an optimized search query for competitor search engines from raw ERP title
     *
     * @param string $rawName
     * @param string|null $brand
     * @return string
     */
    public static function generateSearchQuery(string $rawName, ?string $brand = null): string
    {
        $cleaned = self::cleanProductName($rawName);
        // Strip wholesale pack descriptors like "12 عددی", "24 عددی" for single consumer search
        $cleaned = preg_replace('/\b\d+\s*(?:عددی|تایی)\b/u', ' ', $cleaned);
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', (string) $cleaned));

        $detectedBrand = self::extractBrand($rawName, $brand);

        // If brand is detected and not already at start of query, prioritize it
        if ($detectedBrand !== null && !str_starts_with($cleaned, $detectedBrand)) {
            return "{$detectedBrand} {$cleaned}";
        }

        return $cleaned;
    }

    /**
     * Extract canonical brand from product name
     *
     * @param string $name
     * @param string|null $hintBrand Optional known brand from ERP
     * @return string|null
     */
    public static function extractBrand(string $name, ?string $hintBrand = null): ?string
    {
        $clean = self::cleanProductName($name);

        if ($hintBrand !== null && $hintBrand !== '' && $hintBrand !== '—') {
            $cleanHint = self::cleanProductName($hintBrand);
            foreach (self::BRANDS as $canonical => $aliases) {
                if ($cleanHint === $canonical || in_array($cleanHint, $aliases, true)) {
                    return $canonical;
                }
            }
            return $hintBrand;
        }

        foreach (self::BRANDS as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (preg_match('/\b' . preg_quote($alias, '/') . '\b/ui', $clean)) {
                    return $canonical;
                }
            }
        }

        return null;
    }

    /**
     * Extract mass, volume, and pack count
     *
     * @param string $name
     * @return array{mass_g: float|null, volume_ml: float|null, pack_size: int|null}
     */
    public static function extractQuantities(string $name): array
    {
        $clean = self::cleanProductName($name);

        $massG = null;
        $volumeMl = null;
        $packSize = null;

        // 1. Extract Mass: گرم / کیلوگرم / کیلو
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:کیلوگرم|کیلو)\b/u', $clean, $m)) {
            $massG = ((float) $m[1]) * 1000.0;
        } elseif (preg_match('/(\d+(?:\.\d+)?)\s*گرم\b/u', $clean, $m)) {
            $massG = (float) $m[1];
        }

        // 2. Extract Volume: لیتر / میلی لیتر / سی سی
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:میلی\s*لیتر|سی\s*سی)\b/u', $clean, $m)) {
            $volumeMl = (float) $m[1];
        } elseif (preg_match('/(\d+(?:\.\d+)?)\s*لیتر\b/u', $clean, $m)) {
            $volumeMl = ((float) $m[1]) * 1000.0;
        }

        // 3. Extract Pack Size: X عددی / بسته X عددی / X تایی
        if (preg_match('/(?:بسته\s*)?(\d+)\s*(?:عددی|تایی|عدد)\b/u', $clean, $m)) {
            $packSize = (int) $m[1];
        }

        return [
            'mass_g'    => $massG,
            'volume_ml' => $volumeMl,
            'pack_size' => $packSize,
        ];
    }

    /**
     * Compute full score breakdown between query product and competitor candidate
     *
     * @param string $queryTitle Internal product title
     * @param string $candidateTitle Competitor product title
     * @param string|null $queryBrand Optional known brand from ERP
     * @return array<string, mixed> Score breakdown and status
     */
    public static function scoreMatch(string $queryTitle, string $candidateTitle, ?string $queryBrand = null): array
    {
        $cleanQuery = self::cleanProductName($queryTitle);
        $cleanCandidate = self::cleanProductName($candidateTitle);

        // 1. Text Similarity Score (0 - 100)
        $textScore = TokenSetRatio::calculate($cleanQuery, $cleanCandidate);

        // 2. Brand Extraction & Matching (0 - 100)
        $b1 = self::extractBrand($queryTitle, $queryBrand);
        $b2 = self::extractBrand($candidateTitle);

        $brandScore = 50.0; // Neutral if neither has a brand detected
        $brandMismatchConflict = false;

        if ($b1 !== null && $b2 !== null) {
            if ($b1 === $b2) {
                $brandScore = 100.0;
            } else {
                $brandScore = 0.0;
                $brandMismatchConflict = true;
            }
        } elseif ($b1 !== null || $b2 !== null) {
            // One has a brand, other doesn't
            $brandScore = 35.0;
        }

        // 3. Quantity / Volume / Mass Matching (0 - 100)
        $q1 = self::extractQuantities($queryTitle);
        $q2 = self::extractQuantities($candidateTitle);

        $quantityScore = 60.0; // Neutral default

        // Compare Mass
        if ($q1['mass_g'] !== null && $q2['mass_g'] !== null) {
            $diff = abs($q1['mass_g'] - $q2['mass_g']);
            $maxVal = max($q1['mass_g'], $q2['mass_g']);
            $pctDiff = $maxVal > 0 ? ($diff / $maxVal) : 0;
            $quantityScore = max(0.0, (1.0 - $pctDiff) * 100.0);
        }
        // Compare Volume
        elseif ($q1['volume_ml'] !== null && $q2['volume_ml'] !== null) {
            $diff = abs($q1['volume_ml'] - $q2['volume_ml']);
            $maxVal = max($q1['volume_ml'], $q2['volume_ml']);
            $pctDiff = $maxVal > 0 ? ($diff / $maxVal) : 0;
            $quantityScore = max(0.0, (1.0 - $pctDiff) * 100.0);
        }
        // Cross-compare mass & volume (e.g. 1000g vs 1000ml)
        elseif ($q1['mass_g'] !== null && $q2['volume_ml'] !== null) {
            $diff = abs($q1['mass_g'] - $q2['volume_ml']);
            $maxVal = max($q1['mass_g'], $q2['volume_ml']);
            $pctDiff = $maxVal > 0 ? ($diff / $maxVal) : 0;
            $quantityScore = max(0.0, (1.0 - $pctDiff) * 85.0);
        } elseif ($q1['volume_ml'] !== null && $q2['mass_g'] !== null) {
            $diff = abs($q1['volume_ml'] - $q2['mass_g']);
            $maxVal = max($q1['volume_ml'], $q2['mass_g']);
            $pctDiff = $maxVal > 0 ? ($diff / $maxVal) : 0;
            $quantityScore = max(0.0, (1.0 - $pctDiff) * 85.0);
        }

        // 4. Pack Size / Count Matching (0 - 100)
        $packScore = 100.0;
        $p1 = $q1['pack_size'] ?? 1;
        $p2 = $q2['pack_size'] ?? 1;

        if ($p1 !== $p2) {
            $diffP = abs($p1 - $p2);
            $packScore = max(0.0, 100.0 - ($diffP * 40.0));
        }

        // 5. Composite Weighted Score:
        // (60% Text) + (25% Brand) + (10% Quantity) + (5% Pack)
        $rawComposite = (self::WEIGHT_TEXT     * $textScore)
                      + (self::WEIGHT_BRAND    * $brandScore)
                      + (self::WEIGHT_QUANTITY * $quantityScore)
                      + (self::WEIGHT_PACK     * $packScore);

        $finalComposite = round($rawComposite, 1);
        $hardCapApplied = false;

        // Hard-Cap Constraint: If brand mismatch conflict exists, cap at max 45.0%
        if ($brandMismatchConflict) {
            if ($finalComposite > self::HARD_CAP_BRAND_MISMATCH) {
                $finalComposite = self::HARD_CAP_BRAND_MISMATCH;
                $hardCapApplied = true;
            }
        }

        // Determine Status
        if ($finalComposite >= self::THRESHOLD_MATCHED) {
            $status = 'Matched';
            $statusFa = 'تطبیق بالا';
        } elseif ($finalComposite >= self::THRESHOLD_REVIEW) {
            $status = 'Review Required';
            $statusFa = 'نیازمند بررسی';
        } else {
            $status = 'Not Found';
            $statusFa = 'عدم تطبیق';
        }

        return [
            'final_score'       => $finalComposite,
            'status'            => $status,
            'status_fa'         => $statusFa,
            'hard_cap_applied'  => $hardCapApplied,
            'breakdown' => [
                'text_score'     => round($textScore, 1),
                'text_weight'    => (int) (self::WEIGHT_TEXT * 100),
                'brand_score'    => round($brandScore, 1),
                'brand_weight'   => (int) (self::WEIGHT_BRAND * 100),
                'brand_query'    => $b1,
                'brand_candidate'=> $b2,
                'quantity_score' => round($quantityScore, 1),
                'quantity_weight'=> (int) (self::WEIGHT_QUANTITY * 100),
                'pack_score'     => round($packScore, 1),
                'pack_weight'    => (int) (self::WEIGHT_PACK * 100),
            ]
        ];
    }

    /**
     * Evaluate and rank a list of competitor candidate products against a query product
     *
     * @param array<string, mixed> $queryProduct Must contain 'product_name' and optionally 'brand_name'
     * @param array<int, array<string, mixed>> $candidates List of normalized competitor items
     * @return array<int, array<string, mixed>> Candidates sorted descending by match score
     */
    public static function evaluateCandidates(array $queryProduct, array $candidates): array
    {
        $queryTitle = (string) ($queryProduct['product_name'] ?? '');
        $queryBrand = (string) ($queryProduct['brand_name'] ?? '');

        $scored = [];
        foreach ($candidates as $cand) {
            $candidateTitle = (string) ($cand['title'] ?? '');
            $matchResult = self::scoreMatch($queryTitle, $candidateTitle, $queryBrand);

            $cand['match_score']       = $matchResult['final_score'];
            $cand['match_status']      = $matchResult['status'];
            $cand['match_status_fa']   = $matchResult['status_fa'];
            $cand['hard_cap_applied']  = $matchResult['hard_cap_applied'];
            $cand['score_breakdown']   = $matchResult['breakdown'];

            $scored[] = $cand;
        }

        // Sort descending by match score
        usort($scored, fn($a, $b) => $b['match_score'] <=> $a['match_score']);

        return $scored;
    }
}
