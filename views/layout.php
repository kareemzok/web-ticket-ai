<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\View;

$basePath = View::basePath();
$appName = Env::get('APP_NAME', 'Web Ticket AI');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= View::escape($appName) ?></title>
    <link rel="stylesheet" href="<?= View::escape($basePath) ?>/assets/css/style.css">
</head>
<body>
<header class="site-header">
    <div class="wrap">
        <h1><?= View::escape($appName) ?></h1>
        <p>Classify, deduplicate, and route support tickets.</p>
    </div>
</header>

<main class="wrap">
    <?= $content ?>
</main>

<script src="<?= View::escape($basePath) ?>/assets/js/app.js"></script>
</body>
</html>

