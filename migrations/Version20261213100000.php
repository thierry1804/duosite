<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tarifs de transport configurables dans les paramètres de devis';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quote_settings
            ADD air_express_price_per_kg INT DEFAULT 95000 NOT NULL,
            ADD air_normal_price_per_kg INT DEFAULT 80000 NOT NULL,
            ADD air_min_weight_grams INT DEFAULT 200 NOT NULL,
            ADD sea_price_per_cbm INT DEFAULT 420 NOT NULL,
            ADD sea_reduced_price_per_cbm INT DEFAULT 400 NOT NULL,
            ADD sea_reduced_from_cbm DOUBLE PRECISION DEFAULT 0.3 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quote_settings
            DROP air_express_price_per_kg,
            DROP air_normal_price_per_kg,
            DROP air_min_weight_grams,
            DROP sea_price_per_cbm,
            DROP sea_reduced_price_per_cbm,
            DROP sea_reduced_from_cbm');
    }
}
