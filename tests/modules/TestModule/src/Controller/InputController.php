<?php

declare(strict_types=1);

namespace TestModule\Controller;

use JsonSerializable;
use Kaly\Core\AbstractController;
use Kaly\Core\HttpContext;
use Kaly\Http\Input\RequestInput;
use Kaly\Tests\Mocks\AmbiguousCivilInput;
use Kaly\Tests\Mocks\SearchInput;
use Psr\Log\LoggerInterface;

class InputController extends AbstractController
{
    public function search(SearchInput $input): string
    {
        return "{$input->q}:{$input->page}";
    }

    public function edit(int $id, SearchInput $input): string
    {
        return "{$id}:{$input->q}";
    }

    // An optional scalar omitted from the url keeps its default before the input
    public function pagedSearch(int $page = 1, ?SearchInput $input = null): string
    {
        return "{$page}:" . ($input->q ?? '');
    }

    // A RequestInput must be the last parameter
    public function badOrder(SearchInput $input, int $id): string
    {
        return "{$input->q}:{$id}";
    }

    // Services belong to the constructor, never to an action
    public function withService(?LoggerInterface $logger = null): string
    {
        return get_debug_type($logger);
    }

    // The builtin object type is not a route scalar either
    public function withObject(object $value): string
    {
        return $value::class;
    }

    // Several possible input classes do not select one arbitrarily
    public function withAmbiguousInput(SearchInput|AmbiguousCivilInput $input): string
    {
        return $input::class;
    }

    // Several object branches cannot be satisfied by a route scalar
    public function withUnionObject(HttpContext|LoggerInterface $value): string
    {
        return $value::class;
    }

    // An intersection has no single class to inject as an action input
    public function withIntersection(RequestInput&JsonSerializable $value): string
    {
        return $value::class;
    }

    // A DNF branch is ambiguous even beside one concrete RequestInput
    public function withDnf((RequestInput&JsonSerializable)|SearchInput $input): string
    {
        return $input::class;
    }

    // An invalid GET variant does not make the valid POST variant unreachable
    public function mixedGet(HttpContext $ctx): string
    {
        return $ctx::class;
    }

    public function mixedPost(): string
    {
        return 'mixed posted';
    }

    // A required service is invalid even when the url provides no segment
    public function withContext(HttpContext $ctx): string
    {
        return $ctx::class;
    }

    // The object parameter is diagnosed before the scalar is consumed
    public function scalarThenContext(int $id, HttpContext $ctx): string
    {
        return $id . $ctx::class;
    }
}
