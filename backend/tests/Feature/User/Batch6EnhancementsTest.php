<?php

namespace Tests\Feature\User;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserPointHistory;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Batch6EnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_settlement_earns_points_proportionate_to_total_price(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'points' => 0,
            'total_points' => 0,
        ]);

        $product = Product::factory()->create([
            'name' => 'RPG Fantasy Pro',
            'price' => 350000,
            'status' => 'listing',
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'order_code' => 'ORD-20261128-B601',
            'subtotal_price' => 350000,
            'discount_amount' => 0,
            'total_price' => 350000,
            'status' => 'pending',
            'expired_at' => now()->addHours(24),
        ]);

        $order->items()->create([
            'purchasable_type' => Product::class,
            'purchasable_id' => $product->id,
            'price' => 350000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'qris',
            'gateway_reference' => 'TRX-20261128-B601',
            'amount' => 350000,
            'status' => 'pending',
            'expired_at' => now()->addMinutes(20),
        ]);

        $serverKey = (string) config('services.midtrans.server_key');
        $signature = hash('sha512', 'TRX-20261128-B601'.'200'.'350000.00'.$serverKey);

        $response = $this->postJson('/api/v1/payments/webhook', [
            'order_id' => 'TRX-20261128-B601',
            'status_code' => '200',
            'gross_amount' => '350000.00',
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
        ]);

        $response->assertStatus(200);

        // 350,000 / 5,000 = 70 points
        $user->refresh();
        $this->assertEquals(70, $user->points);
        $this->assertEquals(70, $user->total_points);

        $this->assertDatabaseHas('user_point_histories', [
            'user_id' => $user->id,
            'points' => 70,
            'type' => 'reward',
        ]);
    }

    public function test_cannot_pay_order_that_is_already_paid(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = auth('api')->login($user);

        $product = Product::factory()->create(['price' => 100000, 'status' => 'listing']);

        $order = Order::create([
            'user_id' => $user->id,
            'order_code' => 'ORD-20261128-B602',
            'subtotal_price' => 100000,
            'discount_amount' => 0,
            'total_price' => 100000,
            'status' => 'paid',
            'expired_at' => now()->addHours(24),
            'paid_at' => now(),
        ]);

        $order->items()->create([
            'purchasable_type' => Product::class,
            'purchasable_id' => $product->id,
            'price' => 100000,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/user/orders/{$order->id}/payments", [
                'payment_method' => 'qris',
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Order has already been paid.',
            ]);
    }

    public function test_payment_webhook_is_idempotent_and_does_not_double_award_points(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'points' => 0,
            'total_points' => 0,
        ]);

        $product = Product::factory()->create(['price' => 200000, 'status' => 'listing']);

        $order = Order::create([
            'user_id' => $user->id,
            'order_code' => 'ORD-20261128-B603',
            'subtotal_price' => 200000,
            'discount_amount' => 0,
            'total_price' => 200000,
            'status' => 'pending',
            'expired_at' => now()->addHours(24),
        ]);

        $order->items()->create([
            'purchasable_type' => Product::class,
            'purchasable_id' => $product->id,
            'price' => 200000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'qris',
            'gateway_reference' => 'TRX-20261128-B603',
            'amount' => 200000,
            'status' => 'pending',
            'expired_at' => now()->addMinutes(20),
        ]);

        $serverKey = (string) config('services.midtrans.server_key');
        $signature = hash('sha512', 'TRX-20261128-B603'.'200'.'200000.00'.$serverKey);

        // First webhook call: awards 40 points
        $this->postJson('/api/v1/payments/webhook', [
            'order_id' => 'TRX-20261128-B603',
            'status_code' => '200',
            'gross_amount' => '200000.00',
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
        ])->assertStatus(200);

        $user->refresh();
        $this->assertEquals(40, $user->points);

        // Second webhook call (retry): must NOT award points again!
        $this->postJson('/api/v1/payments/webhook', [
            'order_id' => 'TRX-20261128-B603',
            'status_code' => '200',
            'gross_amount' => '200000.00',
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
        ])->assertStatus(200);

        $user->refresh();
        $this->assertEquals(40, $user->points);
        $this->assertEquals(1, UserPointHistory::where('user_id', $user->id)->count());
    }

    public function test_cannot_order_already_owned_game(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = auth('api')->login($user);

        $product = Product::factory()->create([
            'name' => 'Owned Adventure Game',
            'price' => 150000,
            'status' => 'listing',
        ]);

        // Attach as owned game
        $user->ownedGames()->attach($product->id);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/user/orders', [
                'item_type' => 'product',
                'product_id' => $product->id,
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'You already own this game.',
            ]);
    }

    public function test_auto_expires_user_subscriptions_in_database(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $plan = SubscriptionPlan::create([
            'name' => 'VIP Monthly',
            'price' => 99000,
            'duration_days' => 30,
            'is_active' => true,
        ]);

        // Create a subscription that ended 1 hour ago with status still 'active'
        $subscription = UserSubscription::create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'started_at' => now()->subDays(31),
            'expired_at' => now()->subHour(),
            'status' => 'active',
        ]);

        $this->assertEquals('active', $subscription->status);

        $token = auth('api')->login($user);

        // Calling subscription show endpoint
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/user/subscriptions');

        $response->assertStatus(404);

        // Database record MUST be automatically updated to 'expired'
        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $subscription->id,
            'status' => 'expired',
        ]);
    }

    public function test_cart_and_checkout_do_not_contain_arsip_or_archived_wording(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = auth('api')->login($user);

        $archived = Product::factory()->create([
            'name' => 'Old Archive Title',
            'status' => 'archive',
            'archived_at' => now(),
        ]);

        // 1. Adding archived product to cart
        $cartResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/user/cart', [
                'product_id' => $archived->id,
            ]);

        $cartResponse->assertStatus(422);
        $cartMessage = $cartResponse->json('message');
        $this->assertEquals('Product is currently unavailable.', $cartMessage);
        $this->assertStringNotContainsStringIgnoringCase('arsip', $cartMessage);
        $this->assertStringNotContainsStringIgnoringCase('archived', $cartMessage);

        // 2. Checking out archived product
        $checkoutResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/user/orders', [
                'item_type' => 'product',
                'product_id' => $archived->id,
            ]);

        $checkoutResponse->assertStatus(422);
        $checkoutMessage = $checkoutResponse->json('message');
        $this->assertEquals('Product is currently unavailable.', $checkoutMessage);
        $this->assertStringNotContainsStringIgnoringCase('arsip', $checkoutMessage);
        $this->assertStringNotContainsStringIgnoringCase('archived', $checkoutMessage);
    }

    public function test_user_cannot_request_same_game_more_than_once(): void
    {
        Http::fake([
            'https://store.steampowered.com/api/appdetails*' => Http::response([
                '999888' => [
                    'success' => true,
                    'data' => [
                        'name' => 'Cyber Adventure 2026',
                    ],
                ],
            ], 200),
        ]);

        $user1 = User::factory()->create(['status' => 'active']);
        $user2 = User::factory()->create(['status' => 'active']);

        $token1 = auth('api')->login($user1);

        // 1. User 1 submits game request
        $res1 = $this->withHeader('Authorization', "Bearer {$token1}")
            ->postJson('/api/v1/user/game-requests', [
                'steam_url' => 'https://store.steampowered.com/app/999888/Cyber_Adventure_2026/',
            ]);

        $res1->assertStatus(201);

        // 2. User 1 tries to submit the same game request again -> must be rejected
        $res1Repeat = $this->withHeader('Authorization', "Bearer {$token1}")
            ->postJson('/api/v1/user/game-requests', [
                'steam_url' => 'https://store.steampowered.com/app/999888/',
            ]);

        $res1Repeat->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'You have already requested this game.',
            ]);

        // 3. User 2 submits the same game request -> upvotes counter to 2
        $token2 = auth('api')->login($user2);
        $res2 = $this->withHeader('Authorization', "Bearer {$token2}")
            ->postJson('/api/v1/user/game-requests', [
                'steam_url' => 'https://store.steampowered.com/app/999888/',
            ]);

        $res2->assertStatus(201)
            ->assertJsonPath('data.request_count', 2);

        // 4. User 2 tries to submit the same game request again -> must be rejected!
        $res2Repeat = $this->withHeader('Authorization', "Bearer {$token2}")
            ->postJson('/api/v1/user/game-requests', [
                'steam_url' => 'https://store.steampowered.com/app/999888/Cyber_Adventure_2026/',
            ]);

        $res2Repeat->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'You have already requested this game.',
            ]);
    }
}
