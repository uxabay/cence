<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_customers', fn (Blueprint $table) => $table->dropColumn('email_primary'));
    }

    public function down(): void
    {
        Schema::table('lab_customers', fn (Blueprint $table) => $table->string('email_primary', 255)->nullable());
        // Restoring this column's values is impossible without a correspondence snapshot.
    }
};
