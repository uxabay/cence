<?php

namespace Tests\Feature;

use App\Models\Registration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationNumberSequenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_year_starts_at_one(): void
    {
        $this->assertSame('00001/2026', Registration::nextNumberForYear(2026));
    }

    public function test_numbering_advances_sequentially(): void
    {
        $this->insertRegistration(2026, '00001/2026');
        $this->insertRegistration(2026, '00002/2026');

        $this->assertSame('00003/2026', Registration::nextNumberForYear(2026));
    }

    public function test_numbering_uses_the_maximum_when_records_are_entered_out_of_order(): void
    {
        $this->insertRegistration(2026, '00100/2026');
        $this->insertRegistration(2026, '00085/2026');

        $this->assertSame('00101/2026', Registration::nextNumberForYear(2026));
    }

    public function test_duplicate_numbers_are_allowed_and_do_not_change_the_next_number(): void
    {
        $this->insertRegistration(2026, '00042/2026');
        $this->insertRegistration(2026, '00042/2026');

        $this->assertSame('00043/2026', Registration::nextNumberForYear(2026));
    }

    public function test_soft_deleted_registration_with_the_greatest_number_is_included(): void
    {
        $this->insertRegistration(2026, '00084/2026');
        $this->insertRegistration(2026, '00100/2026', deleted: true);

        $this->assertSame('00101/2026', Registration::nextNumberForYear(2026));
    }

    public function test_numbering_is_independent_between_years(): void
    {
        $this->insertRegistration(2026, '00100/2026');
        $this->insertRegistration(2027, '00008/2027');

        $this->assertSame('00101/2026', Registration::nextNumberForYear(2026));
        $this->assertSame('00009/2027', Registration::nextNumberForYear(2027));
        $this->assertSame('00001/2028', Registration::nextNumberForYear(2028));
    }

    public function test_numeric_comparison_handles_values_with_different_digit_counts(): void
    {
        $this->insertRegistration(2026, '99999/2026');
        $this->insertRegistration(2026, '100000/2026');

        $this->assertSame('100001/2026', Registration::nextNumberForYear(2026));
    }

    public function test_numbering_advances_from_99999_to_100000(): void
    {
        $this->insertRegistration(2026, '99999/2026');

        $this->assertSame('100000/2026', Registration::nextNumberForYear(2026));
    }

    public function test_unrecognized_values_are_ignored_when_valid_numbers_exist(): void
    {
        $this->insertRegistration(2026, '00085/2026');
        $this->insertRegistration(2026, 'LOCAL-00100');
        $this->insertRegistration(2026, '00100/2025');
        $this->insertRegistration(2026, '100/2026-extra');

        $this->assertSame('00086/2026', Registration::nextNumberForYear(2026));
    }

    public function test_year_with_only_unrecognized_numbers_starts_at_one(): void
    {
        $this->insertRegistration(2026, 'LOCAL-00100');
        $this->insertRegistration(2026, 'invalid');

        $this->assertSame('00001/2026', Registration::nextNumberForYear(2026));
    }

    private function insertRegistration(int $year, string $number, bool $deleted = false): void
    {
        DB::table('registrations')->insert([
            'date' => $year.'-01-01',
            'registration_number' => $number,
            'year' => $year,
            'status' => 'active',
            'deleted_at' => $deleted ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
