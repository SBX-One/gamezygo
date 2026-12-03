<?php

namespace Tests\Feature;

use App\Mail\GameRequestStatusMail;
use App\Mail\OrderDeliveryMail;
use App\Models\Admin;
use App\Models\GameCredential;
use App\Models\GameRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Batch3BackendBugFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_bug044_public_products_endpoint_returns_rate_limit_headers_and_429(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $res = $this->getJson('/api/v1/products');
            $res->assertStatus(200);
        }

        $throttled = $this->getJson('/api/v1/products');
        $throttled->assertStatus(429);
        $this->assertNotNull($throttled->headers->get('Retry-After'));
        $this->assertNotNull($throttled->headers->get('X-RateLimit-Limit'));
    }

    public function test_bug067_banned_user_cannot_refresh_token(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = auth('api')->login($user);

        $user->update(['status' => 'banned']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(403);
    }

    public function test_bug069_suspended_user_cannot_pay_order(): void
    {
        $user = User::factory()->create(['status' => 'suspended']);
        $order = Order::create([
            'user_id' => $user->id,
            'order_code' => 'ORD-SUSP-001',
            'subtotal_price' => 100000,
            'discount_amount' => 0,
            'total_price' => 100000,
            'status' => 'pending',
            'expired_at' => now()->addHour(),
        ]);

        $token = auth('api')->login($user);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/user/orders/{$order->id}/payments", [
                'payment_method' => 'qris',
            ]);

        $response->assertStatus(403);
    }

    public function test_bug014_and_bug061_unlisted_game_blocked_from_cart_and_checkout(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $product = Product::factory()->create([
            'status' => 'unlisted',
            'price' => 150000,
        ]);

        $token = auth('api')->login($user);

        // Cannot add unlisted product to cart
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/user/cart', ['product_id' => $product->id])
            ->assertStatus(422);

        // Cannot direct-checkout unlisted product
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/user/orders', ['product_id' => $product->id])
            ->assertStatus(422);

        // If already in cart before being unlisted, GET /cart prunes it
        $user->cartItems()->attach($product->id);
        $cartResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/user/cart');

        $cartResponse->assertStatus(200)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_bug058_voucher_min_purchase_error_is_formatted_as_idr(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(['price' => 30000, 'discount_price' => 0]);

        $order = Order::create([
            'user_id' => $user->id,
            'order_code' => 'ORD-MIN-001',
            'subtotal_price' => 30000,
            'discount_amount' => 0,
            'total_price' => 30000,
            'status' => 'pending',
            'expired_at' => now()->addHour(),
        ]);
        $order->items()->create([
            'purchasable_type' => Product::class,
            'purchasable_id' => $product->id,
            'price' => 30000,
        ]);

        Voucher::create([
            'code' => 'MIN50K',
            'name' => 'Min 50k Voucher',
            'discount_type' => 'fixed',
            'discount_amount' => 10000,
            'min_purchase' => 50000,
            'status' => 'active',
            'is_active' => true,
            'applies_to' => 'all',
            'target_type' => 'all_users',
            'product_scope' => 'all_products',
            'started_at' => now()->subDay(),
            'expired_at' => now()->addDays(7),
        ]);

        $token = auth('api')->login($user);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/user/orders/{$order->id}/voucher", ['voucher_code' => 'MIN50K']);

        $response->assertStatus(422);
        $this->assertStringContainsString('IDR 50,000', (string) $response->json('message'));
    }

    public function test_bug059_and_bug010_preorder_release_and_game_request_send_emails(): void
    {
        Mail::fake();

        $admin = Admin::factory()->create();
        $adminToken = auth('admin')->login($admin);

        $buyer = User::factory()->create(['status' => 'active', 'email' => 'po-buyer@example.com']);
        $poProduct = Product::factory()->create([
            'name' => 'GTA VI PreOrder',
            'status' => 'listing',
            'is_pre_order' => true,
        ]);

        $order = Order::create([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PO-999',
            'subtotal_price' => 500000,
            'discount_amount' => 0,
            'total_price' => 500000,
            'status' => 'paid',
            'paid_at' => now(),
            'expired_at' => now()->addDay(),
        ]);
        $order->items()->create([
            'purchasable_type' => Product::class,
            'purchasable_id' => $poProduct->id,
            'price' => 500000,
        ]);

        // Release pre-order with credentials
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->putJson("/api/v1/admin/catalog/{$poProduct->id}", [
                'status' => 'listing',
                'is_pre_order' => false,
                'game_account' => [
                    'username' => 'gtavi_shared',
                    'password' => 'gtavi_secret',
                ],
            ])
            ->assertStatus(200);

        Mail::assertSent(OrderDeliveryMail::class, fn ($mail) => $mail->hasTo('po-buyer@example.com'));

        // Game request accept email (BUG-010)
        $requester = User::factory()->create(['status' => 'active', 'email' => 'requester@example.com']);
        $gameRequest = GameRequest::create([
            'user_id' => $requester->id,
            'name' => 'Silksong',
            'steam_url' => 'https://store.steampowered.com/app/1030300/',
            'request_count' => 1,
            'status' => 'pending',
        ]);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson('/api/v1/admin/game-requests/status', [
                'request_ids' => [$gameRequest->id],
                'status' => 'accepted',
            ])
            ->assertStatus(200);

        Mail::assertSent(GameRequestStatusMail::class, fn ($mail) => $mail->hasTo('requester@example.com'));
    }

    public function test_bug063_and_bug064_game_request_vote_unvote_and_is_upvoted(): void
    {
        $submitter = User::factory()->create(['status' => 'active']);
        $voter = User::factory()->create(['status' => 'active']);

        $gameRequest = GameRequest::create([
            'user_id' => $submitter->id,
            'name' => 'Bloodborne PC',
            'steam_url' => 'https://store.steampowered.com/app/999999/',
            'request_count' => 1,
            'status' => 'pending',
        ]);

        $submitterToken = auth('api')->login($submitter);
        $publicForSubmitter = $this->withHeader('Authorization', "Bearer {$submitterToken}")
            ->getJson('/api/v1/game-requests');

        $publicForSubmitter->assertStatus(200)
            ->assertJsonPath('data.0.is_upvoted', true);

        $voterToken = auth('api')->login($voter);

        // Upvote by User B
        $this->withHeader('Authorization', "Bearer {$voterToken}")
            ->postJson("/api/v1/user/game-requests/{$gameRequest->id}/vote")
            ->assertStatus(200)
            ->assertJsonPath('data.request_count', 2)
            ->assertJsonPath('data.is_upvoted', true);

        // Duplicate upvote rejected
        $this->withHeader('Authorization', "Bearer {$voterToken}")
            ->postJson("/api/v1/user/game-requests/{$gameRequest->id}/vote")
            ->assertStatus(422);

        // Co-requester can delete (detach their vote) instead of 403
        $this->withHeader('Authorization', "Bearer {$voterToken}")
            ->deleteJson("/api/v1/user/game-requests/{$gameRequest->id}")
            ->assertStatus(200);

        $this->assertEquals(1, $gameRequest->fresh()->request_count);
    }

    public function test_bug055_and_bug065_long_avatar_url_and_instruction_steps_save(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $userToken = auth('api')->login($user);

        $longUrl = 'https://cdn.example.com/avatars/'.str_repeat('a', 300).'.png';
        $this->withHeader('Authorization', "Bearer {$userToken}")
            ->putJson('/api/v1/user/profile', ['avatar_url' => $longUrl])
            ->assertStatus(200);

        $this->assertEquals($longUrl, $user->fresh()->avatar_url);

        $admin = Admin::factory()->create();
        $adminToken = auth('admin')->login($admin);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/instructions', [
                'title' => 'Steam Activation Guide',
                'steps' => [['step' => 1, 'text' => 'Login to Steam']],
                'status' => 'saved',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'published');
    }

    public function test_bug054_and_bug080_and_bug086_review_cache_po_catalog_and_bundle_credentials(): void
    {
        $admin = Admin::factory()->create();
        $adminToken = auth('admin')->login($admin);

        // BUG-054: Review status update flushes public cache
        $reviewer = User::factory()->create(['status' => 'active']);
        $review = Review::create([
            'user_id' => $reviewer->id,
            'rating' => 5,
            'review' => 'Mantap banget!',
            'status' => 'pending',
        ]);

        // Warm public reviews cache
        $this->getJson('/api/v1/reviews')->assertStatus(200)->assertJsonCount(0, 'data');

        // Approve review
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson("/api/v1/admin/reviews/{$review->id}/status", ['status' => 'approved'])
            ->assertStatus(200);

        $this->getJson('/api/v1/reviews')->assertStatus(200)->assertJsonCount(1, 'data');

        // BUG-080: /admin/catalog excludes PO by default
        Product::factory()->create(['name' => 'Regular Game', 'status' => 'listing', 'is_pre_order' => false]);
        Product::factory()->create(['name' => 'Hidden PO Game', 'status' => 'listing', 'is_pre_order' => true]);

        $catalogRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/admin/catalog');
        $catalogRes->assertStatus(200);
        $names = collect($catalogRes->json('data.products'))->pluck('name')->all();
        $this->assertContains('Regular Game', $names);
        $this->assertNotContains('Hidden PO Game', $names);

        // BUG-086: Bundle game credentials resolve by ID and fallback to available GameCredential
        $bundleProduct = Product::factory()->create([
            'name' => 'Bundle Only Cred Game',
            'slug' => 'bundle-only-cred-game',
            'status' => 'listing',
            'is_subscription_supported' => true,
        ]);
        $bundleProduct->gameAccounts()->delete();

        GameCredential::create([
            'product_id' => $bundleProduct->id,
            'username' => 'bundle_user_01',
            'password' => 'bundle_pass_01',
            'status' => GameCredential::STATUS_AVAILABLE,
        ]);

        $plan = SubscriptionPlan::factory()->create();
        UserSubscription::create([
            'user_id' => $reviewer->id,
            'subscription_plan_id' => $plan->id,
            'started_at' => now(),
            'expired_at' => now()->addDays(30),
            'status' => 'active',
        ]);

        $reviewerToken = auth('api')->login($reviewer);
        $this->withHeader('Authorization', "Bearer {$reviewerToken}")
            ->getJson("/api/v1/user/products/{$bundleProduct->id}/credentials")
            ->assertStatus(200)
            ->assertJsonPath('data.username', 'bundle_user_01');
    }
}
