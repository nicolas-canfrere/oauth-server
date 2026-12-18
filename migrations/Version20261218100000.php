<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Create the client_authentication_failure table, which counts the failed client authentications';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE client_authentication_failure (
                client_id TEXT NOT NULL,
                ip_address TEXT NOT NULL,
                failures INTEGER NOT NULL,
                window_started_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (client_id, ip_address),
                CONSTRAINT client_authentication_failure_client_id_check CHECK (client_id ~ '^[A-Za-z0-9_-]{22}$'),
                CONSTRAINT client_authentication_failure_failures_check CHECK (failures >= 1)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX client_authentication_failure_window_started_at_index
                ON client_authentication_failure (window_started_at)
            SQL);

        $this->addSql(<<<'SQL'
            COMMENT ON TABLE client_authentication_failure IS 'Contains one counter of failed client authentications per pair of client identifier and IP address. A new row is added when a client authentication fails for a pair that has no counter; a row is removed once its window of 300 seconds is over, when a later failure is recorded. New data expected at each failed client authentication. Used to block a pair after 10 failures in its window, against brute force on client secrets.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client_authentication_failure.client_id IS 'Client identifier presented with the failed authentications, never NULL: 22 base64url characters. Part of the primary key. No foreign key: it may be the identifier of no client.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client_authentication_failure.ip_address IS 'IP address the failed authentications came from, as the HTTP layer reports it, never NULL; the empty string when none is reported. Part of the primary key. Personal data.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client_authentication_failure.failures IS 'Number of failed authentications of the pair since window_started_at, never NULL, at least 1. The pair is blocked from 10.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client_authentication_failure.window_started_at IS 'Instant of the first failure counted in the current window, never NULL, to the second. The window lasts 300 seconds.'
            SQL);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE client_authentication_failure');
    }
}
