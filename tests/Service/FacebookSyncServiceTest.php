<?php

namespace App\Tests\Service;

use App\Entity\FacebookPost;
use App\Repository\FacebookPostRepository;
use App\Service\FacebookSyncService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FacebookSyncServiceTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/fb_'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (['/public/uploads/facebook/*', '/var/*'] as $pattern) {
            array_map('unlink', glob($this->dir.$pattern) ?: []);
        }
        foreach (['/public/uploads/facebook', '/public/uploads', '/public', '/var', ''] as $sub) {
            if (is_dir($this->dir.$sub)) {
                rmdir($this->dir.$sub);
            }
        }
    }

    public function testNewPostIsImportedHiddenWithLocalImage(): void
    {
        $persisted = null;
        $posts = $this->createStub(FacebookPostRepository::class);
        $posts->method('findVisibleSince')->willReturn([]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $entityManager->method('persist')->willReturnCallback(function (object $o) use (&$persisted): void {
            $persisted = $o;
        });

        $http = new MockHttpClient([
            $this->feed([$this->item('1_2') + ['full_picture' => 'https://scontent.example/a.png']]),
            new MockResponse(base64_decode(self::PNG)),
        ]);

        $result = $this->service($http, $posts, $entityManager)->sync();

        self::assertSame(['added' => 1, 'updated' => 0, 'hidden' => 0], $result);
        self::assertInstanceOf(FacebookPost::class, $persisted);
        self::assertFalse($persisted->isVisible());
        self::assertSame('Bonjour', $persisted->getMessage());
        self::assertFileExists($this->dir.'/public/'.$persisted->getImagePath());
    }

    public function testExistingChoiceIsKeptAndRemovedPostIsHidden(): void
    {
        $kept = (new FacebookPost('1_2'))->setVisible(true);
        $removed = (new FacebookPost('1_3'))->setVisible(true);
        $posts = $this->createStub(FacebookPostRepository::class);
        $posts->method('findOneBy')->willReturn($kept);
        $posts->method('findVisibleSince')->willReturn([$kept, $removed]);

        $result = $this->service(
            new MockHttpClient([$this->feed([$this->item('1_2')])]),
            $posts,
            $this->createStub(EntityManagerInterface::class),
        )->sync();

        self::assertSame(['added' => 0, 'updated' => 1, 'hidden' => 1], $result);
        self::assertTrue($kept->isVisible());
        self::assertFalse($removed->isVisible());
    }

    public function testApiErrorIsReportedAndRemembered(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');
        $service = $this->service(
            new MockHttpClient([new MockResponse('{"error":{"message":"Invalid token"}}', ['http_code' => 400])]),
            $this->createStub(FacebookPostRepository::class),
            $entityManager,
        );

        try {
            $service->sync();
            self::fail('Une exception était attendue.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Invalid token', $e->getMessage());
        }

        self::assertStringContainsString('Invalid token', (string) $service->lastStatus()['error']);
    }

    private function service(MockHttpClient $http, FacebookPostRepository $posts, EntityManagerInterface $entityManager): FacebookSyncService
    {
        return new FacebookSyncService($http, $posts, $entityManager, '1', 'token', $this->dir);
    }

    /** @return array<string, string> */
    private function item(string $id): array
    {
        return [
            'id' => $id,
            'message' => 'Bonjour',
            'created_time' => '2026-12-01T10:00:00+0000',
            'permalink_url' => 'https://www.facebook.com/duoimportmdg/posts/'.$id,
        ];
    }

    private function feed(array $items): MockResponse
    {
        return new MockResponse(json_encode(['data' => $items]));
    }
}
