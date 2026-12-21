<?php

declare(strict_types=1);

namespace Kaly\Http\Cookie;

use JsonSerializable;
use Kaly\Clock\SystemClock;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Request-scoped cookies, read from the PSR-7 request and emitted as
 * Set-Cookie headers on the PSR-7 response. Kaly never emits cookies through
 * PHP globals (no setcookie() call anywhere on this path).
 *
 * Cookies carry strings: non-string values given to set() are JSON-encoded.
 * Change tracking drives emission: untouched cookies cost nothing, removed or
 * emptied cookies emit an expired Set-Cookie.
 *
 * @link https://github.com/dflydev/dflydev-fig-cookies
 * @link https://github.com/yiisoft/cookies
 * @link https://github.com/hansott/psr7-cookies
 *
 * @phpstan-type CookieParams array{lifetime?:int,path?:string,domain?:string,secure?:bool,httponly?:bool,samesite?:string,partitioned?:bool}
 */
final class Cookies implements JsonSerializable
{
    /**
     * @var array<string,string>
     */
    protected array $data = [];
    /**
     * @var array<string,string>
     */
    protected array $originalData = [];
    /**
     * @var array<string,CookieParams>
     */
    protected array $params = [];
    protected bool $https;

    public function __construct(
        ServerRequestInterface $request,
        protected CookiePolicy $policy,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        $this->https = $request->getUri()->getScheme() === 'https';
        foreach ($request->getCookieParams() as $k => $v) {
            // PSR-7 allows array values (eg: foo[]=bar); store a string baseline
            if (is_array($v)) {
                $parts = [];
                foreach ($v as $part) {
                    if (is_scalar($part)) {
                        $parts[] = (string) $part;
                    }
                }
                $this->data[(string) $k] = implode(',', $parts);
            } elseif (is_scalar($v)) {
                $this->data[(string) $k] = (string) $v;
            } else {
                $this->data[(string) $k] = '';
            }
        }
        $this->originalData = $this->data;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->data[$key] ?? $default;
    }

    /**
     * @param mixed $value Strings are stored as-is, anything else is JSON-encoded
     */
    public function set(string $key, mixed $value): void
    {
        if (!is_string($value)) {
            $value = json_encode($value) ?: '';
        }
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function clear(): void
    {
        $this->data = [];
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function hasChanged(): bool
    {
        return $this->data !== $this->originalData;
    }

    /**
     * @return array<string,array{0:?string,1:?string}>
     */
    public function getChanges(): array
    {
        $arr = [];
        // Compare the union of old and new keys so that removed cookies are
        // represented (with a null value) and get their Set-Cookie emitted.
        $keys = array_unique(array_merge(array_keys($this->originalData), array_keys($this->data)));
        foreach ($keys as $k) {
            $old = $this->originalData[$k] ?? null;
            $new = $this->data[$k] ?? null;
            if ($old !== $new) {
                $arr[$k] = [$old, $new];
            }
        }
        return $arr;
    }

    /**
     * A cookie is deleted when it is removed or set to an empty value.
     */
    protected static function isRemoval(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    /**
     * @return array<string,string>
     */
    public function all(): array
    {
        return $this->data;
    }

    public function isEmpty(): bool
    {
        return !count($this->data);
    }

    public function jsonSerialize(): object
    {
        return (object) $this->data;
    }

    /**
     * @param string $key
     * @param string $value
     * @param CookieParams $params
     * @return void
     */
    public function setWithParams(string $key, string $value, array $params = []): void
    {
        $this->set($key, $value);
        if (!empty($params)) {
            $this->params[$key] = $params;
        }
    }

    /**
     * @param string $key
     * @return CookieParams|null
     */
    public function getParams(string $key): ?array
    {
        return $this->params[$key] ?? null;
    }

    /**
     * @param string $key
     * @param CookieParams $params
     * @return void
     */
    public function setParams(string $key, array $params = []): void
    {
        $this->params[$key] = $params;
    }

    /**
     * The application baseline this instance builds its cookies from.
     *
     * Like the session cookie, an https request makes cookies Secure unless
     * the policy decides: behind a TLS-terminating proxy, the TrustedProxy
     * middleware restores the scheme first.
     *
     * @return CookieParams
     */
    protected function baselineParams(): array
    {
        /** @var CookieParams $params */
        $params = array_merge(session_get_cookie_params(), $this->policy->toArray());
        if ($this->policy->secure === null && $this->https) {
            $params['secure'] = true;
        }
        return $params;
    }

    public function addToResponse(ResponseInterface $response): ResponseInterface
    {
        // Application cookies share the CookiePolicy baseline with the
        // session cookie, rather than whatever php.ini happens to hold.
        $defaultParams = $this->baselineParams();

        foreach ($this->getChanges() as $name => $arr) {
            $value = $arr[1];
            /** @var CookieParams $params */
            $params = array_merge($defaultParams, $this->getParams($name) ?? []);

            $isRemoval = self::isRemoval($value);
            $stringValue = is_scalar($value) ? (string) $value : '';
            $cookie = $this->buildSetCookieHeader($name, $isRemoval ? '' : $stringValue, $params, $isRemoval);

            $response = $response->withAddedHeader('Set-Cookie', $cookie);
        }

        return $response;
    }

    /**
     * Build a raw Set-Cookie header value.
     *
     * Thin wrapper over SetCookieHeader: the params travel implicitly so
     * call sites stay intention-revealing.
     *
     * @param CookieParams $params
     */
    protected function buildSetCookieHeader(string $name, string $value, array $params, bool $expire = false): string
    {
        return SetCookieHeader::build($name, $value, $params, $expire, $this->clock);
    }
}
