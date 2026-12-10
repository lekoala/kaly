<?php

declare(strict_types=1);

namespace ContextualAccess\Application;

use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Domain\UserId;

final readonly class DocumentCatalog
{
    public function __construct(
        private InMemoryMembershipRepository $memberships,
        private InMemoryDocumentRepository $documents,
    ) {}

    /**
     * Paginate inside one already resolved organization access context.
     *
     * @return array{items:list<\ContextualAccess\Domain\Document>,total:int,page:int,pageSize:int}
     */
    public function paginateInContext(OrganizationAccessContext $context, int $page, int $pageSize): array
    {
        $context->require(OrganizationPermission::Read);

        return $this->documents->paginateForOrganizations([$context->organizationId], $page, $pageSize);
    }

    /**
     * Paginate across every organization where the actor may read.
     *
     * @return array{items:list<\ContextualAccess\Domain\Document>,total:int,page:int,pageSize:int}
     */
    public function paginateForActor(UserId $actorId, int $page, int $pageSize): array
    {
        $organizationIds = $this->memberships->organizationIdsWith($actorId, OrganizationPermission::Read);

        return $this->documents->paginateForOrganizations($organizationIds, $page, $pageSize);
    }
}
