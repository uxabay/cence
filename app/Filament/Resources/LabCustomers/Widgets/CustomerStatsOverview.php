<?php

namespace App\Filament\Resources\LabCustomers\Widgets;

use App\Filament\Resources\LabCustomers\Pages\ListLabCustomers;
use App\Models\LabCustomer;
use App\Models\Registration;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class CustomerStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected ?string $pollingInterval = '10s';

    protected int|string|array $columnSpan = 'full';

    protected function getTablePage(): string
    {
        return ListLabCustomers::class;
    }

    protected function getStats(): array
    {
        $query = $this->getPageTableQuery() ?? LabCustomer::query();

        $customerCount = (clone $query)->count('lab_customers.id');
        $customerIds = (clone $query)
            ->reorder()
            ->select('lab_customers.id');

        $year = data_get($this->tableFilters, 'registration_year.value');

        $registrationQuery = Registration::query()
            ->whereIn('customer_id', $customerIds);

        if (filled($year)) {
            $registrationQuery->forYear((int) $year);
        }

        $registrationCount = $registrationQuery->count();

        $customersWithEmail = (clone $query)
            ->where(function (Builder $query): void {
                $query
                    ->where(function (Builder $query): void {
                        $query
                            ->whereNotNull('lab_customers.email_primary')
                            ->whereRaw("TRIM(lab_customers.email_primary) <> ''");
                    })
                    ->orWhereHas('emails', fn (Builder $emails): Builder => $emails
                        ->whereRaw("TRIM(email) <> ''"));
            })
            ->count('lab_customers.id');

        $customersWithoutEmail = $customerCount - $customersWithEmail;

        return [
            Stat::make('Σύνολο πελατών', $customerCount)
                ->description($this->getCustomerCountDescription($year))
                ->descriptionIcon('heroicon-o-user-group')
                ->color('primary'),

            Stat::make('Σύνολο πρωτοκόλλων', $registrationCount)
                ->description(filled($year) ? "Έτος {$year}" : 'Όλα τα έτη')
                ->descriptionIcon('heroicon-o-clipboard-document-list')
                ->color('info'),

            Stat::make('Πελάτες με email', $customersWithEmail)
                ->description('Τουλάχιστον μία διεύθυνση')
                ->descriptionIcon('heroicon-o-envelope')
                ->color('success'),

            Stat::make('Πελάτες χωρίς email', $customersWithoutEmail)
                ->description('Εκκρεμεί η καταχώριση')
                ->descriptionIcon('heroicon-o-envelope-open')
                ->color('gray'),
        ];
    }

    private function getCustomerCountDescription(?string $year): string
    {
        if (filled($year)) {
            return "Με κίνηση το {$year}";
        }

        $hasOtherFilters = collect($this->tableFilters ?? [])
            ->reject(fn (array $state, string $name): bool => $name === 'registration_year')
            ->contains(fn (array $state): bool => ($state['isActive'] ?? false)
                || collect($state)
                    ->reject(fn ($value, string $key): bool => $key === 'isActive')
                    ->contains(fn ($value): bool => filled($value)));

        if (! $hasOtherFilters && blank($this->tableSearch)) {
            return 'Όλοι οι πελάτες';
        }

        return 'Με βάση τα επιλεγμένα κριτήρια';
    }
}
