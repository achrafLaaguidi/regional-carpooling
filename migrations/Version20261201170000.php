<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the passenger-scoped booking idempotency ledger';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MySQLPlatform, 'MySQL is required.');
        $this->addSql('CREATE TABLE booking_request (
            operation_id VARCHAR(36) NOT NULL, fingerprint VARCHAR(64) NOT NULL,
            passenger_id INT NOT NULL, booking_id INT DEFAULT NULL,
            PRIMARY KEY (passenger_id, operation_id),
            UNIQUE INDEX UNIQ_6129CABF3301C60 (booking_id),
            INDEX IDX_6129CABF4502E565 (passenger_id),
            CONSTRAINT FK_6129CABF4502E565 FOREIGN KEY (passenger_id) REFERENCES app_user (id),
            CONSTRAINT FK_6129CABF3301C60 FOREIGN KEY (booking_id) REFERENCES booking (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Deleting accepted replay keys could create duplicate reservations.');
    }
}
