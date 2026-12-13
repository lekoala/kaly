<?php

declare(strict_types=1);

use Kaly\Core\ModuleConfig;
use Kaly\Di\Definitions;
use Sub\DemoObj;

return static function (ModuleConfig $module, Definitions $di): void {
    // Configured before app
    $module->priority(50)->withoutConventionRouting();

    $di->bind('some_demo_obj', DemoObj::class);
};
