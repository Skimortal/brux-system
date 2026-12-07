<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Productions entered by a production group account, held back until the office releases them.
 */
final class Version20261207100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Production owner and release';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production ADD owner_id INT DEFAULT NULL, ADD awaiting_release TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE production ADD CONSTRAINT FK_D3EDB1E07E3C61F9 FOREIGN KEY (owner_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_D3EDB1E07E3C61F9 ON production (owner_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production DROP FOREIGN KEY FK_D3EDB1E07E3C61F9');
        $this->addSql('DROP INDEX IDX_D3EDB1E07E3C61F9 ON production');
        $this->addSql('ALTER TABLE production DROP owner_id, DROP awaiting_release');
    }
}
