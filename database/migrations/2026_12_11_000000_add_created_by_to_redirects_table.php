<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('redirects', function (Blueprint $table) {
            $table->string('created_by')->nullable();
        });

        // Redirects created by the entry listener were inserted without timestamps
        DB::table('redirects')->whereNull('created_at')->update(['created_at' => now()]);
        DB::table('redirects')->whereNull('updated_at')->update(['updated_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('redirects', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });
    }
};
