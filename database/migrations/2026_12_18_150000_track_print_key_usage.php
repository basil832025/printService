<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_api_keys', function (Blueprint $table) {
            $table->string('label', 80)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->boolean('tracked_since_creation')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('print_api_keys', fn (Blueprint $table) =>
            $table->dropColumn(['label', 'last_used_at', 'tracked_since_creation']));
    }
};
