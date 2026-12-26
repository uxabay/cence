<?php

namespace App\Filament\Resources\Registrations\Pages;

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Registration;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Support\Carbon;

class ListRegistrations extends ListRecords
{
    protected static string $resource = RegistrationResource::class;

    public function getTabs(): array
    {
        $currentYear = now()->year;

        $years = Registration::withTrashed()
            ->whereNotNull('date')
            ->distinct()
            ->pluck('date')
            ->map(fn ($date): int => Carbon::parse($date)->year)
            ->push($currentYear)
            ->unique()
            ->sortDesc();

        $tabs = [];

        foreach ($years as $year) {
            $tabs[(string) $year] = Tab::make((string) $year)
                ->modifyQueryUsing(fn ($query) => $query->whereYear('date', $year));
        }

        $tabs['all'] = Tab::make('Όλα');

        return $tabs;
    }

    public function getDefaultActiveTab(): string
    {
        return (string) now()->year;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Προσθήκη Πρωτοκόλλου'),
        ];
    }
}
