<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CustomerEmailMigrationTest extends TestCase
{
    private string $originalConnection;

    private ?string $database = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        $connection = ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true];
        if (env('CUSTOMER_EMAIL_SERVER_TESTS')) {
            $connection = DB::connection()->getConfig();
            $this->assertContains($connection['driver'], ['mysql', 'mariadb']);
            $this->assertSame('testing', $connection['database']);
            $this->database = 'email_test_'.bin2hex(random_bytes(8));
            DB::statement("CREATE DATABASE `{$this->database}`");
            unset($connection['url']);
            $connection['database'] = $this->database;
        }
        config()->set('database.connections.email_migration_test', $connection);
        DB::setDefaultConnection('email_migration_test');

        $this->assertSame($connection['database'], DB::getDatabaseName());
        Schema::create('users', fn (Blueprint $table) => $table->id());
        $this->migration('2025_10_11_150456_create_customer_categories_table')->up();
        $this->migration('2025_10_14_121040_create_lab_customers_table')->up();
        DB::table('customer_categories')->insert(['id' => 1, 'name' => 'Test']);
        $this->migration('2025_10_14_121044_create_lab_customer_emails_table')->up();
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->originalConnection);
        DB::purge('email_migration_test');
        if ($this->database !== null) {
            DB::statement("DROP DATABASE `{$this->database}`");
        }
        parent::tearDown();
    }

    public function test_backfill_preserves_distinct_addresses_and_soft_deleted_rows_then_adds_constraints(): void
    {
        $id = $this->customer(' Legacy@Example.test ');
        $this->email($id, ' Other@Example.test ', false);
        $deleted = $this->email($id, 'Old@Example.test', true, true);

        $this->migration('2026_12_30_120000_backfill_customer_emails')->up();
        $active = DB::table('lab_customer_emails')->whereNull('deleted_at')->orderBy('id')->get();
        $this->assertSame(['Other@Example.test', 'Legacy@Example.test'], $active->pluck('email')->all());
        $this->assertSame([0, 1], $active->pluck('is_primary')->map(fn ($value) => (int) $value)->all());
        $this->assertNotNull(DB::table('lab_customer_emails')->where('id', $deleted)->value('deleted_at'));

        $this->migration('2026_12_30_120100_add_customer_email_integrity_columns')->up();
        $this->migration('2026_12_30_120200_drop_legacy_customer_email')->up();
        $this->assertFalse(Schema::hasColumn('lab_customers', 'email_primary'));

        try {
            $this->email($id, 'OTHER@example.test', false);
            $this->fail('Duplicate active address was accepted.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        $this->expectException(QueryException::class);
        $this->email($id, 'third@example.test', true);
    }

    public function test_missing_primary_is_repaired_deterministically(): void
    {
        $id = $this->customer(null);
        $first = $this->email($id, 'first@example.test', false);
        $this->email($id, 'second@example.test', false);

        $this->migration('2026_12_30_120000_backfill_customer_emails')->up();

        $this->assertSame($first, (int) DB::table('lab_customer_emails')->where('is_primary', true)->value('id'));
    }

    public function test_conflicting_primary_fails_before_backfill_writes(): void
    {
        $id = $this->customer('legacy@example.test');
        $this->email($id, 'other@example.test', true);

        $this->expectException(RuntimeException::class);
        try {
            $this->migration('2026_12_30_120000_backfill_customer_emails')->up();
        } finally {
            $this->assertSame(1, DB::table('lab_customer_emails')->count());
        }
    }

    public function test_malformed_or_duplicate_related_addresses_fail_before_writes(): void
    {
        $id = $this->customer('legacy@example.test');
        $this->email($id, 'first@example.test', true);
        $this->email($id, ' FIRST@example.test ', false);

        $this->expectException(RuntimeException::class);
        try {
            $this->migration('2026_12_30_120000_backfill_customer_emails')->up();
        } finally {
            $this->assertSame(2, DB::table('lab_customer_emails')->count());
        }
    }

    public function test_malformed_soft_deleted_address_blocks_migration_without_changing_it(): void
    {
        $id = $this->customer('legacy@example.test');
        $row = $this->email($id, 'not an address', false, true);

        $this->expectException(RuntimeException::class);
        try {
            $this->migration('2026_12_30_120000_backfill_customer_emails')->up();
        } finally {
            $this->assertSame('not an address', DB::table('lab_customer_emails')->where('id', $row)->value('email'));
            $this->assertSame(1, DB::table('lab_customer_emails')->count());
        }
    }

    public function test_fresh_migration_preserves_foreign_keys_and_enforces_active_uniqueness(): void
    {
        $migration = $this->integrity();
        $migration->up();
        $migration->up();

        $first = $this->customer(null);
        $second = $this->customer(null);
        $user = DB::table('users')->insertGetId(['id' => 1]);
        $primary = $this->email($first, ' Test@example.test ', true);
        $this->email($second, 'test@example.test', true);
        $this->email($first, 'other@example.test', false);
        $this->email($first, 'extra@example.test', false);
        $archived = $this->email($first, 'TEST@example.test', true, true);
        $this->email($first, 'TEST@example.test', true, true);
        $emails = DB::table('lab_customer_emails');
        $this->assertSame('test@example.test', (clone $emails)->find($primary)->active_email_key);
        $this->assertSame(1, (int) (clone $emails)->find($primary)->active_primary_key);
        $this->assertNull((clone $emails)->find($archived)->active_email_key);
        $this->assertNull((clone $emails)->find($archived)->active_primary_key);
        $this->rejectDuplicate(fn () => $this->email($first, ' TEST@example.test  ', false));
        $this->rejectDuplicate(fn () => $this->email($first, 'new@example.test', true));
        $this->rejectDuplicate(fn () => (clone $emails)->where('id', $archived)->update(['deleted_at' => null]));
        (clone $emails)->where('id', $primary)->update(['deleted_at' => now(), 'created_by' => $user, 'updated_by' => $user]);
        (clone $emails)->where('id', $archived)->update(['deleted_at' => null]);
        $this->rejectDuplicate(fn () => (clone $emails)->where('id', $primary)->update(['deleted_at' => null, 'is_primary' => false]));

        DB::table('users')->where('id', $user)->delete();
        $this->assertNull((clone $emails)->find($primary)->created_by);
        $this->assertNull((clone $emails)->find($primary)->updated_by);
        DB::table('lab_customers')->where('id', $first)->update(['id' => 100]);
        $this->assertSame(5, (clone $emails)->where('lab_customer_id', 100)->count());
        DB::table('lab_customers')->where('id', 100)->delete();
        $this->assertSame(1, DB::table('lab_customer_emails')->count());
    }

    public static function interruptionPoints(): array
    {
        return [[1], [2], [3], [4]];
    }

    #[DataProvider('interruptionPoints')]
    public function test_retry_after_each_ddl_preserves_rows_and_supports_rollback(int $point): void
    {
        $id = $this->customer('legacy@example.test');
        $this->email($id, 'other@example.test', false);
        $this->email($id, 'old@example.test', true, true);
        $this->migration('2026_12_30_120000_backfill_customer_emails')->up();
        $rows = DB::table('lab_customer_emails')->orderBy('id')->get()->toArray();
        $migration = $this->integrity();
        $count = 0;
        DB::listen(function (QueryExecuted $event) use (&$count, $point): void {
            if (preg_match('/^(alter table|create unique index)/i', $event->sql) && ++$count === $point) {
                throw new RuntimeException('Interrupted after DDL');
            }
        });

        try {
            $migration->up();
            $this->fail('Expected interruption.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted after DDL', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('lab_customer_emails', 'active_email_key'));
        $this->assertSame($point >= 2, Schema::hasColumn('lab_customer_emails', 'active_primary_key'));
        $this->assertSame($point >= 3, Schema::hasIndex('lab_customer_emails', 'lab_customer_emails_active_unique'));
        $this->assertSame($point >= 4, Schema::hasIndex('lab_customer_emails', 'lab_customer_emails_one_primary'));
        $migration->up();
        $this->assertSame(4, $count);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('lab_customer_emails', 'active_email_key'));
        $this->assertFalse(Schema::hasColumn('lab_customer_emails', 'active_primary_key'));
        $this->assertFalse(Schema::hasIndex('lab_customer_emails', 'lab_customer_emails_active_unique'));
        $this->assertFalse(Schema::hasIndex('lab_customer_emails', 'lab_customer_emails_one_primary'));
        $this->assertEquals($rows, DB::table('lab_customer_emails')->orderBy('id')->get()->toArray());
        $migration->up();
        $this->rejectDuplicate(fn () => $this->email($id, ' OTHER@example.test ', false));
        $this->rejectDuplicate(fn () => $this->email($id, 'second@example.test', true));
    }

    #[DataProvider('interruptionPoints')]
    public function test_retry_after_interrupted_rollback(int $point): void
    {
        $id = $this->customer(null);
        $this->email($id, 'example@example.test', true);
        $migration = $this->integrity();
        $migration->up();
        $count = 0;
        DB::listen(function (QueryExecuted $event) use (&$count, $point): void {
            if (preg_match('/^(alter table|drop index)/i', $event->sql) && ++$count === $point) {
                throw new RuntimeException('Interrupted rollback');
            }
        });
        try {
            $migration->down();
            $this->fail('Expected interruption.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted rollback', $exception->getMessage());
        }
        $migration->down();
        $this->assertSame(4, $count);
        $migration->up();
        $this->assertSame(1, DB::table('lab_customer_emails')->count());
        $this->rejectDuplicate(fn () => $this->email($id, 'other@example.test', true));
    }

    public function test_incompatible_email_collation_is_rejected(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        $collation = $sqlite ? 'NOCASE' : 'utf8mb4_bin';
        $mode = $sqlite ? 'virtual' : 'stored';
        DB::statement("ALTER TABLE lab_customer_emails ADD COLUMN active_email_key varchar(255) COLLATE {$collation} AS (CASE WHEN deleted_at IS NULL THEN LOWER(TRIM(email)) ELSE NULL END) {$mode}");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Incompatible column lab_customer_emails.active_email_key');
        $this->integrity()->up();
    }

    public static function incompatibleKeyDefinitions(): array
    {
        return [
            ['(lab_customer_id, active_email_key) WHERE is_primary = 1', '(lab_customer_id, active_email_key(10))'],
            ['(lab_customer_id, active_email_key COLLATE RTRIM)', '(lab_customer_id, active_email_key(255), is_primary)'],
        ];
    }

    #[DataProvider('incompatibleKeyDefinitions')]
    public function test_incompatible_key_definition_is_rejected(string $sqlite, string $server): void
    {
        $migration = $this->integrity();
        $migration->up();
        Schema::table('lab_customer_emails', fn (Blueprint $table) => $table->dropUnique('lab_customer_emails_active_unique'));
        $keys = DB::getDriverName() === 'sqlite' ? $sqlite : $server;
        DB::statement("CREATE UNIQUE INDEX lab_customer_emails_active_unique ON lab_customer_emails {$keys}");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Incompatible index lab_customer_emails.lab_customer_emails_active_unique');
        $migration->up();
    }

    public static function incompatibleColumns(): array
    {
        return [
            ['active_email_key', null],
            ['active_email_key', 'LOWER(email)'],
            ['active_primary_key', 'CASE WHEN is_primary = 1 THEN 1 ELSE NULL END'],
        ];
    }

    #[DataProvider('incompatibleColumns')]
    public function test_incompatible_column_is_rejected_before_other_changes(string $name, ?string $expression): void
    {
        Schema::table('lab_customer_emails', function (Blueprint $table) use ($name, $expression): void {
            $column = $name === 'active_email_key' ? $table->string($name) : $table->unsignedTinyInteger($name);
            $column->nullable();
            if ($expression !== null) {
                DB::getDriverName() === 'sqlite' ? $column->virtualAs($expression) : $column->storedAs($expression);
            }
        });
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Incompatible column lab_customer_emails.{$name}");
        try {
            $this->integrity()->up();
        } finally {
            $this->assertSame(1, count(array_intersect(['active_email_key', 'active_primary_key'], Schema::getColumnListing('lab_customer_emails'))));
        }
    }

    public static function incompatibleIndexes(): array
    {
        return [
            ['lab_customer_emails_active_unique', ['lab_customer_id', 'active_email_key'], false],
            ['lab_customer_emails_one_primary', ['active_primary_key', 'lab_customer_id'], true],
            ['lab_customer_emails_one_primary', ['active_primary_key'], true],
        ];
    }

    #[DataProvider('incompatibleIndexes')]
    public function test_incompatible_named_index_is_rejected(string $name, array $keys, bool $unique): void
    {
        $migration = $this->integrity();
        $migration->up();
        Schema::table('lab_customer_emails', fn (Blueprint $table) => $table->dropUnique($name));
        Schema::table('lab_customer_emails', function (Blueprint $table) use ($name, $keys, $unique): void {
            $unique ? $table->unique($keys, $name) : $table->index($keys, $name);
        });
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Incompatible index lab_customer_emails.{$name}");
        $migration->up();
    }

    private function rejectDuplicate(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Duplicate accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
    }

    private function integrity(): object
    {
        return $this->migration('2026_12_30_120100_add_customer_email_integrity_columns');
    }

    private function migration(string $name): object
    {
        return require database_path("migrations/{$name}.php");
    }

    private function customer(?string $legacy): int
    {
        return DB::table('lab_customers')->insertGetId([
            'name' => 'Test',
            'customer_category_id' => 1,
            'email_primary' => $legacy,
        ]);
    }

    private function email(int $customerId, string $address, bool $primary, bool $deleted = false): int
    {
        return DB::table('lab_customer_emails')->insertGetId([
            'lab_customer_id' => $customerId,
            'email' => $address,
            'is_primary' => $primary,
            'deleted_at' => $deleted ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
