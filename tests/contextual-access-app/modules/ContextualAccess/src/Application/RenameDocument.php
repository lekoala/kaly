<?php

declare(strict_types=1);

namespace ContextualAccess\Application;

use ContextualAccess\Domain\Document;
use ContextualAccess\Domain\DocumentPolicy;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationPermission;

final readonly class RenameDocument
{
    public function __construct(
        private OrganizationAccess $access,
        private DocumentPolicy $policy,
        private InMemoryDocumentRepository $documents,
    ) {}

    /**
     * The HTTP context is a snapshot: a sensitive mutation re-checks the
     * relation at execution time before applying the resource policy.
     */
    public function rename(OrganizationAccessContext $context, Document $document, string $title): void
    {
        $fresh = $this->access->require($context->actorId, $context->organizationId, OrganizationPermission::Write);
        $this->policy->requireEdit($fresh, $document);
        $this->documents->rename($document->id, $title);
    }
}
