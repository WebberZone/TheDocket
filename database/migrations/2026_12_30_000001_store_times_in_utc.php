<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rewrite stored times from the install's time zone to UTC.
 *
 * @since 0.28.0
 */
return new class() extends Migration
{
    /**
     * @since 0.28.0
     */
    public function up(): void
    {
        $zone = (string) config('docket.timezone');

        // A stale config cache must not record this as done with nothing converted.
        if ($zone === '') {
            throw new RuntimeException('docket.timezone is not set. Run "php artisan config:clear", then migrate again.');
        }

        if ($zone === 'UTC') {
            return;
        }

        DB::transaction(function () use ($zone): void {
            foreach (Schema::getTables() as $table) {
                $name = $table['name'];
                $columns = [];

                foreach (Schema::getColumns($name) as $column) {
                    // A publish date is the publisher's own, never this install's.
                    if ($column['type_name'] === 'datetime' && ! ($name === 'items' && $column['name'] === 'published_at')) {
                        $columns[] = $column['name'];
                    }
                }

                if ($columns !== []) {
                    $this->convert($name, $columns, $zone);
                }
            }
        });
    }

    /**
     * @since 0.28.0
     */
    public function down(): void {}

    /**
     * @since 0.28.0
     *
     * @param  list<string>  $columns
     */
    private function convert(string $table, array $columns, string $zone): void
    {
        $select = array_merge(['rowid as docket_row'], $columns, $table === 'items' ? ['source'] : []);

        DB::table($table)->select($select)->orderBy('rowid')->chunkById(500, function ($rows) use ($table, $columns, $zone): void {
            foreach ($rows as $row) {
                $changes = [];

                foreach ($columns as $column) {
                    $value = $row->{$column};

                    if ($value === null || $value === '' || $this->importedAsUtc($row, $column)) {
                        continue;
                    }

                    $changes[$column] = Date::createFromFormat('Y-m-d H:i:s', substr($value, 0, 19), $zone)->utc()->format('Y-m-d H:i:s');
                }

                if ($changes !== []) {
                    DB::table($table)->where('rowid', $row->docket_row)->update($changes);
                }
            }
        }, 'rowid', 'docket_row');
    }

    /**
     * An import read its dates from Unix times, so they are in UTC already.
     *
     * @since 0.28.0
     */
    private function importedAsUtc(object $row, string $column): bool
    {
        if (! in_array($row->source ?? null, ['pocket', 'import'], true)) {
            return false;
        }

        return $column === 'added_at'
            || (in_array($column, ['archived_at', 'favourited_at'], true) && $row->{$column} === $row->added_at);
    }
};
