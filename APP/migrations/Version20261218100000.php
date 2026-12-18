<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Event series in the calendar (per category) and texts kept in the WordPress editor (per production).
 */
final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Category shown in calendar, production content on website';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production_category ADD shown_in_calendar TINYINT(1) DEFAULT 1 NOT NULL');
        // categories that are no event series, as named by the office
        $this->addSql("UPDATE production_category SET shown_in_calendar = 0 WHERE slug IN ('hoeranlage', 'kinderprogramm', 'test', 'vip')");
        $this->addSql('ALTER TABLE production ADD content_on_website TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE production_category DROP shown_in_calendar');
        $this->addSql('ALTER TABLE production DROP content_on_website');
    }
}
