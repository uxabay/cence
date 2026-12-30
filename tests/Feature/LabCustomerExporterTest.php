<?php

namespace Tests\Feature;

use App\Filament\Exports\LabCustomerExporter;
use App\Filament\Resources\LabCustomers\Pages\ListLabCustomers;
use App\Models\CustomerCategory;
use App\Models\LabCustomer;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LabCustomerExporterTest extends TestCase
{
    use RefreshDatabase;

    private CustomerCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = CustomerCategory::create(['name' => 'Κατηγορία Α']);
    }

    public function test_export_columns_include_default_id_and_exclude_encryption_key(): void
    {
        $columns = collect(LabCustomerExporter::getColumns())->keyBy(fn ($column) => $column->getName());
        $this->assertTrue($columns['id']->isEnabledByDefault());
        $this->assertFalse($columns->has('encryption_key'));
        $this->assertSame('Κύρια διεύθυνση email', $columns['primary_email']->getLabel());
        $this->assertSame('Πρόσθετες διευθύνσεις email', $columns['additional_emails']->getLabel());
    }

    public function test_each_customer_has_one_row_with_active_emails_and_no_per_customer_queries(): void
    {
        $customer = $this->customer();
        $empty = $this->customer();
        $withoutEmails = $this->customer();
        $customer->emails()->create(['email' => 'first@example.test', 'is_primary' => false]);
        $customer->emails()->create(['email' => 'main@example.test', 'is_primary' => true]);
        $customer->emails()->create(['email' => 'second@example.test', 'is_primary' => false]);
        $customer->emails()->create(['email' => 'removed@example.test', 'is_primary' => false])->delete();
        $empty->emails()->create(['email' => 'old@example.test', 'is_primary' => true])->delete();
        $this->customer()->delete();

        $exporter = new LabCustomerExporter(new Export, [
            'id' => 'ID',
            'category.name' => 'Κατηγορία',
            'primary_email' => 'Κύρια διεύθυνση email',
            'additional_emails' => 'Πρόσθετες διευθύνσεις email',
        ], []);
        $records = LabCustomerExporter::modifyQuery(LabCustomer::query())->orderBy('id')->get();
        DB::enableQueryLog();
        $rows = $records->map(fn (LabCustomer $record) => $exporter($record))->all();
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame([
            [(string) $customer->id, 'Κατηγορία Α', 'main@example.test', 'first@example.test; second@example.test'],
            [(string) $empty->id, 'Κατηγορία Α', null, null],
            [(string) $withoutEmails->id, 'Κατηγορία Α', null, null],
        ], $rows);
    }

    public function test_export_actions_require_financial_permission(): void
    {
        $customer = $this->customer();
        $user = $this->viewer();
        Livewire::actingAs($user)->test(ListLabCustomers::class)
            ->assertTableActionHidden('export')
            ->assertTableActionHidden('exportCustomer', $customer)
            ->assertTableBulkActionHidden('export');

        $user->givePermissionTo('manage_financials');
        Livewire::actingAs($user)->test(ListLabCustomers::class)
            ->assertTableActionVisible('export')
            ->assertTableActionVisible('exportCustomer', $customer)
            ->assertTableBulkActionVisible('export');
    }

    public function test_individual_selected_and_filtered_actions_scope_exports(): void
    {
        Bus::fake();
        $first = $this->customer();
        $second = $this->customer();
        $this->customer();
        $this->customer('inactive');
        $this->customer()->delete();
        $user = $this->viewer();
        $user->givePermissionTo('manage_financials');

        $page = Livewire::actingAs($user)->test(ListLabCustomers::class)
            ->filterTable('status', 'active')
            ->callTableAction('exportCustomer', $first)
            ->assertHasNoTableActionErrors()
            ->callTableBulkAction('export', [$first, $second])
            ->assertHasNoTableBulkActionErrors()
            ->callTableAction('export')
            ->assertHasNoTableActionErrors();

        $this->assertSame([1, 2, 3], Export::query()->orderBy('id')->pluck('total_rows')->all());
        $this->assertSame(LabCustomerExporter::class, $page->instance()->getTable()->getAction('export')->getExporter());
    }

    private function customer(string $status = 'active'): LabCustomer
    {
        return $this->category->customers()->create(['name' => 'Πελάτης δοκιμής', 'status' => $status]);
    }

    private function viewer(): User
    {
        foreach (['view_any_lab_customer', 'view_lab_customer', 'manage_financials'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        return User::factory()->create()->givePermissionTo(['view_any_lab_customer', 'view_lab_customer']);
    }
}
