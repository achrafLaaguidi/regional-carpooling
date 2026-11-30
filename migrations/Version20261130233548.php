<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130233548 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the initial carpooling schema and enforce MySQL row invariants';
    }

    public function isTransactional(): bool
    {
        // MySQL DDL commits implicitly.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MySQLPlatform, 'MySQL is required.');
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, first_name VARCHAR(80) NOT NULL, last_name VARCHAR(80) NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE booking (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(32) NOT NULL, seat_count INT NOT NULL, unit_price_cents INT NOT NULL, total_price_cents INT NOT NULL, status VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL, confirmed_at DATETIME DEFAULT NULL, completed_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, cancellation_reason VARCHAR(255) DEFAULT NULL, trip_id INT NOT NULL, passenger_id INT NOT NULL, boarding_stop_id INT NOT NULL, alighting_stop_id INT NOT NULL, INDEX idx_booking_trip_status (trip_id, status), INDEX idx_booking_passenger_status (passenger_id, status), UNIQUE INDEX uniq_booking_reference (reference), INDEX IDX_E00CEDDE501FDD12 (boarding_stop_id), INDEX IDX_E00CEDDEF9F2BF58 (alighting_stop_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE city (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(100) NOT NULL, latitude NUMERIC(9, 6) DEFAULT NULL, longitude NUMERIC(9, 6) DEFAULT NULL, UNIQUE INDEX uniq_city_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE payment (id INT AUTO_INCREMENT NOT NULL, amount_cents INT NOT NULL, refunded_amount_cents INT NOT NULL, status VARCHAR(24) NOT NULL, simulated_reference VARCHAR(32) NOT NULL, paid_at DATETIME DEFAULT NULL, refunded_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, booking_id INT NOT NULL, UNIQUE INDEX UNIQ_6D28840D3301C60 (booking_id), UNIQUE INDEX uniq_payment_reference (simulated_reference), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE review (id INT AUTO_INCREMENT NOT NULL, rating INT NOT NULL, comment VARCHAR(1000) DEFAULT NULL, created_at DATETIME NOT NULL, booking_id INT NOT NULL, author_id INT NOT NULL, recipient_id INT NOT NULL, UNIQUE INDEX uniq_review_booking_author (booking_id, author_id), INDEX IDX_794381C6F675F31B (author_id), INDEX IDX_794381C6E92F8F78 (recipient_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE trip (id INT AUTO_INCREMENT NOT NULL, seat_capacity INT NOT NULL, status VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, published_at DATETIME DEFAULT NULL, completed_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, itinerary_locked_at DATETIME DEFAULT NULL, driver_id INT NOT NULL, vehicle_id INT NOT NULL, INDEX idx_trip_driver_status (driver_id, status), INDEX idx_trip_status (status), INDEX IDX_7656F53B545317D1 (vehicle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE trip_segment (id INT AUTO_INCREMENT NOT NULL, price_cents INT NOT NULL, distance_meters INT DEFAULT NULL, trip_id INT NOT NULL, from_stop_id INT NOT NULL, to_stop_id INT NOT NULL, UNIQUE INDEX UNIQ_2E6DB0C8BF5CE592 (from_stop_id), UNIQUE INDEX UNIQ_2E6DB0C8B79A3BC8 (to_stop_id), INDEX IDX_2E6DB0C8A5BC2E0E (trip_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE trip_stop (id INT AUTO_INCREMENT NOT NULL, position INT NOT NULL, scheduled_arrival_at DATETIME DEFAULT NULL, scheduled_departure_at DATETIME DEFAULT NULL, trip_id INT NOT NULL, city_id INT NOT NULL, INDEX idx_stop_city_departure (city_id, scheduled_departure_at), UNIQUE INDEX uniq_stop_position (trip_id, position), UNIQUE INDEX uniq_stop_city (trip_id, city_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE vehicle (id INT AUTO_INCREMENT NOT NULL, brand VARCHAR(80) NOT NULL, model VARCHAR(80) NOT NULL, color VARCHAR(40) NOT NULL, registration_number VARCHAR(24) NOT NULL, passenger_capacity INT NOT NULL, created_at DATETIME NOT NULL, owner_id INT NOT NULL, UNIQUE INDEX uniq_vehicle_registration (registration_number), INDEX IDX_1B80E4867E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDEA5BC2E0E FOREIGN KEY (trip_id) REFERENCES trip (id)');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDE4502E565 FOREIGN KEY (passenger_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDE501FDD12 FOREIGN KEY (boarding_stop_id) REFERENCES trip_stop (id)');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDEF9F2BF58 FOREIGN KEY (alighting_stop_id) REFERENCES trip_stop (id)');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D3301C60 FOREIGN KEY (booking_id) REFERENCES booking (id)');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT FK_794381C63301C60 FOREIGN KEY (booking_id) REFERENCES booking (id)');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT FK_794381C6F675F31B FOREIGN KEY (author_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT FK_794381C6E92F8F78 FOREIGN KEY (recipient_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE trip ADD CONSTRAINT FK_7656F53BC3423909 FOREIGN KEY (driver_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE trip ADD CONSTRAINT FK_7656F53B545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id)');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT FK_2E6DB0C8A5BC2E0E FOREIGN KEY (trip_id) REFERENCES trip (id)');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT FK_2E6DB0C8BF5CE592 FOREIGN KEY (from_stop_id) REFERENCES trip_stop (id)');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT FK_2E6DB0C8B79A3BC8 FOREIGN KEY (to_stop_id) REFERENCES trip_stop (id)');
        $this->addSql('ALTER TABLE trip_stop ADD CONSTRAINT FK_926E85DDA5BC2E0E FOREIGN KEY (trip_id) REFERENCES trip (id)');
        $this->addSql('ALTER TABLE trip_stop ADD CONSTRAINT FK_926E85DD8BAC62AF FOREIGN KEY (city_id) REFERENCES city (id)');
        $this->addSql('ALTER TABLE vehicle ADD CONSTRAINT FK_1B80E4867E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id)');

        // DBAL does not compare MySQL CHECK constraints; keep these in versioned SQL.
        $this->addSql("ALTER TABLE vehicle ADD CONSTRAINT chk_vehicle_capacity CHECK (passenger_capacity > 0)");
        $this->addSql("ALTER TABLE city ADD CONSTRAINT chk_city_coordinates CHECK ((latitude IS NULL AND longitude IS NULL) OR (latitude IS NOT NULL AND longitude IS NOT NULL AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))");
        $this->addSql("ALTER TABLE trip ADD CONSTRAINT chk_trip_capacity CHECK (seat_capacity > 0)");
        $this->addSql("ALTER TABLE trip ADD CONSTRAINT chk_trip_status CHECK (CAST(status AS BINARY) IN ('draft', 'published', 'in_progress', 'completed', 'cancelled'))");
        $this->addSql("ALTER TABLE trip ADD CONSTRAINT chk_trip_timestamps CHECK (created_at <= updated_at AND (published_at IS NULL OR published_at BETWEEN created_at AND updated_at) AND (completed_at IS NULL OR completed_at BETWEEN created_at AND updated_at) AND (cancelled_at IS NULL OR cancelled_at BETWEEN created_at AND updated_at) AND (itinerary_locked_at IS NULL OR (published_at IS NOT NULL AND itinerary_locked_at BETWEEN published_at AND updated_at)))");
        $this->addSql("ALTER TABLE trip_stop ADD CONSTRAINT chk_trip_stop_position CHECK (position >= 0)");
        $this->addSql("ALTER TABLE trip_stop ADD CONSTRAINT chk_trip_stop_schedule CHECK ((scheduled_arrival_at IS NOT NULL OR scheduled_departure_at IS NOT NULL) AND (scheduled_arrival_at IS NULL OR scheduled_departure_at IS NULL OR scheduled_arrival_at <= scheduled_departure_at))");
        $this->addSql("ALTER TABLE trip_segment ADD CONSTRAINT chk_trip_segment_value CHECK (price_cents BETWEEN 0 AND 100000000 AND (distance_meters IS NULL OR distance_meters > 0))");
        $this->addSql("ALTER TABLE trip_segment ADD CONSTRAINT chk_trip_segment_distinct_stops CHECK (from_stop_id <> to_stop_id)");
        $this->addSql("ALTER TABLE booking ADD CONSTRAINT chk_booking_quantity_price CHECK (seat_count > 0 AND unit_price_cents BETWEEN 0 AND 100000000 AND total_price_cents BETWEEN 0 AND 100000000 AND total_price_cents = unit_price_cents * seat_count)");
        $this->addSql("ALTER TABLE booking ADD CONSTRAINT chk_booking_status CHECK (CAST(status AS BINARY) IN ('pending', 'confirmed', 'completed', 'cancelled'))");
        $this->addSql("ALTER TABLE booking ADD CONSTRAINT chk_booking_distinct_stops CHECK (boarding_stop_id <> alighting_stop_id)");
        $this->addSql("ALTER TABLE booking ADD CONSTRAINT chk_booking_timestamps CHECK ((confirmed_at IS NULL OR confirmed_at >= created_at) AND (completed_at IS NULL OR (confirmed_at IS NOT NULL AND completed_at >= confirmed_at)) AND (cancelled_at IS NULL OR cancelled_at >= COALESCE(confirmed_at, created_at)))");
        $this->addSql("ALTER TABLE payment ADD CONSTRAINT chk_payment_amount CHECK (amount_cents BETWEEN 0 AND 100000000 AND refunded_amount_cents BETWEEN 0 AND amount_cents)");
        $this->addSql("ALTER TABLE payment ADD CONSTRAINT chk_payment_status CHECK (CAST(status AS BINARY) IN ('pending', 'paid', 'failed', 'partially_refunded', 'refunded'))");
        $this->addSql("ALTER TABLE payment ADD CONSTRAINT chk_payment_timestamps CHECK ((paid_at IS NULL OR paid_at >= created_at) AND (refunded_at IS NULL OR (paid_at IS NOT NULL AND refunded_at >= paid_at)))");
        $this->addSql("ALTER TABLE review ADD CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)");
        $this->addSql("ALTER TABLE review ADD CONSTRAINT chk_review_participants CHECK (author_id <> recipient_id)");
    }

    public function down(Schema $schema): void
    {
        // A rollback removes domain data. Only use on a disposable database.
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MySQLPlatform, 'MySQL is required.');
        $this->addSql('DROP TABLE review');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE booking');
        $this->addSql('DROP TABLE trip_segment');
        $this->addSql('DROP TABLE trip_stop');
        $this->addSql('DROP TABLE trip');
        $this->addSql('DROP TABLE vehicle');
        $this->addSql('DROP TABLE city');
        $this->addSql('DROP TABLE app_user');
    }
}
