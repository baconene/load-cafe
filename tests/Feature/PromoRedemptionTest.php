<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PromoEvent;
use App\Models\PromoRedemption;
use App\Models\User;
use App\Services\PromoStampService;
use Database\Seeders\PromoEventSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PromoRedemptionTest extends TestCase
{
    use RefreshDatabase;

    private PromoEvent $event;
    private Customer $customer;
    private User $cashier;
    private Product $rewardProduct;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-12 15:00:00', 'Asia/Manila'));

        $this->seed([RolePermissionSeeder::class, PromoEventSeeder::class]);
        $this->event    = PromoEvent::where('slug', 'holiday-brew-stamp-card')->firstOrFail(); // 10 stamps = reward
        $this->customer = Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass']);
        $this->cashier  = User::factory()->create(['name' => 'Cashier Jo']);
        $this->cashier->assignRole('cashier');

        $cat = Category::firstOrCreate(['slug' => 'coffee'], ['name' => 'Coffee']);
        $this->rewardProduct = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Iced Latte', 'price' => 140, 'is_active' => true]);
    }

    /** What the cashier gives (required when approving). */
    private function reward(array $extra = []): array
    {
        return ['items' => [['product_id' => $this->rewardProduct->id, 'quantity' => 1]]] + $extra;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function giveStamps(int $qty): void
    {
        $cat     = Category::firstOrCreate(['slug' => 'coffee'], ['name' => 'Coffee']);
        $product = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Latte '.uniqid(), 'price' => 120, 'is_active' => true]);
        $order   = Order::create([
            'user_id' => $this->cashier->id, 'order_type' => 'dine_in', 'status' => 'completed',
            'payment_status' => 'paid', 'total_amount' => 0,
        ]);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $qty, 'unit_price' => 120, 'subtotal' => 120 * $qty]);

        app(PromoStampService::class)->claimAll($this->customer, $order->fresh());
    }

    /** The QR URL exactly as the customer's card renders it. */
    private function qrUrl(): string
    {
        $this->actingAs($this->customer, 'customer');
        $url = null;
        $this->get(route('customer.dashboard'))->assertInertia(function ($page) use (&$url) {
            $url = $page->toArray()['props']['cards'][0]['redeem_url'];
        });
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web'); // actingAs(..., 'customer') switched the default guard

        $this->assertNotNull($url);

        return parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
    }

    public function test_cashier_scans_the_card_qr_and_marks_the_reward_claimed(): void
    {
        $this->giveStamps(12);
        $url = $this->qrUrl();

        $this->actingAs($this->cashier)->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PromoRedeemPage')
                ->where('customer.name', 'Ana')
                ->where('progress.rewards_available', 1));

        $this->actingAs($this->cashier)->post($url, $this->reward())->assertRedirect($url);

        $r = PromoRedemption::sole();
        $this->assertSame(1, $r->card_number);
        $this->assertSame(10, $r->stamps_used);
        $this->assertSame($this->cashier->id, $r->redeemed_by);

        // Second tap (or re-scan) can't give the same reward again
        $this->actingAs($this->cashier)->post($url, $this->reward())
            ->assertSessionHas('promo_redeem.ok', false);
        $this->assertSame(1, PromoRedemption::count());

        // Customer's card now shows the reward as used and 2 stamps on the next card
        $this->actingAs($this->customer, 'customer')->get(route('customer.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('cards.0.progress.rewards_available', 0)
                ->where('cards.0.progress.rewards_redeemed', 1)
                ->where('cards.0.progress.current_card', 2)
                ->where('cards.0.redemptions.0.card_number', 1));
    }

    public function test_each_card_has_its_own_qr_that_dies_once_claimed(): void
    {
        $this->giveStamps(25); // card #1 and #2 full, 5 stamps on card #3

        $card1 = $this->qrUrl();
        $this->assertStringContainsString("-{$this->customer->id}-1-", $card1);
        $this->actingAs($this->cashier)->post($card1, $this->reward())->assertSessionHas('promo_redeem.ok', true);

        // Card #1's QR is now dead — even though card #2 is also full
        $this->actingAs($this->cashier)->post($card1, $this->reward())
            ->assertSessionHas('promo_redeem.ok', false)
            ->assertSessionHas('promo_redeem.message', "Card #1's reward was already claimed. This QR can't be used again.");
        $this->actingAs($this->cashier)->get($card1)
            ->assertInertia(fn ($page) => $page->where('card.state', 'claimed')->where('card.number', 1)->where('progress.claimable_card', 2));

        // The customer's card now shows a new QR for card #2
        $card2 = $this->qrUrl();
        $this->assertNotSame($card1, $card2);
        $this->assertStringContainsString("-{$this->customer->id}-2-", $card2);
        $this->actingAs($this->cashier)->post($card2, $this->reward())->assertSessionHas('promo_redeem.ok', true);
        $this->actingAs($this->cashier)->post($card2, $this->reward())->assertSessionHas('promo_redeem.ok', false);

        $this->assertSame([1, 2], PromoRedemption::orderBy('card_number')->pluck('card_number')->all());

        // Card #3 is being filled: no QR until it's full
        $this->actingAs($this->customer, 'customer')->get(route('customer.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('cards.0.progress.card_number', 3)
                ->where('cards.0.progress.current_card', 5)
                ->where('cards.0.redeem_url', null));
    }

    public function test_incomplete_card_cannot_be_redeemed(): void
    {
        $this->giveStamps(9);
        $url = "/promos/redeem/{$this->event->id}/{$this->customer->id}?code="
            .\App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);

        $this->actingAs($this->cashier)->post($url, $this->reward())
            ->assertSessionHas('promo_redeem.ok', false)
            ->assertSessionHas('promo_redeem.message', "Card #1 isn't complete yet.");
        $this->assertSame(0, PromoRedemption::count());
    }

    public function test_tampered_qr_is_rejected(): void
    {
        $this->giveStamps(10);
        $other = Customer::create(['name' => 'Bea', 'email' => 'bea@example.com', 'password' => 'secret-pass']);
        $url   = $this->qrUrl();
        $fake  = str_replace("/{$this->customer->id}?", "/{$other->id}?", $url);

        $this->actingAs($this->cashier)->get($fake)
            ->assertOk()->assertInertia(fn ($page) => $page->where('invalid', true));
        $this->actingAs($this->cashier)->post($fake, $this->reward())->assertForbidden();
        $this->assertSame(0, PromoRedemption::count());
    }

    public function test_only_cashier_or_admin_can_use_the_qr(): void
    {
        $this->giveStamps(10);
        $url = $this->qrUrl();

        $kitchen = User::factory()->create();
        $kitchen->assignRole('kitchen');
        $this->actingAs($kitchen)->post($url, $this->reward())->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->post($url, $this->reward())->assertSessionHas('promo_redeem.ok', true);
    }

    public function test_qr_only_on_cards_with_a_reward_waiting_is_rendered_but_link_always_exists(): void
    {
        $this->giveStamps(3);

        $this->actingAs($this->customer, 'customer')->get(route('customer.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('cards.0.progress.rewards_available', 0)
                ->where('cards.0.progress.current_card', 3)
                ->where('cards.0.progress.card_number', 1)
                ->where('cards.0.redeem_url', null)
                ->where('cards.0.redeem_code', null));
    }

    public function test_admin_sees_each_customers_card_status_and_history(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->giveStamps(12);              // Ana: 1 reward ready
        $url = $this->qrUrl();
        $this->actingAs($this->cashier)->post($url, $this->reward()); // ...then claimed

        $bea = Customer::create(['name' => 'Bea', 'email' => 'bea@example.com', 'password' => 'secret-pass']);
        $this->customer = $bea;
        $this->giveStamps(4);               // Bea: in progress

        $res = $this->actingAs($admin)->getJson("/api/v1/promo-events/{$this->event->id}/customers")->assertOk();
        $rows = collect($res->json('data'))->keyBy('email');

        $this->assertSame('claimed', $rows['ana@example.com']['status']);
        $this->assertSame(1, $rows['ana@example.com']['progress']['rewards_redeemed']);
        $this->assertSame(2, $rows['ana@example.com']['progress']['current_card']);
        $this->assertSame('in_progress', $rows['bea@example.com']['status']);
        $this->assertSame(4, $rows['bea@example.com']['progress']['total_stamps']);

        $ana = Customer::where('email', 'ana@example.com')->first();
        $this->actingAs($admin)->getJson("/api/v1/promo-events/{$this->event->id}/customers/{$ana->id}")
            ->assertOk()
            ->assertJsonPath('data.rewards.0.card_number', 1)
            ->assertJsonPath('data.rewards.0.cashier', 'Cashier Jo')
            ->assertJsonPath('data.receipts.0.stamps', 12);

        // Cashiers can't browse the customer list
        $this->actingAs($this->cashier)->getJson("/api/v1/promo-events/{$this->event->id}/customers")->assertForbidden();
    }

    public function test_homepage_knows_when_a_customer_is_logged_in(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->where('customerAuth', null));

        $this->post(route('customer.login.store'), ['email' => 'ana@example.com', 'password' => 'secret-pass']);
        $this->get('/')->assertInertia(fn ($page) => $page->where('customerAuth.name', 'Ana'));
    }

    public function test_in_app_scanner_looks_up_and_approves(): void
    {
        $this->giveStamps(10);
        $link = $this->qrUrl();
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);

        $this->actingAs($this->cashier)->get('/promos/scan')->assertOk()
            ->assertInertia(fn ($page) => $page->component('PromoScanPage'));

        // The scanner may read the full link, or the cashier may type the code (any case/spaces)
        foreach (['https://load-cafe.example'.$link, $code, strtolower(str_replace('-', ' - ', $code))] as $input) {
            $this->actingAs($this->cashier)->postJson('/promos/redeem/lookup', ['code' => $input])
                ->assertOk()
                ->assertJsonPath('data.customer.name', 'Ana')
                ->assertJsonPath('data.progress.rewards_available', 1);
        }

        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', $this->reward(['code' => $code]))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('data.progress.rewards_available', 0);
        $this->assertSame($this->cashier->id, PromoRedemption::sole()->redeemed_by);

        // Second approval is refused; looking it up again shows it's used up
        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', $this->reward(['code' => $code]))
            ->assertStatus(409)->assertJsonPath('ok', false)->assertJsonPath('data.card.state', 'claimed');
        $this->actingAs($this->cashier)->postJson('/promos/redeem/lookup', ['code' => $code])
            ->assertOk()->assertJsonPath('data.card.state', 'claimed')->assertJsonPath('data.card.claimed_by', $this->cashier->name);
        $this->assertSame(1, PromoRedemption::count());
    }

    public function test_scanner_rejects_bad_codes_and_non_cashiers(): void
    {
        $this->giveStamps(10);
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);
        $other = Customer::create(['name' => 'Bea', 'email' => 'bea@example.com', 'password' => 'secret-pass']);
        $forged = "{$this->event->id}-{$other->id}-1-".substr($code, -8);
        $otherCard = "{$this->event->id}-{$this->customer->id}-2-".substr($code, -8);

        foreach (['hello', $forged, $otherCard, 'https://evil.example/promos/redeem/1/1?code='.$code] as $bad) {
            $this->actingAs($this->cashier)->postJson('/promos/redeem/lookup', ['code' => $bad])->assertStatus(422);
        }

        $kitchen = User::factory()->create();
        $kitchen->assignRole('kitchen');
        $this->actingAs($kitchen)->postJson('/promos/redeem/approve', $this->reward(['code' => $code]))->assertForbidden();
        $this->assertSame(0, PromoRedemption::count());
    }

    public function test_old_style_qrs_without_a_card_number_are_refused(): void
    {
        $this->giveStamps(10);
        $signed = \Illuminate\Support\Facades\URL::signedRoute(
            'promos.redeem.show', ['promoEvent' => $this->event->id, 'customer' => $this->customer->id], absolute: false,
        );

        $this->actingAs($this->cashier)->get($signed)->assertInertia(fn ($page) => $page->where('invalid', true));
        foreach ([url($signed), "{$this->event->id}-{$this->customer->id}-ABCDEFGH"] as $old) {
            $this->actingAs($this->cashier)->postJson('/promos/redeem/lookup', ['code' => $old])->assertStatus(422);
        }
    }

    public function test_unauthorized_qr_scans_go_to_the_homepage(): void
    {
        $this->giveStamps(10);
        $url = $this->qrUrl();

        // Guest (e.g. the customer scanning their own QR with a phone camera)
        $this->get($url)->assertRedirect(route('home'))->assertSessionHas('notice.title', 'This QR is for our staff');
        $this->get(route('home'))->assertInertia(fn ($page) => $page->component('Welcome')->where('notice.title', 'This QR is for our staff'));
        // The note shows once
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('notice', null));

        // Signed-in customer
        $this->post(route('customer.login.store'), ['email' => 'ana@example.com', 'password' => 'secret-pass']);
        $this->get($url)->assertRedirect(route('home'));
        $this->post(route('customer.logout'));

        // Staff without the cashier/admin role
        $kitchen = User::factory()->create();
        $kitchen->assignRole('kitchen');
        $this->actingAs($kitchen)->get($url)->assertRedirect(route('home'));
        $this->assertSame(0, PromoRedemption::count());
    }

    public function test_cashier_who_logs_in_after_scanning_returns_to_the_reward(): void
    {
        $this->giveStamps(10);
        $url = $this->qrUrl();
        $this->cashier->forceFill(['password' => 'password'])->save();

        $this->get($url)->assertRedirect(route('home'));               // not logged in yet
        $this->post('/signin', ['email' => $this->cashier->email, 'password' => 'password'])
            ->assertRedirect(url($url));                                // back to the reward
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('PromoRedeemPage')->where('card.state', 'ready'));
    }

    public function test_cashier_records_the_products_and_cash_given(): void
    {
        $this->giveStamps(10);
        $code  = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);
        $cake  = Product::forceCreate(['category_id' => $this->rewardProduct->category_id, 'name' => 'Cheesecake', 'price' => 95, 'is_active' => true]);

        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', [
            'code'        => $code,
            'items'       => [
                ['product_id' => $this->rewardProduct->id, 'quantity' => 2],
                ['product_id' => $cake->id, 'quantity' => 1],
            ],
            'cash_amount' => 50,
            'notes'       => 'Birthday',
        ])->assertOk()
          ->assertJsonPath('data.card.state', 'claimed')
          ->assertJsonPath('data.card.reward.summary', '2× Iced Latte, 1× Cheesecake, ₱50.00 cash')
          ->assertJsonPath('data.redemptions.0.reward.cash', 50);

        $r = PromoRedemption::with('items')->sole();
        $this->assertSame([['Iced Latte', 2, '140.00'], ['Cheesecake', 1, '95.00']],
            $r->items->map(fn ($i) => [$i->product_name, $i->quantity, $i->unit_price])->all());
        $this->assertSame('50.00', $r->cash_amount);
        $this->assertSame('Birthday', $r->notes);

        // Cash reward is logged as an expense from the cash drawer
        $tx = \App\Models\FinancialTransaction::find($r->financial_transaction_id);
        $this->assertNotNull($tx);
        $this->assertSame('expense', $tx->type);
        $this->assertSame('50.00', $tx->amount);
        $this->assertSame(\App\Models\PaymentTender::where('name', 'Cash')->value('id'), $tx->payment_tender_id);
        $this->assertSame($this->cashier->id, $tx->user_id);
        $this->assertStringContainsString('Promo cash reward', $tx->description);

        // The customer's claimed card shows what it was
        $this->actingAs($this->customer, 'customer')->get(route('customer.dashboard'))
            ->assertInertia(fn ($page) => $page->where('cards.0.redemptions.0.reward', '2× Iced Latte, 1× Cheesecake, ₱50.00 cash'));
    }

    public function test_products_only_rewards_create_no_expense(): void
    {
        $this->giveStamps(10);
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);

        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', $this->reward(['code' => $code]))->assertOk();
        $this->assertNull(PromoRedemption::sole()->financial_transaction_id);
        $this->assertSame(0, \App\Models\FinancialTransaction::where('type', 'expense')->count());
    }

    public function test_a_reward_must_record_something(): void
    {
        $this->giveStamps(10);
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);

        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', ['code' => $code, 'items' => [], 'cash_amount' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('reward');
        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', ['code' => $code, 'items' => [['product_id' => 999999, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors('items.0.product_id');
        $this->assertSame(0, PromoRedemption::count());
    }

    public function test_admin_default_reward_products_prefill_the_cashier(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->putJson("/api/v1/promo-events/{$this->event->id}", [
            'name' => $this->event->name, 'type' => 'stamp_card',
            'starts_at' => '2026-12-01T00:00', 'ends_at' => '2027-01-31T23:59',
            'stamps_required' => 10, 'reward_product_ids' => [$this->rewardProduct->id], 'reward_cash_amount' => 20,
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.reward_product_ids', [$this->rewardProduct->id])->assertJsonPath('data.reward_cash_amount', 20);

        $this->giveStamps(10);
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);
        $this->actingAs($this->cashier)->postJson('/promos/redeem/lookup', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('data.event.reward_products.0.name', 'Iced Latte')
            ->assertJsonPath('data.event.reward_cash_amount', 20);

        $this->actingAs($this->cashier)->get('/promos/scan')
            ->assertInertia(fn ($page) => $page->where('products', fn ($list) => collect($list)->pluck('name')->contains('Iced Latte')));
    }

    private function approveProducts(int $qty, array $extra = []): \Illuminate\Testing\TestResponse
    {
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);

        return $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', [
            'code'  => $code,
            'items' => [['product_id' => $this->rewardProduct->id, 'quantity' => $qty]],
        ] + $extra);
    }

    public function test_free_product_reward_creates_a_paid_order_for_the_customer(): void
    {
        $this->customer->update(['name' => 'Ana Reyes', 'phone' => '0917 000 1111']);
        $this->giveStamps(10);
        $ordersBefore = Order::count();

        $this->approveProducts(2, ['order_type' => 'takeout'])
            ->assertOk()
            ->assertJsonPath('data.card.reward.order.total', 0)
            ->assertJsonPath('data.card.reward.order.discount', 280)
            ->assertJsonPath('data.card.reward.order.payment_status', 'paid');

        $this->assertSame($ordersBefore + 1, Order::count());
        $r     = PromoRedemption::sole();
        $order = Order::with('items')->find($r->order_id);
        $this->assertNotNull($order);
        $this->assertSame('takeout', $order->order_type);
        $this->assertSame('Ana Reyes', $order->customer_name);
        $this->assertSame('0917 000 1111', $order->customer_contact);
        $this->assertStringContainsString('Promo reward: Holiday Brew Stamp Card — card #1 for Ana Reyes', $order->notes);
        $this->assertSame('280.00', $order->subtotal);
        $this->assertSame('280.00', $order->discount_amount);
        $this->assertSame('0.00', $order->total_amount);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pending', $order->status);           // goes to the kitchen like any order
        $this->assertNotNull($order->queue_number_id);
        $this->assertSame($this->cashier->id, $order->user_id);
        $this->assertSame([[$this->rewardProduct->id, 2]], $order->items->map(fn ($i) => [$i->product_id, $i->quantity])->all());

        // The reward order's receipt doesn't earn stamps
        $svc = app(PromoStampService::class);
        $this->assertCount(0, $svc->eligibilityFor($order));
        $this->assertSame('This order is a promo reward, so it does not earn stamps.', $svc->orderBlockReason($order));
    }

    public function test_capped_reward_leaves_the_rest_to_pay(): void
    {
        $this->event->update(['reward_discount_percent' => 100, 'reward_discount_cap' => 150]);
        $this->giveStamps(10);

        $this->approveProducts(2)->assertOk()
            ->assertJsonPath('data.card.reward.order.discount', 150)
            ->assertJsonPath('data.card.reward.order.total', 130)
            ->assertJsonPath('data.card.reward.order.payment_status', 'pending');

        $order = Order::find(PromoRedemption::sole()->order_id);
        $this->assertSame('dine_in', $order->order_type);
        $this->assertStringContainsString('100% up to ₱150.00 covered', $order->notes);
    }

    public function test_percent_reward_discount(): void
    {
        $this->event->update(['reward_discount_percent' => 50, 'reward_discount_cap' => null]);
        $this->giveStamps(10);

        $this->approveProducts(1)->assertOk()
            ->assertJsonPath('data.card.reward.order.discount', 70)
            ->assertJsonPath('data.card.reward.order.total', 70);
    }

    public function test_cash_only_reward_creates_no_order(): void
    {
        $this->giveStamps(10);
        $code = \App\Support\PromoRedeemCode::make($this->event->id, $this->customer->id, 1);

        $this->actingAs($this->cashier)->postJson('/promos/redeem/approve', ['code' => $code, 'cash_amount' => 30])->assertOk();
        $this->assertNull(PromoRedemption::sole()->order_id);
    }
}
