<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


final class Version20261213171818 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track whether stock has been deducted for an order';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `order` ADD stock_deducted TINYINT DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE `order` SET stock_deducted = 1 WHERE status IN ('Paid', 'Shipped', 'Delivered')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `order` DROP stock_deducted');
    }
}
