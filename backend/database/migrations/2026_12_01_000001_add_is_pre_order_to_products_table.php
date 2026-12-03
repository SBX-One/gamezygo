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
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'is_pre_order')) {
                $table->boolean('is_pre_order')->default(false)->after('status');
            }
        });

        DB::table('products')
            ->where('status', 'pre-order')
            ->update([
                'is_pre_order' => true,
                'status' => 'listing',
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('products', 'is_pre_order')) {
            DB::table('products')
                ->where('is_pre_order', true)
                ->update([
                    'status' => 'pre-order',
                ]);

            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('is_pre_order');
            });
        }
    }
};
