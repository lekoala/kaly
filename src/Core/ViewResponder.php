<?php

declare(strict_types=1);

namespace Kaly\Core;

use Kaly\Asset\AssetsInterface;
use Kaly\Asset\AssetView;
use Kaly\Asset\NullAssets;
use Kaly\Auth\AuthView;
use Kaly\Ex;
use Kaly\Http\ContentType;
use Kaly\Http\Csrf\Csrf;
use Kaly\Http\Csrf\CsrfView;
use Kaly\I18n\LocaleResolver;
use Kaly\I18n\LocalizedTranslator;
use Kaly\I18n\TranslatorInterface;
use Kaly\Router\ModuleNamespaceResolverInterface;
use Kaly\Router\RouterInterface;
use Kaly\Router\UrlView;
use Kaly\Util\Str;
use Kaly\View\RendererInterface;
use Kaly\View\TemplateLocatorInterface;
use Kaly\View\View;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** Renders controller and error views with the current request's capabilities. */
final class ViewResponder
{
    public function __construct(
        private TranslatorInterface $translator,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private RouterInterface $router,
        private ?RendererInterface $renderer = null,
        private ?AssetsInterface $assets = null,
        private ?Csrf $csrf = null,
        private LocaleResolver $localeResolver = new LocaleResolver(),
    ) {
        $this->assets ??= new NullAssets();
        $this->csrf ??= new Csrf();
    }

    /**
     * Controller views resolve module-first; application error views opt out
     * because their selector is independent of the route that failed.
     */
    public function respond(View $view, HttpContext $ctx, bool $moduleFirst = true): ResponseInterface
    {
        $start = $ctx->profile() !== null ? hrtime(true) : null;
        try {
            return $this->renderResponse($view, $ctx, $moduleFirst);
        } finally {
            if ($start !== null) {
                $ctx->profile()?->record('view', hrtime(true) - $start);
            }
        }
    }

    private function renderResponse(View $view, HttpContext $ctx, bool $moduleFirst): ResponseInterface
    {
        if ($this->renderer === null) {
            throw new Ex(
                'A View was returned but no renderer is configured: install lekoala/kaly-tpl for the default renderer or bind a Kaly\View\RendererInterface implementation',
            );
        }
        $renderer = $this->renderer;
        if (!$ctx->hasLocale()) {
            $ctx->useLocale($this->localeResolver->resolve($ctx->request()));
        }
        $assets = $this->assets;
        $csrf = $this->csrf;
        assert($assets !== null && $csrf !== null);

        $locale = $ctx->locale();
        $environment = new RenderEnvironment(
            i18n: new LocalizedTranslator($this->translator, $locale),
            url: new UrlView($this->router, $locale),
            asset: new AssetView($assets),
            auth: new AuthView($ctx->auth()),
            csrf: new CsrfView($csrf, $ctx->session(...)),
            csp: $ctx->csp(),
        );
        $shared = $environment->variables();
        $this->assertNoReservedVariable($view->data, $shared);

        $template = $moduleFirst ? $this->resolveTemplate($view->template, $ctx) : $view->template;

        return $this->responseFactory
            ->createResponse($view->status)
            ->withHeader('Content-Type', ContentType::HTML)
            ->withBody($this->streamFactory->createStream($renderer->render($template, $view->data, $shared)));
    }

    /**
     * Unnamespaced controller views belong to the rendering module first.
     * Explicitly namespaced templates and route-less renders keep their name:
     * without a route there is no module context to infer. When the renderer
     * cannot locate templates, resolution stays entirely engine-owned.
     */
    private function resolveTemplate(string $template, HttpContext $ctx): string
    {
        if (
            str_starts_with($template, '@')
            || str_contains($template, '::')
            || !$this->renderer instanceof TemplateLocatorInterface
            || !$ctx->hasRoute()
        ) {
            return $template;
        }

        $route = $ctx->route();
        $moduleId = $route->moduleId;
        if ($moduleId === null && $route->module !== null) {
            $moduleId = $this->router instanceof ModuleNamespaceResolverInterface ? $this->router->moduleId($route->module) : null;
            // A custom RouterInterface may not expose its exact module map. Only
            // the conventional single-segment spelling (`Shop` => `shop`) can be
            // derived safely; a nested custom namespace never guesses a module id.
            if ($moduleId === null && !str_contains($route->module, '\\')) {
                $moduleId = Str::decamelize($route->module);
            }
        }
        if ($moduleId === null || $moduleId === '') {
            return $template;
        }

        $namespaced = '@' . $moduleId . '/' . $template;
        return $this->renderer->has($namespaced) ? $namespaced : $template;
    }

    /**
     * Page data can never replace a capability of the render.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $shared
     */
    private function assertNoReservedVariable(array $data, array $shared): void
    {
        $reserved = array_keys(array_intersect_key($shared, $data));
        if ($reserved === []) {
            return;
        }

        sort($reserved);
        $names = implode("', '", $reserved);
        throw new Ex(
            count($reserved) === 1
                ? "View data cannot contain the reserved variable '{$names}'"
                : "View data cannot contain the reserved variables '{$names}'",
        );
    }
}
