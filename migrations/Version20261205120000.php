<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée le registre des paiements Papi';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE papi_payment (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(191) NOT NULL, papi_reference VARCHAR(191) DEFAULT NULL, client_name VARCHAR(255) DEFAULT NULL, amount INT DEFAULT NULL, status VARCHAR(16) DEFAULT NULL, payment_method VARCHAR(32) DEFAULT NULL, phone VARCHAR(32) DEFAULT NULL, paid_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX uniq_papi_payment_reference (reference), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE papi_payment');
    }
}
