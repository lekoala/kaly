<?php

declare(strict_types=1);

namespace ContextualAccess\Http\Middleware;

use ContextualAccess\Domain\InMemoryUserRepository;
use ContextualAccess\Domain\UserId;
use Kaly\Core\HttpContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Test authentication boundary: every request reloads identity and global capabilities.
 */
final readonly class ContextualAuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private InMemoryUserRepository $users,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = $request->getHeaderLine('X-User');
        if ($id !== '') {
            $user = $this->users->find(new UserId($id));
            if ($user !== null) {
                HttpContext::from($request)->auth()->authenticate($user, $user->globalPermissions);
            }
        }

        return $handler->handle($request);
    }
}
