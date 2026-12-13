<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Publications Facebook affichables sur l’accueil';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE facebook_post (
            id INT AUTO_INCREMENT NOT NULL,
            fb_id VARCHAR(64) NOT NULL,
            message LONGTEXT NOT NULL,
            permalink VARCHAR(1024) NOT NULL,
            image_path VARCHAR(255) DEFAULT NULL,
            published_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            visible TINYINT(1) NOT NULL,
            UNIQUE INDEX uniq_facebook_post_fb_id (fb_id),
            INDEX idx_facebook_post_visible (visible, published_at),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE facebook_post');
    }
}
