<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'lab_customer_emails';

    private const EXPRESSIONS = [
        'active_email_key' => 'CASE WHEN deleted_at IS NULL THEN LOWER(TRIM(email)) ELSE NULL END',
        'active_primary_key' => 'CASE WHEN deleted_at IS NULL AND is_primary = 1 THEN 1 ELSE NULL END',
    ];

    private const INDEXES = [
        'lab_customer_emails_active_unique' => ['lab_customer_id', 'active_email_key'],
        'lab_customer_emails_one_primary' => ['lab_customer_id', 'active_primary_key'],
    ];

    public function up(): void
    {
        [$columns, $indexes] = $this->validatedSchema();

        // Each server DDL statement may commit independently.
        foreach (self::EXPRESSIONS as $name => $expression) {
            if (! isset($columns[$name])) {
                Schema::table(self::TABLE, function (Blueprint $table) use ($name, $expression): void {
                    $column = $name === 'active_email_key'
                        ? $table->string($name, 255)
                        : $table->unsignedTinyInteger($name);

                    $column->nullable();
                    if ($this->sqlite()) {
                        $column->virtualAs($expression);
                    } else {
                        $column->storedAs($expression);
                    }
                });
            }
        }

        foreach (self::INDEXES as $name => $keys) {
            if (! isset($indexes[$name])) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->unique($keys, $name));
            }
        }
    }

    public function down(): void
    {
        [$columns, $indexes] = $this->validatedSchema();

        foreach (self::INDEXES as $name => $keys) {
            if (isset($indexes[$name])) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropUnique($name));
            }
        }

        foreach (self::EXPRESSIONS as $name => $expression) {
            if (isset($columns[$name])) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($name));
            }
        }
    }

    private function validatedSchema(): array
    {
        $columns = array_column(Schema::getColumns(self::TABLE), null, 'name');
        $indexes = array_column(Schema::getIndexes(self::TABLE), null, 'name');

        if (isset($columns['active_primary_customer_id'])) {
            throw new RuntimeException('Unexpected legacy column lab_customer_emails.active_primary_customer_id.');
        }

        foreach (self::EXPRESSIONS as $name => $expression) {
            if (! isset($columns[$name])) {
                continue;
            }

            $column = $columns[$name];
            $type = $name === 'active_email_key'
                ? ($this->sqlite() ? 'varchar' : 'varchar(255)')
                : ($this->sqlite() ? 'integer' : 'tinyint unsigned');

            if (! $column['nullable']
                || str_replace('tinyint(3)', 'tinyint', $column['type']) !== $type
                || ($name === 'active_email_key' && $column['collation'] !== $columns['email']['collation'])
                || ! $column['generation']
                || $column['generation']['type'] !== ($this->sqlite() ? 'virtual' : 'stored')
                || $this->normalize($column['generation']['expression']) !== $this->normalize($expression)) {
                throw new RuntimeException("Incompatible column lab_customer_emails.{$name}.");
            }
        }

        foreach (self::INDEXES as $name => $keys) {
            if (isset($indexes[$name]) && (! $indexes[$name]['unique']
                || $indexes[$name]['columns'] !== $keys
                || $this->hasPartialKey($name))) {
                throw new RuntimeException("Incompatible index lab_customer_emails.{$name}.");
            }
        }

        return [$columns, $indexes];
    }

    private function normalize(?string $expression): string
    {
        // MySQL adds parentheses and quotes. MariaDB renders LOWER as LCASE.
        $expression = strtolower($expression ?? '');

        return str_replace(['lcase(', '(', ')', '`', ' ', "\n", "\t", "\r"], ['lower'], $expression);
    }

    private function hasPartialKey(string $name): bool
    {
        if ($this->sqlite()) {
            return DB::table(DB::raw("pragma_index_list('lab_customer_emails')"))
                ->where('name', $name)
                ->where('partial', 1)
                ->exists()
                || DB::table(DB::raw("pragma_index_xinfo('{$name}')"))
                    ->where('key', 1)
                    ->where('coll', '!=', 'BINARY')
                    ->exists();
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)
            ->where('index_name', $name)
            ->whereNotNull('sub_part')
            ->exists();
    }

    private function sqlite(): bool
    {
        return Schema::getConnection()->getDriverName() === 'sqlite';
    }
};
