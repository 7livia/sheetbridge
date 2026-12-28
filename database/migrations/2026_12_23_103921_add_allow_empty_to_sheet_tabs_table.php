<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sheet_tabs', function (Blueprint $table) {
            $table->boolean('allow_empty')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('sheet_tabs', function (Blueprint $table) {
            $table->dropColumn('allow_empty');
        });
    }
};