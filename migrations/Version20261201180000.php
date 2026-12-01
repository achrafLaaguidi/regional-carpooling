<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store shared cooldowns for map providers across application workers';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE map_provider_quota (provider VARCHAR(16) NOT NULL, next_request_us BIGINT NOT NULL, PRIMARY KEY (provider)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql("INSERT INTO map_provider_quota (provider, next_request_us) VALUES ('nominatim', 0), ('osrm', 0)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE map_provider_quota');
    }
}
