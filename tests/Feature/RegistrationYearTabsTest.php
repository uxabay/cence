<?php

namespace Tests\Feature;

use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationYearTabsTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_tabs_are_ordered_and_include_the_empty_current_year(): void
    {
        $this->travelTo(Carbon::parse('2026-12-26 12:00:00', 'Europe/Athens'));

        $this->insertRegistration('2027-01-03');
        $this->insertRegistration('2025-12-31');

        $tabs = $this->tabs();

        $this->assertSame([2027, 2026, 2025, 'all'], array_keys($tabs));
        $this->assertSame('2026', (new ListRegistrations)->getDefaultActiveTab());
        $this->assertSame('Όλα', $tabs['all']->getLabel());
    }

    public function test_year_and_all_tabs_compose_with_filters_and_keep_undated_rows_in_all(): void
    {
        $this->travelTo(Carbon::parse('2026-12-26 12:00:00', 'Europe/Athens'));

        $contractId = $this->insertContract();

        $matchingId = $this->insertRegistration('2026-06-15', $contractId);
        $outsideDateId = $this->insertRegistration('2026-09-15', $contractId);
        $otherYearId = $this->insertRegistration('2027-06-15', $contractId);
        $undatedId = $this->insertRegistration(null, $contractId);

        $tabs = $this->tabs();

        $matchingIds = $tabs['2026']->modifyQuery(
            Registration::query()
                ->where('contract_id', $contractId)
                ->whereBetween('date', ['2026-06-01', '2026-06-30'])
        )->pluck('id')->all();

        $this->assertSame([$matchingId], $matchingIds);

        $allIds = $tabs['all']->modifyQuery(
            Registration::query()->where('contract_id', $contractId)
        )->orderBy('id')->pluck('id')->all();

        $this->assertSame([$matchingId, $outsideDateId, $otherYearId, $undatedId], $allIds);
    }

    public function test_soft_deleted_protocol_year_is_available_for_the_trashed_filter(): void
    {
        $this->travelTo(Carbon::parse('2026-12-26 12:00:00', 'Europe/Athens'));

        $deletedId = $this->insertRegistration('2024-04-10');
        DB::table('registrations')->where('id', $deletedId)->update(['deleted_at' => now()]);

        $tabs = $this->tabs();

        $this->assertArrayHasKey('2024', $tabs);
        $this->assertSame(
            [$deletedId],
            $tabs['2024']->modifyQuery(Registration::withTrashed())->pluck('id')->all(),
        );
        $this->assertSame([], $tabs['2024']->modifyQuery(Registration::query())->pluck('id')->all());
    }

    public function test_table_export_query_uses_the_active_year_tab_and_bulk_selection_uses_selected_ids(): void
    {
        $this->travelTo(Carbon::parse('2026-12-26 12:00:00', 'Europe/Athens'));
        Gate::before(fn (): bool => true);

        $inYearId = $this->insertRegistration('2026-06-15');
        $otherYearId = $this->insertRegistration('2027-06-15');
        $inactiveId = $this->insertRegistration('2026-07-15', status: 'inactive');

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ListRegistrations::class)
            ->set('activeTab', '2026')
            ->set('tableFilters', ['status' => ['value' => 'inactive']]);

        $exportIds = $component->instance()->getTableQueryForExport()->pluck('id')->all();
        $this->assertSame([$inactiveId], $exportIds);

        $component->set('selectedTableRecords', [$inactiveId]);

        $selectedIds = $component->instance()->getSelectedTableRecords()->pluck('id')->all();
        $this->assertSame([$inactiveId], $selectedIds);
        $this->assertNotContains($otherYearId, $exportIds);
    }

    public function test_contract_sample_category_filters_table_and_export_with_year_status_and_trash(): void
    {
        Gate::before(fn (): bool => true);
        $contractId = $this->insertContract();
        $samples = [];
        foreach (['Α', 'Β'] as $name) {
            $categoryId = DB::table('contract_sample_categories')->insertGetId(['code' => $name, 'name' => $name]);
            $samples[$categoryId] = DB::table('contract_samples')->insertGetId([
                'contract_id' => $contractId,
                'contract_sample_category_id' => $categoryId,
                'name' => $name,
            ]);
        }

        $selected = array_key_first($samples);
        $matching = $this->insertRegistration('2026-01-01', $contractId);
        $otherYear = $this->insertRegistration('2025-01-01', $contractId);
        $inactive = $this->insertRegistration('2026-02-01', $contractId, 'inactive');
        $deleted = $this->insertRegistration('2026-03-01', $contractId);
        $otherCategory = $this->insertRegistration('2026-04-01', $contractId);
        $withoutSample = $this->insertRegistration('2026-05-01', $contractId);

        DB::table('registrations')->whereIn('id', [$matching, $otherYear, $inactive, $deleted])
            ->update(['contract_sample_id' => $samples[$selected]]);
        DB::table('registrations')->where('id', $otherCategory)->update(['contract_sample_id' => end($samples)]);
        DB::table('registrations')->where('id', $deleted)->update(['deleted_at' => now()]);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ListRegistrations::class)
            ->set('activeTab', '2026')
            ->filterTable('contract_sample_category_id', $selected)
            ->filterTable('status', 'active')
            ->assertCanSeeTableRecords([$matching])
            ->assertCanNotSeeTableRecords([$otherYear, $inactive, $deleted, $otherCategory, $withoutSample]);

        $this->assertSame([$matching], $component->instance()->getTableQueryForExport()->pluck('id')->all());

        $component->set('activeTab', 'all')->assertCanSeeTableRecords([$matching, $otherYear]);
    }

    private function insertContract(): int
    {
        $customerCategoryId = DB::table('customer_categories')->insertGetId([
            'name' => 'Κατηγορία δοκιμής',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $customerId = DB::table('lab_customers')->insertGetId([
            'name' => 'Πελάτης δοκιμής',
            'customer_category_id' => $customerCategoryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('contracts')->insertGetId([
            'title' => 'Σύμβαση δοκιμής',
            'lab_customer_id' => $customerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function tabs(): array
    {
        return (new ListRegistrations)->getTabs();
    }

    private function insertRegistration(
        ?string $date,
        ?int $contractId = null,
        string $status = 'active',
    ): int {
        return DB::table('registrations')->insertGetId([
            'date' => $date,
            'registration_number' => $date ? '00001/'.substr($date, 0, 4) : null,
            'contract_id' => $contractId,
            'num_samples_received' => 0,
            'not_valid_samples' => 0,
            'total_samples' => 0,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
