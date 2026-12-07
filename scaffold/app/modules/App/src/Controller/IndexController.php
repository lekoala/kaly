<?php

declare(strict_types=1);

namespace App\Controller;

final class IndexController
{
    public function index(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kaly</title>
</head>
<body>
    <h1>Hello, Kaly!</h1>
    <p>Your application is ready.</p>
    <p>Start editing <code>modules/App/src/Controller/IndexController.php</code>.</p>
</body>
</html>
HTML;
    }
}
