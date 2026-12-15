<?php
/**
 * Environment Variable Loader & Validator.
 * Zero-dependency native PHP .env file loader.
 */

if (!function_exists('loadEnv')) {
    /**
     * Loads key-value pairs from a .env file into PHP environment ($_ENV, $_SERVER, getenv).
     *
     * @param string $path Absolute or relative path to the .env file.
     * @return bool True if loaded successfully, false otherwise.
     */
    function loadEnv($path) {
        if (!file_exists($path) || !is_readable($path)) {
            return false;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return false;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            // Skip comments and empty lines
            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }

            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);

                // Strip outer quotes if present (both single and double quotes)
                if (preg_match('/^(["\'])(.*)\1$/', $value, $matches)) {
                    $value = $matches[2];
                }

                // Populate only if not already set by web server/OS environment
                if (getenv($key) === false) {
                    putenv("{$key}={$value}");
                    $_ENV[$key] = $value;
                    $_SERVER[$key] = $value;
                }
            }
        }

        return true;
    }
}

if (!function_exists('requireEnv')) {
    /**
     * Retrieves an environment variable or throws an exception if missing and no default provided.
     *
     * @param string $key Environment variable name.
     * @param mixed $default Optional default fallback.
     * @return string
     * @throws RuntimeException If variable is missing and no default was supplied.
     */
    function requireEnv($key, $default = null) {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }

        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }

        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }

        if ($default !== null) {
            return $default;
        }

        throw new RuntimeException("CRITICAL CONFIGURATION ERROR: Missing required environment variable [{$key}].");
    }
}
