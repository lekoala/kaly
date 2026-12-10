<?php

declare(strict_types=1);

use ContextualAccess\Application\DocumentCatalog;
use ContextualAccess\Application\RenameDocument;
use ContextualAccess\Controller\ExplicitController;
use ContextualAccess\Controller\HelperController;
use ContextualAccess\Controller\MiddlewareContextController;
use ContextualAccess\Domain\DocumentPolicy;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\InMemoryUserRepository;
use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Http\CurrentActor;
use ContextualAccess\Http\Middleware\RequireOrganizationReadMiddleware;
use ContextualAccess\Http\Middleware\RequireOrganizationSettingsMiddleware;
use ContextualAccess\Http\Middleware\RequireOrganizationWriteMiddleware;
use ContextualAccess\Http\TargetedActionArgument;
use ContextualAccess\Http\TargetedArgumentRouteResolver;
use Kaly\Core\Module;
use Kaly\Di\Definitions;
use Kaly\Router\Routes;

return static function (Module $module, Definitions $di): void {
    $module->mount('contextual-access')->withoutConventionRouting();

    $memberships = new InMemoryMembershipRepository();
    $users = new InMemoryUserRepository();
    $documents = new InMemoryDocumentRepository();
    $access = new OrganizationAccess($memberships);
    $policy = new DocumentPolicy();
    $actor = new CurrentActor();

    $targetedArguments = [
        'contextual-access:v4.documents' => new TargetedActionArgument('organization', OrganizationPermission::Read),
        'contextual-access:v4.document' => new TargetedActionArgument('organization', OrganizationPermission::Read),
        'contextual-access:v4.rename' => new TargetedActionArgument('organization', OrganizationPermission::Write),
        'contextual-access:v4.settings' => new TargetedActionArgument('organization', OrganizationPermission::Settings),
        'contextual-access:v4.capabilities' => new TargetedActionArgument('organization', OrganizationPermission::Read),
    ];

    $di
        ->set(InMemoryMembershipRepository::class, $memberships)
        ->set(InMemoryUserRepository::class, $users)
        ->set(InMemoryDocumentRepository::class, $documents)
        ->set(OrganizationAccess::class, $access)
        ->set(DocumentPolicy::class, $policy)
        ->set(DocumentCatalog::class, new DocumentCatalog($memberships, $documents))
        ->set(RenameDocument::class, new RenameDocument($access, $policy, $documents))
        ->set(CurrentActor::class, $actor)
        ->set(TargetedArgumentRouteResolver::class, new TargetedArgumentRouteResolver($access, $actor, $targetedArguments));

    $module->routes(static function (Routes $routes): void {
        foreach (['v1' => ExplicitController::class, 'v2' => HelperController::class] as $version => $controller) {
            $routes->get("/{$version}/documents", [$controller, 'all'])->name("{$version}.all");
            $routes->get("/{$version}/organizations/{organizationId}/documents", [$controller, 'index'])->name("{$version}.documents");
            $routes->get("/{$version}/organizations/{organizationId}/documents/{documentId}", [$controller, 'show'])->name(
                "{$version}.document",
            );
            $routes
                ->post("/{$version}/organizations/{organizationId}/documents/{documentId}/rename", [$controller, 'renamePost'])
                ->name("{$version}.rename");
            $routes->get("/{$version}/organizations/{organizationId}/settings", [$controller, 'settings'])->name("{$version}.settings");
            $routes->get("/{$version}/organizations/{organizationId}/capabilities", [$controller, 'capabilities'])->name(
                "{$version}.capabilities",
            );
        }

        $routes->get('/v3/documents', [MiddlewareContextController::class, 'all'])->name('v3.all');
        $routes
            ->get('/v3/organizations/{organizationId}/documents', [MiddlewareContextController::class, 'index'])
            ->name('v3.documents')
            ->middleware(RequireOrganizationReadMiddleware::class);
        $routes
            ->get('/v3/organizations/{organizationId}/documents/{documentId}', [MiddlewareContextController::class, 'show'])
            ->name('v3.document')
            ->middleware(RequireOrganizationReadMiddleware::class);
        $routes
            ->post('/v3/organizations/{organizationId}/documents/{documentId}/rename', [MiddlewareContextController::class, 'renamePost'])
            ->name('v3.rename')
            ->middleware(RequireOrganizationWriteMiddleware::class);
        $routes
            ->get('/v3/organizations/{organizationId}/settings', [MiddlewareContextController::class, 'settings'])
            ->name('v3.settings')
            ->middleware(RequireOrganizationSettingsMiddleware::class);
        $routes
            ->get('/v3/organizations/{organizationId}/capabilities', [MiddlewareContextController::class, 'capabilities'])
            ->name('v3.capabilities')
            ->middleware(RequireOrganizationReadMiddleware::class);
    });

    // The v4 prototype is intentionally outside the table: the current table
    // compiler refuses object-typed action parameters. The custom resolver is
    // the only existing extension point that can supply such an argument.
    $module->resolver(TargetedArgumentRouteResolver::class, priority: 500);
};
