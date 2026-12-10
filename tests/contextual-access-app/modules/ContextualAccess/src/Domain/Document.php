<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

final class Document
{
    public function __construct(
        public readonly DocumentId $id,
        public readonly OrganizationId $organizationId,
        public string $title,
        public readonly DocumentStatus $status = DocumentStatus::Open,
    ) {}
}
