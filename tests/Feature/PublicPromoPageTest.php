<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\PromoEvent;
use Database\Seeders\PromoEventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PublicPromoPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-12 15:00:00', 'Asia/Manila'));
        $this->seed(PromoEventSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_promo_has_a_public_how_to_join_page(): void
    {
        $this->get('/promo/holiday-brew-stamp-card')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PublicPromoPage')
                ->where('promo.name', 'Holiday Brew Stamp Card')
                ->where('promo.stamps_required', 10)
                ->where('promo.coverage', 'Completely free.')
                ->where('promo.claim_deadline', 'Feb 07, 2027')
                ->where('customer', null)
                ->where('mechanics', fn ($rules) => collect($rules)->pluck('title')->contains('Free customer account')
                    && collect($rules)->pluck('title')->contains('Scan your receipt')
                    && collect($rules)->pluck('title')->contains('One claim per receipt')
                    && collect($rules)->pluck('title')->contains('10 stamps = 1 free regular coffee of your choice'))
                ->has('faqs'));
    }

    public function test_mechanics_follow_the_promo_setup(): void
    {
        $coffee = Category::create(['name' => 'Coffee', 'slug' => 'coffee']);
        PromoEvent::where('slug', 'holiday-brew-stamp-card')->update([
            'eligible_category_ids' => json_encode([$coffee->id]),
            'max_stamps_per_order'  => 3,
            'reward_discount_percent' => 100,
            'reward_discount_cap'   => 150,
        ]);

        $this->get('/promo/holiday-brew-stamp-card')
            ->assertInertia(fn ($page) => $page
                ->where('promo.categories', ['Coffee'])
                ->where('promo.coverage', 'Free up to ₱150.00 — anything above that is paid at the counter.')
                ->where('mechanics', fn ($rules) => collect($rules)->contains(fn ($r) => $r['title'] === 'Stamps per receipt' && $r['text'] === 'Up to 3 stamps per receipt.')
                    && collect($rules)->contains(fn ($r) => str_contains($r['text'], 'Every Coffee item on a paid receipt earns 1 stamp'))));
    }

    public function test_signed_in_customer_is_recognised(): void
    {
        Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass']);
        $this->post(route('customer.login.store'), ['email' => 'ana@example.com', 'password' => 'secret-pass']);

        $this->get('/promo/holiday-brew-stamp-card')->assertInertia(fn ($page) => $page->where('customer.name', 'Ana'));
    }

    public function test_inactive_or_unknown_promos_are_not_public(): void
    {
        PromoEvent::where('slug', 'holiday-brew-stamp-card')->update(['is_active' => false]);

        $this->get('/promo/holiday-brew-stamp-card')->assertNotFound();
        $this->get('/promo/does-not-exist')->assertNotFound();
    }
}
