<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->foreignId('site_api_key_id')->nullable()->constrained('print_api_keys')->nullOnDelete();
            $table->foreignId('agent_api_key_id')->nullable()->constrained('print_api_keys')->nullOnDelete();
        });
        Schema::table('print_job_attempts', function (Blueprint $table) {
            $table->foreignId('agent_api_key_id')->nullable()->constrained('print_api_keys')->nullOnDelete();
        });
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
