<?php

namespace Tests\Feature\User;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductGameAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserStatusAndTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_token_ttl_is_three_hours(): void
    {
        $admin = Admin::create([
            'name' => 'Security Admin',
            'email' => 'secadmin@gamezygo.com',
            'password' => Hash::make('adminsecret123'),
        ]);

        $response = $this->postJson('/api/v1/admin/login', [
            'email' => 'secadmin@gamezygo.com',
            'password' => 'adminsecret123',
        ]);

        $response->assertStatus(200);

        // 3 hours = 180 minutes = 10,800 seconds
        $this->assertEquals(10800, $response->json('data.expires_in'));
    }

    public function test_user_token_ttl_is_one_month(): void
    {
        $user = User::create([
            'name' => 'Month User',
            'email' => 'month.user@example.com',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'month.user@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);

        // 30 days = 43,200 minutes = 2,592,000 seconds
        $this->assertEquals(2592000, $response->json('data.expires_in'));
    }

    public function test_banned_user_cannot_login(): void
    {
        User::create([
            'name' => 'Banned User',
            'email' => 'banned.account@example.com',
            'password' => Hash::make('password123'),
            'status' => 'banned',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'banned.account@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_banned_user_cannot_access_user_routes(): void
    {
        $bannedUser = User::create([
            'name' => 'Banned Access User',
            'email' => 'banned.access@example.com',
            'password' => Hash::make('password123'),
            'status' => 'banned',
        ]);

        $token = auth('api')->login($bannedUser);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Your account has been banned. Please contact support.',
            ]);
    }

    public function test_suspended_user_can_login_and_access_user_pages(): void
    {
        $suspendedUser = User::create([
            'name' => 'Suspended View User',
            'email' => 'suspended.view@example.com',
            'password' => Hash::make('password123'),
            'status' => 'suspended',
        ]);

        // 1. Can log in successfully
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'suspended.view@example.com',
            'password' => 'password123',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonPath('data.user.status', 'suspended');

        $token = $loginResponse->json('data.token');

        // 2. Can access user profile page
        $profileResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/user/profile');

        $profileResponse->assertStatus(200)
            ->assertJsonPath('data.email', 'suspended.view@example.com');
    }

    public function test_suspended_user_cannot_checkout_product(): void
    {
        $suspendedUser = User::create([
            'name' => 'Suspended Checkout User',
            'email' => 'suspended.checkout@example.com',
            'password' => Hash::make('password123'),
            'status' => 'suspended',
        ]);

        $product = Product::factory()->create([
            'name' => 'Test Checkout Game',
            'price' => 150000,
            'status' => 'listing',
        ]);

        $token = auth('api')->login($suspendedUser);

        // Attempting order creation / checkout must be blocked with 403
        $checkoutResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/user/orders', [
                'item_type' => 'product',
                'product_id' => $product->id,
            ]);

        $checkoutResponse->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Your account is currently suspended and cannot checkout products.',
            ]);
    }

    public function test_product_game_account_credentials_are_encrypted_in_database(): void
    {
        $product = Product::factory()->create([
            'name' => 'Game With Credentials',
            'status' => 'listing',
        ]);

        $plainPassword = 'SuperSecretGamePassword!2026';
        $plainUsername = 'steam_gamer_pro';

        $account = ProductGameAccount::create([
            'product_id' => $product->id,
            'username' => $plainUsername,
            'password' => $plainPassword,
        ]);

        // 1. Eloquent accessor automatically decrypts it to plaintext
        $this->assertEquals($plainPassword, $account->fresh()->password);
        $this->assertEquals($plainUsername, $account->fresh()->username);

        // 2. Raw database record contains encrypted password and plain username
        $rawRecord = DB::table('product_game_accounts')->where('id', $account->id)->first();
        $this->assertNotNull($rawRecord);
        $this->assertNotEquals($plainPassword, $rawRecord->password);
        $this->assertEquals($plainUsername, $rawRecord->username);

        // 3. Raw database password must be decryptable via Crypt::decryptString()
        $this->assertEquals($plainPassword, Crypt::decryptString($rawRecord->password));
    }
}
