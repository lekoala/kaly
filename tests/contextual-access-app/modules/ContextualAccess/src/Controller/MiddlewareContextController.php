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
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Approach 3: consume the request-scoped context transmitted by middleware.
 */
final class MiddlewareContextController extends AbstractController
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
    public function index(string $organizationId, DocumentListInput $input): array
    {
        $context = $this->organizationContext();

        return DocumentPayload::page($this->catalog->paginateForActor(
            $context->actorId,
            $context->organizationId,
            $input->page,
            $input->pageSize,
        ));
    }

    /** @return array<string,mixed> */
    public function show(string $organizationId, string $documentId): array
    {
        $context = $this->organizationContext();
        $document = $this->documents->find(new DocumentId($documentId)) ?? throw new NotFoundException();
        $this->policy->requireView($context, $document);

        return DocumentPayload::document($document);
    }

    /** @return array<string,mixed> */
    public function renamePost(string $organizationId, string $documentId, RenameDocumentInput $input): array
    {
        $context = $this->organizationContext();
        $document = $this->documents->find(new DocumentId($documentId)) ?? throw new NotFoundException();
        $this->rename->rename($context, $document, $input->title);

        return DocumentPayload::document($document);
    }

    /** @return array<string,mixed> */
    public function settings(string $organizationId): array
    {
        $context = $this->organizationContext();

        return ['organization' => $context->organizationId->value, 'settings' => true];
    }

    /** @return array<string,mixed> */
    public function capabilities(string $organizationId): array
    {
        $context = $this->organizationContext();

        return [
            'organization' => $context->organizationId->value,
            'canRead' => $context->allows(OrganizationPermission::Read),
            'canWrite' => $context->allows(OrganizationPermission::Write),
            'canSettings' => $context->allows(OrganizationPermission::Settings),
        ];
    }

    private function organizationContext(): OrganizationAccessContext
    {
        $context = $this->request->getAttribute(OrganizationAccessContext::class);
        if (!$context instanceof OrganizationAccessContext) {
            throw new LogicException('The organization context middleware did not run');
        }

        return $context;
    }
}
