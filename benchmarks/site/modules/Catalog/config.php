<?php

declare(strict_types=1);

use Catalog\Controller\ItemController;
use Kaly\Core\ModuleConfig;
use Kaly\Router\Routes;

return static function (ModuleConfig $module): void {
    $module->localized()->mount(['en' => 'catalog', 'fr' => 'catalogue']);
    $module->routes(static function (Routes $routes): void {
        $routes->get(['en' => '/product/{slug}', 'fr' => '/produit/{slug}'], [ItemController::class, 'detail'])->name('detail');
    });
};
