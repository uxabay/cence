<?php

namespace App\Filament\Resources\LabCustomers\Tables;

use App\Enums\CustomerStatusEnum;
use App\Filament\Exports\LabCustomerExporter;
use App\Filament\Imports\LabCustomerImporter;
use App\Models\CustomerCategory;
use App\Models\LabCustomer;
use App\Models\Registration;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\ImportAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LabCustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Επωνυμία')
                    ->icon('heroicon-o-building-office-2')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => $record->contact_person ? "Επικ. πρόσωπο: {$record->contact_person}" : null)
                    ->tooltip('Ονομασία πελάτη'),

                TextColumn::make('category.name')
                    ->label('Κατηγορία')
                    ->sortable()
                    ->badge()
                    ->color('info')
                    ->icon('heroicon-o-rectangle-stack'),

                TextColumn::make('primary_email')
                    ->label('Κύρια διεύθυνση email')
                    ->icon('heroicon-o-envelope')
                    ->toggleable()
                    ->copyable()
                    ->tooltip('Πρωτεύον email επικοινωνίας'),

                TextColumn::make('phone')
                    ->label('Τηλέφωνο')
                    ->icon('heroicon-o-phone')
                    ->toggleable()
                    ->searchable(),

                TextColumn::make('city')
                    ->label('Πόλη')
                    ->toggleable()
                    ->sortable()
                    ->tooltip(fn ($record) => $record->full_address),

                TextColumn::make('organization_code')
                    ->label('Κωδ. Οργάνωσης')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('tax_id')
                    ->label('Α.Φ.Μ.')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->label('Κατάσταση')
                    ->badge()
                    ->color(fn ($state) => $state->getColor())
                    ->icon(fn ($state) => $state->getIcon())
                    ->sortable(),

                TextColumn::make('last_update_at')
                    ->label('Τελευταία ενημέρωση')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])

            ->filters([
                SelectFilter::make('customer_category_id')
                    ->label('Κατηγορία')
                    ->options(CustomerCategory::query()->pluck('name', 'id'))
                    ->searchable(),

                SelectFilter::make('status')
                    ->label('Κατάσταση')
                    ->options(
                        collect(CustomerStatusEnum::cases())
                            ->mapWithKeys(fn ($case) => [$case->value => $case->getLabel()])
                    ),

                SelectFilter::make('registration_year')
                    ->label('Κίνηση στο έτος')
                    ->options(fn (): array => self::registrationYearOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        if (! filled($data['value'] ?? null)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'registrations',
                            fn (Builder $registrations): Builder => $registrations->forYear((int) $data['value']),
                        );
                    }),

                TrashedFilter::make(),
            ])

            ->headerActions([
                ExportAction::make()
                    ->label('Εξαγωγή πελατών')
                    ->exporter(LabCustomerExporter::class)
                    ->authorize('export'),
                ImportAction::make()
                    ->label('Εισαγωγή πελατών')
                    ->modalHeading('Εισαγωγή αρχείου CSV')
                    ->modalSubmitActionLabel('Εκκίνηση εισαγωγής')
                    ->modalCancelActionLabel('Ακύρωση')
                    ->importer(LabCustomerImporter::class),
            ])

            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    ExportAction::make('exportCustomer')
                        ->label('Εξαγωγή πελάτη')
                        ->exporter(LabCustomerExporter::class)
                        ->modifyQueryUsing(fn (Builder $query, LabCustomer $record): Builder => $query->whereKey($record->getKey()))
                        ->authorize('export'),
                    ReplicateAction::make()->tooltip('Δημιουργία αντιγράφου εγγραφής'),
                    DeleteAction::make(),
                    ForceDeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ])

            ->bulkActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label('Εξαγωγή επιλεγμένων')
                        ->exporter(LabCustomerExporter::class)
                        ->authorize('export'),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->poll('live')
            ->striped()
            ->paginated([10, 20, 50])
            ->defaultPaginationPageOption(10)
            ->reorderable(false)
            ->emptyStateHeading('Δεν υπάρχουν καταχωρημένες εγγραφές.')
            ->emptyStateDescription('Δεν έχει δημιουργηθεί καμία εγγραφή ακόμη.')
            ->emptyStateIcon('heroicon-o-document-text');

    }

    /** @return array<int, string> */
    private static function registrationYearOptions(): array
    {
        $yearExpression = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y', date)",
            'pgsql' => 'EXTRACT(YEAR FROM date)',
            default => 'YEAR(date)',
        };

        return Registration::query()
            ->whereNotNull('date')
            ->selectRaw("{$yearExpression} as protocol_year")
            ->distinct()
            ->orderByDesc('protocol_year')
            ->pluck('protocol_year', 'protocol_year')
            ->mapWithKeys(fn ($year): array => [(string) $year => (string) $year])
            ->all();
    }
}
