<?php

declare(strict_types=1);

use ContextualAccess\Application\DocumentCatalog;
use ContextualAccess\Application\RenameDocument;
use ContextualAccess\Controller\OrganizationController;
use ContextualAccess\Domain\DocumentPolicy;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\InMemoryUserRepository;
use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Http\CurrentActor;
use Kaly\Core\Module;
use Kaly\Di\Definitions;
use Kaly\Router\Routes;

return static function (Module $module, Definitions $di): void {
    $module->mount('contextual-access')->withoutConventionRouting();

    $memberships = new InMemoryMembershipRepository();
    $documents = new InMemoryDocumentRepository();
    $access = new OrganizationAccess($memberships);
    $policy = new DocumentPolicy();
    $actor = new CurrentActor();

    $di
        ->set(InMemoryMembershipRepository::class, $memberships)
        ->set(InMemoryUserRepository::class, new InMemoryUserRepository())
        ->set(InMemoryDocumentRepository::class, $documents)
        ->set(OrganizationAccess::class, $access)
        ->set(DocumentPolicy::class, $policy)
        ->set(DocumentCatalog::class, new DocumentCatalog($memberships, $documents))
        ->set(RenameDocument::class, new RenameDocument($access, $policy, $documents))
        ->set(CurrentActor::class, $actor);

    $module->routes(static function (Routes $routes): void {
        $routes->get('/documents', [OrganizationController::class, 'all'])->name('documents.all');
        $routes->get('/organizations/{organizationId}/documents', [OrganizationController::class, 'index'])->name('documents.index');
        $routes->get('/organizations/{organizationId}/documents/{documentId}', [OrganizationController::class, 'show'])->name(
            'documents.show',
        );
        $routes
            ->post('/organizations/{organizationId}/documents/{documentId}/rename', [OrganizationController::class, 'renamePost'])
            ->name('documents.rename');
        $routes->get('/organizations/{organizationId}/settings', [OrganizationController::class, 'settings'])->name(
            'organization.settings',
        );
        $routes->get('/organizations/{organizationId}/capabilities', [OrganizationController::class, 'capabilities'])->name(
            'organization.capabilities',
        );
    });
};
