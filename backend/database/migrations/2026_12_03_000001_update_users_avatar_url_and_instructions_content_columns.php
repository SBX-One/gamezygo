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
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'avatar_url')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('avatar_url')->nullable()->change();
            });
        }

        if (Schema::hasTable('product_instructions') && Schema::hasColumn('product_instructions', 'content')) {
            Schema::table('product_instructions', function (Blueprint $table) {
                $table->longText('content')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'avatar_url')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('avatar_url')->nullable()->change();
            });
        }

        if (Schema::hasTable('product_instructions') && Schema::hasColumn('product_instructions', 'content')) {
            Schema::table('product_instructions', function (Blueprint $table) {
                $table->text('content')->change();
            });
        }
    }
};
