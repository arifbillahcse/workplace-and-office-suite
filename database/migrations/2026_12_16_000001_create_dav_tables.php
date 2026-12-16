<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the sabre/dav tables using sabre/dav's own schema files, copied into database/sql/sabre
 * (Composer's release packages leave out sabre's examples/ folder).
 */
return new class extends Migration
{
    private array $tables = ['principals', 'groupmembers', 'calendars', 'calendarinstances', 'calendarobjects',
        'calendarchanges', 'calendarsubscriptions', 'schedulingobjects', 'addressbooks', 'cards',
        'addressbookchanges', 'locks', 'propertystorage'];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName(); // mysql | mariadb | sqlite | pgsql
        $prefix = match ($driver) {
            'mysql', 'mariadb' => 'mysql',
            'sqlite' => 'sqlite',
            'pgsql' => 'pgsql',
            default => throw new RuntimeException("Unsupported driver {$driver}"),
        };

        $dir = database_path('sql/sabre');
        foreach (['principals', 'calendars', 'addressbooks', 'locks', 'propertystorage'] as $part) {
            $sql = file_get_contents("{$dir}/{$prefix}.{$part}.sql");
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                // Skip the demo INSERTs (example admin principals) in sabre's files.
                if (stripos($statement, 'INSERT') === 0) {
                    continue;
                }
                DB::unprepared($statement);
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
