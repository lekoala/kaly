<?php

declare(strict_types=1);

namespace ContextualAccess\Application;

use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Domain\UserId;

final readonly class DocumentCatalog
{
    public function __construct(
        private InMemoryMembershipRepository $memberships,
        private InMemoryDocumentRepository $documents,
    ) {}

    /**
     * The read scope and the access contexts derive from the same relation source.
     *
     * @return array{items:list<\ContextualAccess\Domain\Document>,total:int,page:int,pageSize:int}
     */
    public function paginateForActor(UserId $actorId, ?OrganizationId $organizationId, int $page, int $pageSize): array
    {
        $organizationIds = $organizationId !== null ? [$organizationId] : $this->memberships->activeOrganizationIdsFor($actorId);

        return $this->documents->paginateForOrganizations($organizationIds, $page, $pageSize);
    }
}
