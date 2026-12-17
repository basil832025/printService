<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['print_api_keys', 'print_jobs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('target_agent_id')->nullable()->constrained('print_agents')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['print_jobs', 'print_api_keys'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('target_agent_id'));
        }
    }
};
