<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Notes on a production that only the management sees.
 */
final class Version20261127100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Production leadership notes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production ADD leadership_notes LONGTEXT DEFAULT NULL, ADD leadership_notes_saved VARCHAR(160) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production DROP leadership_notes, DROP leadership_notes_saved');
    }
}
