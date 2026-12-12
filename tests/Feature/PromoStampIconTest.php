<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PromoEvent;
use App\Models\User;
use Database\Seeders\PromoEventSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PromoStampIconTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PromoEvent $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-12 15:00:00', 'Asia/Manila'));
        Storage::fake('public');
        $this->seed([RolePermissionSeeder::class, PromoEventSeeder::class]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->event = PromoEvent::firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function upload(UploadedFile $file)
    {
        return $this->actingAs($this->admin)
            ->post("/api/v1/promo-events/{$this->event->id}/stamp-icon", ['icon' => $file], ['Accept' => 'application/json']);
    }

    public function test_admin_uploads_and_replaces_the_stamp_icon(): void
    {
        $this->upload(UploadedFile::fake()->image('bean.png', 128, 128))->assertOk()
            ->assertJsonPath('data.stamp_icon_url', fn ($u) => str_starts_with($u, '/storage/promo-stamps/'));

        $first = $this->event->fresh()->stamp_icon_path;
        Storage::disk('public')->assertExists($first);

        $this->upload(UploadedFile::fake()->image('cup.webp', 200, 200))->assertOk();
        $second = $this->event->fresh()->stamp_icon_path;

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);   // old file cleaned up
        Storage::disk('public')->assertExists($second);
    }

    public function test_rejects_svg_and_oversized_files(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))
            ->assertUnprocessable()->assertJsonValidationErrors('icon');
        $this->upload(UploadedFile::fake()->image('big.png', 400, 400)->size(2048))
            ->assertUnprocessable()->assertJsonValidationErrors('icon');

        $this->assertNull($this->event->fresh()->stamp_icon_path);
    }

    public function test_remove_returns_to_the_default_cup(): void
    {
        $this->upload(UploadedFile::fake()->image('bean.png', 64, 64));
        $path = $this->event->fresh()->stamp_icon_path;

        $this->actingAs($this->admin)->deleteJson("/api/v1/promo-events/{$this->event->id}/stamp-icon")
            ->assertOk()->assertJsonPath('data.stamp_icon_url', null);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_cashier_cannot_change_the_icon(): void
    {
        $cashier = User::factory()->create();
        $cashier->assignRole('cashier');

        $this->actingAs($cashier)
            ->post("/api/v1/promo-events/{$this->event->id}/stamp-icon", ['icon' => UploadedFile::fake()->image('a.png', 64, 64)], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_customer_card_and_public_page_get_the_icon(): void
    {
        $this->upload(UploadedFile::fake()->image('bean.png', 64, 64));
        $url = $this->event->fresh()->stampIconUrl();

        $customer = Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass']);
        $this->actingAs($customer, 'customer')->get('/customer')
            ->assertInertia(fn ($page) => $page->where('cards.0.stamp_icon_url', $url));

        app('auth')->shouldUse('web');
        $this->get('/promo/'.$this->event->slug)
            ->assertInertia(fn ($page) => $page->where('promo.stamp_icon_url', $url));
    }
}
