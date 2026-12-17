<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PrintKeyMigrationTest extends TestCase
{
    public function test_partial_schema_can_be_completed_twice_without_losing_jobs(): void
    {
        config(['database.connections.recovery' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('recovery');
        Schema::create('print_api_keys', fn (Blueprint $table) => $table->id());
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_api_key_id')->nullable();
        });
        Schema::create('print_job_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_api_key_id')->nullable()->constrained('print_api_keys')->nullOnDelete();
        });
        DB::table('print_api_keys')->insert(['id' => 7]);
        DB::table('print_jobs')->insert(['id' => 1, 'site_api_key_id' => 7]);

        $migration = require database_path('migrations/2026_12_18_160000_link_print_jobs_to_keys.php');
        $migration->up();
        $migration->up();

        $this->assertCount(2, Schema::getForeignKeys('print_jobs'));
        $this->assertCount(1, Schema::getForeignKeys('print_job_attempts'));
        $this->assertSame(7, DB::table('print_jobs')->value('site_api_key_id'));
        DB::table('print_api_keys')->where('id', 7)->delete();
        $this->assertDatabaseHas('print_jobs', ['id' => 1, 'site_api_key_id' => null]);
    }
}
