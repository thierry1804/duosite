<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213180000 extends AbstractMigration
{
    private const AIR = "Après la validation de votre commande, la réception des articles à l'entrepôt peut prendre 3 à 7 jours, selon le fournisseur et sa province.";

    public function getDescription(): string
    {
        return 'Modes d\'envoi gérés en base : table shipping_mode, devise des options d\'offre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shipping_mode (
            id INT AUTO_INCREMENT NOT NULL,
            code VARCHAR(32) NOT NULL,
            name VARCHAR(50) NOT NULL,
            min_days INT NOT NULL,
            max_days INT NOT NULL,
            billing_unit VARCHAR(3) NOT NULL,
            currency VARCHAR(3) NOT NULL,
            price DOUBLE PRECISION NOT NULL,
            reduced_price DOUBLE PRECISION DEFAULT NULL,
            reduced_from DOUBLE PRECISION DEFAULT NULL,
            min_quantity DOUBLE PRECISION DEFAULT NULL,
            description LONGTEXT DEFAULT NULL,
            icon VARCHAR(20) NOT NULL,
            position INT NOT NULL,
            active TINYINT(1) NOT NULL,
            UNIQUE INDEX UNIQ_676D1A977153098 (code),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $express = 'Les départs sont effectués chaque lundi et jeudi matin. '.self::AIR."\nLe délai de transport express (3 à 5 jours) commence à être compté à partir du jour du départ du vol.\nLe poids minimum facturé est de 200 g. Tout article de moins de 200 g sera donc facturé à 200 g.\nLes frais d'expédition sont calculés au kilo.";
        $normal = 'Le départ est effectué tous les vendredis matin. '.self::AIR."\nLe délai de transport normal (10 à 20 jours) commence à être compté à partir du jour du départ du vol.\nLe poids minimum facturé est de 200 g. Tout article de moins de 200 g sera donc facturé à 200 g.\nLes frais d'expédition sont calculés au kilo.";
        $sea = 'Il y a deux départs chaque semaine (les jours exacts peuvent varier selon le planning des navires). '.self::AIR."\nLe délai de transport maritime est estimé entre 50 et 70 jours, à compter du départ du bateau.\nLes frais d'expédition sont calculés au CBM (mètre cube). Pour les volumes inférieurs à 0,30 CBM, le tarif appliqué est plus élevé que pour les volumes supérieurs à 0,30 CBM.";

        // Les tarifs déjà saisis dans les paramètres de devis sont repris.
        $setting = static fn (string $expression, string $default): string => sprintf(
            'COALESCE((SELECT %s FROM quote_settings ORDER BY id LIMIT 1), %s)',
            $expression,
            $default
        );
        $insert = 'INSERT INTO shipping_mode (code, name, min_days, max_days, billing_unit, currency, price, reduced_price, reduced_from, min_quantity, description, icon, position, active) VALUES ';
        $minWeight = $setting('air_min_weight_grams / 1000.0', '0.2');

        $this->addSql($insert."('aerien_express', 'Aérien express', 3, 5, 'kg', 'MGA', ".$setting('air_express_price_per_kg', '95000').", NULL, NULL, $minWeight, ?, 'zap', 1, 1)", [$express]);
        $this->addSql($insert."('aerien_normal', 'Aérien normal', 10, 20, 'kg', 'MGA', ".$setting('air_normal_price_per_kg', '80000').", NULL, NULL, $minWeight, ?, 'plane', 2, 1)", [$normal]);
        $this->addSql($insert."('maritime', 'Maritime', 50, 70, 'cbm', 'USD', ".$setting('sea_price_per_cbm', '420').', '.$setting('sea_reduced_price_per_cbm', '400').', '.$setting('sea_reduced_from_cbm', '0.3').", NULL, ?, 'ship', 3, 1)", [$sea]);

        // Les anciennes colonnes de quote_settings restent : le code déjà en ligne les lit.
        // Elles seront supprimées par une migration ultérieure, après déploiement.

        $this->addSql('ALTER TABLE shipping_options ADD currency VARCHAR(3) DEFAULT NULL');
        $this->addSql("UPDATE shipping_options SET currency = CASE WHEN LOWER(name) LIKE '%maritime%' THEN 'USD' ELSE 'MGA' END");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shipping_options DROP currency');
        $this->addSql('DROP TABLE shipping_mode');
    }
}
