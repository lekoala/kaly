<?php

declare(strict_types=1);

// Module composition root: the closure may receive ModuleConfig $module
// and Definitions $di when the module declares services or routing.
// Declare services with instance(), factory(), bind() or alias().
return static function (): void {};
