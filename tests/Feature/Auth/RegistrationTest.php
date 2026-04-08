<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'organization_name' => 'Test Company',
            'actor_type' => 'company',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'test@example.com')->firstOrFail();

        $this->assertNull($user->company->processingAccount);
        $this->assertNull($user->company->payload_customer_id);
    }

    public function test_new_agents_can_register_without_a_processing_account(): void
    {
        $response = $this->post('/register', [
            'name' => 'Agent User',
            'organization_name' => 'Agent Org',
            'actor_type' => 'agent',
            'email' => 'agent@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'agent@example.com')->firstOrFail();

        $this->assertNull($user->agent->processingAccount);
        $this->assertNull($user->agent->payload_customer_id);
    }
}
