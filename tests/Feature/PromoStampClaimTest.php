<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PromoClaim;
use App\Models\PromoEvent;
use App\Models\PromoStamp;
use App\Models\User;
use Database\Seeders\PromoEventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PromoStampClaimTest extends TestCase
{
    use RefreshDatabase;

    private Category $coffee;
    private Category $pastry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-12 15:00:00', 'Asia/Manila'));

        $this->seed(PromoEventSeeder::class);
        $this->coffee = Category::create(['name' => 'Coffee', 'slug' => 'coffee']);
        $this->pastry = Category::create(['name' => 'Pastry', 'slug' => 'pastry']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function product(Category $cat, string $name): Product
    {
        return Product::forceCreate([
            'category_id' => $cat->id,
            'name'        => $name,
            'price'       => 120,
            'is_active'   => true,
        ]);
    }

    /** @param array<int, array{0: Product, 1: int}> $lines */
    private function order(array $lines, string $payment = 'paid', ?string $createdAt = null): Order
    {
        $order = Order::create([
            'user_id'        => User::factory()->create()->id,
            'order_type'     => 'dine_in',
            'status'         => 'completed',
            'payment_status' => $payment,
            'total_amount'   => 0,
        ]);
        if ($createdAt) {
            $order->forceFill(['created_at' => Carbon::parse($createdAt, 'Asia/Manila')])->save();
        }
        foreach ($lines as [$product, $qty]) {
            OrderItem::forceCreate([
                'order_id'   => $order->id,
                'product_id' => $product->id,
                'quantity'   => $qty,
                'unit_price' => 120,
                'subtotal'   => 120 * $qty,
            ]);
        }

        return $order->fresh();
    }

    private function customer(string $email = 'guest@example.com'): Customer
    {
        return Customer::create(['name' => 'Guest', 'email' => $email, 'password' => 'secret-pass']);
    }

    public function test_each_item_unit_becomes_one_stamp_and_records_the_order(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 2], [$this->product($this->pastry, 'Croissant'), 1]]);
        $guest = $this->customer();

        $this->actingAs($guest, 'customer')
            ->post(route('public.orders.claim', $order->public_token))
            ->assertRedirect(route('public.orders.show', $order->public_token));

        $this->assertSame(3, PromoStamp::where('customer_id', $guest->id)->count());
        $claim = PromoClaim::sole();
        $this->assertSame($order->id, $claim->order_id);
        $this->assertSame(3, $claim->stamps_count);
        // Each stamp points at the exact order item + unit it came from
        $units = PromoStamp::orderBy('id')->get()
            ->groupBy('order_item_id')
            ->map(fn ($s) => $s->pluck('unit_no')->all())
            ->values()
            ->all();
        $this->assertSame([[1, 2], [1]], $units);
    }

    public function test_a_receipt_cannot_be_claimed_twice_by_anyone(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Americano'), 1]]);
        $first = $this->customer('a@example.com');
        $other = $this->customer('b@example.com');

        $this->actingAs($first, 'customer')->post(route('public.orders.claim', $order->public_token));
        $this->actingAs($first, 'customer')->post(route('public.orders.claim', $order->public_token))
            ->assertSessionHas('promo_claim.skipped.0.reason', 'You already claimed this receipt.');
        $this->actingAs($other, 'customer')->post(route('public.orders.claim', $order->public_token))
            ->assertSessionHas('promo_claim.skipped.0.reason', 'This receipt was already claimed by another account.');

        $this->assertSame(1, PromoClaim::count());
        $this->assertSame(1, PromoStamp::count());
        $this->assertSame(0, PromoStamp::where('customer_id', $other->id)->count());

        // The receipt itself never says it was claimed
        $this->actingAs($other, 'customer')->get(route('public.orders.show', $order->public_token))
            ->assertInertia(fn ($page) => $page->where('promo.result', null)->where('promo.events', []));
    }

    public function test_unpaid_cancelled_and_out_of_period_orders_earn_nothing(): void
    {
        $latte = $this->product($this->coffee, 'Latte');
        $guest = $this->customer();

        $unpaid = $this->order([[$latte, 1]], 'pending');
        $this->actingAs($guest, 'customer')->post(route('public.orders.claim', $unpaid->public_token))
            ->assertSessionHas('promo_claim.error', 'Stamps can be claimed once this order is paid.');

        $before = $this->order([[$latte, 1]], 'paid', '2026-11-20 10:00:00');
        $this->actingAs($guest, 'customer')->post(route('public.orders.claim', $before->public_token))
            ->assertSessionHas('promo_claim.error');

        $this->assertSame(0, PromoStamp::count());
    }

    public function test_category_filter_and_per_receipt_cap(): void
    {
        PromoEvent::sole()->update(['eligible_category_ids' => [$this->coffee->id], 'max_stamps_per_order' => 3]);
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 5], [$this->product($this->pastry, 'Croissant'), 2]]);

        $this->actingAs($this->customer(), 'customer')->post(route('public.orders.claim', $order->public_token));

        $this->assertSame(3, PromoStamp::count());
    }

    public function test_guest_logs_in_from_the_receipt_and_stamps_are_claimed(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Mocha'), 2]]);
        $this->customer('guest@example.com');

        $this->post(route('customer.login.store'), [
            'email' => 'guest@example.com', 'password' => 'secret-pass', 'claim_token' => $order->public_token,
        ])->assertRedirect(route('public.orders.show', $order->public_token));

        $this->assertAuthenticated('customer');
        $this->assertSame(2, PromoStamp::count());

        // Right after claiming, this device sees the stamps it just got…
        $this->get(route('public.orders.show', $order->public_token))
            ->assertInertia(fn ($page) => $page
                ->component('PublicOrderPage')
                ->where('promo.result.claimed.0.stamps', 2)
                ->where('promo.events', []));

        // …and afterwards (any device) it is just a normal receipt: nothing about the claim.
        $this->get(route('public.orders.show', $order->public_token))
            ->assertInertia(fn ($page) => $page
                ->where('promo.result', null)
                ->where('promo.events', []));
    }

    public function test_receipt_shows_login_prompt_data_for_guests(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 3]]);

        $this->get(route('public.orders.show', $order->public_token))
            ->assertInertia(fn ($page) => $page
                ->where('promo.customer', null)
                ->where('promo.events.0.name', 'Holiday Brew Stamp Card')
                ->where('promo.events.0.stamps', 3)
                ->missing('promo.events.0.claimed'));
    }

    public function test_registration_creates_a_customer_only_and_claims_the_receipt(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 1]]);
        $users = User::count();

        $this->post(route('customer.register.store'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '09170000000',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'claim_token' => $order->public_token,
        ])->assertRedirect(route('public.orders.show', $order->public_token));

        $this->assertSame($users, User::count(), 'No staff user may be created');
        $this->assertDatabaseHas('customers', ['email' => 'ana@example.com']);
        $this->assertSame(1, PromoStamp::count());
    }

    public function test_customers_cannot_reach_staff_pages(): void
    {
        // Log in through the real customer form (actingAs would switch the default guard).
        $this->customer('guest@example.com');
        $this->post(route('customer.login.store'), ['email' => 'guest@example.com', 'password' => 'secret-pass']);
        $this->assertAuthenticated('customer');

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get('/promos')->assertRedirect(route('login'));
        $this->getJson('/api/v1/promo-events')->assertUnauthorized();
    }

    public function test_customer_dashboard_shows_details_and_card_progress(): void
    {
        $guest = $this->customer();
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 12]]);
        $this->actingAs($guest, 'customer')->post(route('public.orders.claim', $order->public_token));

        $this->actingAs($guest, 'customer')->get(route('customer.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->component('customer/Dashboard')
                ->where('customer.email', 'guest@example.com')
                ->where('customer.total_stamps', 12)
                ->where('cards.0.progress.rewards_unlocked', 1)
                ->where('cards.0.progress.rewards_available', 1)
                ->where('cards.0.progress.current_card', 10) // full card stays full until the cashier claims it
                ->where('cards.0.progress.next_card_stamps', 2));
    }

    public function test_admin_can_create_a_promo_and_see_claims(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->postJson('/api/v1/promo-events', [
            'name' => 'Summer Iced Coffee Card', 'type' => 'stamp_card',
            'starts_at' => '2027-03-01T00:00', 'ends_at' => '2027-05-31T23:59',
            'stamps_required' => 8, 'reward_description' => 'Free iced coffee',
            'eligible_category_ids' => [$this->coffee->id], 'is_active' => true,
        ])->assertCreated()->assertJsonPath('data.slug', 'summer-iced-coffee-card')
          ->assertJsonPath('data.status', 'upcoming');

        $order = $this->order([[$this->product($this->coffee, 'Latte'), 2]]);
        $this->actingAs($this->customer(), 'customer')->post(route('public.orders.claim', $order->public_token));

        $holiday = PromoEvent::where('slug', 'holiday-brew-stamp-card')->first();
        $this->actingAs($admin, 'web')->getJson("/api/v1/promo-events/{$holiday->id}/claims")
            ->assertOk()->assertJsonPath('data.0.order_id', $order->id)->assertJsonPath('data.0.stamps', 2);

        // Events with claims are deactivated, not deleted (keeps the audit trail)
        $this->actingAs($admin, 'web')->deleteJson("/api/v1/promo-events/{$holiday->id}")->assertOk();
        $this->assertFalse($holiday->fresh()->is_active);
    }

    public function test_guests_are_sent_to_customer_login_not_staff_login(): void
    {
        $this->get(route('customer.dashboard'))
            ->assertRedirect(route('customer.login', ['redirect' => '/customer']));
    }

    public function test_every_order_gets_a_unique_seven_character_uppercase_code(): void
    {
        $latte = $this->product($this->coffee, 'Latte');
        $codes = collect(range(1, 25))->map(fn () => $this->order([[$latte, 1]])->claim_code);

        $codes->each(fn ($c) => $this->assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{7}$/', $c));
        $this->assertSame(25, $codes->unique()->count());
    }

    public function test_customer_claims_stamps_by_typing_the_code(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 2]]);
        $guest = $this->customer();
        $typed = strtolower(substr($order->claim_code, 0, 3)).' '.strtolower(substr($order->claim_code, 3));

        $this->actingAs($guest, 'customer')
            ->post(route('customer.claim-code'), ['code' => $typed])
            ->assertSessionHas('code_claim', fn ($r) => $r['error'] === null && $r['claimed'][0]['stamps'] === 2);

        $this->assertSame($order->id, PromoClaim::sole()->order_id);
        $this->assertSame(2, PromoStamp::where('customer_id', $guest->id)->count());

        // Same code again — no duplicate stamps, clear message.
        $this->actingAs($guest, 'customer')
            ->post(route('customer.claim-code'), ['code' => $order->claim_code])
            ->assertSessionHas('code_claim.error', 'You already claimed this receipt.');
        $this->assertSame(2, PromoStamp::count());
    }

    public function test_wrong_codes_are_rejected_and_rate_limited(): void
    {
        $guest = $this->customer();
        $this->actingAs($guest, 'customer');

        for ($i = 0; $i < 8; $i++) {
            $this->post(route('customer.claim-code'), ['code' => 'ZZZZZZZ'])
                ->assertSessionHas('code_claim.error', "That code wasn't found. Check the 7 characters with the cashier.");
        }

        $order = $this->order([[$this->product($this->coffee, 'Latte'), 1]]);
        $this->post(route('customer.claim-code'), ['code' => $order->claim_code])
            ->assertSessionHas('code_claim.error', fn ($e) => str_starts_with($e, 'Too many wrong codes'));
        $this->assertSame(0, PromoStamp::count());
    }

    public function test_unpaid_order_code_cannot_be_claimed_yet(): void
    {
        $order = $this->order([[$this->product($this->coffee, 'Latte'), 1]], 'pending');

        $this->actingAs($this->customer(), 'customer')
            ->post(route('customer.claim-code'), ['code' => $order->claim_code])
            ->assertSessionHas('code_claim.error', 'Stamps can be claimed once this order is paid.');
    }

    public function test_pos_knows_when_it_is_promo_season(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $cashier = User::factory()->create();
        $cashier->assignRole('cashier');

        $this->actingAs($cashier)->get('/pos')
            ->assertInertia(fn ($page) => $page->has('stampPromos', 1)->where('stampPromos.0.name', 'Holiday Brew Stamp Card'));

        PromoEvent::query()->update(['is_active' => false]);
        $this->actingAs($cashier)->get('/pos')
            ->assertInertia(fn ($page) => $page->has('stampPromos', 0));
    }
}
