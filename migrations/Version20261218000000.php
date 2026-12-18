<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Create the client table, which keeps the registered clients';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE client (
                client_id TEXT NOT NULL,
                name TEXT NOT NULL,
                authentication_method TEXT NOT NULL,
                secret_hash TEXT DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                disabled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (client_id),
                CONSTRAINT client_authentication_method_check CHECK (authentication_method IN ('client_secret', 'none')),
                CONSTRAINT client_secret_hash_format_check CHECK (secret_hash IS NULL OR secret_hash ~ '^[0-9a-f]{64}$'),
                CONSTRAINT client_secret_hash_presence_check CHECK ((secret_hash IS NOT NULL) = (authentication_method = 'client_secret'))
            )
            SQL);

        $this->addSql(<<<'SQL'
            COMMENT ON TABLE client IS 'Contains one client application registered with the authorization server per row, confidential or public, active or disabled. A new row is added when an operator registers a client; a row is never removed. New data expected a few times a year. Used to check the secret that a client presents and to list the clients for the operator.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client.client_id IS 'Client identifier: 16 random bytes drawn by the server, base64url without padding (22 characters). Primary key. Not a secret.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client.name IS 'Human-readable name of the client, given by the operator, never NULL: 1 to 255 Unicode characters, without control character or line separator. Not unique.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client.authentication_method IS 'How the client authenticates, never NULL, fixed at registration: client_secret (confidential client) or none (public client).'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client.secret_hash IS 'SHA-256 of the client secret, 64 lowercase hexadecimal digits. NULL if and only if authentication_method is none. The secret itself is never stored.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client.created_at IS 'Instant the client was registered, never NULL, to the second.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN client.disabled_at IS 'Instant the client was disabled, to the second. NULL while the client is active.'
            SQL);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE client');
    }
}
