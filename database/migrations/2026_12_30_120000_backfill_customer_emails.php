<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional. Validate every customer before touching data.
        $customers = DB::table('lab_customers')->orderBy('id')->get(['id', 'email_primary']);
        $rows = DB::table('lab_customer_emails')->orderBy('id')->get()->groupBy('lab_customer_id');

        foreach ($rows as $customerRows) {
            foreach ($customerRows as $row) {
                $address = trim((string) $row->email);
                if (strlen($address) > 255 || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException("Malformed customer email row {$row->id}; resolve before migration.");
                }
            }
        }

        foreach ($customers as $customer) {
            $legacy = trim((string) ($customer->email_primary ?? ''));
            if ($legacy !== '' && ! filter_var($legacy, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException("Malformed legacy email for customer {$customer->id}; resolve before migration.");
            }

            $active = ($rows[$customer->id] ?? collect())->whereNull('deleted_at');
            $keys = $active->map(fn ($row) => mb_strtolower(trim($row->email)));
            if ($keys->duplicates()->isNotEmpty()) {
                throw new RuntimeException("Duplicate active customer emails for customer {$customer->id}; resolve before migration.");
            }

            $primaries = $active->where('is_primary', true);
            if ($primaries->count() > 1) {
                throw new RuntimeException("Multiple active primary emails for customer {$customer->id}; resolve before migration.");
            }
            if ($legacy !== '' && $primaries->isNotEmpty() && mb_strtolower(trim($primaries->first()->email)) !== mb_strtolower($legacy)) {
                throw new RuntimeException("Conflicting primary email for customer {$customer->id}; resolve before migration.");
            }
        }

        DB::transaction(function () use ($customers, $rows): void {
            foreach ($rows as $customerRows) {
                foreach ($customerRows as $row) {
                    $trimmed = trim($row->email);
                    if ($trimmed !== $row->email) {
                        DB::table('lab_customer_emails')->where('id', $row->id)->update(['email' => $trimmed]);
                    }
                }
            }

            foreach ($customers as $customer) {
                $legacy = trim((string) ($customer->email_primary ?? ''));
                $active = ($rows[$customer->id] ?? collect())->whereNull('deleted_at');
                $primary = $active->first(fn ($row) => (bool) $row->is_primary);
                $matching = $legacy === '' ? null : $active->first(fn ($row) => mb_strtolower(trim($row->email)) === mb_strtolower($legacy));

                if ($legacy !== '' && ! $matching) {
                    DB::table('lab_customer_emails')->insert([
                        'lab_customer_id' => $customer->id,
                        'email' => $legacy,
                        'is_primary' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } elseif (! $primary && ($matching || $active->isNotEmpty())) {
                    DB::table('lab_customer_emails')->where('id', ($matching ?? $active->first())->id)->update(['is_primary' => true]);
                }
            }
        });
    }

    public function down(): void
    {
        // Backfilled rows are retained because their provenance cannot be safely distinguished.
    }
};
