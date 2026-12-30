<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        Schema::table('lab_customer_emails', function (Blueprint $table) use ($sqlite): void {
            $emailKey = $table->string('active_email_key')->nullable();
            $primaryKey = $table->unsignedBigInteger('active_primary_customer_id')->nullable();
            $emailExpression = 'CASE WHEN deleted_at IS NULL THEN LOWER(TRIM(email)) ELSE NULL END';
            $primaryExpression = 'CASE WHEN deleted_at IS NULL AND is_primary = 1 THEN lab_customer_id ELSE NULL END';
            if ($sqlite) {
                $emailKey->virtualAs($emailExpression);
                $primaryKey->virtualAs($primaryExpression);
            } else {
                $emailKey->storedAs($emailExpression);
                $primaryKey->storedAs($primaryExpression);
            }
            $table->unique(['lab_customer_id', 'active_email_key'], 'lab_customer_emails_active_unique');
            $table->unique('active_primary_customer_id', 'lab_customer_emails_one_primary');
        });
    }

    public function down(): void
    {
        Schema::table('lab_customer_emails', function (Blueprint $table): void {
            $table->dropUnique('lab_customer_emails_active_unique');
            $table->dropUnique('lab_customer_emails_one_primary');
            $table->dropColumn(['active_email_key', 'active_primary_customer_id']);
        });
    }
};
