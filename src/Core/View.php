<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $template, array $data = []): void
    {
        $templateFile = BASE_PATH . '/views/' . $template . '.php';
        if (!is_file($templateFile)) {
            http_response_code(500);
            echo 'View not found: ' . self::escape($template);
            return;
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $templateFile;
        $content = (string) ob_get_clean();

        require BASE_PATH . '/views/layout.php';
    }

    public static function escape(null|string|int|float $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public static function basePath(): string
    {
        static $cached = null;
        if (is_string($cached)) {
            return $cached;
        }

        $url = Env::get('APP_URL', '');
        $path = (string) parse_url($url ?? '', PHP_URL_PATH);
        $path = rtrim($path, '/');

        $cached = $path === '' ? '' : $path;
        return $cached;
    }
}

