<?php

namespace Tests\Feature;

use App\Exceptions\PayloadApiException;
use App\Models\Company;
use App\Models\ProcessingAccount;
use App\Models\User;
use App\Services\PayloadApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessingAccountSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_processing_accounts_sync_without_calling_payload(): void
    {
        $user = $this->createCompanyUser();

        $user->company->processingAccount()->create([
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_VERIFIED,
            'payload_account_id' => 'cmp_processing_1',
            'verified_at' => now(),
            'details' => ['seeded' => true],
        ]);

        $response = $this
            ->actingAs($user)
            ->from('/processing-account')
            ->post('/processing-account/sync');

        $response
            ->assertRedirect('/processing-account')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Processing account status synced.');

        $this->assertSame('local_demo_data', $user->company->processingAccount->fresh()->details['sync_source']);
    }

    public function test_payload_sync_failures_are_returned_as_form_errors(): void
    {
        config()->set('payload.mode', 'live');
        config()->set('payload.secret_key', 'sk_test_123');
        config()->set('payload.base_url', 'https://api.payload.com');

        $this->mock(PayloadApiService::class, function ($mock): void {
            $mock->shouldReceive('getProcessingAccount')
                ->once()
                ->with('live_bad_id')
                ->andThrow(new PayloadApiException(
                    '400 Bad Request',
                    400,
                    ['error_description' => '400 Bad Request'],
                ));
        });

        $user = $this->createCompanyUser();

        $user->company->processingAccount()->create([
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_INCOMPLETE,
            'payload_account_id' => 'live_bad_id',
            'details' => [],
        ]);

        $response = $this
            ->actingAs($user)
            ->from('/processing-account')
            ->post('/processing-account/sync');

        $response
            ->assertRedirect('/processing-account')
            ->assertSessionHasErrors([
                'processing' => 'Payload could not find processing account [live_bad_id]. Re-run onboarding to connect a valid account.',
            ]);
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
