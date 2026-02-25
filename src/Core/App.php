<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\HomeController;
use App\Controllers\TicketController;
use Throwable;

final class App
{
    private Router $router;

    public function __construct()
    {
        $this->router = new Router();
        $this->registerRoutes();
    }

    public function run(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = $this->normalizePath((string) parse_url($uri, PHP_URL_PATH));

        try {
            $this->router->dispatch($method, $path);
        } catch (Throwable $throwable) {
            http_response_code(500);
            if (Env::getBool('APP_DEBUG', false)) {
                echo '<h1>500 Application Error</h1>';
                echo '<pre>' . View::escape($throwable->getMessage()) . '</pre>';
            } else {
                echo '500 Internal Server Error';
            }
        }
    }

    private function registerRoutes(): void
    {
        $homeController = new HomeController();
        $ticketController = new TicketController();

        $this->router->add('GET', '/', [$homeController, 'index']);
        $this->router->add('POST', '/tickets', [$ticketController, 'store']);
        $this->router->add('GET', '/tickets/{id}', [$ticketController, 'show']);
    }

    private function normalizePath(string $path): string
    {
        if ($path === '') {
            return '/';
        }

        $basePath = View::basePath();
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $trimmed = substr($path, strlen($basePath));
            return $trimmed === '' ? '/' : $trimmed;
        }

        return $path;
    }
}

