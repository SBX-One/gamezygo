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
        if (Schema::hasTable('product_instructions') && ! Schema::hasColumn('product_instructions', 'status')) {
            Schema::table('product_instructions', function (Blueprint $table) {
                $table->string('status')->default('published')->after('content');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('product_instructions') && Schema::hasColumn('product_instructions', 'status')) {
            Schema::table('product_instructions', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
