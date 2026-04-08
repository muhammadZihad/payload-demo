<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ProcessingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessingAccountPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_processing_accounts_do_not_offer_resume_wording(): void
    {
        $user = $this->createCompanyUser();

        $user->company->processingAccount()->create([
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_INCOMPLETE,
            'payload_account_id' => 'acct_existing_123',
            'details' => [],
        ]);

        $this->actingAs($user)
            ->get('/processing-account')
            ->assertOk()
            ->assertSee('Existing Payload account detected')
            ->assertSee('Start new embedded onboarding')
            ->assertSee('acct_existing_123')
            ->assertDontSee('Re-open embedded onboarding');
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
