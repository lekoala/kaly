<?php

declare(strict_types=1);

use Kaly\Core\ModuleConfig;

return static function (ModuleConfig $module): void {
    $module->namespace('TestVendor\MappedModule');
};
