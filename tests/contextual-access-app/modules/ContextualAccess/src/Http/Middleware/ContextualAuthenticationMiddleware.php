<?php

declare(strict_types=1);

namespace ContextualAccess\Http\Middleware;

use ContextualAccess\Domain\User;
use ContextualAccess\Domain\UserId;
use Kaly\Auth\PermissionSet;
use Kaly\Core\HttpContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Test authentication boundary: every request rebuilds identity and global capabilities.
 */
final readonly class ContextualAuthenticationMiddleware implements MiddlewareInterface
{
    private const array USERS = [
        'alice' => 'Alice',
        'bob' => 'Bob',
    ];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = $request->getHeaderLine('X-User');
        if (isset(self::USERS[$id])) {
            $user = new User(new UserId($id), self::USERS[$id], new PermissionSet());
            HttpContext::from($request)->auth()->authenticate($user, $user->globalPermissions);
        }

        return $handler->handle($request);
    }
}
