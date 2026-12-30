<?php

namespace Tests\Feature;

use App\Filament\Resources\LabCustomers\Pages\ListLabCustomers;
use App\Filament\Resources\LabCustomers\Widgets\CustomerStatsOverview;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class LabCustomerYearFilterAndStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_filter_and_customer_statistics_compose_with_category_filter(): void
    {
        Gate::before(fn (): bool => true);
        $user = User::factory()->create();

        $categoryOne = $this->insertCategory('Κατηγορία Α');
        $categoryTwo = $this->insertCategory('Κατηγορία Β');

        $bothEmailSources = $this->insertCustomer($categoryOne);
        $inactiveProtocolCustomer = $this->insertCustomer($categoryOne);
        $relationshipEmailCustomer = $this->insertCustomer($categoryTwo, status: 'inactive');
        $noProtocolCustomer = $this->insertCustomer($categoryTwo);
        $deletedProtocolCustomer = $this->insertCustomer($categoryTwo);

        $this->insertEmail($bothEmailSources, 'shared@example.test', isPrimary: true);
        $this->insertEmail($relationshipEmailCustomer, 'relationship@example.test');
        $deletedEmail = $this->insertEmail($deletedProtocolCustomer, 'deleted@example.test');
        DB::table('lab_customer_emails')->where('id', $deletedEmail)->update(['deleted_at' => now()]);

        $this->insertRegistration($bothEmailSources, '2026-03-10');
        $this->insertRegistration($bothEmailSources, '2027-01-05');
        $this->insertRegistration($inactiveProtocolCustomer, '2026-11-02', status: 'inactive');
        $deletedRegistration = $this->insertRegistration($inactiveProtocolCustomer, '2027-08-12', status: 'inactive');
        $oldDeletedRegistration = $this->insertRegistration($deletedProtocolCustomer, '2025-07-04');
        DB::table('registrations')->whereIn('id', [$deletedRegistration, $oldDeletedRegistration])->update(['deleted_at' => now()]);

        $page = Livewire::actingAs($user)->test(ListLabCustomers::class);

        $yearOptions = $page->instance()->getTable()->getFilters()['registration_year']->getOptions();
        $this->assertSame([2027, 2026], array_keys($yearOptions));

        $allCustomerIds = $page->instance()->getFilteredTableQuery()->orderBy('lab_customers.id')->pluck('lab_customers.id')->all();
        $this->assertSame([
            $bothEmailSources,
            $inactiveProtocolCustomer,
            $relationshipEmailCustomer,
            $noProtocolCustomer,
            $deletedProtocolCustomer,
        ], $allCustomerIds);

        $page->set('tableFilters', ['registration_year' => ['value' => '2027']]);
        $year2027Ids = $page->instance()->getFilteredTableQuery()->pluck('lab_customers.id')->all();
        $this->assertSame([$bothEmailSources], $year2027Ids);

        $page->set('tableFilters', [
            'registration_year' => ['value' => '2026'],
            'customer_category_id' => ['value' => $categoryOne],
        ]);

        $customerQuery = $page->instance()->getFilteredTableQuery();
        $customerIds = $customerQuery->orderBy('lab_customers.id')->pluck('lab_customers.id')->all();
        $this->assertSame([$bothEmailSources, $inactiveProtocolCustomer], $customerIds);

        $stats = $this->stats([
            'registration_year' => ['value' => '2026'],
            'customer_category_id' => ['value' => $categoryOne],
        ]);

        $this->assertSame([2, 2, 1, 1], array_map(fn (Stat $stat) => $stat->getValue(), $stats));
        $this->assertSame('Σύνολο πελατών', $stats[0]->getLabel());
        $this->assertSame('Με κίνηση το 2026', $stats[0]->getDescription());
        $this->assertSame('Σύνολο πρωτοκόλλων', $stats[1]->getLabel());
        $this->assertSame('Έτος 2026', $stats[1]->getDescription());
        $this->assertSame('Πελάτες με email', $stats[2]->getLabel());
        $this->assertSame('Τουλάχιστον μία διεύθυνση', $stats[2]->getDescription());
        $this->assertSame('Πελάτες χωρίς email', $stats[3]->getLabel());
        $this->assertSame('Εκκρεμεί η καταχώριση', $stats[3]->getDescription());

        $filteredStats = $this->stats(['customer_category_id' => ['value' => $categoryOne]]);
        $this->assertSame('Με βάση τα επιλεγμένα κριτήρια', $filteredStats[0]->getDescription());

        $searchStats = $this->stats([], 'Πελάτης');
        $this->assertSame('Με βάση τα επιλεγμένα κριτήρια', $searchStats[0]->getDescription());

        $allHistoryStats = $this->stats([]);
        $this->assertSame([5, 3, 2, 3], array_map(fn (Stat $stat) => $stat->getValue(), $allHistoryStats));
        $this->assertSame('Όλοι οι πελάτες', $allHistoryStats[0]->getDescription());
        $this->assertSame('Όλα τα έτη', $allHistoryStats[1]->getDescription());
    }

    /** @return array<int, Stat> */
    private function stats(array $filters, ?string $search = null): array
    {
        $widget = app(CustomerStatsOverview::class);
        $widget->tableFilters = $filters;
        $widget->tableSearch = $search;

        return (new ReflectionMethod(CustomerStatsOverview::class, 'getStats'))->invoke($widget);
    }

    private function insertCategory(string $name): int
    {
        return DB::table('customer_categories')->insertGetId([
            'name' => $name,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertCustomer(int $categoryId, ?string $emailPrimary = null, string $status = 'active'): int
    {
        $id = DB::table('lab_customers')->insertGetId([
            'name' => 'Πελάτης δοκιμής',
            'customer_category_id' => $categoryId,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($emailPrimary) {
            DB::table('lab_customer_emails')->insert(['lab_customer_id' => $id, 'email' => $emailPrimary, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function insertEmail(int $customerId, string $email, bool $isPrimary = false): int
    {
        return DB::table('lab_customer_emails')->insertGetId([
            'lab_customer_id' => $customerId,
            'email' => $email,
            'is_primary' => $isPrimary,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertRegistration(int $customerId, string $date, string $status = 'active'): int
    {
        return DB::table('registrations')->insertGetId([
            'date' => $date,
            'registration_number' => 'TEST/'.$date,
            'customer_id' => $customerId,
            'num_samples_received' => 1,
            'not_valid_samples' => 0,
            'total_samples' => 1,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
