<?php

namespace App\Controller;

use App\I18n\HtmlTranslator;
use App\I18n\TranslationStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/translations')]
#[IsGranted('ROLE_ADMIN')]
class AdminTranslationController extends AbstractController
{
    private const PER_PAGE = 50;

    public function __construct(private readonly TranslationStore $store)
    {
    }

    #[Route('', name: 'app_admin_translations', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $sources = array_map('strval', array_keys(
            $this->store->defaults('mg') + $this->store->overrides('mg') + $this->store->overrides('fr')
        ));
        $sources = array_values(array_unique([...$sources, ...$this->store->scriptSources()]));

        $rows = array_map(fn (string $source) => [
            'source' => $source,
            'fr' => $this->store->get('fr', $source) ?? $source,
            'mg' => $this->store->get('mg', $source) ?? '',
            'edited' => isset($this->store->overrides('mg')[$source]) || isset($this->store->overrides('fr')[$source]),
        ], $sources);

        $query = trim($request->query->getString('q'));
        $filter = $request->query->getString('filter');
        $rows = array_values(array_filter($rows, static function (array $row) use ($query, $filter): bool {
            if ('missing' === $filter && '' !== $row['mg']) {
                return false;
            }
            if ('edited' === $filter && !$row['edited']) {
                return false;
            }

            return '' === $query || false !== mb_stripos($row['source'] . ' ' . $row['fr'] . ' ' . $row['mg'], $query);
        }));

        $pages = max(1, (int) ceil(\count($rows) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return $this->render('admin/translations.html.twig', [
            'rows' => \array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'total' => \count($rows),
            'page' => $page,
            'pages' => $pages,
            'q' => $query,
            'filter' => $filter,
        ]);
    }

    #[Route('/save', name: 'app_admin_translation_save', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        if (!$this->isCsrfTokenValid('i18n', (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'Session expirée : rechargez la page.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        $source = \is_array($data) && \is_string($data['source'] ?? null) ? $data['source'] : '';
        if ('' === $source || \strlen($source) > 20000) {
            return $this->json(['error' => 'Texte manquant.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $values = [];
        foreach (TranslationStore::LOCALES as $locale) {
            $value = !empty($data['revert']) ? '' : $data[$locale] ?? null;
            if (!\is_string($value)) {
                continue;
            }
            $value = trim($value);
            if ('' !== $value && !HtmlTranslator::placeholdersMatch($source, $value)) {
                return $this->json(['error' => sprintf(
                    'Version %s : gardez exactement les mêmes repères ({1}, <1>…</1>) que dans le texte d’origine.',
                    strtoupper($locale)
                )], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $values[$locale] = $value;
        }

        try {
            foreach ($values as $locale => $value) {
                $this->store->save($locale, $source, $value);
            }
        } catch (\Throwable) {
            return $this->json(['error' => 'Enregistrement impossible : la table des traductions n’existe peut-être pas encore (migration à exécuter).'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->json([
            'fr' => $this->store->get('fr', $source) ?? $source,
            'mg' => $this->store->get('mg', $source) ?? '',
        ]);
    }
}
