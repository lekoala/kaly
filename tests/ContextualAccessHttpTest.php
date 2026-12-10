<?php

declare(strict_types=1);

namespace Kaly\Tests;

use ContextualAccess\Domain\Document;
use ContextualAccess\Domain\DocumentId;
use ContextualAccess\Domain\InMemoryDocumentRepository;
use ContextualAccess\Domain\InMemoryMembershipRepository;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Domain\UserId;
use ContextualAccess\Http\Middleware\AccessDeniedHttpMiddleware;
use ContextualAccess\Http\Middleware\ContextualAuthenticationMiddleware;
use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Router\TrailingSlash;
use Kaly\Tests\Support\HttpFactory;
use Kaly\Util\Json;
use Nyholm\Psr7\Uri;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class ContextualAccessHttpTest extends TestCase
{
    private App $app;
    private InMemoryMembershipRepository $memberships;
    private InMemoryDocumentRepository $documents;

    protected function setUp(): void
    {
        $this->app = App::create(__DIR__ . '/contextual-access-app')
            ->routing(TrailingSlash::Add, true)
            ->errorHandling(false);
        $this->app->middleware()->incoming(AccessDeniedHttpMiddleware::class)->incoming(ContextualAuthenticationMiddleware::class);
        $this->app->boot();
        $this->memberships = $this->app->container()->get(InMemoryMembershipRepository::class);
        $this->documents = $this->app->container()->get(InMemoryDocumentRepository::class);
    }

    protected function tearDown(): void
    {
        ErrorHandler::restoreDefaults();
    }

    /** @param array<string,string>|null $body */
    private function request(string $path, string $user = 'alice', string $method = 'GET', ?array $body = null): ResponseInterface
    {
        $uri = new Uri($path);
        $query = [];
        parse_str($uri->getQuery(), $query);
        $request = HttpFactory::createRequestFromGlobals()
            ->withUri($uri)
            ->withQueryParams($query)
            ->withMethod($method)
            ->withHeader('X-User', $user);
        if ($body !== null) {
            $request = $request->withParsedBody($body);
        }

        return $this->app->handle($request);
    }

    /** @return array<array-key,mixed> */
    private function json(ResponseInterface $response): array
    {
        return Json::decodeMap((string) $response->getBody());
    }

    /**
     * @param array<array-key,mixed> $payload
     * @return array<array-key,mixed>
     */
    private function itemIds(array $payload): array
    {
        $items = $payload['items'] ?? null;
        if (!is_array($items)) {
            self::fail('The payload does not contain an items array');
        }

        return array_column($items, 'id');
    }

    public function testOrganizationListUsesTheAuthorizedContext(): void
    {
        $this->memberships->resetReads();
        $response = $this->request('/contextual-access/organizations/org-a/documents/?pageSize=10');

        $this->assertSame(200, $response->getStatusCode());
        $payload = $this->json($response);
        $this->assertSame(3, $payload['total']);
        $this->assertSame(['doc-a1', 'doc-a2', 'doc-locked'], $this->itemIds($payload));
        $this->assertSame(1, $this->memberships->permissionReads);
    }

    public function testCrossOrganizationReadScopeDoesNotCheckDocumentsOneByOne(): void
    {
        $this->memberships->resetReads();
        $this->documents->resetReads();
        $response = $this->request('/contextual-access/documents/?pageSize=10');

        $this->assertSame(200, $response->getStatusCode());
        $payload = $this->json($response);
        $this->assertSame(['doc-a1', 'doc-a2', 'doc-b1', 'doc-locked'], $this->itemIds($payload));
        $this->assertSame(1, $this->memberships->permissionReads);
        $this->assertSame(1, $this->documents->documentReads);
    }

    public function testCrossOrganizationReadScopeRequiresReadPermission(): void
    {
        $orgC = new OrganizationId('org-c');
        $this->memberships->grant('alice', 'org-c', [OrganizationPermission::Settings]);
        $this->documents->add(new Document(new DocumentId('doc-c1'), $orgC, 'C1'));

        $response = $this->request('/contextual-access/documents/?pageSize=10');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['doc-a1', 'doc-a2', 'doc-b1', 'doc-locked'], $this->itemIds($this->json($response)));
        $this->assertSame(403, $this->request('/contextual-access/organizations/org-c/documents/')->getStatusCode());
        $this->assertSame(200, $this->request('/contextual-access/organizations/org-c/settings/')->getStatusCode());
    }

    public function testCapabilitiesViewModelUsesOneResolvedSnapshot(): void
    {
        $this->memberships->resetReads();
        $response = $this->request('/contextual-access/organizations/org-a/capabilities/', 'bob');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            [
                'organization' => 'org-a',
                'canRead' => true,
                'canWrite' => true,
                'canSettings' => false,
            ],
            $this->json($response),
        );
        $this->assertSame(1, $this->memberships->permissionReads);
    }

    public function testSettingsRequiresTheContextualPermission(): void
    {
        $this->assertSame(200, $this->request('/contextual-access/organizations/org-a/settings/', 'alice')->getStatusCode());
        $this->assertSame(403, $this->request('/contextual-access/organizations/org-a/settings/', 'bob')->getStatusCode());
    }

    public function testCrossTenantResourceIsDenied(): void
    {
        $response = $this->request('/contextual-access/organizations/org-a/documents/doc-b1/', 'alice');

        $this->assertSame(403, $response->getStatusCode());
    }

    public function testCrossTenantMutationIsDeniedWithoutChangingTheDocument(): void
    {
        $document = $this->documents->find(new DocumentId('doc-b1'));
        $this->assertNotNull($document);

        $response = $this->request('/contextual-access/organizations/org-a/documents/doc-b1/rename/', 'alice', 'POST', [
            'title' => 'Cross tenant',
        ]);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('B1', $document->title);
    }

    public function testMutationSucceedsAndRechecksTheRelation(): void
    {
        $this->memberships->resetReads();
        $response = $this->request('/contextual-access/organizations/org-a/documents/doc-a2/rename/', 'alice', 'POST', [
            'title' => 'Renamed',
        ]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Renamed', $this->json($response)['title']);
        $this->assertSame(2, $this->memberships->permissionReads);
    }

    public function testCapabilityRevocationWithoutRelationRemovalDeniesMutationWithoutEffect(): void
    {
        $document = $this->documents->find(new DocumentId('doc-a2'));
        $this->assertNotNull($document);
        $this->memberships->revokePermission(new UserId('alice'), new OrganizationId('org-a'), OrganizationPermission::Write);

        $response = $this->request('/contextual-access/organizations/org-a/documents/doc-a2/rename/', 'alice', 'POST', [
            'title' => 'Nope',
        ]);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('A2', $document->title);
    }

    public function testLockedResourceIsDeniedByTheExplicitPolicyWithoutEffect(): void
    {
        $document = $this->documents->find(new DocumentId('doc-locked'));
        $this->assertNotNull($document);

        $response = $this->request('/contextual-access/organizations/org-a/documents/doc-locked/rename/', 'alice', 'POST', [
            'title' => 'Nope',
        ]);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Locked', $document->title);
    }

    public function testSuccessiveRequestsDoNotLeakOrReuseContext(): void
    {
        $path = '/contextual-access/organizations/org-a/capabilities/';
        $this->assertSame(200, $this->request($path, 'alice')->getStatusCode());

        $this->memberships->revoke(new UserId('alice'), new OrganizationId('org-a'));
        $this->assertSame(403, $this->request($path, 'alice')->getStatusCode());

        $this->memberships->restore(new UserId('alice'), new OrganizationId('org-a'));
        $this->assertSame(200, $this->request($path, 'alice')->getStatusCode());
    }

    public function testAnonymousRequestsAreDeniedAtTheApplicationBoundary(): void
    {
        $request = HttpFactory::createRequestFromGlobals()
            ->withUri(new Uri('/contextual-access/organizations/org-a/documents/'))
            ->withMethod('GET');

        $this->assertSame(403, $this->app->handle($request)->getStatusCode());
    }
}
