<?php

declare(strict_types=1);

namespace ConsumerProof\Controller;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

final class ProofController
{
    public function home(): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'text/plain'], 'home');
    }

    public function json(): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'application/json'], '{"available":true}');
    }

    public function login(): ResponseInterface
    {
        return new Response(303, [
            'Location' => '/me',
            'Set-Cookie' => 'proof=yes',
        ]);
    }

    public function me(): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'text/plain'], 'me');
    }
}
