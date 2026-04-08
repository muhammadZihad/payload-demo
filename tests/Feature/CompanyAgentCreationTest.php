<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyAgentCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_created_agents_start_without_a_processing_account(): void
    {
        $user = $this->createCompanyUser();

        $response = $this->actingAs($user)->post('/company/agents', [
            'name' => 'New Agent',
            'email' => 'new-agent@example.com',
        ]);

        $response->assertRedirect();

        $agentUser = User::query()->where('email', 'new-agent@example.com')->firstOrFail();

        $this->assertNull($agentUser->agent->processingAccount);
        $this->assertNull($agentUser->agent->payload_customer_id);
    }

    private function createCompanyUser(): User
    {
        $company = Company::create([
            'name' => 'Test Company',
            'email' => 'company@example.com',
        ]);

        return User::factory()->create([
            'actor_type' => 'company',
            'company_id' => $company->id,
            'agent_id' => null,
        ]);
    }
}
