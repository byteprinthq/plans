<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement('SET SESSION lock_wait_timeout = 5');
        }

        // One row per extension, holding all its plans, and one for the games the owner corrected ('@games').
        Schema::create('plansx_books', function (Blueprint $table) {
            $table->string('name', 60)->primary();
            $table->unsignedInteger('version');
            $table->longText('data');
            $table->longText('previous')->nullable();
            $table->timestamp('saved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plansx_books');
    }
};
