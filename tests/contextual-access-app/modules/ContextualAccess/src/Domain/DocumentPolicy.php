<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

final readonly class DocumentPolicy
{
    public function requireView(OrganizationAccessContext $context, Document $document): void
    {
        if ($document->organizationId->value !== $context->organizationId->value) {
            throw AccessDeniedException::resource();
        }
        $context->require(OrganizationPermission::Read);
    }

    public function requireEdit(OrganizationAccessContext $context, Document $document): void
    {
        if ($document->organizationId->value !== $context->organizationId->value) {
            throw AccessDeniedException::resource();
        }
        $context->require(OrganizationPermission::Write);
        if ($document->status === DocumentStatus::Locked) {
            throw AccessDeniedException::resource();
        }
    }
}
