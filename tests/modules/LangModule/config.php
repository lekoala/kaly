<?php

declare(strict_types=1);

use Kaly\Core\ModuleConfig;

// Mounted on /lang-module/, with the locale prefix of the app locales
return static function (ModuleConfig $module): void {
    $module->localized();
};
