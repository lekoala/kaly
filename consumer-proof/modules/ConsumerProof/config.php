<?php

declare(strict_types=1);

use ConsumerProof\Controller\ProofController;
use Kaly\Core\Module;
use Kaly\Router\Routes;

return static function (Module $module): void {
    $module->mount('/')->routes(static function (Routes $routes): void {
        $routes->get('/', [ProofController::class, 'home']);
        $routes->get('/json', [ProofController::class, 'json']);
        $routes->post('/login', [ProofController::class, 'login']);
        $routes->get('/me', [ProofController::class, 'me']);
    });
};
