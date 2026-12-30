<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CustomerEmailMigrationTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config()->set('database.connections.email_migration_test', ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
        DB::setDefaultConnection('email_migration_test');

        Schema::create('lab_customers', function (Blueprint $table): void {
            $table->id();
            $table->string('email_primary')->nullable();
        });
        Schema::create('lab_customer_emails', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('lab_customer_id');
            $table->string('email');
            $table->boolean('is_primary')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->originalConnection);
        DB::purge('email_migration_test');
        parent::tearDown();
    }

    public function test_backfill_preserves_distinct_addresses_and_soft_deleted_rows_then_adds_constraints(): void
    {
        $id = DB::table('lab_customers')->insertGetId(['email_primary' => ' Legacy@Example.test ']);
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
        $id = DB::table('lab_customers')->insertGetId(['email_primary' => null]);
        $first = $this->email($id, 'first@example.test', false);
        $this->email($id, 'second@example.test', false);

        $this->migration('2026_12_30_120000_backfill_customer_emails')->up();

        $this->assertSame($first, DB::table('lab_customer_emails')->where('is_primary', true)->value('id'));
    }

    public function test_conflicting_primary_fails_before_backfill_writes(): void
    {
        $id = DB::table('lab_customers')->insertGetId(['email_primary' => 'legacy@example.test']);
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
        $id = DB::table('lab_customers')->insertGetId(['email_primary' => 'legacy@example.test']);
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
        $id = DB::table('lab_customers')->insertGetId(['email_primary' => 'legacy@example.test']);
        $row = $this->email($id, 'not an address', false, true);

        $this->expectException(RuntimeException::class);
        try {
            $this->migration('2026_12_30_120000_backfill_customer_emails')->up();
        } finally {
            $this->assertSame('not an address', DB::table('lab_customer_emails')->where('id', $row)->value('email'));
            $this->assertSame(1, DB::table('lab_customer_emails')->count());
        }
    }

    private function migration(string $name): object
    {
        return require database_path("migrations/{$name}.php");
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
