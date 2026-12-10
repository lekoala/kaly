<?php

declare(strict_types=1);

namespace ContextualAccess\Http;

use ContextualAccess\Domain\AccessDeniedException;
use ContextualAccess\Domain\User;
use ContextualAccess\Domain\UserId;
use Kaly\Core\HttpContext;

/**
 * Stateless projection from the request identity to the application actor.
 */
final readonly class CurrentActor
{
    public function id(HttpContext $ctx): UserId
    {
        if (!$ctx->auth()->isAuthenticated()) {
            throw AccessDeniedException::unauthenticated();
        }

        return $ctx->auth()->principalAs(User::class)->id;
    }
}
