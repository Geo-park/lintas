<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class MigrationSchemaHelper
{
    /**
     * Menjalankan operasi migrasi di dalam transaksi pada PostgreSQL agar DDL+DML atomik dan bebas skema parsial.
     */
    public static function transactional(callable $callback): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::transaction($callback);
            return;
        }

        $callback();
    }

    /**
     * Memperbarui definisi nilai ENUM/CHECK constraint secara kompatibel lintas driver (PostgreSQL & MySQL).
     *
     * @param  array<int, string>  $allowedValues
     */
    public static function updateEnumColumn(
        string $table,
        string $column,
        array $allowedValues,
        bool $nullable = false,
        ?string $default = null
    ): void {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $quoted = implode(',', array_map(
                fn (string $v): string => "'" . str_replace("'", "\\'", $v) . "'",
                $allowedValues
            ));
            $nullSql = $nullable ? 'NULL' : 'NOT NULL';
            $defaultSql = $default !== null ? " DEFAULT '" . str_replace("'", "\\'", $default) . "'" : '';

            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` ENUM({$quoted}) {$nullSql}{$defaultSql}");
            return;
        }

        if ($driver === 'pgsql') {
            $constraints = DB::select(
                'SELECT c.conname
                 FROM pg_constraint c
                 JOIN pg_class t ON c.conrelid = t.oid
                 JOIN pg_namespace n ON n.oid = t.relnamespace
                 JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(c.conkey)
                 WHERE c.contype = \'c\'
                   AND n.nspname = current_schema()
                   AND t.relname = ?
                   AND a.attname = ?',
                [$table, $column]
            );

            foreach ($constraints as $constraint) {
                DB::statement("ALTER TABLE \"{$table}\" DROP CONSTRAINT IF EXISTS \"{$constraint->conname}\"");
            }

            DB::statement("ALTER TABLE \"{$table}\" ALTER COLUMN \"{$column}\" TYPE VARCHAR(255)");
            DB::statement("ALTER TABLE \"{$table}\" ALTER COLUMN \"{$column}\" " . ($nullable ? 'DROP NOT NULL' : 'SET NOT NULL'));

            if ($default !== null) {
                $escapedDefault = str_replace("'", "''", $default);
                DB::statement("ALTER TABLE \"{$table}\" ALTER COLUMN \"{$column}\" SET DEFAULT '{$escapedDefault}'");
            }

            $checkName = "{$table}_{$column}_check";
            $pgArray = implode(', ', array_map(
                fn (string $v): string => "'" . str_replace("'", "''", $v) . "'::character varying",
                $allowedValues
            ));

            DB::statement(
                "ALTER TABLE \"{$table}\" ADD CONSTRAINT \"{$checkName}\" CHECK ((\"{$column}\")::text = ANY ((ARRAY[{$pgArray}])::text[]))"
            );
        }
    }

    /**
     * Mengubah nullability kolom secara kompatibel antara PostgreSQL dan MySQL.
     */
    public static function setColumnNullable(
        string $table,
        string $column,
        bool $nullable,
        string $mysqlColumnDefinition
    ): void {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE `{$table}` MODIFY {$mysqlColumnDefinition}");
            return;
        }

        if ($driver === 'pgsql') {
            $action = $nullable ? 'DROP NOT NULL' : 'SET NOT NULL';
            DB::statement("ALTER TABLE \"{$table}\" ALTER COLUMN \"{$column}\" {$action}");
        }
    }

    /**
     * Menjalankan backfill UPDATE berbasis relasi dengan sintaks sesuai dialect database.
     */
    public static function updateWithJoin(string $pgsqlSql, string $mysqlSql): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql' || $driver === 'sqlite') {
            DB::statement($pgsqlSql);
            return;
        }

        if ($driver === 'mysql') {
            DB::statement($mysqlSql);
        }
    }
}
