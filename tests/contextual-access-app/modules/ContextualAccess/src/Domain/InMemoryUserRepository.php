<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use Kaly\Auth\PermissionSet;

final class InMemoryUserRepository
{
    /** @var array<string,User> */
    private array $users;

    public function __construct()
    {
        $this->users = [
            'alice' => new User(new UserId('alice'), 'Alice', new PermissionSet()),
            'bob' => new User(new UserId('bob'), 'Bob', new PermissionSet()),
        ];
    }

    public function find(UserId $id): ?User
    {
        return $this->users[$id->value] ?? null;
    }
}
