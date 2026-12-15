<?php
/**
 * Hardened file-based logger with automated token and secret redaction.
 */

if (!function_exists('sanitize_log_data')) {
    /**
     * Recursively sanitizes data to prevent credential/token leakage in logs.
     *
     * @param mixed $data
     * @return mixed
     */
    function sanitize_log_data($data) {
        if (is_array($data)) {
            $cleaned = [];
            $sensitiveKeys = [
                'access_token', 'refresh_token', 'token', 'access_token_encrypted', 'refresh_token_encrypted',
                'app_secret', 'client_secret', 'secret', 'password', 'pass', 'db_pass', 'dashboard_db_pass',
                'hub_encryption_key', 'encryption_key', 'cron_secret', 'hub_cron_secret',
                'hub_admin_master_key', 'internal_shared_secret', 'hub_internal_shared_secret',
                'code', 'auth_code', 'authorization', 'x-hub-session-key', 'session_key', 'state_token',
                'reset_token', 'csrf_token', 'api_key', 'x-api-key', 'raw_payload'
            ];

            foreach ($data as $key => $val) {
                $lowerKey = strtolower((string)$key);
                if (in_array($lowerKey, $sensitiveKeys, true)) {
                    $cleaned[$key] = '[REDACTED]';
                } elseif (is_array($val)) {
                    $cleaned[$key] = sanitize_log_data($val);
                } elseif (is_string($val)) {
                    $cleaned[$key] = sanitize_log_string($val);
                } else {
                    $cleaned[$key] = $val;
                }
            }
            return $cleaned;
        } elseif (is_string($data)) {
            return sanitize_log_string($data);
        }

        return $data;
    }
}

if (!function_exists('sanitize_log_string')) {
    /**
     * Sanitizes sensitive patterns (tokens in URLs, JSON strings with secrets) in strings.
     *
     * @param string $str
     * @return string
     */
    function sanitize_log_string($str) {
        if (empty($str)) {
            return $str;
        }

        // Redact URL query parameters like access_token=..., client_secret=..., code=...
        $str = preg_replace('/(access_token|client_secret|app_secret|code|refresh_token|token|secret)=[^&\s]+/i', '$1=[REDACTED]', $str);

        // Redact Bearer tokens in Authorization strings
        $str = preg_replace('/(Bearer\s+)[A-Za-z0-9\-\._~\+\/]+=*/i', '$1[REDACTED]', $str);

        // If string appears to be JSON containing sensitive keys, sanitize the decoded payload
        if ((strpos($str, '{') === 0 || strpos($str, '[') === 0)) {
            $decoded = json_decode($str, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return json_encode(sanitize_log_data($decoded), JSON_UNESCAPED_SLASHES);
            }
        }

        return $str;
    }
}

if (!function_exists('log_message')) {
    /**
     * Write a message to the hub application log.
     *
     * @param string $level   e.g., INFO, ERROR, WARNING, DEBUG
     * @param string $message
     * @param array  $context Additional debug context variables
     */
    function log_message($level, $message, array $context = []) {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $logFile = $logDir . '/app.log';
        $timestamp = date('Y-m-d H:i:s');
        
        $safeMessage = sanitize_log_string($message);
        $safeContext = sanitize_log_data($context);
        
        $contextStr = !empty($safeContext) ? ' ' . json_encode($safeContext, JSON_UNESCAPED_SLASHES) : '';
        $logLine = sprintf("[%s] [%s]: %s%s\n", $timestamp, strtoupper($level), $safeMessage, $contextStr);

        @error_log($logLine, 3, $logFile);
    }
}
