<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Multilingue : corrections de traduction et langue des clients (tables neuves uniquement)';
    }

    public function up(Schema $schema): void
    {
        $translation = $schema->createTable('translation');
        $translation->addColumn('locale', 'string', ['length' => 5]);
        $translation->addColumn('source_hash', 'string', ['length' => 40]);
        $translation->addColumn('source', 'text');
        $translation->addColumn('value', 'text');
        $translation->addColumn('updated_at', 'datetime');
        $translation->setPrimaryKey(['locale', 'source_hash']);

        $client = $schema->createTable('client_locale');
        $client->addColumn('email', 'string', ['length' => 180]);
        $client->addColumn('locale', 'string', ['length' => 5]);
        $client->addColumn('updated_at', 'datetime');
        $client->setPrimaryKey(['email']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('translation');
        $schema->dropTable('client_locale');
    }
}
