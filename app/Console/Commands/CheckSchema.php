<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class CheckSchema extends Command
{
    protected $signature = 'owner-portal:check-schema';

    protected $description = 'Read-only validation of the shared admin database column contract';

    public function handle(): int
    {
        $missing = [];
        foreach (config('shared-schema') as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $missing[] = $table;

                continue;
            }
            $actual = Schema::getColumnListing($table);
            foreach (array_keys($columns) as $column) {
                if (! in_array($column, $actual, true)) {
                    $missing[] = $table.'.'.$column;
                }
            }
        }
        foreach ($missing as $column) {
            $this->error('Missing: '.$column);
        }
        if ($missing !== []) {
            return self::FAILURE;
        }
        $this->info('Shared schema contract is compatible.');

        return self::SUCCESS;
    }
}
