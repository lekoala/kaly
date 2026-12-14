<?php

declare(strict_types=1);

namespace Kaly\Test;

use Kaly\Mago\Attribute\TestOnly;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * @internal A handler that instantly returns a pre-determined response.
 */
#[TestOnly]
final class PredefinedResponseHandler implements RequestHandlerInterface
{
    private ResponseInterface $response;

    public function __construct(ResponseInterface $response)
    {
        $this->response = $response;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->response;
    }
}
