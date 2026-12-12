<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class UnifiedLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_page_renders(): void
    {
        $this->get('/signin')->assertOk()->assertInertia(fn ($p) => $p->component('SignIn'));
    }

    public function test_customer_email_goes_to_customer_dashboard(): void
    {
        Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass']);

        $this->post('/signin', ['email' => 'Ana@Example.com', 'password' => 'secret-pass'])
            ->assertRedirect(route('customer.dashboard'));

        $this->assertAuthenticated('customer');
        $this->assertGuest('web');
    }

    public function test_staff_email_goes_through_the_staff_login(): void
    {
        $staff = User::factory()->create(['email' => 'maria@loadcafe.local', 'password' => 'password']);

        $this->post('/signin', ['email' => 'maria@loadcafe.local', 'password' => 'password'])
            ->assertRedirect(config('fortify.home'));

        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertGuest('customer');
    }

    public function test_staff_returns_to_the_page_they_were_sent_from(): void
    {
        User::factory()->create(['email' => 'maria@loadcafe.local', 'password' => 'password']);

        $this->get('/pos'); // not logged in → remembered as the intended page
        $this->post('/signin', ['email' => 'maria@loadcafe.local', 'password' => 'password'])
            ->assertRedirect('/pos');
    }

    public function test_staff_with_two_factor_gets_the_challenge(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        User::factory()->create([
            'email'                   => 'admin@loadcafe.local',
            'password'                => 'password',
            'two_factor_secret'       => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/signin', ['email' => 'admin@loadcafe.local', 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest('web');
    }

    public function test_staff_wins_when_the_same_email_is_both(): void
    {
        User::factory()->create(['email' => 'owner@example.com', 'password' => 'same-pass']);
        Customer::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'same-pass']);

        $this->post('/signin', ['email' => 'owner@example.com', 'password' => 'same-pass'])
            ->assertRedirect(config('fortify.home'));
        $this->assertAuthenticated('web');
    }

    public function test_wrong_details_give_the_same_error_for_any_email(): void
    {
        User::factory()->create(['email' => 'maria@loadcafe.local', 'password' => 'password']);
        Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass']);

        foreach (['maria@loadcafe.local', 'ana@example.com', 'nobody@example.com'] as $email) {
            $this->post('/signin', ['email' => $email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'These details don\'t match any account.']);
        }

        $this->assertGuest('web');
        $this->assertGuest('customer');
    }

    public function test_repeated_failures_are_throttled(): void
    {
        Customer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/signin', ['email' => 'ana@example.com', 'password' => 'wrong']);
        }

        $this->post('/signin', ['email' => 'ana@example.com', 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('customer');
    }

    public function test_signed_in_users_skip_the_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/signin')->assertRedirect(route('dashboard'));
    }
}
