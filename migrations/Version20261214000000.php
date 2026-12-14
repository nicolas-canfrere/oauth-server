<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Create the signing_key table, which keeps the signing keys of the server';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE signing_key (
                kid TEXT NOT NULL,
                algorithm TEXT NOT NULL,
                public_jwk TEXT NOT NULL,
                sealed_private_jwk BYTEA NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                activated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                retired_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (kid),
                CONSTRAINT signing_key_algorithm_check CHECK (algorithm IN ('RS256', 'ES256')),
                CONSTRAINT signing_key_retired_after_activated_check CHECK (retired_at IS NULL OR activated_at IS NOT NULL)
            )
            SQL);
        // At most one active key per algorithm: activated and not retired.
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX signing_key_one_active_per_algorithm
                ON signing_key (algorithm)
                WHERE activated_at IS NOT NULL AND retired_at IS NULL
            SQL);

        $this->addSql(<<<'SQL'
            COMMENT ON TABLE signing_key IS 'Contains one signing key of the server per row, announced, active or retired, for the algorithms RS256 and ES256. A new row is added when an operator generates a key; a row is removed when its key is pruned or removed. New data expected at each key rotation, a few times a year. Used to sign the tokens issued by the server and to publish its JWK Set.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.kid IS 'Key ID: the RFC 7638 thumbprint of the key, SHA-256, base64url without padding (43 characters). Primary key.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.algorithm IS 'JWS algorithm the key signs with, never NULL: RS256 or ES256. At most one active key per algorithm (unique partial index signing_key_one_active_per_algorithm).'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.public_jwk IS 'Public form of the key, a JWK in JSON as written when the key was created, never NULL. Published in the JWK Set.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.sealed_private_jwk IS 'Private JWK of the key, sealed with ext-sodium secretbox under the key encryption secret: a 24-byte nonce followed by the ciphertext, never NULL. Never readable without that secret.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.created_at IS 'Instant the key was created, never NULL, to the second.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.activated_at IS 'Instant the key became the active key of its algorithm, to the second. NULL while the key is announced.'
            SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN signing_key.retired_at IS 'Instant another key of the same algorithm replaced this one, to the second. NULL while the key is not retired; always NULL when activated_at is NULL.'
            SQL);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE signing_key');
    }
}
