<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\PayloadApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CompanyPaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_can_request_a_payload_client_token_for_payment_method_setup(): void
    {
        config()->set('payload.secret_key', 'secret_test_key');

        $user = $this->createCompanyUser();

        $payload = Mockery::mock(PayloadApiService::class);
        $payload->shouldReceive('createCustomer')
            ->once()
            ->with(Mockery::on(fn (array $attributes) => $attributes['email'] === 'company@example.com' && $attributes['name'] === 'Test Company'))
            ->andReturn([
                'id' => 'acct_customer_123',
            ]);
        $payload->shouldReceive('createClientToken')
            ->once()
            ->with(Mockery::on(fn (array $intent) => ($intent['payment_method_form']['payment_method']['customer_id'] ?? null) === 'acct_customer_123'))
            ->andReturn('client_token_123');
        $this->app->instance(PayloadApiService::class, $payload);

        $response = $this->actingAs($user)->postJson(route('company.payment-methods.token'));

        $response->assertOk()->assertJson([
            'client_token' => 'client_token_123',
            'customer_id' => 'acct_customer_123',
        ]);

        $this->assertSame('acct_customer_123', $user->company->fresh()->payload_customer_id);
    }

    public function test_company_can_store_a_created_card_payment_method_without_raw_card_data(): void
    {
        $user = $this->createCompanyUser();

        $payload = Mockery::mock(PayloadApiService::class);
        $payload->shouldReceive('getPaymentMethod')
            ->once()
            ->with('pm_card_123')
            ->andReturn([
                'id' => 'pm_card_123',
                'type' => 'card',
                'status' => 'active',
                'card' => [
                    'card_brand' => 'visa',
                    'card_number' => '************4242',
                ],
                'customer_id' => 'acct_customer_123',
            ]);
        $this->app->instance(PayloadApiService::class, $payload);

        $response = $this->actingAs($user)->post(route('company.payment-methods.store'), [
            'provider_reference' => 'pm_card_123',
            'label' => 'Corporate Visa',
            'is_default' => '1',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('payment_methods', [
            'company_id' => $user->company_id,
            'type' => 'card',
            'label' => 'Corporate Visa',
            'provider_reference' => 'pm_card_123',
            'brand' => 'Visa',
            'last_four' => '4242',
            'is_default' => true,
        ]);
    }

    public function test_company_can_store_manual_bank_payment_method_with_verification_metadata(): void
    {
        $user = $this->createCompanyUser();

        $payload = Mockery::mock(PayloadApiService::class);
        $payload->shouldReceive('getPaymentMethod')
            ->once()
            ->with('pm_bank_123')
            ->andReturn([
                'id' => 'pm_bank_123',
                'type' => 'bank_account',
                'status' => 'pending_verification',
                'verification_status' => 'pending',
                'bank_name' => 'Northwind Bank',
                'bank_account' => [
                    'account_number' => '*****6789',
                    'account_type' => 'checking',
                    'account_class' => 'business',
                ],
                'customer_id' => 'acct_customer_123',
            ]);
        $this->app->instance(PayloadApiService::class, $payload);

        $response = $this->actingAs($user)->post(route('company.payment-methods.store'), [
            'provider_reference' => 'pm_bank_123',
            'label' => 'Operations Checking',
        ]);

        $response->assertRedirect();

        $paymentMethod = Company::findOrFail($user->company_id)->paymentMethods()->firstOrFail();

        $this->assertSame('bank_account', $paymentMethod->type);
        $this->assertSame('Northwind Bank', $paymentMethod->bank_name);
        $this->assertSame('6789', $paymentMethod->last_four);
        $this->assertSame('pending_verification', $paymentMethod->status);
        $this->assertSame('pending', $paymentMethod->metadata['verification_status']);
        $this->assertSame('checking', $paymentMethod->metadata['account_type']);
        $this->assertSame('business', $paymentMethod->metadata['account_class']);
    }

    public function test_first_saved_payment_method_becomes_default_even_without_explicit_flag(): void
    {
        $user = $this->createCompanyUser();

        $payload = Mockery::mock(PayloadApiService::class);
        $payload->shouldReceive('getPaymentMethod')
            ->once()
            ->with('pm_card_first')
            ->andReturn([
                'id' => 'pm_card_first',
                'type' => 'card',
                'status' => 'active',
                'card' => [
                    'card_brand' => 'visa',
                    'card_number' => '************1111',
                ],
            ]);
        $this->app->instance(PayloadApiService::class, $payload);

        $this->actingAs($user)->post(route('company.payment-methods.store'), [
            'provider_reference' => 'pm_card_first',
            'label' => 'Primary Card',
        ])->assertRedirect();

        $this->assertDatabaseHas('payment_methods', [
            'company_id' => $user->company_id,
            'provider_reference' => 'pm_card_first',
            'is_default' => true,
        ]);
    }

    public function test_marking_a_new_default_unsets_the_previous_default(): void
    {
        $user = $this->createCompanyUser();
        $company = Company::findOrFail($user->company_id);

        $first = $company->paymentMethods()->create([
            'type' => 'card',
            'label' => 'Primary',
            'provider_reference' => 'pm_existing_1',
            'brand' => 'Visa',
            'last_four' => '1111',
            'status' => 'active',
            'is_default' => true,
        ]);

        $second = $company->paymentMethods()->create([
            'type' => 'card',
            'label' => 'Backup',
            'provider_reference' => 'pm_existing_2',
            'brand' => 'Mastercard',
            'last_four' => '2222',
            'status' => 'active',
            'is_default' => false,
        ]);

        $this->actingAs($user)->put(route('company.payment-methods.update', $second), [
            'label' => 'Backup',
            'is_default' => '1',
        ])->assertRedirect();

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);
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
