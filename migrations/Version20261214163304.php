<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214163304 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE discount_code (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(50) NOT NULL, type VARCHAR(20) NOT NULL, value DOUBLE PRECISION NOT NULL, expires_at DATETIME DEFAULT NULL, max_uses INT DEFAULT NULL, used_count INT NOT NULL, is_active TINYINT NOT NULL, UNIQUE INDEX UNIQ_E997352277153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE `order` ADD discount_code_label VARCHAR(50) DEFAULT NULL, ADD discount_amount DOUBLE PRECISION NOT NULL, ADD discount_code_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE `order` ADD CONSTRAINT FK_F529939891D29306 FOREIGN KEY (discount_code_id) REFERENCES discount_code (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_F529939891D29306 ON `order` (discount_code_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE discount_code');
        $this->addSql('ALTER TABLE `order` DROP FOREIGN KEY FK_F529939891D29306');
        $this->addSql('DROP INDEX IDX_F529939891D29306 ON `order`');
        $this->addSql('ALTER TABLE `order` DROP discount_code_label, DROP discount_amount, DROP discount_code_id');
    }
}
