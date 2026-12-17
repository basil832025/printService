<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL can commit individual ALTER statements before the migration fails.
        $this->ensureKey('print_jobs', 'site_api_key_id');
        $this->ensureKey('print_jobs', 'agent_api_key_id');
        $this->ensureKey('print_job_attempts', 'agent_api_key_id');
    }

    private function ensureKey(string $table, string $column): void
    {
        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->foreignId($column)->nullable());
        }

        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] !== [$column]) {
                continue;
            }

            if ($key['foreign_table'] !== 'print_api_keys' || $key['foreign_columns'] !== ['id']
                || strtolower($key['on_delete']) !== 'set null') {
                throw new RuntimeException("Unexpected foreign key on {$table}.{$column}");
            }

            return;
        }

        Schema::table($table, fn (Blueprint $blueprint) =>
            $blueprint->foreign($column)->references('id')->on('print_api_keys')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('print_job_attempts', fn (Blueprint $table) => $table->dropConstrainedForeignId('agent_api_key_id'));
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_api_key_id');
            $table->dropConstrainedForeignId('site_api_key_id');
        });
    }
};
