<?php

declare(strict_types=1);

namespace ContextualAccess\Http;

use ContextualAccess\Controller\TargetedArgumentController;
use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Input\DocumentListInput;
use ContextualAccess\Input\RenameDocumentInput;
use Kaly\Core\HttpContext;
use Kaly\Router\ResolverInterface;
use Kaly\Router\Route;
use Kaly\Router\RouteRequest;
use LogicException;

/**
 * Route source of the local action-argument prototype.
 *
 * Authentication must already be established by an incoming middleware: the
 * resolver can then make one targeted, typed action argument from the scoped
 * route value. No general action-parameter autowiring is involved.
 */
final readonly class TargetedArgumentRouteResolver implements ResolverInterface
{
    /** @param array<string,TargetedActionArgument> $registrations */
    public function __construct(
        private OrganizationAccess $access,
        private CurrentActor $actor,
        private array $registrations,
    ) {}

    public function resolve(RouteRequest $request): ?Route
    {
        $segments = $request->segments;
        if (($segments[0] ?? null) !== 'v4') {
            return null;
        }
        if ($segments === ['v4', 'documents'] && $request->method() === 'GET') {
            return $request->route(
                TargetedArgumentController::class,
                'all',
                name: 'contextual-access:v4.all',
                inputClass: DocumentListInput::class,
            );
        }

        return $this->organizationRoute($request, $segments);
    }

    /** @param list<string> $segments */
    private function organizationRoute(RouteRequest $request, array $segments): ?Route
    {
        if (($segments[1] ?? null) !== 'organizations' || !isset($segments[2])) {
            return null;
        }

        $method = $request->method();
        $controller = TargetedArgumentController::class;
        $organizationId = $segments[2];
        $suffix = array_slice($segments, 3);

        if ($suffix === ['documents'] && $method === 'GET') {
            $organization = $this->organization($request, $organizationId, 'contextual-access:v4.documents');

            return $request->route(
                $controller,
                'index',
                [$organization],
                name: 'contextual-access:v4.documents',
                inputClass: DocumentListInput::class,
            );
        }
        if (count($suffix) === 2 && $suffix[0] === 'documents' && $method === 'GET') {
            $organization = $this->organization($request, $organizationId, 'contextual-access:v4.document');

            return $request->route($controller, 'show', [$organization, $suffix[1]], name: 'contextual-access:v4.document');
        }
        if (count($suffix) === 3 && $suffix[0] === 'documents' && $suffix[2] === 'rename' && $method === 'POST') {
            $organization = $this->organization($request, $organizationId, 'contextual-access:v4.rename');

            return $request->route(
                $controller,
                'renamePost',
                [$organization, $suffix[1]],
                name: 'contextual-access:v4.rename',
                inputClass: RenameDocumentInput::class,
            );
        }
        if ($suffix === ['settings'] && $method === 'GET') {
            $organization = $this->organization($request, $organizationId, 'contextual-access:v4.settings');

            return $request->route($controller, 'settings', [$organization], name: 'contextual-access:v4.settings');
        }
        if ($suffix === ['capabilities'] && $method === 'GET') {
            $organization = $this->organization($request, $organizationId, 'contextual-access:v4.capabilities');

            return $request->route($controller, 'capabilities', [$organization], name: 'contextual-access:v4.capabilities');
        }

        return null;
    }

    private function organization(RouteRequest $request, string $organizationId, string $routeName): OrganizationAccessContext
    {
        $registration = $this->registrations[$routeName] ?? null;
        if ($registration === null || $registration->parameter !== 'organization') {
            throw new LogicException("No targeted action argument is registered for route '{$routeName}'");
        }

        return $this->access->require(
            $this->actor->id(HttpContext::from($request->request)),
            new OrganizationId($organizationId),
            $registration->permission,
        );
    }
}
