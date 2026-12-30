<?php

namespace Tests\Feature;

use App\Filament\Resources\LabCustomers\Pages\EditLabCustomer;
use App\Filament\Resources\LabCustomers\RelationManagers\EmailsRelationManager;
use App\Models\LabCustomer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerEmailRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_actions_use_primary_rules_and_bulk_actions_are_absent(): void
    {
        $user = User::factory()->create();
        foreach (['view_lab_customer', 'update_lab_customer'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $user->givePermissionTo(['view_lab_customer', 'update_lab_customer']);
        $category = DB::table('customer_categories')->insertGetId(['name' => 'Δήμοι', 'created_at' => now(), 'updated_at' => now()]);
        $customer = LabCustomer::query()->create(['name' => 'Πελάτης δοκιμής', 'customer_category_id' => $category]);

        $page = Livewire::actingAs($user)->test(EmailsRelationManager::class, [
            'ownerRecord' => $customer,
            'pageClass' => EditLabCustomer::class,
        ]);
        $this->assertSame([], $page->instance()->getTable()->getBulkActions());

        $page->callTableAction('create', data: ['email' => ' First@Example.test ', 'is_primary' => false]);
        $this->assertSame('First@Example.test', $customer->primary_email);
        $this->assertSame(1, $customer->emails()->count());

        $first = $customer->emails()->firstOrFail();
        $page->callTableAction('create', data: ['email' => 'Second@Example.test', 'is_primary' => false]);
        $second = $customer->emails()->orderByDesc('id')->firstOrFail();
        $page->callTableAction('edit', $second, ['email' => 'Second@Example.test', 'is_primary' => true]);
        $this->assertSame('Second@Example.test', $customer->primary_email);

        $page->callTableAction('delete', $first);
        $this->assertSame(1, $customer->emails()->count());

        $page->callTableAction('restore', $first->refresh());
        $this->assertSame('Second@Example.test', $customer->primary_email);
        $this->assertFalse($first->refresh()->is_primary);
    }

    public function test_email_mutations_are_hidden_without_customer_update_permission(): void
    {
        $category = DB::table('customer_categories')->insertGetId(['name' => 'Δήμοι', 'created_at' => now(), 'updated_at' => now()]);
        $customer = LabCustomer::query()->create(['name' => 'Πελάτης δοκιμής', 'customer_category_id' => $category]);
        $page = Livewire::actingAs(User::factory()->create())->test(EmailsRelationManager::class, [
            'ownerRecord' => $customer,
            'pageClass' => EditLabCustomer::class,
        ]);

        $page->assertTableActionHidden('create');
        $this->assertSame(0, $customer->emails()->count());
    }
}
