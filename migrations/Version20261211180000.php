<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211180000 extends AbstractMigration
{
    private const OLD_SENTENCE = "Les <strong>2 premiers articles</strong> d'une demande de devis sont <strong>gratuits</strong>. Au-delà de 2 articles, chaque article supplémentaire est facturé <strong>2 500 Ar</strong>.";

    private const NEW_SENTENCE = "Les <strong>2 premiers articles</strong> d'un compte sont <strong>gratuits</strong>, toutes demandes confondues. Chaque article au-delà est facturé <strong>2 500 Ar</strong>.";

    public function getDescription(): string
    {
        return 'CGV : 2 articles gratuits par compte, toutes demandes confondues';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "UPDATE legal_page SET content = REPLACE(content, ?, ?), updated_at = NOW() WHERE slug = 'cgv'",
            [self::OLD_SENTENCE, self::NEW_SENTENCE]
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "UPDATE legal_page SET content = REPLACE(content, ?, ?), updated_at = NOW() WHERE slug = 'cgv'",
            [self::NEW_SENTENCE, self::OLD_SENTENCE]
        );
    }
}
