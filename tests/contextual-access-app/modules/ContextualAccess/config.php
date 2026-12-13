<?php

declare(strict_types=1);

use ContextualAccess\Application\DocumentCatalog;
use ContextualAccess\Application\RenameDocument;
use ContextualAccess\Controller\OrganizationController;
use ContextualAccess\Domain\DocumentPolicy;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\OrganizationAccess;
use Kaly\Core\ModuleConfig;
use Kaly\Di\Definitions;
use Kaly\Router\Routes;

return static function (ModuleConfig $module, Definitions $di): void {
    $module->mount('contextual-access')->withoutConventionRouting();

    $memberships = new InMemoryMembershipRepository();
    $documents = new InMemoryDocumentRepository();
    $access = new OrganizationAccess($memberships);
    $policy = new DocumentPolicy();

    $di
        ->instance(InMemoryMembershipRepository::class, $memberships)
        ->instance(InMemoryDocumentRepository::class, $documents)
        ->instance(OrganizationAccess::class, $access)
        ->instance(DocumentPolicy::class, $policy)
        ->instance(DocumentCatalog::class, new DocumentCatalog($memberships, $documents))
        ->instance(RenameDocument::class, new RenameDocument($access, $policy, $documents));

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
    });
};
