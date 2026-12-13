<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commande directe : request_type, champs QuoteItem, variantes, valid_until offre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE quotes ADD request_type VARCHAR(20) NOT NULL DEFAULT 'search'");
        $this->addSql('ALTER TABLE quote_items ADD product_url VARCHAR(1000) DEFAULT NULL');
        $this->addSql('ALTER TABLE quote_items ADD price_cny_client NUMERIC(12, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE quote_items ADD variant_name VARCHAR(255) DEFAULT NULL');
        $this->addSql("ALTER TABLE quote_items ADD if_unavailable VARCHAR(20) DEFAULT 'contact'");
        $this->addSql('ALTER TABLE quote_items ADD note LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE quote_items CHANGE product_type product_type VARCHAR(50) DEFAULT NULL');
        $this->addSql('ALTER TABLE quote_items CHANGE description description LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE quote_offers ADD valid_until DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE quote_item_variants (
            id INT AUTO_INCREMENT NOT NULL,
            quote_item_id INT NOT NULL,
            color VARCHAR(100) DEFAULT NULL,
            size VARCHAR(100) DEFAULT NULL,
            quantity INT NOT NULL,
            INDEX IDX_QIV_QUOTE_ITEM (quote_item_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_QIV_QUOTE_ITEM FOREIGN KEY (quote_item_id) REFERENCES quote_items (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE quote_item_variants');
        $this->addSql('ALTER TABLE quote_offers DROP valid_until');
        $this->addSql('ALTER TABLE quote_items DROP product_url, DROP price_cny_client, DROP variant_name, DROP if_unavailable, DROP note');
        $this->addSql('ALTER TABLE quote_items CHANGE product_type product_type VARCHAR(50) NOT NULL');
        $this->addSql('ALTER TABLE quote_items CHANGE description description LONGTEXT NOT NULL');
        $this->addSql('ALTER TABLE quotes DROP request_type');
    }
}
