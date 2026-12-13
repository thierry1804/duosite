<?php

namespace App\Service;

use App\Entity\FacebookPost;
use App\Repository\FacebookPostRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Importe les publications de la page Facebook via l'API Graph.
 * Voir docs/facebook-publications.md pour la configuration.
 */
class FacebookSyncService
{
    private const API = 'https://graph.facebook.com/v24.0';
    private const LIMIT = 50;
    private const MAX_IMAGE_BYTES = 10_000_000;
    private const IMAGE_DIR = 'uploads/facebook';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly FacebookPostRepository $posts,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%env(FACEBOOK_PAGE_ID)%')]
        private readonly string $pageId,
        #[Autowire('%env(FACEBOOK_PAGE_TOKEN)%')]
        private readonly string $token,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->pageId !== '' && $this->token !== '';
    }

    /**
     * Les nouvelles publications sont masquées : seul l'administrateur les affiche.
     *
     * @return array{added: int, updated: int, hidden: int}
     *
     * @throws \RuntimeException message affichable à l'administrateur
     */
    public function sync(): array
    {
        try {
            $result = $this->import();
        } catch (\RuntimeException $e) {
            $this->writeStatus($e->getMessage());

            throw $e;
        }
        $this->writeStatus(null);

        return $result;
    }

    /** @return array{at: \DateTimeImmutable, error: ?string}|null */
    public function lastStatus(): ?array
    {
        $file = $this->statusFile();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!\is_array($data) || !isset($data['at'])) {
            return null;
        }

        return ['at' => new \DateTimeImmutable($data['at']), 'error' => $data['error'] ?? null];
    }

    /** @return array{added: int, updated: int, hidden: int} */
    private function import(): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Facebook n’est pas configuré : FACEBOOK_PAGE_ID et FACEBOOK_PAGE_TOKEN manquent.');
        }

        $result = ['added' => 0, 'updated' => 0, 'hidden' => 0];
        $seen = [];
        $oldest = null;

        foreach ($this->fetch() as $item) {
            if (!isset($item['id'], $item['created_time'], $item['permalink_url'])) {
                continue;
            }
            $publishedAt = (new \DateTimeImmutable($item['created_time']))
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            $oldest = $oldest === null ? $publishedAt : min($oldest, $publishedAt);
            $seen[$item['id']] = true;

            $post = $this->posts->findOneBy(['fbId' => $item['id']]);
            if ($post === null) {
                $post = new FacebookPost($item['id']);
                $this->entityManager->persist($post);
                ++$result['added'];
            } else {
                ++$result['updated'];
            }

            $post->setMessage((string) ($item['message'] ?? $item['story'] ?? ''))
                ->setPermalink((string) $item['permalink_url'])
                ->setPublishedAt($publishedAt);

            // Les URL d'images Facebook expirent : on garde une copie locale.
            $current = $post->getImagePath();
            if (!empty($item['full_picture']) && ($current === null || !is_file($this->projectDir.'/public/'.$current))) {
                $post->setImagePath($this->downloadImage($item['id'], $item['full_picture']));
            }
        }

        // Une publication affichée que Facebook ne renvoie plus (supprimée) est retirée du site.
        if ($oldest !== null) {
            foreach ($this->posts->findVisibleSince($oldest) as $post) {
                if (!isset($seen[$post->getFbId()])) {
                    $post->setVisible(false);
                    ++$result['hidden'];
                }
            }
        }

        $this->entityManager->flush();

        return $result;
    }

    /** @return array<int, array<string, mixed>> */
    private function fetch(): array
    {
        try {
            $response = $this->httpClient->request('GET', self::API.'/'.rawurlencode($this->pageId).'/published_posts', [
                'auth_bearer' => $this->token,
                'query' => [
                    'fields' => 'id,message,story,created_time,permalink_url,full_picture',
                    'limit' => self::LIMIT,
                ],
                'timeout' => 20,
            ]);
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new \RuntimeException('Facebook est injoignable : '.$e->getMessage(), 0, $e);
        }

        if ($status !== 200 || !isset($data['data'])) {
            throw new \RuntimeException('Facebook a refusé la demande : '.($data['error']['message'] ?? 'HTTP '.$status));
        }

        return $data['data'];
    }

    /** Retourne null si l'image ne peut pas être copiée ; la publication reste importée. */
    private function downloadImage(string $fbId, string $url): ?string
    {
        if (!str_starts_with($url, 'https://')) {
            return null;
        }

        try {
            $content = $this->httpClient->request('GET', $url, ['timeout' => 20])->getContent();
        } catch (ExceptionInterface) {
            return null;
        }

        if (\strlen($content) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $extension = [
            \IMAGETYPE_JPEG => 'jpg',
            \IMAGETYPE_PNG => 'png',
            \IMAGETYPE_WEBP => 'webp',
            \IMAGETYPE_GIF => 'gif',
        ][@getimagesizefromstring($content)[2] ?? 0] ?? null;
        if ($extension === null) {
            return null;
        }

        $directory = $this->projectDir.'/public/'.self::IMAGE_DIR;
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return null;
        }

        $path = self::IMAGE_DIR.'/'.sha1($fbId).'.'.$extension;

        return file_put_contents($this->projectDir.'/public/'.$path, $content) === false ? null : $path;
    }

    private function writeStatus(?string $error): void
    {
        $directory = \dirname($this->statusFile());
        if (is_dir($directory) || @mkdir($directory, 0775, true)) {
            @file_put_contents($this->statusFile(), json_encode(['at' => date(\DATE_ATOM), 'error' => $error]));
        }
    }

    private function statusFile(): string
    {
        return $this->projectDir.'/var/facebook_sync.json';
    }
}
