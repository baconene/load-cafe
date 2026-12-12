<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PromoEvent;
use App\Models\User;
use App\Services\PromoStampService;
use Database\Seeders\PaymentTenderSeeder;
use Database\Seeders\PromoEventSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PromoReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $latte;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-12 15:00:00', 'Asia/Manila'));
        $this->seed([RolePermissionSeeder::class, PromoEventSeeder::class, PaymentTenderSeeder::class]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $cat = Category::create(['name' => 'Coffee', 'slug' => 'coffee']);
        $this->latte = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Latte', 'price' => 100, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function paidOrder(int $qty): Order
    {
        $o = Order::create(['user_id' => $this->admin->id, 'order_type' => 'dine_in', 'status' => 'completed', 'payment_status' => 'paid', 'subtotal' => 100 * $qty, 'total_amount' => 100 * $qty]);
        OrderItem::forceCreate(['order_id' => $o->id, 'product_id' => $this->latte->id, 'quantity' => $qty, 'unit_price' => 100, 'subtotal' => 100 * $qty]);

        return $o->fresh();
    }

    public function test_promo_report_numbers(): void
    {
        $event = PromoEvent::sole();
        $event->update(['reward_discount_percent' => 100, 'reward_discount_cap' => 150]);
        $svc = app(PromoStampService::class);

        $ana = Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'x-password']);
        $bea = Customer::create(['name' => 'Bea', 'email' => 'bea@example.com', 'password' => 'x-password']);

        $svc->claimAll($ana, $this->paidOrder(6));   // ₱600
        $svc->claimAll($ana, $this->paidOrder(5));   // ₱500 → Ana 11 stamps, 1 card
        $svc->claimAll($bea, $this->paidOrder(2));   // ₱200
        $this->paidOrder(1);                          // ₱100, not claimed

        // Ana's reward: 2 lattes (₱200), capped at ₱150 off, plus ₱20 cash
        $this->actingAs($this->admin);
        $svc->redeem($event, $ana, $this->admin, null, 1, [
            'items' => [['product_id' => $this->latte->id, 'quantity' => 2]], 'cash' => 20,
        ]);

        $res = $this->getJson('/api/v1/reports/promos?date_from=2026-12-01&date_to=2026-12-12')->assertOk();

        $res->assertJsonPath('summary.new_customers', 2)
            ->assertJsonPath('summary.active_customers', 2)
            ->assertJsonPath('summary.repeat_customers', 1)
            ->assertJsonPath('summary.repeat_rate', 50)
            ->assertJsonPath('summary.receipts_claimed', 3)
            ->assertJsonPath('summary.stamps_issued', 13)
            ->assertJsonPath('summary.paid_orders', 4)          // reward order excluded
            ->assertJsonPath('summary.claim_rate', 75)
            ->assertJsonPath('summary.participant_sales', 1300)
            ->assertJsonPath('summary.avg_ticket_members', 433.33)
            ->assertJsonPath('summary.avg_ticket_others', 100)
            ->assertJsonPath('summary.rewards_given', 1)
            ->assertJsonPath('summary.reward_product_value', 200)
            ->assertJsonPath('summary.reward_discount', 150)
            ->assertJsonPath('summary.reward_customer_paid', 50)
            ->assertJsonPath('summary.reward_cash', 20)
            ->assertJsonPath('summary.reward_cost', 170)
            ->assertJsonPath('summary.cost_pct_of_sales', 13.1)
            ->assertJsonPath('funnel.0.value', 2)
            ->assertJsonPath('funnel.1.value', 2)
            ->assertJsonPath('funnel.2.value', 1)
            ->assertJsonPath('funnel.3.value', 1)
            ->assertJsonPath('top_customers.0.name', 'Ana')
            ->assertJsonPath('top_customers.0.spend', 1100)
            ->assertJsonPath('reward_products.0.name', 'Latte')
            ->assertJsonPath('reward_products.0.qty', 2)
            ->assertJsonPath('by_promo.0.receipts', 3)
            ->assertJsonPath('outstanding.rewards', 0);

        $this->assertSame(12, count($res->json('daily')));
        $this->assertSame(13, collect($res->json('daily'))->sum('stamps'));

        // Filter to one promo
        $this->getJson("/api/v1/reports/promos?date_from=2026-12-01&date_to=2026-12-12&promo_id={$event->id}")
            ->assertOk()->assertJsonPath('promo.name', 'Holiday Brew Stamp Card');
    }

    public function test_report_requires_report_access(): void
    {
        $this->getJson('/api/v1/reports/promos')->assertUnauthorized();

        $kitchen = User::factory()->create();
        $kitchen->assignRole('kitchen');
        $this->actingAs($kitchen)->getJson('/api/v1/reports/promos')->assertForbidden();
    }
}
