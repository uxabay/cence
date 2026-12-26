<?php

namespace App\Filament\Resources\Registrations\Pages;

use App\Filament\Resources\Registrations\RegistrationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListRegistrations extends ListRecords
{
    protected static string $resource = RegistrationResource::class;

    public function getTabs(): array
    {
        $years = RegistrationResource::getEloquentQuery()
            ->withTrashed()
            ->whereNotNull('registrations.date')
            ->selectRaw('SUBSTR(registrations.date, 1, 4) AS protocol_year')
            ->distinct()
            ->toBase()
            ->pluck('protocol_year')
            ->push(now()->format('Y'))
            ->unique()
            ->sortDesc();

        $tabs = [];

        foreach ($years as $year) {
            $tabs["year-{$year}"] = Tab::make($year)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('registrations.date', '>=', "{$year}-01-01")
                    ->where('registrations.date', '<', ((int) $year + 1).'-01-01'));
        }

        $tabs['all'] = Tab::make('Όλα');

        return $tabs;
    }

    public function getDefaultActiveTab(): string
    {
        return 'year-'.now()->format('Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Προσθήκη Πρωτοκόλλου'),
        ];
    }
}
