<?php

declare(strict_types=1);

namespace MulerTech\SeoBundle\EventListener;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Sends `/index.php/page` to `/page`: a web server that lets the front controller be named in
 * the address serves the whole site twice, and search engines index both copies.
 */
final readonly class IndexPhpRedirectListener
{
    public function __construct(
        private string $environment,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // Only a page can be a duplicate, and a redirected POST would lose its body.
        if ('prod' !== $this->environment || !$event->isMainRequest() || !$request->isMethodSafe()) {
            return;
        }

        $baseUrl = $request->getBaseUrl();

        if (!str_ends_with($baseUrl, '/index.php')) {
            return;
        }

        $queryString = $request->getQueryString();

        $event->setResponse(new RedirectResponse(
            $request->getSchemeAndHttpHost()
                .substr($baseUrl, 0, -\strlen('/index.php'))
                .$request->getPathInfo()
                .(null === $queryString ? '' : '?'.$queryString),
            Response::HTTP_MOVED_PERMANENTLY,
        ));
    }
}
