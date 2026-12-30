<?php

namespace Tests\Feature;

use App\Models\LabCustomer;
use App\Models\LabCustomerEmail;
use App\Models\User;
use App\Services\Customers\CustomerEmailManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class CustomerEmailManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_lifecycle_duplicate_rules_and_soft_deleted_restore(): void
    {
        $customer = $this->customer();
        $manager = app(CustomerEmailManager::class);
        $first = $manager->create($customer, ['email' => '  First@Example.test  ']);
        $second = $manager->create($customer, ['email' => 'second@example.test']);
        $this->assertSame('First@Example.test', $first->email);
        $this->assertTrue($first->is_primary);
        $this->assertFalse($second->is_primary);
        $manager->update($second, ['is_primary' => true]);
        $this->assertFalse($first->refresh()->is_primary);
        $this->assertTrue($second->refresh()->is_primary);
        $this->expectException(ValidationException::class);
        $manager->create($customer, ['email' => ' SECOND@example.test ']);
    }

    public function test_deleting_primary_promotes_lowest_active_id_and_restore_is_non_primary(): void
    {
        $customer = $this->customer();
        $manager = app(CustomerEmailManager::class);
        $one = $manager->create($customer, ['email' => 'one@example.test']);
        $two = $manager->create($customer, ['email' => 'two@example.test']);
        $three = $manager->create($customer, ['email' => 'three@example.test']);
        $manager->delete($one);
        $this->assertTrue($two->refresh()->is_primary);
        $manager->delete($two);
        $this->assertTrue($three->refresh()->is_primary);
        $manager->delete($three);
        $this->assertSame(0, $customer->emails()->whereNull('deleted_at')->where('is_primary', true)->count());
        $manager->restore($two);
        $this->assertTrue($two->refresh()->is_primary);
        $manager->restore($one);
        $this->assertFalse($one->refresh()->is_primary);
    }

    public function test_shared_addresses_across_customers_are_allowed_and_deleted_address_can_be_readded(): void
    {
        $manager = app(CustomerEmailManager::class);
        $a = $this->customer();
        $b = $this->customer();
        $old = $manager->create($a, ['email' => 'same@example.test']);
        $manager->delete($old);
        $new = $manager->create($a, ['email' => 'same@example.test']);
        $other = $manager->create($b, ['email' => 'same@example.test']);
        $this->assertNotSame($old->id, $new->id);
        $this->assertTrue($other->exists);
    }

    public function test_restoring_a_duplicate_is_rejected_and_a_primary_cannot_be_unselected_while_active(): void
    {
        $customer = $this->customer();
        $manager = app(CustomerEmailManager::class);
        $old = $manager->create($customer, ['email' => 'First@Example.test']);
        $manager->delete($old);
        $new = $manager->create($customer, ['email' => ' first@example.test ']);
        $manager->update($new, ['is_primary' => false]);
        $this->assertTrue($new->refresh()->is_primary);

        try {
            $manager->restore($old);
            $this->fail('Restoring a duplicate was accepted.');
        } catch (ValidationException) {
            $this->assertTrue($old->refresh()->trashed());
        }
    }

    public function test_invalid_address_and_customer_reassignment_are_rejected(): void
    {
        $customer = $this->customer();
        $other = $this->customer();
        $manager = app(CustomerEmailManager::class);
        $email = $manager->create($customer, ['email' => 'valid@example.test']);
        $manager->update($email, ['lab_customer_id' => $other->id, 'email' => 'valid@example.test']);
        $this->assertSame($customer->id, $email->refresh()->lab_customer_id);

        $this->expectException(ValidationException::class);
        $manager->create($customer, ['email' => 'invalid address']);
    }

    public function test_database_rejects_duplicate_active_addresses_and_multiple_primaries(): void
    {
        $customer = $this->customer();
        $one = app(CustomerEmailManager::class)->create($customer, ['email' => 'one@example.test']);
        try {
            LabCustomerEmail::query()->create(['lab_customer_id' => $customer->id, 'email' => 'ONE@example.test']);
            $this->fail('Database accepted a duplicate active email.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        try {
            LabCustomerEmail::query()->create(['lab_customer_id' => $customer->id, 'email' => 'two@example.test', 'is_primary' => true]);
            $this->fail('Database accepted a second active primary email.');
        } catch (QueryException) {
            $this->assertTrue($one->refresh()->is_primary);
        }
    }

    public function test_email_lifecycle_retains_spatie_activity_events_and_authenticated_causer(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $customer = $this->customer();
        $manager = app(CustomerEmailManager::class);

        $first = $manager->create($customer, ['email' => 'first@example.test']);
        $second = $manager->create($customer, ['email' => 'second@example.test']);
        $manager->update($second, ['is_primary' => true]);
        $manager->delete($second);
        $manager->restore($second);

        $events = Activity::query()
            ->where('subject_type', LabCustomerEmail::class)
            ->where('subject_id', $second->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(['created', 'updated', 'deleted', 'updated', 'restored'], $events->pluck('event')->all());
        $this->assertSame(['lab.customer_email'], $events->pluck('log_name')->unique()->values()->all());
        $this->assertSame([$user->id], $events->pluck('causer_id')->unique()->values()->all());
        $this->assertSame([User::class], $events->pluck('causer_type')->unique()->values()->all());
        $this->assertSame('second@example.test', $events->first()->properties->get('attributes')['email']);
        $this->assertTrue($first->refresh()->is_primary);
        $this->assertFalse($second->refresh()->is_primary);
    }

    private function customer()
    {
        $category = DB::table('customer_categories')->insertGetId(['name' => uniqid('category'), 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('lab_customers')->insertGetId(['name' => uniqid('customer'), 'customer_category_id' => $category, 'created_at' => now(), 'updated_at' => now()]);

        return LabCustomer::findOrFail($id);
    }
}
