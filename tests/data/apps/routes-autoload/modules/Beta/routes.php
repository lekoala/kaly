<?php

declare(strict_types=1);

use Beta\Controller\IndexController;
use Kaly\Core\ModuleConfig;
use Kaly\Router\Routes;

\Kaly\Tests\Support\RoutesAutoloadProbe::record('Beta');

return static function (ModuleConfig $module): void {
    $module->routes(static function (Routes $routes): void {
        $routes->get('/from-routes', [IndexController::class, 'index'])->name('beta.routes');
    });
};
