<?php

namespace Tests\Feature\Admin;

use App\Mail\VoucherAssignedMail;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductInstruction;
use App\Models\ProductLauncherCategory;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Batch7FeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;

    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@gamezygo.com',
            'password' => Hash::make('password123'),
        ]);

        $this->adminToken = auth('admin')->tokenById($this->admin->id);

        ProductLauncherCategory::firstOrCreate(
            ['slug' => 'steam'],
            ['name' => 'Steam']
        );

        ProductInstruction::firstOrCreate(
            ['id' => 1],
            ['title' => 'Default Instruction', 'content' => 'Follow setup steps.']
        );
    }

    public function test_admin_can_download_bulk_upload_template(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->get('/api/v1/admin/catalog/bulk-template');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $content = $response->getContent();

        $this->assertStringContainsString('name,price,original_price,status,categories,launcher', $content);
        $this->assertStringContainsString('Black Myth: Wukong', $content);
    }

    public function test_admin_can_bulk_upload_products_from_csv(): void
    {
        Storage::fake('public');

        $csvContent = "name,price,original_price,status,categories,launcher,steam_url,description,game_account_username,game_account_password,is_subscription_supported,is_pre_order\n"
          ."\"Elden Ring\",180000,450000,listing,\"Action, RPG\",Steam,https://store.steampowered.com/app/1245620/ELDEN_RING/,\"Elden Ring game\",elden_user,elden_pass123,1,0\n"
          ."\"Hades II\",95000,150000,published,\"Rogue-like, Action\",Steam,https://store.steampowered.com/app/1145350/Hades_II/,\"Hades 2 early access\",hades_acc,hades_secret,0,0\n"
          ."\"Monster Hunter Wilds\",300000,750000,listing,\"Action, Hunting\",Steam,,,,,0,1\n";

        $file = UploadedFile::fake()->createWithContent('products.csv', $csvContent);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->post('/api/v1/admin/catalog/bulk-upload', [
                'file' => $file,
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'success_count' => 3,
                'failed_count' => 0,
            ],
        ]);

        $this->assertDatabaseHas('products', [
            'name' => 'Elden Ring',
            'price' => 450000,
            'status' => 'listing',
        ]);

        $this->assertDatabaseHas('products', [
            'name' => 'Hades II',
            'status' => 'published',
        ]);

        $this->assertDatabaseHas('products', [
            'name' => 'Monster Hunter Wilds',
            'status' => 'listing',
            'is_pre_order' => true,
        ]);

        // Check account created for Hades II
        $hadesProduct = Product::where('name', 'Hades II')->first();
        $this->assertNotNull($hadesProduct);
        $this->assertDatabaseHas('product_game_accounts', [
            'product_id' => $hadesProduct->id,
            'username' => 'hades_acc',
        ]);

        // Check pre-order product does not have credentials saved
        $mhProduct = Product::where('name', 'Monster Hunter Wilds')->first();
        $this->assertNotNull($mhProduct);
        $this->assertDatabaseMissing('product_game_accounts', [
            'product_id' => $mhProduct->id,
        ]);
    }

    public function test_bulk_upload_reports_row_validation_errors(): void
    {
        $csvContent = "name,price,original_price,status,categories,launcher,steam_url,description,game_account_username,game_account_password,is_subscription_supported\n"
          ."\",180000,450000,listing,\"Action\",Steam,,,,\n" // Missing name
          ."\"Invalid Price Game\",abc,450000,listing,\"Action\",Steam,,,,\n" // Invalid price
          ."\"Published Missing Acc\",100000,100000,published,\"Action\",Steam,,,,\n" // Published without credentials
          ."\"Valid Game\",50000,50000,draft,\"Action\",Steam,,,,\n"; // Valid

        $file = UploadedFile::fake()->createWithContent('invalid_products.csv', $csvContent);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->post('/api/v1/admin/catalog/bulk-upload', [
                'file' => $file,
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'success_count' => 1,
                'failed_count' => 3,
            ],
        ]);

        $errors = $response->json('data.errors');
        $this->assertCount(3, $errors);
        $this->assertDatabaseHas('products', ['name' => 'Valid Game']);
    }

    public function test_s3_sync_command_executes_successfully(): void
    {
        $exitCode = Artisan::call('gamezygo:s3-sync', [
            '--directory' => 'products',
            '--dry-run' => true,
        ]);

        $this->assertEquals(0, $exitCode);
    }

    public function test_voucher_creation_with_users_dispatches_email_notification(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'gamer_recipient@example.com',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/admin/vouchers', [
                'name' => 'Spesial Gamer 20%',
                'code' => 'SPECIAL20',
                'discount_type' => 'percent',
                'discount_value' => 20,
                'max_discount' => 50000,
                'min_purchase' => 100000,
                'target_type' => 'specific_users',
                'user_ids' => [$user->id],
                'slot' => 10,
                'is_active' => true,
            ]);

        $response->assertStatus(201);

        Mail::assertQueued(VoucherAssignedMail::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email)
              && $mail->voucher->code === 'SPECIAL20';
        });
    }

    public function test_adding_users_to_voucher_dispatches_email_notification(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'added_gamer@example.com',
        ]);

        $voucher = Voucher::create([
            'name' => 'Loyalty Reward 50K',
            'code' => 'LOYALTY50K',
            'discount_type' => 'fixed',
            'discount_amount' => 50000,
            'discount_value' => 50000,
            'is_active' => true,
            'status' => 'active',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson("/api/v1/admin/vouchers/{$voucher->id}/users", [
                'user_ids' => [$user->id],
            ]);

        $response->assertStatus(200);

        Mail::assertQueued(VoucherAssignedMail::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email)
              && $mail->voucher->code === 'LOYALTY50K';
        });
    }
}
