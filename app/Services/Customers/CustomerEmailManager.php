<?php

namespace App\Services\Customers;

use App\Models\LabCustomer;
use App\Models\LabCustomerEmail;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerEmailManager
{
    public function create(LabCustomer $customer, array $attributes): LabCustomerEmail
    {
        return DB::transaction(function () use ($customer, $attributes): LabCustomerEmail {
            $locked = LabCustomer::query()->lockForUpdate()->findOrFail($customer->getKey());
            $email = $this->validatedAddress((string) ($attributes['email'] ?? ''));
            $this->assertUnique($locked, $email);
            $hasPrimary = $locked->emails()->whereNull('deleted_at')->where('is_primary', true)->exists();
            $primary = (bool) ($attributes['is_primary'] ?? false) || ! $hasPrimary;
            if ($primary) {
                $this->unsetPrimaries($locked);
            }
            $record = $locked->emails()->create([...Arr::only($attributes, ['notes']), 'email' => $email, 'is_primary' => $primary]);

            return $record;
        });
    }

    public function update(LabCustomerEmail $email, array $attributes): LabCustomerEmail
    {
        return DB::transaction(function () use ($email, $attributes): LabCustomerEmail {
            $customer = LabCustomer::query()->lockForUpdate()->findOrFail($email->lab_customer_id);
            $record = LabCustomerEmail::query()->whereKey($email->getKey())->lockForUpdate()->firstOrFail();
            $newEmail = $this->validatedAddress((string) ($attributes['email'] ?? $record->email));
            $this->assertUnique($customer, $newEmail, $record->getKey());
            $record->fill([...Arr::only($attributes, ['notes', 'is_primary']), 'email' => $newEmail]);
            if ($record->is_primary === false && ! $customer->emails()->whereNull('deleted_at')->where('is_primary', true)->whereKeyNot($record->getKey())->exists()) {
                $record->is_primary = true;
            }
            if ($record->is_primary) {
                $this->unsetPrimaries($customer, $record->getKey());
            }
            $record->save();

            return $record->refresh();
        });
    }

    public function delete(LabCustomerEmail $email): void
    {
        DB::transaction(function () use ($email): void {
            $customer = LabCustomer::query()->lockForUpdate()->findOrFail($email->lab_customer_id);
            $record = LabCustomerEmail::query()->whereKey($email->getKey())->lockForUpdate()->firstOrFail();
            $wasPrimary = $record->is_primary;
            $record->delete();
            if ($wasPrimary) {
                $next = $customer->emails()->whereNull('deleted_at')->orderBy('id')->first();
                if ($next) {
                    $next->is_primary = true;
                    $next->save();
                }
            }
        });
    }

    public function restore(LabCustomerEmail $email): LabCustomerEmail
    {
        return DB::transaction(function () use ($email): LabCustomerEmail {
            $customer = LabCustomer::query()->lockForUpdate()->findOrFail($email->lab_customer_id);
            $record = LabCustomerEmail::withTrashed()->whereKey($email->getKey())->lockForUpdate()->firstOrFail();
            if (! $record->trashed()) {
                return $record;
            }
            $record->email = $this->validatedAddress($record->email);
            $this->assertUnique($customer, $record->email, $record->getKey());
            $hasPrimary = $customer->emails()->whereNull('deleted_at')->where('is_primary', true)->exists();
            $record->is_primary = ! $hasPrimary;
            $record->restore();
            $record->save();

            return $record->refresh();
        });
    }

    private function unsetPrimaries(LabCustomer $customer, ?int $except = null): void
    {
        $customer->emails()->whereNull('deleted_at')->where('is_primary', true)->when($except, fn ($query) => $query->whereKeyNot($except))->get()->each(function (LabCustomerEmail $email): void {
            $email->is_primary = false;
            $email->save();
        });
    }

    private function assertUnique(LabCustomer $customer, string $address, ?int $except = null): void
    {
        $duplicate = $customer->emails()->whereNull('deleted_at')->whereRaw('LOWER(TRIM(email)) = LOWER(TRIM(?))', [$address])->when($except, fn ($query) => $query->whereKeyNot($except))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['email' => 'Η διεύθυνση email υπάρχει ήδη για αυτόν τον πελάτη.']);
        }
    }

    private function validatedAddress(string $address): string
    {
        $address = trim($address);
        if (strlen($address) > 255 || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Η διεύθυνση email δεν είναι έγκυρη.']);
        }

        return $address;
    }
}
