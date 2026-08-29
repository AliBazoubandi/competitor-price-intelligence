<?php
declare(strict_types=1);

/**
 * Pure PHP rapidfuzz-compatible TokenSetRatio string similarity algorithm
 */
class TokenSetRatio
{
    /**
     * Calculate token_set_ratio between two strings (0.0 - 100.0)
     *
     * @param string $s1
     * @param string $s2
     * @return float Score from 0.0 to 100.0
     */
    public static function calculate(string $s1, string $s2): float
    {
        $tokens1 = self::tokenize($s1);
        $tokens2 = self::tokenize($s2);

        if (empty($tokens1) || empty($tokens2)) {
            return 0.0;
        }

        // Exact match check
        if ($tokens1 === $tokens2) {
            return 100.0;
        }

        // Token sets
        $set1 = array_unique($tokens1);
        $set2 = array_unique($tokens2);

        // Intersection and Differences
        $intersection = array_values(array_intersect($set1, $set2));
        $diff1 = array_values(array_diff($set1, $set2));
        $diff2 = array_values(array_diff($set2, $set1));

        sort($intersection);
        sort($diff1);
        sort($diff2);

        $strI  = implode(' ', $intersection);
        $strD1 = implode(' ', $diff1);
        $strD2 = implode(' ', $diff2);

        $t0 = trim($strI);
        $t1 = trim($strI . ' ' . $strD1);
        $t2 = trim($strI . ' ' . $strD2);

        if ($t0 === '') {
            return self::ratio($t1, $t2);
        }

        $scores = [
            self::ratio($t0, $t1),
            self::ratio($t0, $t2),
            self::ratio($t1, $t2),
        ];

        return (float) max($scores);
    }

    /**
     * Compute normalized similarity ratio between two strings using LCS
     *
     * @param string $a
     * @param string $b
     * @return float Score from 0.0 to 100.0
     */
    public static function ratio(string $a, string $b): float
    {
        $lenA = mb_strlen($a);
        $lenB = mb_strlen($b);

        if ($lenA === 0 && $lenB === 0) {
            return 100.0;
        }
        if ($lenA === 0 || $lenB === 0) {
            return 0.0;
        }
        if ($a === $b) {
            return 100.0;
        }

        $lcs = self::lcsLength($a, $b);
        return round((2.0 * $lcs / ($lenA + $lenB)) * 100.0, 2);
    }

    /**
     * Calculate Longest Common Subsequence (LCS) length for multibyte strings
     */
    private static function lcsLength(string $s1, string $s2): int
    {
        $chars1 = mb_str_split($s1);
        $chars2 = mb_str_split($s2);
        $m = count($chars1);
        $n = count($chars2);

        $dp = array_fill(0, $m + 1, array_fill(0, $n + 1, 0));

        for ($i = 1; $i <= $m; $i++) {
            for ($j = 1; $j <= $n; $j++) {
                if ($chars1[$i - 1] === $chars2[$j - 1]) {
                    $dp[$i][$j] = $dp[$i - 1][$j - 1] + 1;
                } else {
                    $dp[$i][$j] = max($dp[$i - 1][$j], $dp[$i][$j - 1]);
                }
            }
        }

        return $dp[$m][$n];
    }

    /**
     * Tokenize string into clean array of words
     *
     * @param string $str
     * @return array<string>
     */
    public static function tokenize(string $str): array
    {
        $cleaned = mb_strtolower($str);
        // Replace punctuation and special characters with spaces
        $cleaned = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $cleaned);
        $tokens = preg_split('/\s+/u', trim((string) $cleaned));

        return array_values(array_filter($tokens, fn($t) => $t !== ''));
    }
}
