<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Import pipeline, notifications, alias review, product images, SQL source options'; }

    public function up(Schema $schema): void
    {
        $schema->getTable('source_config')->addColumn('config', Types::JSON, ['notnull' => false]);
        $schema->getTable('search_log')->addColumn('via', Types::STRING, ['length' => 8, 'default' => 'typed']);

        $tbl = function (string $name, callable $cols, array $indexes = [], array $uniques = []) use ($schema): void {
            $t = $schema->createTable($name);
            $t->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
            $t->setPrimaryKey(['id']);
            $cols($t);
            foreach ($indexes as $n => $c) { $t->addIndex($c, $n); }
            foreach ($uniques as $n => $c) { $t->addUniqueIndex($c, $n); }
        };
        $dt = fn ($t, string $n, bool $null = false) => $t->addColumn($n, Types::DATETIME_IMMUTABLE, ['notnull' => !$null]);

        $tbl('import_job', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('user_id', Types::INTEGER);
            $t->addColumn('filename', Types::STRING, ['length' => 190]);
            $t->addColumn('stored_path', Types::STRING, ['length' => 255]);
            $t->addColumn('idempotency_key', Types::STRING, ['length' => 80]);
            $t->addColumn('status', Types::STRING, ['length' => 16]);
            $t->addColumn('report', Types::JSON);
            $dt($t, 'created_at'); $dt($t, 'applied_at', true);
        }, ['idx_import_tenant' => ['tenant_id', 'created_at']], ['uniq_import_idem' => ['tenant_id', 'idempotency_key']]);

        $tbl('import_change', function ($t) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('job_id', Types::INTEGER);
            $t->addColumn('barcode', Types::STRING, ['length' => 64]);
            $t->addColumn('before_json', Types::TEXT, ['notnull' => false]);
            $t->addColumn('after_fingerprint', Types::STRING, ['length' => 40]);
        }, ['idx_change_job' => ['tenant_id', 'job_id']]);

        $tbl('import_conflict', function ($t) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('job_id', Types::INTEGER);
            $t->addColumn('barcode', Types::STRING, ['length' => 64]);
            $t->addColumn('existing_name', Types::STRING, ['length' => 255]);
            $t->addColumn('incoming_json', Types::TEXT);
            $t->addColumn('status', Types::STRING, ['length' => 16]);
        }, ['idx_conflict_tenant_status' => ['tenant_id', 'status']]);

        $tbl('notification', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('audience', Types::STRING, ['length' => 20]);
            $t->addColumn('type', Types::STRING, ['length' => 40]);
            $t->addColumn('message', Types::STRING, ['length' => 255]);
            $dt($t, 'created_at'); $dt($t, 'read_at', true);
        }, ['idx_notif_tenant' => ['tenant_id', 'read_at', 'created_at']]);

        $tbl('alias_suggestion', function ($t) use ($dt) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('barcode', Types::STRING, ['length' => 64]);
            $t->addColumn('alias', Types::STRING, ['length' => 160]);
            $t->addColumn('alias_norm', Types::STRING, ['length' => 160]);
            $t->addColumn('language', Types::STRING, ['length' => 8, 'notnull' => false]);
            $t->addColumn('origin', Types::STRING, ['length' => 12]);
            $t->addColumn('status', Types::STRING, ['length' => 12]);
            $t->addColumn('created_by', Types::INTEGER);
            $dt($t, 'created_at');
        }, ['idx_alias_lookup' => ['tenant_id', 'alias_norm', 'status']]);

        $tbl('product_image', function ($t) {
            $t->addColumn('tenant_id', Types::INTEGER);
            $t->addColumn('barcode', Types::STRING, ['length' => 64]);
            $t->addColumn('path', Types::STRING, ['length' => 255]);
            $t->addColumn('mime', Types::STRING, ['length' => 24]);
        }, [], ['uniq_image_tenant_barcode' => ['tenant_id', 'barcode']]);
    }

    public function down(Schema $schema): void
    {
        foreach (['product_image', 'alias_suggestion', 'notification', 'import_conflict', 'import_change', 'import_job'] as $t) { $schema->dropTable($t); }
        $schema->getTable('search_log')->dropColumn('via');
        $schema->getTable('source_config')->dropColumn('config');
    }
}
