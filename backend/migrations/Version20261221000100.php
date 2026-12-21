<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the sales schema with globally unique purchase references and exact BRL amounts.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL required.');

        $this->addSql(<<<'SQL'
            CREATE TABLE customers (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                name VARCHAR(255) NOT NULL CHECK (btrim(name) <> ''),
                email VARCHAR(254) NOT NULL CHECK (btrim(email) <> ''),
                cpf VARCHAR(11) NOT NULL CHECK (cpf ~ '^[0-9]{11}$'),
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_customers_cpf UNIQUE (cpf)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE products (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                name VARCHAR(255) NOT NULL CHECK (btrim(name) <> ''),
                normalized_name VARCHAR(510) NOT NULL CHECK (btrim(normalized_name) <> ''),
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_products_normalized_name UNIQUE (normalized_name)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE purchases (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                reference VARCHAR(128) NOT NULL,
                customer_id BIGINT NOT NULL REFERENCES customers (id),
                total_amount NUMERIC(19,2) NOT NULL CHECK (total_amount >= 0),
                discount_amount NUMERIC(19,2) NOT NULL CHECK (discount_amount >= 0),
                purchased_at TIMESTAMPTZ NOT NULL CHECK (isfinite(purchased_at)),
                notes VARCHAR(2000),
                source VARCHAR(32) NOT NULL DEFAULT 'manual' CHECK (source ~ '^[a-z][a-z0-9_-]{0,31}$'),
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_purchases_reference UNIQUE (reference),
                CONSTRAINT ck_purchases_reference CHECK (
                    reference <> '' AND reference = btrim(reference) AND reference !~ '[[:cntrl:]]'
                ),
                CONSTRAINT ck_purchases_subtotal CHECK (total_amount + discount_amount <= 99999999999999999.99)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_purchases_customer ON purchases (customer_id)');
        $this->addSql('CREATE INDEX idx_purchases_date_id ON purchases (purchased_at, id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE purchase_items (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                purchase_id BIGINT NOT NULL REFERENCES purchases (id),
                product_id BIGINT NOT NULL REFERENCES products (id),
                quantity INTEGER NOT NULL CHECK (quantity > 0),
                unit_price NUMERIC(19,2) NOT NULL CHECK (unit_price >= 0),
                CONSTRAINT ck_purchase_items_line_total CHECK (unit_price * quantity <= 99999999999999999.99)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_purchase_items_purchase ON purchase_items (purchase_id)');
        $this->addSql('CREATE INDEX idx_purchase_items_product ON purchase_items (product_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE purchase_items');
        $this->addSql('DROP TABLE purchases');
        $this->addSql('DROP TABLE products');
        $this->addSql('DROP TABLE customers');
    }
}
