<?php
declare(strict_types=1);

/**
 * Lightweight Native PHP .env File Loader
 */
class EnvLoader
{
    /**
     * Load environment variables from a .env file
     *
     * @param string $filePath Absolute or relative path to .env file
     * @param bool $override Whether to overwrite variables that already exist in environment (default: false)
     * @return bool True if loaded successfully, false otherwise
     */
    public static function load(string $filePath, bool $override = false): bool
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return false;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return false;
        }

        foreach ($lines as $index => $line) {
            if ($index === 0) {
                $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
            }
            $line = trim($line);

            // Skip comment lines or empty lines
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Must contain an equals sign
            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '') {
                continue;
            }

            // If override is false and key already exists in environment, preserve system/docker value
            if (!$override && (getenv($key) !== false || isset($_ENV[$key]) || isset($_SERVER[$key]))) {
                continue;
            }

            // Remove inline comments if not inside quotes
            if (!str_starts_with($value, '"') && !str_starts_with($value, "'")) {
                $commentPos = strpos($value, '#');
                if ($commentPos !== false) {
                    $value = trim(substr($value, 0, $commentPos));
                }
            }

            // Strip surrounding quotes
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            // Normalize boolean and null string literals
            $lowerValue = strtolower($value);
            if ($lowerValue === 'true') {
                $parsedValue = true;
            } elseif ($lowerValue === 'false') {
                $parsedValue = false;
            } elseif ($lowerValue === 'null') {
                $parsedValue = null;
            } else {
                $parsedValue = $value;
            }

            $_ENV[$key] = $parsedValue;
            $_SERVER[$key] = $parsedValue;
            putenv("{$key}={$value}");
        }

        return true;
    }

    /**
     * Get an environment variable with fallback
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        if (isset($_ENV[$key])) {
            return $_ENV[$key];
        }

        if (isset($_SERVER[$key])) {
            return $_SERVER[$key];
        }

        $val = getenv($key);
        if ($val !== false) {
            return $val;
        }

        return $default;
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return EnvLoader::get($key, $default);
    }
}
