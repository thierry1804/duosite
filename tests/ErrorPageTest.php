<?php

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class ErrorPageTest extends TestCase
{
    public function testUnknownFrenchUrlShowsNotFoundPage(): void
    {
        $response = $this->handle('/page-inexistante-xyz');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('Page introuvable', (string) $response->getContent());
        self::assertStringNotContainsString('Internal Server Error', (string) $response->getContent());
    }

    public function testAdminRootRedirectsToLoginWhenAnonymous(): void
    {
        $response = $this->follow('/admin/');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Connexion', (string) $response->getContent());
        self::assertStringNotContainsString('Internal Server Error', (string) $response->getContent());
        self::assertStringNotContainsString('Une erreur est survenue', (string) $response->getContent());
    }

    public function testUnknownMalagasyUrlShowsNotFoundPage(): void
    {
        $response = $this->handle('/mg/page-inexistante-xyz');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('Tsy hita ny pejy', (string) $response->getContent());
        self::assertStringNotContainsString('Internal Server Error', (string) $response->getContent());
    }

    public function testLoginPageDoesNotLeakTemplateComment(): void
    {
        $response = $this->handle('/login');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('#}', (string) $response->getContent());
        self::assertStringContainsString('Connexion', (string) $response->getContent());
    }

    private function handle(string $path): \Symfony\Component\HttpFoundation\Response
    {
        // L'env test suffixe la base (_test), inaccessible ici : on rend comme en prod.
        $kernel = new Kernel('dev', false);
        $request = Request::create($path);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $kernel->shutdown();

        return $response;
    }

    private function follow(string $path): \Symfony\Component\HttpFoundation\Response
    {
        for ($i = 0; $i < 5; ++$i) {
            $response = $this->handle($path);
            if (!$response->isRedirect()) {
                return $response;
            }
            $location = (string) $response->headers->get('Location');
            $path = parse_url($location, PHP_URL_PATH) ?: $location;
        }

        self::fail('Trop de redirections pour '.$path);
    }
}
