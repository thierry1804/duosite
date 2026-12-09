<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209175903 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ouvre le suivi logistique des commandes (achat, dépôt Chine, fret, remise client)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE fulfillment_cases (
          id INT AUTO_INCREMENT NOT NULL,
          quote_id INT DEFAULT NULL,
          import_order_id INT DEFAULT NULL,
          reference VARCHAR(40) NOT NULL,
          client_name VARCHAR(200) NOT NULL,
          client_email VARCHAR(180) NOT NULL,
          delivery_address LONGTEXT DEFAULT NULL,
          preferred_mode VARCHAR(32) DEFAULT NULL,
          confirmed_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          floor VARCHAR(32) DEFAULT NULL,
          awaiting_departure TINYINT(1) DEFAULT 0 NOT NULL,
          next_departure_on DATE DEFAULT NULL COMMENT \'(DC2Type:date_immutable)\',
          supplier_delay TINYINT(1) DEFAULT 0 NOT NULL,
          customs_hold TINYINT(1) DEFAULT 0 NOT NULL,
          customs_note LONGTEXT DEFAULT NULL,
          created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          UNIQUE INDEX UNIQ_FD6FE1C2DB805178 (quote_id),
          UNIQUE INDEX UNIQ_FD6FE1C22430D3C2 (import_order_id),
          PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE fulfillment_lines (
          id INT AUTO_INCREMENT NOT NULL,
          fulfillment_case_id INT NOT NULL,
          shipment_id INT DEFAULT NULL,
          label VARCHAR(180) NOT NULL,
          quantity INT NOT NULL,
          purchased TINYINT(1) DEFAULT 0 NOT NULL,
          purchased_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          supplier_reference VARCHAR(100) DEFAULT NULL,
          expected_warehouse_on DATE DEFAULT NULL COMMENT \'(DC2Type:date_immutable)\',
          received TINYINT(1) DEFAULT 0 NOT NULL,
          received_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          quantity_received INT DEFAULT NULL,
          warehoused TINYINT(1) DEFAULT 0 NOT NULL,
          warehoused_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          inspection VARCHAR(16) DEFAULT NULL,
          INDEX IDX_AE756EDFA0AF4299 (fulfillment_case_id),
          INDEX IDX_AE756EDF7BE036FC (shipment_id),
          PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE fulfillment_shipments (
          id INT AUTO_INCREMENT NOT NULL,
          fulfillment_case_id INT NOT NULL,
          legacy TINYINT(1) DEFAULT 0 NOT NULL,
          shipping_mode VARCHAR(32) DEFAULT NULL,
          weight_kg NUMERIC(10, 3) DEFAULT NULL,
          volume_m3 NUMERIC(10, 3) DEFAULT NULL,
          freight_cost NUMERIC(12, 2) DEFAULT NULL,
          goods_value NUMERIC(12, 2) DEFAULT NULL,
          quoted_freight NUMERIC(12, 2) DEFAULT NULL,
          transport_reference VARCHAR(100) DEFAULT NULL,
          departed TINYINT(1) DEFAULT 0 NOT NULL,
          departed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          eta_on DATE DEFAULT NULL COMMENT \'(DC2Type:date_immutable)\',
          arrived TINYINT(1) DEFAULT 0 NOT NULL,
          arrived_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          arrival_place VARCHAR(150) DEFAULT NULL,
          available TINYINT(1) DEFAULT 0 NOT NULL,
          available_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          handover_mode VARCHAR(16) DEFAULT NULL,
          handover_place LONGTEXT DEFAULT NULL,
          handed_over TINYINT(1) DEFAULT 0 NOT NULL,
          handed_over_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
          received_by VARCHAR(150) DEFAULT NULL,
          INDEX IDX_444DE7B1A0AF4299 (fulfillment_case_id),
          PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE
          fulfillment_cases
        ADD
          CONSTRAINT FK_FD6FE1C2DB805178 FOREIGN KEY (quote_id) REFERENCES quotes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE
          fulfillment_cases
        ADD
          CONSTRAINT FK_FD6FE1C22430D3C2 FOREIGN KEY (import_order_id) REFERENCES import_orders (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE
          fulfillment_lines
        ADD
          CONSTRAINT FK_AE756EDFA0AF4299 FOREIGN KEY (fulfillment_case_id) REFERENCES fulfillment_cases (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE
          fulfillment_lines
        ADD
          CONSTRAINT FK_AE756EDF7BE036FC FOREIGN KEY (shipment_id) REFERENCES fulfillment_shipments (id) ON DELETE
        SET
          NULL');
        $this->addSql('ALTER TABLE
          fulfillment_shipments
        ADD
          CONSTRAINT FK_444DE7B1A0AF4299 FOREIGN KEY (fulfillment_case_id) REFERENCES fulfillment_cases (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE fulfillment_cases DROP FOREIGN KEY FK_FD6FE1C2DB805178');
        $this->addSql('ALTER TABLE fulfillment_cases DROP FOREIGN KEY FK_FD6FE1C22430D3C2');
        $this->addSql('ALTER TABLE fulfillment_lines DROP FOREIGN KEY FK_AE756EDFA0AF4299');
        $this->addSql('ALTER TABLE fulfillment_lines DROP FOREIGN KEY FK_AE756EDF7BE036FC');
        $this->addSql('ALTER TABLE fulfillment_shipments DROP FOREIGN KEY FK_444DE7B1A0AF4299');
        $this->addSql('DROP TABLE fulfillment_cases');
        $this->addSql('DROP TABLE fulfillment_lines');
        $this->addSql('DROP TABLE fulfillment_shipments');
    }
}
