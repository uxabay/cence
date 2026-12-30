<?php

namespace Tests\Feature;

use App\Filament\Imports\LabCustomerImporter;
use App\Models\LabCustomer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LabCustomerImporterEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['create_lab_customer', 'update_lab_customer'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $user = User::factory()->create();
        $user->givePermissionTo(['create_lab_customer', 'update_lab_customer']);
        $this->actingAs($user);
    }

    public function test_primary_and_secondary_columns_write_related_addresses_without_duplicates(): void
    {
        DB::table('customer_categories')->insert(['name' => 'Δήμοι', 'created_at' => now(), 'updated_at' => now()]);
        $row = [
            'name' => 'Πελάτης εισαγωγής',
            'customer_category_id' => 'Δήμοι',
            'status' => 'Ενεργός',
            'email_primary' => ' First@Example.test ',
            'emails' => 'first@example.test, Second@Example.test',
        ];

        LabCustomerImporter::test()->import($row)->assertImported();
        $customer = LabCustomer::query()->where('name', $row['name'])->firstOrFail();
        $this->assertSame('First@Example.test', $customer->primary_email);
        $this->assertSame(['First@Example.test', 'Second@Example.test'], $customer->emails()->orderBy('id')->pluck('email')->all());

        LabCustomerImporter::test()->import($row)->assertImported();
        $this->assertSame(2, $customer->emails()->count());

        $row['email_primary'] = '';
        $row['emails'] = '';
        LabCustomerImporter::test()->import($row)->assertImported();
        $this->assertSame(2, $customer->emails()->count());
        $this->assertSame('First@Example.test', $customer->primary_email);
    }

    public function test_invalid_secondary_address_rejects_the_import_row(): void
    {
        DB::table('customer_categories')->insert(['name' => 'Νοσοκομεία', 'created_at' => now(), 'updated_at' => now()]);

        $result = LabCustomerImporter::test()->import([
            'name' => 'Πελάτης με μη έγκυρο email',
            'customer_category_id' => 'Νοσοκομεία',
            'status' => 'Ενεργός',
            'emails' => 'valid@example.test, invalid address',
        ]);

        $this->assertNotEmpty($result->errors()->all());
        $this->assertSame(0, LabCustomer::query()->count());
    }

    public function test_import_rejects_a_user_without_customer_create_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertFalse(Gate::allows('create', LabCustomer::class));
        DB::table('customer_categories')->insert(['name' => 'Νοσοκομεία', 'created_at' => now(), 'updated_at' => now()]);

        $this->expectException(AuthorizationException::class);
        LabCustomerImporter::test()->import([
            'name' => 'Πελάτης χωρίς άδεια',
            'customer_category_id' => 'Νοσοκομεία',
            'status' => 'Ενεργός',
        ]);
    }
}
