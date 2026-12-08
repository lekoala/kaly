<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Core\AbstractController;
use Kaly\View\View;

class TemplateViewFixture extends AbstractController
{
    public function page(): View
    {
        return View::of('page');
    }

    public function layout(): View
    {
        return View::of('page-with-layout');
    }

    public function explicit(): View
    {
        return View::of('@other/page');
    }

    public function failure(): string
    {
        throw new \RuntimeException('failure');
    }
}
