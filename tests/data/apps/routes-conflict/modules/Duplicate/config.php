<?php

declare(strict_types=1);

use Duplicate\Controller\IndexController;
use Kaly\Core\ModuleConfig;
use Kaly\Router\Routes;

return static function (ModuleConfig $module): void {
    $module->routes(static function (Routes $routes): void {
        $routes->get('/same', [IndexController::class, 'index'])->name('duplicate.config');
    });
};
