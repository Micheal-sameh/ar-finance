<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HoneypotTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPassword(): User
    {
        $tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co']);

        return User::factory()->create(['tenant_id' => $tenant->id, 'password' => 'correct-password']);
    }

    public function test_filled_honeypot_field_blocks_login_even_with_correct_password(): void
    {
        $user = $this->userWithPassword();
        Log::shouldReceive('channel')->with('security')->once()->andReturnSelf();
        Log::shouldReceive('warning')->once();

        $response = $this->from(route('login'))->post(route('login.store'), [
            'identifier' => $user->email,
            'password' => 'correct-password',
            'website' => 'http://spam.example',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertNull(session('two_factor.user_id'));
    }

    public function test_empty_honeypot_field_does_not_interfere_with_login(): void
    {
        $user = $this->userWithPassword();

        $this->post(route('login.store'), [
            'identifier' => $user->email,
            'password' => 'correct-password',
            'website' => '',
        ])->assertSessionHasNoErrors();
    }

    public function test_filled_honeypot_on_forgot_password_sends_no_email(): void
    {
        Notification::fake();
        $user = $this->userWithPassword();

        $this->post(route('password.email'), ['email' => $user->email, 'website' => 'x'])
            ->assertSessionHas('success');

        Notification::assertNothingSent();
    }

    public function test_decoy_path_returns_404_and_blocks_the_ip_from_guest_forms(): void
    {
        Cache::flush();
        $user = $this->userWithPassword();

        $this->get('/wp-login.php')->assertNotFound();

        $this->post(route('login.store'), [
            'identifier' => $user->email,
            'password' => 'correct-password',
        ])->assertSessionHasErrors('identifier');
    }
}
