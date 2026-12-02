<?php

declare(strict_types=1);

use Beta\Controller\IndexController;
use Kaly\Core\Module;
use Kaly\Router\Routes;

return static function (Module $module): void {
    $module->routes(static function (Routes $routes): void {
        $routes->get('/from-config', [IndexController::class, 'index'])->name('beta.config');
    });
};
