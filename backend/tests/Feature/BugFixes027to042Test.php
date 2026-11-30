<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\User\Order\OrderDetailResource;
use App\Http\Resources\Api\V1\User\Review\ReviewResource;
use App\Models\Admin;
use App\Models\GenreCategory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductInstruction;
use App\Models\ProductLauncherCategory;
use App\Models\Review;
use App\Models\ReviewReply;
use App\Models\User;
use App\Repositories\Api\V1\Admin\Faq\AdminFaqRepository;
use App\Repositories\Api\V1\Admin\Revenue\AdminRevenueRepository;
use App\Services\Api\V1\Admin\Catalog\SteamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BugFixes027to042Test extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;

    protected string $adminToken;

    protected User $user;

    protected string $userToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create([
            'name' => 'Admin Tester',
            'email' => 'admin_test@gamezygo.com',
            'password' => Hash::make('password123'),
        ]);
        $this->adminToken = auth('admin')->tokenById($this->admin->id);

        $this->user = User::factory()->create([
            'email' => 'user_test@gamezygo.com',
        ]);

        ProductLauncherCategory::firstOrCreate(
            ['slug' => 'steam'],
            ['name' => 'Steam']
        );

        ProductInstruction::firstOrCreate(
            ['id' => 1],
            ['title' => 'Default Instruction', 'content' => 'Guide.']
        );
    }

    public function test_bug028_review_resource_returns_admin_reply_and_replies_list(): void
    {
        $product = Product::factory()->create([
            'name' => 'Review Product',
            'price' => 50000,
        ]);

        $review = Review::create([
            'user_id' => $this->user->id,
            'product_id' => $product->id,
            'review' => 'Game ini sangat bagus!',
            'rating' => 5,
            'status' => 'approved',
        ]);

        ReviewReply::create([
            'review_id' => $review->id,
            'admin_id' => $this->admin->id,
            'message' => 'Terima kasih atas ulasannya! Selamat bermain!',
        ]);

        $review->load(['user', 'images', 'replies.admin', 'replies.user']);
        $resource = (new ReviewResource($review))->toArray(new Request);

        $this->assertEquals('Terima kasih atas ulasannya! Selamat bermain!', $resource['admin_reply']);
        $this->assertCount(1, $resource['replies']);
        $this->assertTrue($resource['replies'][0]['is_admin']);
        $this->assertEquals('Admin Tester', $resource['replies'][0]['author_name']);
    }

    public function test_bug030_revenue_chart_aggregates_dynamically_by_period(): void
    {
        $revenueRepo = app(AdminRevenueRepository::class);

        $weekly = $revenueRepo->getRevenueDashboard(['period' => 'weekly']);
        $this->assertCount(7, $weekly['revenue_chart']['data']);
        $this->assertEquals('Senin', $weekly['revenue_chart']['data'][0]['day']);

        $monthly = $revenueRepo->getRevenueDashboard(['period' => 'monthly']);
        $this->assertCount(5, $monthly['revenue_chart']['data']);
        $this->assertEquals('Minggu 1', $monthly['revenue_chart']['data'][0]['day']);

        $yearly = $revenueRepo->getRevenueDashboard(['period' => 'yearly']);
        $this->assertCount(12, $yearly['revenue_chart']['data']);
        $this->assertEquals('Jan', $yearly['revenue_chart']['data'][0]['day']);
    }

    public function test_bug025_revenue_products_list_includes_product_id(): void
    {
        $product = Product::factory()->create([
            'name' => 'Revenue Best Seller',
            'price' => 150000,
            'status' => 'published',
        ]);

        $revenueRepo = app(AdminRevenueRepository::class);
        $dashboard = $revenueRepo->getRevenueDashboard();

        $this->assertNotEmpty($dashboard['products']['items']);
        $item = collect($dashboard['products']['items'])->firstWhere('name', 'Revenue Best Seller');
        $this->assertNotNull($item);
        $this->assertArrayHasKey('id', $item);
        $this->assertEquals($product->id, $item['id']);
    }

    public function test_bug032_faq_available_pages_scope(): void
    {
        $faqRepo = app(AdminFaqRepository::class);
        $pages = $faqRepo->getAvailablePages();

        $this->assertContains('home', $pages);
        $this->assertContains('subscription', $pages);
        $this->assertNotContains('general', $pages);
        $this->assertNotContains('checkout', $pages);
    }

    public function test_bug033_core_categories_cannot_be_renamed_or_deleted(): void
    {
        $token = auth('admin')->tokenById($this->admin->id);

        $coreCat = GenreCategory::create([
            'name' => 'Platform',
            'slug' => 'platform',
            'parent_id' => null,
        ]);

        // Try rename core category
        $renameResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson("/api/v1/admin/product-categories/{$coreCat->id}", [
                'name' => 'Custom Renamed Platform',
            ]);
        $renameResponse->assertStatus(422);

        // Try delete core category
        $deleteResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson("/api/v1/admin/product-categories/{$coreCat->id}");
        $deleteResponse->assertStatus(422);

        $this->assertDatabaseHas('genre_categories', ['id' => $coreCat->id]);
    }

    public function test_bug039_steam_format_data_prioritizes_vertical_library_capsule(): void
    {
        $steamService = app(SteamService::class);
        $formatted = $steamService->formatSteamData(271590, [
            'name' => 'Grand Theft Auto V',
            'header_image' => 'https://cdn.akamai.steamstatic.com/steam/apps/271590/header.jpg',
        ]);

        $this->assertStringContainsString('library_600x900_2x.jpg', $formatted['image_url']);
        $this->assertEquals('https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/271590/library_600x900_2x.jpg', $formatted['image_url']);
    }

    public function test_bug015_order_detail_resource_includes_snap_token(): void
    {
        $product = Product::factory()->create([
            'name' => 'GTA V Test',
            'price' => 100000,
        ]);

        $order = Order::create([
            'user_id' => $this->user->id,
            'order_code' => 'ORD-20261128-001',
            'subtotal_price' => 100000,
            'total_price' => 100000,
            'status' => 'pending',
            'expired_at' => now()->addMinutes(20),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'purchasable_type' => Product::class,
            'purchasable_id' => $product->id,
            'price' => 100000,
            'quantity' => 1,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'qris',
            'gateway_reference' => 'SNAP-TOKEN-XYZ-123',
            'amount' => 100000,
            'status' => 'pending',
        ]);

        $order->load(['items.purchasable', 'payment']);
        $resource = (new OrderDetailResource($order))->toArray(new Request);

        $this->assertNotNull($resource['payment']);
        $this->assertEquals('SNAP-TOKEN-XYZ-123', $resource['payment']['snap_token']);
        $this->assertEquals('SNAP-TOKEN-XYZ-123', $resource['payment']['gateway_reference']);
        $this->assertEquals('pending', $resource['payment']['status']);
    }
}
