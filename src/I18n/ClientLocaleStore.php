<?php

namespace App\I18n;

use Doctrine\DBAL\Connection;

/**
 * Langue choisie par un client, retenue par adresse e-mail pour ses e-mails et PDF.
 * Table à part : les tables métier ne changent pas.
 */
class ClientLocaleStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function get(string $email): string
    {
        try {
            $locale = $this->connection->fetchOne('SELECT locale FROM client_locale WHERE email = ?', [$this->key($email)]);
        } catch (\Throwable) {
            return TranslationStore::DEFAULT_LOCALE;
        }

        return \in_array($locale, TranslationStore::LOCALES, true) ? $locale : TranslationStore::DEFAULT_LOCALE;
    }

    public function remember(string $email, string $locale): void
    {
        $email = $this->key($email);
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL) || \strlen($email) > 180) {
            return;
        }

        try {
            $this->connection->delete('client_locale', ['email' => $email]);
            // Le français est la valeur par défaut : inutile de l'enregistrer
            if (TranslationStore::DEFAULT_LOCALE !== $locale) {
                $this->connection->insert('client_locale', [
                    'email' => $email,
                    'locale' => $locale,
                    'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                ]);
            }
        } catch (\Throwable) {
            // Table absente : les e-mails restent en français.
        }
    }

    private function key(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
