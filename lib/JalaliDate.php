<?php
declare(strict_types=1);

/**
 * JalaliDate: High-performance, zero-dependency Persian/Shamsi (Jalali) Date Converter and Formatter
 * Accurately handles astronomical leap years and formatting for Persian RTL applications.
 */
class JalaliDate
{
    /**
     * Persian month names
     * @var array<int, string>
     */
    public static array $persianMonths = [
        1  => 'فروردین',
        2  => 'اردیبهشت',
        3  => 'خرداد',
        4  => 'تیر',
        5  => 'مرداد',
        6  => 'شهریور',
        7  => 'مهر',
        8  => 'آبان',
        9  => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند',
    ];

    /**
     * Persian weekday names (0 = Sunday to 6 = Saturday)
     * @var array<int, string>
     */
    public static array $persianDays = [
        0 => 'یکشنبه',
        1 => 'دوشنبه',
        2 => 'سه‌شنبه',
        3 => 'چهارشنبه',
        4 => 'پنج‌شنبه',
        5 => 'جمعه',
        6 => 'شنبه',
    ];

    /**
     * Persian digits array
     * @var array<int, string>
     */
    public static array $persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    /**
     * Convert Gregorian date (year, month, day) to Jalali (year, month, day)
     *
     * @param int $gy Gregorian year
     * @param int $gm Gregorian month (1-12)
     * @param int $gd Gregorian day (1-31)
     * @return array{0: int, 1: int, 2: int} [jy, jm, jd]
     */
    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        if ($gy > 1600) {
            $jy = 979;
            $gy -= 1600;
        } else {
            $jy = 0;
            $gy -= 621;
        }

        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = (365 * $gy)
            + (int)(($gy2 + 3) / 4)
            - (int)(($gy2 + 99) / 100)
            + (int)(($gy2 + 399) / 400)
            - 80
            + $gd
            + $g_d_m[$gm - 1];

        $jy += 33 * (int)($days / 12053);
        $days %= 12053;

        $jy += 4 * (int)($days / 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += (int)(($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
        $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));

        return [$jy, $jm, $jd];
    }

    /**
     * Convert Jalali date (year, month, day) to Gregorian (year, month, day)
     *
     * @param int $jy Jalali year
     * @param int $jm Jalali month (1-12)
     * @param int $jd Jalali day (1-31)
     * @return array{0: int, 1: int, 2: int} [gy, gm, gd]
     */
    public static function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        if ($jy > 979) {
            $gy = 1600;
            $jy -= 979;
        } else {
            $gy = 621;
        }

        $days = (365 * $jy)
            + ((int)($jy / 33) * 8)
            + (int)((($jy % 33) + 3) / 4)
            + 78
            + $jd
            + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);

        $gy += 400 * (int)($days / 146097);
        $days %= 146097;

        if ($days > 36524) {
            $gy += 100 * (int)(--$days / 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }

        $gy += 4 * (int)($days / 1461);
        $days %= 1461;

        if ($days > 365) {
            $gy += (int)(($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        $sal_a = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        for ($gm = 0; $gm < 13 && $days >= $sal_a[$gm]; $gm++) {
            $days -= $sal_a[$gm];
        }
        $gd = $days + 1;

        return [$gy, $gm, $gd];
    }

    /**
     * Convert English digits to Persian digits
     */
    public static function toPersianDigits(string $str): string
    {
        return str_replace(range(0, 9), self::$persianDigits, $str);
    }

    /**
     * Convert Persian/Arabic digits to English digits
     */
    public static function toEnglishDigits(string $str): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = range(0, 9);
        $str = str_replace($persian, $english, $str);
        return str_replace($arabic, $english, $str);
    }

    /**
     * Format a datetime string, unix timestamp, or DateTime object into Jalali/Shamsi
     *
     * Supported format characters:
     * - Y: 4-digit Jalali year (e.g. 1405)
     * - y: 2-digit Jalali year (e.g. 05)
     * - m: 2-digit Jalali month (01-12)
     * - n: Jalali month without leading zeros (1-12)
     * - d: 2-digit Jalali day (01-31)
     * - j: Jalali day without leading zeros (1-31)
     * - F: Persian month name (e.g. شهریور)
     * - l: Persian weekday name (e.g. شنبه)
     * - H: 2-digit 24-hour format (00-23)
     * - i: 2-digit minutes (00-59)
     * - s: 2-digit seconds (00-59)
     *
     * @param string|int|\DateTimeInterface|null $datetime
     * @param string $format
     * @param bool $persianDigits If true, convert digits to ۰-۹
     * @return string Formatted Jalali date string
     */
    public static function format($datetime, string $format = 'Y/m/d H:i', bool $persianDigits = true): string
    {
        if (empty($datetime)) {
            return '—';
        }

        if ($datetime instanceof \DateTimeInterface) {
            $timestamp = $datetime->getTimestamp();
        } elseif (is_numeric($datetime)) {
            $timestamp = (int)$datetime;
        } else {
            $cleanStr = trim((string)$datetime);

            // If input is already in Solar/Jalali format (e.g. from ERP: 1403/05/10 or 1405/06/14 10:20)
            if (preg_match('/^(13|14)\d{2}[\/\-]/', $cleanStr)) {
                return $persianDigits ? self::toPersianDigits($cleanStr) : $cleanStr;
            }

            $timestamp = strtotime($cleanStr);
            if ($timestamp === false) {
                return $cleanStr;
            }
        }

        $gy = (int)date('Y', $timestamp);
        $gm = (int)date('n', $timestamp);
        $gd = (int)date('j', $timestamp);
        $w  = (int)date('w', $timestamp); // 0 = Sunday, 6 = Saturday

        $hour = date('H', $timestamp);
        $min  = date('i', $timestamp);
        $sec  = date('s', $timestamp);

        [$jy, $jm, $jd] = self::gregorianToJalali($gy, $gm, $gd);

        $jmPad = str_pad((string)$jm, 2, '0', STR_PAD_LEFT);
        $jdPad = str_pad((string)$jd, 2, '0', STR_PAD_LEFT);

        $result = strtr($format, [
            'Y' => (string)$jy,
            'y' => substr((string)$jy, 2),
            'm' => $jmPad,
            'n' => (string)$jm,
            'd' => $jdPad,
            'j' => (string)$jd,
            'F' => self::$persianMonths[$jm] ?? '',
            'l' => self::$persianDays[$w] ?? '',
            'H' => $hour,
            'i' => $min,
            's' => $sec,
        ]);

        return $persianDigits ? self::toPersianDigits($result) : $result;
    }

    /**
     * Get current datetime in formatted Jalali
     */
    public static function now(string $format = 'Y/m/d H:i', bool $persianDigits = true): string
    {
        return self::format(time(), $format, $persianDigits);
    }

    /**
     * Format a date into relative human-readable Persian time
     * (e.g. "لحظاتی پیش", "۲۵ دقیقه پیش", "۳ ساعت پیش", "امروز ساعت ۱۲:۴۰", "دیروز ساعت ۱۰:۰۰", or "۱۴ شهریور ۱۴۰۵")
     *
     * @param string|int|\DateTimeInterface|null $datetime
     * @return string
     */
    public static function toRelative($datetime): string
    {
        if (empty($datetime)) {
            return '—';
        }

        if ($datetime instanceof \DateTimeInterface) {
            $timestamp = $datetime->getTimestamp();
        } elseif (is_numeric($datetime)) {
            $timestamp = (int)$datetime;
        } else {
            $timestamp = strtotime((string)$datetime);
            if ($timestamp === false) {
                return (string)$datetime;
            }
        }

        $now = time();
        $diff = $now - $timestamp;

        if ($diff < 0) {
            return self::format($timestamp, 'Y/m/d H:i');
        }

        if ($diff < 45) {
            return 'هم‌اکنون';
        }

        if ($diff < 3600) {
            $mins = max(1, (int)round($diff / 60));
            return self::toPersianDigits((string)$mins) . ' دقیقه پیش';
        }

        if ($diff < 86400) {
            $hours = (int)round($diff / 3600);
            return self::toPersianDigits((string)$hours) . ' ساعت پیش';
        }

        if ($diff < 172800) {
            return 'دیروز ساعت ' . self::format($timestamp, 'H:i');
        }

        if ($diff < 604800) {
            $days = (int)round($diff / 86400);
            return self::toPersianDigits((string)$days) . ' روز پیش';
        }

        return self::format($timestamp, 'j F Y، H:i');
    }
}
