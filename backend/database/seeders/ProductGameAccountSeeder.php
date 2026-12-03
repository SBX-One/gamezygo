<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductGameAccount;
use Illuminate\Database\Seeder;

class ProductGameAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Ensure every non-pre-order product has at least one shared ProductGameAccount (BUG-086)
        $productsWithoutAccounts = Product::query()
            ->where('is_pre_order', false)
            ->doesntHave('gameAccounts')
            ->get();

        foreach ($productsWithoutAccounts as $product) {
            ProductGameAccount::factory()->create([
                'product_id' => $product->id,
            ]);
        }
    }
}
