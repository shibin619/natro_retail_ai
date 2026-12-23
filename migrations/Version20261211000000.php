<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Initial schema'; }

    public function up(Schema $schema): void
    {
        $tbl = function (string $name, callable $cols, array $indexes = [], array $uniques = []) use ($schema): void {
            $t = $schema->createTable($name);
            $t->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
            $t->setPrimaryKey(['id']);
            $cols($t);
            foreach ($indexes as $n => $c) { $t->addIndex($c, $n); }
            foreach ($uniques as $n => $c) { $t->addUniqueIndex($c, $n); }
        };
        $dt = fn ($t, string $n, bool $null = false) => $t->addColumn($n, Types::DATETIME_IMMUTABLE, ['notnull' => !$null]);

        $tbl('tenant', function ($t) {
            $t->addColumn('name', Types::STRING, ['length' => 160]);
            $t->addColumn('slug', Types::STRING, ['length' => 80]);
            $t->addColumn('settings', Types::JSON);
            $t->addColumn('status', Types::STRING, ['length' => 16]);
        }, [], ['UNIQ_TENANT_SLUG' => ['slug']]);

        $tbl('branch', function ($t) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('name', Types::STRING, ['length' => 160]);
            $t->addColumn('code', Types::STRING, ['length' => 40]);
        }, [], ['uniq_branch_tenant_code' => ['tenant_id', 'code']]);

        $tbl('app_user', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('branch_id', Types::INTEGER, ['notnull' => false]);
            $t->addColumn('email', Types::STRING, ['length' => 190]);
            $t->addColumn('role', Types::STRING, ['length' => 20]);
            $t->addColumn('status', Types::STRING, ['length' => 16]);
            $dt($t, 'created_at');
        }, [], ['UNIQ_USER_EMAIL' => ['email']]);

        $tbl('device', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('user_id', Types::INTEGER);
            $t->addColumn('token_hash', Types::STRING, ['length' => 64]);
            $t->addColumn('label', Types::STRING, ['length' => 80]);
            $dt($t, 'created_at'); $dt($t, 'last_seen_at'); $dt($t, 'expires_at'); $dt($t, 'revoked_at', true);
        }, ['idx_device_user' => ['tenant_id', 'user_id']], ['UNIQ_DEVICE_TOKEN' => ['token_hash']]);

        $tbl('login_otp', function ($t) use ($dt) {
            $t->addColumn('email', Types::STRING, ['length' => 190]);
            $t->addColumn('code_hash', Types::STRING, ['length' => 64]);
            $dt($t, 'expires_at');
            $t->addColumn('attempts', Types::INTEGER);
            $dt($t, 'consumed_at', true);
        }, ['idx_otp_email' => ['email']]);

        $tbl('product_snapshot', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('barcode', Types::STRING, ['length' => 64]);
            $t->addColumn('name', Types::STRING, ['length' => 255]);
            $t->addColumn('aliases', Types::JSON);
            $t->addColumn('mrp', Types::DECIMAL, ['precision' => 14, 'scale' => 4, 'notnull' => false]);
            $t->addColumn('selling_price', Types::DECIMAL, ['precision' => 14, 'scale' => 4, 'notnull' => false]);
            $t->addColumn('unit', Types::STRING, ['length' => 24, 'notnull' => false]);
            $t->addColumn('stock', Types::STRING, ['length' => 40, 'notnull' => false]);
            $dt($t, 'source_as_of', true);
            $t->addColumn('search_text', Types::TEXT);
            $dt($t, 'fetched_at');
        }, [], ['uniq_snapshot_tenant_barcode' => ['tenant_id', 'barcode']]);

        $tbl('source_config', function ($t) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('type', Types::STRING, ['length' => 16]);
            $t->addColumn('base_url', Types::STRING, ['length' => 255, 'notnull' => false]);
            $t->addColumn('secret_enc', Types::TEXT, ['notnull' => false]);
            $t->addColumn('enabled', Types::BOOLEAN);
        }, ['idx_source_tenant' => ['tenant_id']]);

        $tbl('search_log', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('branch_id', Types::INTEGER, ['notnull' => false]);
            $t->addColumn('user_id', Types::INTEGER);
            $t->addColumn('query_type', Types::STRING, ['length' => 16]);
            $t->addColumn('query_text', Types::STRING, ['length' => 255]);
            $t->addColumn('mode', Types::STRING, ['length' => 16]);
            $t->addColumn('status', Types::STRING, ['length' => 16]);
            $t->addColumn('result_count', Types::INTEGER);
            $t->addColumn('latency_ms', Types::INTEGER);
            $dt($t, 'created_at');
        }, ['idx_search_tenant_time' => ['tenant_id', 'created_at']]);

        $tbl('product_request', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('branch_id', Types::INTEGER, ['notnull' => false]);
            $t->addColumn('requested_by', Types::INTEGER);
            $t->addColumn('barcode', Types::STRING, ['length' => 64, 'notnull' => false]);
            $t->addColumn('name', Types::STRING, ['length' => 255, 'notnull' => false]);
            $t->addColumn('note', Types::TEXT, ['notnull' => false]);
            $t->addColumn('status', Types::STRING, ['length' => 16]);
            $dt($t, 'created_at');
        }, ['idx_request_tenant_status' => ['tenant_id', 'status']]);

        $tbl('audit_log', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER, ['notnull' => false]);
            $t->addColumn('user_id', Types::INTEGER, ['notnull' => false]);
            $t->addColumn('action', Types::STRING, ['length' => 64]);
            $t->addColumn('detail', Types::JSON);
            $dt($t, 'created_at');
        }, ['idx_audit_tenant_time' => ['tenant_id', 'created_at']]);
    }

    public function postUp(Schema $schema): void
    {
        // Barcodes are exact ASCII strings: binary collation so comparison is exact and leading zeros survive.
        if ($this->platform instanceof AbstractMySQLPlatform) {
            $this->connection->executeStatement('ALTER TABLE product_snapshot MODIFY barcode VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['audit_log', 'product_request', 'search_log', 'source_config', 'product_snapshot', 'login_otp', 'device', 'app_user', 'branch', 'tenant'] as $t) {
            $schema->dropTable($t);
        }
    }
}
