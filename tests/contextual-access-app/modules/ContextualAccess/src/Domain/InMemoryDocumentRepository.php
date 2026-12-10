<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

final class InMemoryDocumentRepository
{
    /** @var array<string,Document> */
    private array $documents = [];

    public int $documentReads = 0;

    public function __construct()
    {
        $this->add(new Document(new DocumentId('doc-a1'), new OrganizationId('org-a'), 'A1'));
        $this->add(new Document(new DocumentId('doc-a2'), new OrganizationId('org-a'), 'A2'));
        $this->add(new Document(new DocumentId('doc-b1'), new OrganizationId('org-b'), 'B1'));
        $this->add(new Document(new DocumentId('doc-locked'), new OrganizationId('org-a'), 'Locked', DocumentStatus::Locked));
    }

    public function add(Document $document): void
    {
        $this->documents[$document->id->value] = $document;
    }

    public function find(DocumentId $id): ?Document
    {
        $this->documentReads++;

        return $this->documents[$id->value] ?? null;
    }

    /**
     * @param list<OrganizationId> $organizationIds
     * @return array{items:list<Document>,total:int,page:int,pageSize:int}
     */
    public function paginateForOrganizations(array $organizationIds, int $page, int $pageSize): array
    {
        $this->documentReads++;
        $wanted = [];
        foreach ($organizationIds as $organizationId) {
            $wanted[$organizationId->value] = true;
        }
        $matches = array_values(array_filter(
            $this->documents,
            static fn(Document $document): bool => isset($wanted[$document->organizationId->value]),
        ));
        usort($matches, static fn(Document $a, Document $b): int => $a->id->value <=> $b->id->value);

        return [
            'items' => array_slice($matches, ($page - 1) * $pageSize, $pageSize),
            'total' => count($matches),
            'page' => $page,
            'pageSize' => $pageSize,
        ];
    }

    public function rename(DocumentId $id, string $title): void
    {
        $document = $this->documents[$id->value] ?? null;
        if ($document !== null) {
            $document->title = $title;
        }
    }

    public function resetReads(): void
    {
        $this->documentReads = 0;
    }
}
