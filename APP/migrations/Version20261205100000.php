<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Single performances can be pencilled in ("Vielleicht").
 */
final class Version20261205100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tentative performances';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production_event ADD tentative TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production_event DROP tentative');
    }
}
