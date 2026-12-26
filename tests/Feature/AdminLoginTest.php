<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LocalDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_old_admin_login_redirects_to_the_only_login_form(): void
    {
        $this->get('/admin/login')->assertRedirect('/login');
        $this->post('/admin/login')->assertStatus(405);
        $this->get('/login')->assertOk()
            ->assertSee('action="/login"', false)
            ->assertSee('Create an account')
            ->assertDontSee('name="role"', false)
            ->assertDontSee('Admin sign in')
            ->assertDontSee('/admin/login');
    }

    public function test_customer_login_uses_the_stored_role_even_after_an_admin_link(): void
    {
        $this->get('/admin/games')->assertRedirect('/login');
        $customer = User::factory()->create(['password' => 'Customer123!']);
        $this->post('/login', ['email' => $customer->email, 'password' => 'Customer123!', 'role' => 'admin'])
            ->assertRedirect('/account')->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($customer);
        $this->get('/login')->assertRedirect('/account');
        $this->get('/admin/games')->assertForbidden();
    }

    public function test_admin_can_resume_a_protected_admin_page_after_login(): void
    {
        $this->get('/admin/games?q=Forza')->assertRedirect('/login');
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'StaffPassword123!']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'StaffPassword123!'])
            ->assertRedirect('/admin/games?q=Forza');
        $this->assertAuthenticatedAs($admin);
        $this->get('/login')->assertRedirect('/admin');
    }

    public function test_admin_login_does_not_resume_a_guest_purchase(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'StaffPassword123!']);
        $this->get('/account/library')->assertRedirect('/login');
        $this->withSession(['buy_now' => ['variant' => 1, 'until' => now()->addMinute()->timestamp, 'expected' => 500]])
            ->post('/login', ['email' => $admin->email, 'password' => 'StaffPassword123!'])
            ->assertRedirect('/admin')->assertSessionMissing('buy_now')->assertSessionMissing('url.intended');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customer_can_resume_their_library_from_the_shared_login(): void
    {
        $customer = User::factory()->create(['password' => 'Customer123!']);
        $this->get('/account/library')->assertRedirect('/login');
        $this->post('/login', ['email' => $customer->email, 'password' => 'Customer123!'])
            ->assertRedirect('/account/library');
    }

    public function test_customer_can_explicitly_sign_out_to_switch_to_admin(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin')->assertForbidden()->assertSee('Log out and switch accounts');
        $this->get('/admin/login')->assertRedirect('/account');
        $this->assertAuthenticatedAs($customer);
        $this->post('/logout', ['next' => 'login'])->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('Log in');
    }

    public function test_local_admin_login_requires_manual_credentials(): void
    {
        $this->app['env'] = 'local';
        $admin = User::factory()->create(['role' => 'admin'] + LocalDemo::ADMIN);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('http://127.0.0.1:8000/login')->assertOk()
            ->assertSee('type="email"', false)
            ->assertSee('type="password"', false)
            ->assertDontSee('data-demo-sign-in')
            ->assertDontSee(LocalDemo::ADMIN['email'])
            ->assertDontSee(LocalDemo::ADMIN['password']);
        $this->post('/login', LocalDemo::ADMIN + ['_token' => csrf_token()])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_local_admin_cannot_sign_in_with_a_previous_password(): void
    {
        $this->app['env'] = 'local';
        User::factory()->create(['role' => 'admin', 'email' => LocalDemo::ADMIN['email'], 'password' => 'ChangedForThisTest!']);
        $this->get('/login')->assertOk();
        $this->post('/login', LocalDemo::ADMIN + ['_token' => csrf_token()])->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
