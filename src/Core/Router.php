<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /**
     * @var array<int, array{method: string, pattern: string, handler: callable}>
     */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'handler' => $handler,
        ];
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $paramNames = [];
            $regex = $this->convertPatternToRegex($route['pattern'], $paramNames);

            if (!preg_match($regex, $path, $matches)) {
                continue;
            }

            array_shift($matches);
            $params = [];
            foreach ($matches as $idx => $value) {
                $key = $paramNames[$idx] ?? $idx;
                $params[$key] = $value;
            }

            call_user_func_array($route['handler'], $params);
            return;
        }

        http_response_code(404);
        echo '404 Not Found';
    }

    /**
     * @param array<int, string> $paramNames
     */
    private function convertPatternToRegex(string $pattern, array &$paramNames): string
    {
        $escaped = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $matches) use (&$paramNames): string {
                $paramNames[] = $matches[1];
                return '([^/]+)';
            },
            $pattern
        );

        return '#^' . $escaped . '$#';
    }
}

