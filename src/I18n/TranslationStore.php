<?php

namespace App\I18n;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Traductions : valeurs par défaut versionnées (translations/<langue>.php),
 * remplacées par les corrections saisies en admin (table `translation`).
 * Si la table manque, le site fonctionne avec les seules valeurs par défaut.
 */
class TranslationStore implements ResetInterface
{
    public const DEFAULT_LOCALE = 'fr';
    public const LOCALES = ['fr', 'mg'];

    /** @var array<string, array<string, string>> */
    private array $overrides = [];
    /** @var array<string, array<string, string>> */
    private array $defaults = [];

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%/translations')]
        private readonly string $directory,
    ) {
    }

    /** @return array<string, string> clé => texte */
    public function defaults(string $locale): array
    {
        if (!isset($this->defaults[$locale])) {
            $file = $this->directory . '/' . $locale . '.php';
            $this->defaults[$locale] = is_file($file) ? require $file : [];
        }

        return $this->defaults[$locale];
    }

    /** @return array<string, string> clé => texte corrigé en admin */
    public function overrides(string $locale): array
    {
        if (!isset($this->overrides[$locale])) {
            $this->overrides[$locale] = [];
            try {
                $rows = $this->connection->fetchAllAssociative('SELECT source, value FROM translation WHERE locale = ?', [$locale]);
                foreach ($rows as $row) {
                    $this->overrides[$locale][$row['source']] = $row['value'];
                }
            } catch (\Throwable) {
                // Table absente (migration pas encore exécutée) : on garde les valeurs par défaut.
            }
        }

        return $this->overrides[$locale];
    }

    public function get(string $locale, string $source): ?string
    {
        return $this->overrides($locale)[$source] ?? $this->defaults($locale)[$source] ?? null;
    }

    /** Enregistre une correction ; vide ou égale à la valeur d'origine, elle est supprimée. */
    public function save(string $locale, string $source, string $value): void
    {
        $value = trim($value);
        $original = $this->defaults($locale)[$source] ?? (self::DEFAULT_LOCALE === $locale ? $source : null);
        $criteria = ['locale' => $locale, 'source_hash' => sha1($source)];

        $this->connection->delete('translation', $criteria);
        if ('' !== $value && $value !== $original) {
            $this->connection->insert('translation', $criteria + [
                'source' => $source,
                'value' => $value,
                'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ]);
        }

        unset($this->overrides[$locale]);
    }

    /** @return list<string> textes affichés par le JavaScript */
    public function scriptSources(): array
    {
        $file = $this->directory . '/js.php';

        return is_file($file) ? require $file : [];
    }

    public function reset(): void
    {
        $this->overrides = [];
    }
}
