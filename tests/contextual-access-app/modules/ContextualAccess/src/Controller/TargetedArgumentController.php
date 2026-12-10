<?php

declare(strict_types=1);

namespace ContextualAccess\Controller;

use ContextualAccess\Application\DocumentCatalog;
use ContextualAccess\Application\DocumentPayload;
use ContextualAccess\Application\RenameDocument;
use ContextualAccess\Domain\DocumentId;
use ContextualAccess\Domain\DocumentPolicy;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Http\CurrentActor;
use ContextualAccess\Input\DocumentListInput;
use ContextualAccess\Input\RenameDocumentInput;
use Kaly\Core\AbstractController;
use Kaly\Http\Exception\NotFoundException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Approach 4 prototype: the validated context is an explicit action argument.
 */
final class TargetedArgumentController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private CurrentActor $actor,
        private DocumentCatalog $catalog,
        private InMemoryDocumentRepository $documents,
        private DocumentPolicy $policy,
        private RenameDocument $rename,
    ) {
        parent::__construct($request);
    }

    /** @return array<string,mixed> */
    public function all(DocumentListInput $input): array
    {
        $actorId = $this->actor->id($this->ctx());

        return DocumentPayload::page($this->catalog->paginateForActor($actorId, null, $input->page, $input->pageSize));
    }

    /** @return array<string,mixed> */
    public function index(OrganizationAccessContext $organization, DocumentListInput $input): array
    {
        return DocumentPayload::page($this->catalog->paginateForActor(
            $organization->actorId,
            $organization->organizationId,
            $input->page,
            $input->pageSize,
        ));
    }

    /** @return array<string,mixed> */
    public function show(OrganizationAccessContext $organization, string $documentId): array
    {
        $document = $this->documents->find(new DocumentId($documentId)) ?? throw new NotFoundException();
        $this->policy->requireView($organization, $document);

        return DocumentPayload::document($document);
    }

    /** @return array<string,mixed> */
    public function renamePost(OrganizationAccessContext $organization, string $documentId, RenameDocumentInput $input): array
    {
        $document = $this->documents->find(new DocumentId($documentId)) ?? throw new NotFoundException();
        $this->rename->rename($organization, $document, $input->title);

        return DocumentPayload::document($document);
    }

    /** @return array<string,mixed> */
    public function settings(OrganizationAccessContext $organization): array
    {
        return ['organization' => $organization->organizationId->value, 'settings' => true];
    }

    /** @return array<string,mixed> */
    public function capabilities(OrganizationAccessContext $organization): array
    {
        return [
            'organization' => $organization->organizationId->value,
            'canRead' => $organization->allows(OrganizationPermission::Read),
            'canWrite' => $organization->allows(OrganizationPermission::Write),
            'canSettings' => $organization->allows(OrganizationPermission::Settings),
        ];
    }
}
