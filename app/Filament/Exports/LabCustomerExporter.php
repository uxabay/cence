<?php

namespace App\Filament\Exports;

use App\Models\LabCustomer;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

class LabCustomerExporter extends Exporter
{
    protected static ?string $model = LabCustomer::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['category', 'emails']);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')->label('Αριθμός πελάτη'),
            ExportColumn::make('name')->label('Επωνυμία'),
            ExportColumn::make('category.name')->label('Κατηγορία'),
            ExportColumn::make('status')
                ->label('Κατάσταση')
                ->formatStateUsing(fn ($state) => $state?->getLabel()),
            ExportColumn::make('organization_code')->label('Κωδικός Οργάνωσης'),
            ExportColumn::make('tax_id')->label('Α.Φ.Μ.'),
            ExportColumn::make('contact_person')->label('Υπεύθυνος επικοινωνίας'),
            ExportColumn::make('phone')->label('Τηλέφωνο'),
            ExportColumn::make('primary_email')->label('Κύρια διεύθυνση email'),
            ExportColumn::make('additional_emails')
                ->label('Πρόσθετες διευθύνσεις email')
                ->state(fn (LabCustomer $record): string => $record->emails
                    ->where('is_primary', false)
                    ->sortBy('id')
                    ->pluck('email')
                    ->implode('; ')),
            ExportColumn::make('address')->label('Διεύθυνση'),
            ExportColumn::make('postal_code')->label('Τ.Κ.'),
            ExportColumn::make('city')->label('Πόλη'),
            ExportColumn::make('last_update_at')->label('Τελευταία ενημέρωση'),
            ExportColumn::make('notes')->label('Σημειώσεις')->enabledByDefault(false),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Η εξαγωγή πελατών ολοκληρώθηκε. Εξήχθησαν '.Number::format($export->successful_rows).' εγγραφές.';

        if ($failed = $export->getFailedRowsCount()) {
            $body .= ' Η εξαγωγή απέτυχε για '.Number::format($failed).' εγγραφές.';
        }

        return $body;
    }
}
