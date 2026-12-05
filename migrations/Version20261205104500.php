<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205104500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le mode de checkout Papi aux paramètres du site';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_contact_settings ADD papi_checkout_mode VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_contact_settings DROP papi_checkout_mode');
    }
}
