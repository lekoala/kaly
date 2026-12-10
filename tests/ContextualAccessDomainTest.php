<?php

declare(strict_types=1);

namespace Kaly\Tests;

use ContextualAccess\Application\DocumentCatalog;
use ContextualAccess\Application\RenameDocument;
use ContextualAccess\Domain\AccessDeniedException;
use ContextualAccess\Domain\DocumentId;
use ContextualAccess\Domain\DocumentPolicy;
use ContextualAccess\Domain\GlobalPermission;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Domain\UserId;
use Kaly\Auth\PermissionSet;
use PHPUnit\Framework\TestCase;

final class ContextualAccessDomainTest extends TestCase
{
    private InMemoryMembershipRepository $memberships;
    private InMemoryDocumentRepository $documents;
    private OrganizationAccess $access;
    private DocumentPolicy $policy;

    protected function setUp(): void
    {
        $this->memberships = new InMemoryMembershipRepository();
        $this->documents = new InMemoryDocumentRepository();
        $this->access = new OrganizationAccess($this->memberships);
        $this->policy = new DocumentPolicy();
    }

    public function testTheSameActorHasDifferentCapabilitiesByOrganization(): void
    {
        $alice = new UserId('alice');

        $orgA = $this->access->forOrganization($alice, new OrganizationId('org-a'));
        $this->assertTrue($orgA->allows(OrganizationPermission::Write));
        $this->assertTrue($orgA->allows(OrganizationPermission::Settings));

        $orgB = $this->access->forOrganization($alice, new OrganizationId('org-b'));
        $this->assertTrue($orgB->allows(OrganizationPermission::Read));
        $this->assertFalse($orgB->allows(OrganizationPermission::Write));
        $this->assertFalse($orgB->allows(OrganizationPermission::Settings));
    }

    public function testGlobalAndContextualPermissionVocabulariesDoNotOverlap(): void
    {
        $global = new PermissionSet([GlobalPermission::AdminAccess]);

        $this->assertTrue($global->allows(GlobalPermission::AdminAccess));
        $this->assertFalse($global->allows(OrganizationPermission::Write));
    }

    public function testMissingAndRevokedRelationsAreDenied(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->access->forOrganization(new UserId('bob'), new OrganizationId('org-b'));
    }

    public function testRevokedRelationIsDeniedOnReconstruction(): void
    {
        $alice = new UserId('alice');
        $orgA = new OrganizationId('org-a');
        $this->access->require($alice, $orgA, OrganizationPermission::Write);

        $this->memberships->revoke($alice, $orgA);

        $this->expectException(AccessDeniedException::class);
        $this->access->require($alice, $orgA, OrganizationPermission::Write);
    }

    public function testCrossTenantResourceIsDeniedEvenWithWriteInTheSelectedOrganization(): void
    {
        $context = $this->access->require(new UserId('alice'), new OrganizationId('org-a'), OrganizationPermission::Write);
        $document = $this->documents->find(new DocumentId('doc-b1'));
        $this->assertNotNull($document);

        $this->expectException(AccessDeniedException::class);
        $this->policy->requireEdit($context, $document);
    }

    public function testResourceStateRemainsAnExplicitPolicy(): void
    {
        $context = $this->access->require(new UserId('alice'), new OrganizationId('org-a'), OrganizationPermission::Write);
        $document = $this->documents->find(new DocumentId('doc-locked'));
        $this->assertNotNull($document);

        $this->expectException(AccessDeniedException::class);
        $this->policy->requireEdit($context, $document);
    }

    public function testSensitiveMutationRechecksTheCurrentRelationWithoutEffectOnDenial(): void
    {
        $alice = new UserId('alice');
        $orgA = new OrganizationId('org-a');
        $context = $this->access->require($alice, $orgA, OrganizationPermission::Write);
        $document = $this->documents->find(new DocumentId('doc-a1'));
        $this->assertNotNull($document);

        $rename = new RenameDocument($this->access, $this->policy, $this->documents);
        $this->memberships->revoke($alice, $orgA);

        try {
            $rename->rename($context, $document, 'Changed');
            $this->fail('A revoked relation must deny the mutation');
        } catch (AccessDeniedException) {
            $this->assertSame('A1', $document->title);
        }
    }

    public function testSensitiveMutationRechecksCapabilitiesWithoutRemovingTheRelation(): void
    {
        $alice = new UserId('alice');
        $orgA = new OrganizationId('org-a');
        $context = $this->access->require($alice, $orgA, OrganizationPermission::Write);
        $document = $this->documents->find(new DocumentId('doc-a1'));
        $this->assertNotNull($document);

        $rename = new RenameDocument($this->access, $this->policy, $this->documents);
        $this->memberships->revokePermission($alice, $orgA, OrganizationPermission::Write);

        try {
            $rename->rename($context, $document, 'Changed');
            $this->fail('A revoked capability must deny the mutation');
        } catch (AccessDeniedException) {
            $this->assertSame('A1', $document->title);
        }
    }

    public function testTransverseReadScopeUsesTheReadCapabilityWithoutLoadingEachResource(): void
    {
        $this->memberships->grant('alice', 'org-c', [OrganizationPermission::Settings]);
        $catalog = new DocumentCatalog($this->memberships, $this->documents);
        $page = $catalog->paginateForActor(new UserId('alice'), 1, 10);
        $ids = array_map(static fn($document): string => $document->id->value, $page['items']);

        $this->assertSame(['doc-a1', 'doc-a2', 'doc-b1', 'doc-locked'], $ids);
        $this->assertSame(4, $page['total']);
        $this->assertSame(1, $this->memberships->permissionReads);
        $this->assertSame(1, $this->documents->documentReads);
    }

    public function testContextualPaginationRequiresTheReadCapability(): void
    {
        $alice = new UserId('alice');
        $orgC = new OrganizationId('org-c');
        $this->memberships->grant('alice', 'org-c', [OrganizationPermission::Settings]);
        $context = $this->access->require($alice, $orgC, OrganizationPermission::Settings);
        $catalog = new DocumentCatalog($this->memberships, $this->documents);
        $this->documents->resetReads();

        try {
            $catalog->paginateInContext($context, 1, 10);
            $this->fail('A settings-only context must not read documents');
        } catch (AccessDeniedException) {
            $this->assertSame(0, $this->documents->documentReads);
        }
    }
}
