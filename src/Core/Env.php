<?php
declare(strict_types=1);

namespace App\Core;

final class Env
{
    private static bool $loaded = false;

    public static function load(string $path): void
    {
        if (self::$loaded || !is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            $key = trim($key);
            $value = trim($value);

            if ($key === '') {
                continue;
            }

            $value = self::stripQuotes($value);

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv($key . '=' . $value);
        }

        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if ($key === 'APP_URL') {
            $detectedUrl = self::detectAppUrl();
            if ($detectedUrl !== null) {
                return $detectedUrl;
            }
        }

        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }

        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    private static function stripQuotes(string $value): string
    {
        if (strlen($value) < 2) {
            return $value;
        }

        $first = $value[0];
        $last = $value[strlen($value) - 1];
        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            return substr($value, 1, -1);
        }

        return $value;
    }

    private static function detectAppUrl(): ?string
    {
        $host = self::detectHost();
        if ($host === null) {
            return null;
        }

        return self::detectScheme() . '://' . $host . self::detectBasePath();
    }

    private static function detectHost(): ?string
    {
        $forwardedHost = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '');
        if ($forwardedHost !== '') {
            $host = trim(explode(',', $forwardedHost)[0] ?? '');
            if ($host !== '') {
                return $host;
            }
        }

        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            return $host;
        }

        $serverName = trim((string) ($_SERVER['SERVER_NAME'] ?? ''));
        if ($serverName === '') {
            return null;
        }

        $port = trim((string) ($_SERVER['SERVER_PORT'] ?? ''));
        if ($port !== '' && !in_array($port, ['80', '443'], true) && !str_contains($serverName, ':')) {
            return $serverName . ':' . $port;
        }

        return $serverName;
    }

    private static function detectScheme(): string
    {
        $forwardedProto = (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
        if ($forwardedProto !== '') {
            $proto = strtolower(trim(explode(',', $forwardedProto)[0] ?? ''));
            if ($proto === 'https') {
                return 'https';
            }
            if ($proto === 'http') {
                return 'http';
            }
        }

        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return 'https';
        }

        return ((string) ($_SERVER['SERVER_PORT'] ?? '')) === '443' ? 'https' : 'http';
    }

    private static function detectBasePath(): string
    {
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptName === '') {
            return '';
        }

        $directory = str_replace('\\', '/', dirname($scriptName));
        if ($directory === '/' || $directory === '.' || $directory === '\\') {
            return '';
        }

        return rtrim($directory, '/');
    }
}
