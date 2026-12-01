<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201181002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema: venue, programme, pricing, seat inventory, sales and users.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE customer_order (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(20) NOT NULL, channel VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, total_in_cents INT NOT NULL, expires_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, paid_at DATETIME DEFAULT NULL, customer_id INT DEFAULT NULL, seller_id INT DEFAULT NULL, INDEX idx_order_status_expires (status, expires_at), UNIQUE INDEX uniq_order_reference (reference), INDEX IDX_3B1CE6A39395C3F3 (customer_id), INDEX IDX_3B1CE6A38DE820D9 (seller_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE event (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(200) NOT NULL, category VARCHAR(20) NOT NULL, description LONGTEXT NOT NULL, duration_minutes INT NOT NULL, poster_url VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE payment (id INT AUTO_INCREMENT NOT NULL, method VARCHAR(20) NOT NULL, amount_in_cents INT NOT NULL, status VARCHAR(20) NOT NULL, provider_reference VARCHAR(100) DEFAULT NULL, paid_at DATETIME DEFAULT NULL, order_id INT NOT NULL, INDEX IDX_6D28840D8D9F6D38 (order_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE performance (id INT AUTO_INCREMENT NOT NULL, starts_at DATETIME NOT NULL, sales_open_at DATETIME NOT NULL, sales_close_at DATETIME NOT NULL, status VARCHAR(20) NOT NULL, cancellation_reason VARCHAR(255) DEFAULT NULL, event_id INT NOT NULL, layout_id INT NOT NULL, INDEX idx_performance_starts_at (starts_at), INDEX IDX_82D7968171F7E88B (event_id), INDEX IDX_82D796818C22AA1A (layout_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE performance_seat (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, hold_expires_at DATETIME DEFAULT NULL, version INT DEFAULT 1 NOT NULL, performance_id INT NOT NULL, seat_id INT NOT NULL, zone_id INT NOT NULL, order_id INT DEFAULT NULL, INDEX idx_performance_seat_status (performance_id, status), INDEX idx_performance_seat_hold (status, hold_expires_at), UNIQUE INDEX uniq_performance_seat (performance_id, seat_id), INDEX IDX_F5A7B85BB91ADEEE (performance_id), INDEX IDX_F5A7B85BC1DAFE35 (seat_id), INDEX IDX_F5A7B85B9F2C3FAB (zone_id), INDEX IDX_F5A7B85B8D9F6D38 (order_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE price (id INT AUTO_INCREMENT NOT NULL, amount_in_cents INT NOT NULL, performance_id INT NOT NULL, zone_id INT NOT NULL, tariff_type_id INT NOT NULL, UNIQUE INDEX uniq_price (performance_id, zone_id, tariff_type_id), INDEX IDX_CAC822D9B91ADEEE (performance_id), INDEX IDX_CAC822D99F2C3FAB (zone_id), INDEX IDX_CAC822D93553CF0A (tariff_type_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE refund (id INT AUTO_INCREMENT NOT NULL, amount_in_cents INT NOT NULL, reason VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, payment_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX IDX_5B2C14584C3A3BB (payment_id), INDEX IDX_5B2C1458B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE seat (id INT AUTO_INCREMENT NOT NULL, row_label VARCHAR(5) NOT NULL, number INT NOT NULL, pos_x INT NOT NULL, pos_y INT NOT NULL, is_accessible TINYINT NOT NULL, venue_id INT NOT NULL, UNIQUE INDEX uniq_seat_label (venue_id, row_label, number), INDEX IDX_3D5C366640A73EBA (venue_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE seating_layout (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, venue_id INT NOT NULL, UNIQUE INDEX uniq_layout_name (venue_id, name), INDEX IDX_947D083340A73EBA (venue_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE tariff_type (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(30) NOT NULL, label VARCHAR(100) NOT NULL, channels JSON NOT NULL, allowed_roles JSON NOT NULL, min_quantity INT NOT NULL, UNIQUE INDEX uniq_tariff_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ticket (id INT AUTO_INCREMENT NOT NULL, code BINARY(16) NOT NULL, unit_price_in_cents INT NOT NULL, tariff_label VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL, scanned_at DATETIME DEFAULT NULL, order_id INT NOT NULL, performance_id INT NOT NULL, performance_seat_id INT DEFAULT NULL, zone_id INT NOT NULL, tariff_type_id INT NOT NULL, UNIQUE INDEX uniq_ticket_code (code), INDEX IDX_97A0ADA38D9F6D38 (order_id), INDEX IDX_97A0ADA3B91ADEEE (performance_id), INDEX IDX_97A0ADA36206166F (performance_seat_id), INDEX IDX_97A0ADA39F2C3FAB (zone_id), INDEX IDX_97A0ADA33553CF0A (tariff_type_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE venue (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(150) NOT NULL, address VARCHAR(255) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE zone (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, color VARCHAR(7) NOT NULL, type VARCHAR(20) NOT NULL, standing_capacity INT DEFAULT NULL, layout_id INT NOT NULL, UNIQUE INDEX uniq_zone_name (layout_id, name), INDEX IDX_A0EBC0078C22AA1A (layout_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE zone_seat (zone_id INT NOT NULL, seat_id INT NOT NULL, INDEX IDX_AFA4F7C39F2C3FAB (zone_id), INDEX IDX_AFA4F7C3C1DAFE35 (seat_id), PRIMARY KEY (zone_id, seat_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE customer_order ADD CONSTRAINT FK_3B1CE6A39395C3F3 FOREIGN KEY (customer_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE customer_order ADD CONSTRAINT FK_3B1CE6A38DE820D9 FOREIGN KEY (seller_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D8D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id)');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D7968171F7E88B FOREIGN KEY (event_id) REFERENCES event (id)');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D796818C22AA1A FOREIGN KEY (layout_id) REFERENCES seating_layout (id)');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85BB91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85BC1DAFE35 FOREIGN KEY (seat_id) REFERENCES seat (id)');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85B9F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE performance_seat ADD CONSTRAINT FK_F5A7B85B8D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE price ADD CONSTRAINT FK_CAC822D9B91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE price ADD CONSTRAINT FK_CAC822D99F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE price ADD CONSTRAINT FK_CAC822D93553CF0A FOREIGN KEY (tariff_type_id) REFERENCES tariff_type (id)');
        $this->addSql('ALTER TABLE refund ADD CONSTRAINT FK_5B2C14584C3A3BB FOREIGN KEY (payment_id) REFERENCES payment (id)');
        $this->addSql('ALTER TABLE refund ADD CONSTRAINT FK_5B2C1458B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE seat ADD CONSTRAINT FK_3D5C366640A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE seating_layout ADD CONSTRAINT FK_947D083340A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA38D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA3B91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA36206166F FOREIGN KEY (performance_seat_id) REFERENCES performance_seat (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA39F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA33553CF0A FOREIGN KEY (tariff_type_id) REFERENCES tariff_type (id)');
        $this->addSql('ALTER TABLE zone ADD CONSTRAINT FK_A0EBC0078C22AA1A FOREIGN KEY (layout_id) REFERENCES seating_layout (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE zone_seat ADD CONSTRAINT FK_AFA4F7C39F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE zone_seat ADD CONSTRAINT FK_AFA4F7C3C1DAFE35 FOREIGN KEY (seat_id) REFERENCES seat (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE customer_order DROP FOREIGN KEY FK_3B1CE6A39395C3F3');
        $this->addSql('ALTER TABLE customer_order DROP FOREIGN KEY FK_3B1CE6A38DE820D9');
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D8D9F6D38');
        $this->addSql('ALTER TABLE performance DROP FOREIGN KEY FK_82D7968171F7E88B');
        $this->addSql('ALTER TABLE performance DROP FOREIGN KEY FK_82D796818C22AA1A');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85BB91ADEEE');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85BC1DAFE35');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85B9F2C3FAB');
        $this->addSql('ALTER TABLE performance_seat DROP FOREIGN KEY FK_F5A7B85B8D9F6D38');
        $this->addSql('ALTER TABLE price DROP FOREIGN KEY FK_CAC822D9B91ADEEE');
        $this->addSql('ALTER TABLE price DROP FOREIGN KEY FK_CAC822D99F2C3FAB');
        $this->addSql('ALTER TABLE price DROP FOREIGN KEY FK_CAC822D93553CF0A');
        $this->addSql('ALTER TABLE refund DROP FOREIGN KEY FK_5B2C14584C3A3BB');
        $this->addSql('ALTER TABLE refund DROP FOREIGN KEY FK_5B2C1458B03A8386');
        $this->addSql('ALTER TABLE seat DROP FOREIGN KEY FK_3D5C366640A73EBA');
        $this->addSql('ALTER TABLE seating_layout DROP FOREIGN KEY FK_947D083340A73EBA');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA38D9F6D38');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA3B91ADEEE');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA36206166F');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA39F2C3FAB');
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA33553CF0A');
        $this->addSql('ALTER TABLE zone DROP FOREIGN KEY FK_A0EBC0078C22AA1A');
        $this->addSql('ALTER TABLE zone_seat DROP FOREIGN KEY FK_AFA4F7C39F2C3FAB');
        $this->addSql('ALTER TABLE zone_seat DROP FOREIGN KEY FK_AFA4F7C3C1DAFE35');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE customer_order');
        $this->addSql('DROP TABLE event');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE performance');
        $this->addSql('DROP TABLE performance_seat');
        $this->addSql('DROP TABLE price');
        $this->addSql('DROP TABLE refund');
        $this->addSql('DROP TABLE seat');
        $this->addSql('DROP TABLE seating_layout');
        $this->addSql('DROP TABLE tariff_type');
        $this->addSql('DROP TABLE ticket');
        $this->addSql('DROP TABLE venue');
        $this->addSql('DROP TABLE zone');
        $this->addSql('DROP TABLE zone_seat');
    }
}
