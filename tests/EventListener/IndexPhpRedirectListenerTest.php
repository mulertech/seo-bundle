<?php

declare(strict_types=1);

namespace MulerTech\SeoBundle\Tests\EventListener;

use MulerTech\SeoBundle\EventListener\IndexPhpRedirectListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class IndexPhpRedirectListenerTest extends TestCase
{
    #[DataProvider('duplicates')]
    public function testAnAddressNamingTheFrontControllerLeadsToTheCleanOne(string $uri, string $expected, string $script = '/index.php'): void
    {
        $response = $this->handle($uri, script: $script)->getResponse();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(301, $response->getStatusCode());
        self::assertSame($expected, $response->getTargetUrl());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function duplicates(): iterable
    {
        yield 'page' => ['/index.php/blog/my-article', 'http://localhost/blog/my-article'];
        yield 'query string' => ['/index.php/blog?page=2&tag=symfony', 'http://localhost/blog?page=2&tag=symfony'];
        yield 'home page' => ['/index.php', 'http://localhost/'];
        yield 'site in a subdirectory' => ['/shop/index.php/cart', 'http://localhost/shop/cart', '/shop/index.php'];
    }

    public function testACleanAddressIsServed(): void
    {
        self::assertNull($this->handle('/blog/my-article')->getResponse());
    }

    public function testARequestCarryingABodyIsServed(): void
    {
        self::assertNull($this->handle('/index.php/webhook', method: 'POST')->getResponse());
    }

    public function testASubRequestIsServed(): void
    {
        self::assertNull($this->handle('/index.php/blog', type: HttpKernelInterface::SUB_REQUEST)->getResponse());
    }

    public function testADevelopmentServerKeepsItsAddresses(): void
    {
        self::assertNull($this->handle('/index.php/blog', environment: 'dev')->getResponse());
    }

    private function handle(
        string $uri,
        string $method = 'GET',
        int $type = HttpKernelInterface::MAIN_REQUEST,
        string $environment = 'prod',
        string $script = '/index.php',
    ): RequestEvent {
        $request = Request::create($uri, $method, server: ['SCRIPT_NAME' => $script, 'SCRIPT_FILENAME' => $script, 'PHP_SELF' => $script]);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type);

        (new IndexPhpRedirectListener($environment))($event);

        return $event;
    }
}
