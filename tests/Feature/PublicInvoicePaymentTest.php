<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Services\PayloadApiService;
use App\Services\PlaidService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use Tests\TestCase;

class PublicInvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payload.master_processing_account_id', 'acct_master_payload_123');
    }

    public function test_card_payment_requires_card_fields(): void
    {
        $invoice = $this->createPayableInvoice();

        $response = $this->post(route('invoices.public.pay', $invoice->payment_token), [
            'payment_channel' => 'card',
            'account_holder_name' => 'Alex Doe',
        ]);

        $response->assertSessionHasErrors([
            'card_number',
            'card_expiry',
            'card_cvc',
            'billing_postal_code',
        ]);
    }

    public function test_it_submits_a_live_card_payment_and_marks_the_invoice_paid(): void
    {
        $invoice = $this->createPayableInvoice();

        $this->mock(PayloadApiService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createTransaction')
                ->once()
                ->withArgs(function (array $attributes): bool {
                    return $attributes['type'] === 'payment'
                        && $attributes['processing_id'] === 'acct_master_payload_123'
                        && $attributes['payment_method']->type === 'card'
                        && $attributes['payment_method']->card['card_number'] === '4242424242424242'
                        && $attributes['payment_method']->card['expiry'] === '12/30'
                        && $attributes['payment_method']->billing_address['postal_code'] === '10001';
                })
                ->andReturn([
                    'id' => 'txn_card_123',
                    'status' => 'processed',
                    'fee' => 3.21,
                    'payment_method' => [
                        'type' => 'card',
                        'card' => [
                            'brand' => 'Visa',
                            'last_four' => '4242',
                        ],
                    ],
                ])
                ->ordered();

            $mock->shouldReceive('getProcessingAccount')
                ->once()
                ->with('acct_live_company_123')
                ->andReturn([
                    'payment_methods' => [
                        [
                            'id' => 'pm_company_credit_123',
                            'status' => 'active',
                            'transfer_type' => 'receive-only',
                            'default_credit_method' => true,
                        ],
                    ],
                ])
                ->ordered();

            $mock->shouldReceive('createTransaction')
                ->once()
                ->withArgs(function (array $attributes): bool {
                    return $attributes['type'] === 'credit'
                        && $attributes['processing_id'] === 'acct_master_payload_123'
                        && $attributes['payment_method_id'] === 'pm_company_credit_123'
                        && $attributes['amount'] === 95.8;
                })
                ->andReturn([
                    'id' => 'trn_settlement_123',
                    'status' => 'processed',
                ]);
        });

        $response = $this->post(route('invoices.public.pay', $invoice->payment_token), [
            'payment_channel' => 'card',
            'account_holder_name' => 'Alex Doe',
            'payer_email' => 'alex@example.com',
            'card_number' => '4242 4242 4242 4242',
            'card_expiry' => '12/2030',
            'card_cvc' => '123',
            'billing_postal_code' => '10001',
        ]);

        $response->assertRedirect(route('invoices.public.result', $invoice->payment_token));

        $invoice->refresh();
        $payment = Payment::query()->firstOrFail();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->status);
        $this->assertSame('card', $payment->payment_channel);
        $this->assertSame('txn_card_123', $payment->external_id);
        $this->assertSame('4242', data_get($payment->metadata, 'payment_summary.last_four'));
        $this->assertSame('acct_master_payload_123', data_get($payment->metadata, 'charge_processing_account_id'));
        $this->assertSame('acct_live_company_123', data_get($payment->metadata, 'recipient_processing_account_id'));
        $this->assertSame('trn_settlement_123', data_get($payment->metadata, 'settlement.transfer_id'));
    }

    public function test_authorized_card_payment_stays_pending_until_payload_processes_it(): void
    {
        $invoice = $this->createPayableInvoice();

        $this->mock(PayloadApiService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createTransaction')
                ->once()
                ->withArgs(fn (array $attributes): bool => $attributes['processing_id'] === 'acct_master_payload_123')
                ->andReturn([
                    'id' => 'txn_card_auth_123',
                    'status' => 'authorized',
                    'status_reason' => '3ds_authentication_pending',
                    'payment_method' => [
                        'type' => 'card',
                        'card' => [
                            'brand' => 'Visa',
                            'last_four' => '4242',
                        ],
                    ],
                ]);
        });

        $response = $this->post(route('invoices.public.pay', $invoice->payment_token), [
            'payment_channel' => 'card',
            'account_holder_name' => 'Alex Doe',
            'payer_email' => 'alex@example.com',
            'card_number' => '4242 4242 4242 4242',
            'card_expiry' => '12/30',
            'card_cvc' => '123',
            'billing_postal_code' => '10001',
        ]);

        $response->assertRedirect(route('invoices.public.result', $invoice->payment_token));

        $invoice->refresh();
        $payment = Payment::query()->firstOrFail();

        $this->assertSame(Invoice::STATUS_SENT, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('authorized', data_get($payment->metadata, 'payload_status'));
    }

    public function test_it_creates_a_plaid_link_token_for_the_public_invoice_page(): void
    {
        $invoice = $this->createPayableInvoice();

        $this->mock(PlaidService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createLinkToken')
                ->once()
                ->withArgs(function (array $payload): bool {
                    return $payload['products'] === ['auth']
                        && $payload['country_codes'] === ['US']
                        && $payload['user']['client_user_id'] === 'invoice-1-token-public';
                })
                ->andReturn('link-sandbox-123');
        });

        $response = $this->getJson(route('invoices.public.plaid.link-token', $invoice->payment_token));

        $response->assertOk()->assertJson([
            'link_token' => 'link-sandbox-123',
        ]);
    }

    public function test_it_submits_a_bank_payment_with_plaid_verified_ach_details(): void
    {
        $invoice = $this->createPayableInvoice();

        $this->mock(PlaidService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('exchangePublicToken')
                ->once()
                ->with('public-sandbox-token')
                ->andReturn([
                    'access_token' => 'access-sandbox-token',
                    'item_id' => 'item_123',
                ]);

            $mock->shouldReceive('getAuth')
                ->once()
                ->with('access-sandbox-token', 'account_123')
                ->andReturn([
                    'accounts' => [
                        [
                            'account_id' => 'account_123',
                            'subtype' => 'checking',
                        ],
                    ],
                    'numbers' => [
                        'ach' => [
                            [
                                'account_id' => 'account_123',
                                'account' => '1234567890',
                                'routing' => '036001808',
                            ],
                        ],
                    ],
                ]);
        });

        $this->mock(PayloadApiService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createTransaction')
                ->once()
                ->withArgs(function (array $attributes): bool {
                    return $attributes['processing_id'] === 'acct_master_payload_123'
                        && $attributes['payment_method']->type === 'bank_account'
                        && $attributes['payment_method']->bank_account['routing_number'] === '036001808'
                        && $attributes['payment_method']->bank_account['account_number'] === '1234567890'
                        && $attributes['payment_method']->bank_account['account_type'] === 'checking'
                        && $attributes['payment_method']->account_holder === 'Jamie Doe';
                })
                ->andReturn([
                    'id' => 'txn_bank_123',
                    'status' => 'processed',
                    'fee' => 1.15,
                    'payment_method' => [
                        'type' => 'bank_account',
                        'bank_account' => [
                            'last_four' => '7890',
                            'account_type' => 'checking',
                        ],
                    ],
                ])
                ->ordered();

            $mock->shouldReceive('getProcessingAccount')
                ->once()
                ->with('acct_live_company_123')
                ->andReturn([
                    'payment_methods' => [
                        [
                            'id' => 'pm_company_credit_123',
                            'status' => 'active',
                            'transfer_type' => 'receive-only',
                            'default_credit_method' => true,
                        ],
                    ],
                ])
                ->ordered();

            $mock->shouldReceive('createTransaction')
                ->once()
                ->withArgs(function (array $attributes): bool {
                    return $attributes['type'] === 'credit'
                        && $attributes['processing_id'] === 'acct_master_payload_123'
                        && $attributes['payment_method_id'] === 'pm_company_credit_123'
                        && $attributes['amount'] === 95.8;
                })
                ->andReturn([
                    'id' => 'trn_settlement_bank_123',
                    'status' => 'processed',
                ]);
        });

        $response = $this->post(route('invoices.public.pay', $invoice->payment_token), [
            'payment_channel' => 'bank_account',
            'account_holder_name' => 'Jamie Doe',
            'payer_email' => 'jamie@example.com',
            'plaid_public_token' => 'public-sandbox-token',
            'plaid_account_id' => 'account_123',
            'plaid_account_name' => 'Primary Checking',
            'plaid_account_mask' => '7890',
            'plaid_institution_name' => 'Plaid Test Bank',
        ]);

        $response->assertRedirect(route('invoices.public.result', $invoice->payment_token));

        $payment = Payment::query()->firstOrFail();

        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->status);
        $this->assertSame('bank_account', $payment->payment_channel);
        $this->assertSame('7890', data_get($payment->metadata, 'payment_summary.last_four'));
        $this->assertSame('trn_settlement_bank_123', data_get($payment->metadata, 'settlement.transfer_id'));
    }

    public function test_it_settles_a_pending_bank_payment_when_the_processed_webhook_arrives(): void
    {
        $invoice = $this->createPayableInvoice();

        $payment = $invoice->payments()->create([
            'company_id' => $invoice->company_id,
            'agent_id' => $invoice->agent_id,
            'kind' => Payment::KIND_INVOICE,
            'status' => Payment::STATUS_PENDING,
            'payment_channel' => 'bank_account',
            'external_id' => 'txn_bank_pending_123',
            'gross_amount' => 100,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 0,
            'net_amount_to_receiver' => 95.8,
            'metadata' => [
                'recipient_processing_account_id' => 'acct_live_company_123',
                'charge_processing_account_id' => 'acct_master_payload_123',
            ],
        ]);

        $this->mock(PayloadApiService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getTransaction')
                ->once()
                ->with('txn_bank_pending_123')
                ->andReturn([
                    'id' => 'txn_bank_pending_123',
                    'type' => 'payment',
                    'status' => 'processed',
                    'fee' => 1.15,
                    'processed_date' => now()->toIso8601String(),
                    'payment_method' => [
                        'type' => 'bank_account',
                        'bank_account' => [
                            'last_four' => '7890',
                            'account_type' => 'checking',
                        ],
                    ],
                ])
                ->ordered();

            $mock->shouldReceive('getProcessingAccount')
                ->once()
                ->with('acct_live_company_123')
                ->andReturn([
                    'payment_methods' => [
                        [
                            'id' => 'pm_company_credit_123',
                            'status' => 'active',
                            'transfer_type' => 'receive-only',
                            'default_credit_method' => true,
                        ],
                    ],
                ])
                ->ordered();

            $mock->shouldReceive('createTransaction')
                ->once()
                ->withArgs(function (array $attributes): bool {
                    return $attributes['type'] === 'credit'
                        && $attributes['processing_id'] === 'acct_master_payload_123'
                        && $attributes['payment_method_id'] === 'pm_company_credit_123'
                        && $attributes['amount'] === 95.8;
                })
                ->andReturn([
                    'id' => 'trn_settlement_webhook_123',
                    'status' => 'processed',
                ]);
        });

        $response = $this->postJson(route('webhooks.payload'), [
            'trigger' => 'processed',
            'triggered_on' => [
                'id' => $payment->external_id,
                'object' => 'transaction',
            ],
        ]);

        $response->assertOk()->assertJson([
            'ok' => true,
            'status' => 'handled',
        ]);

        $invoice->refresh();
        $payment->refresh();

        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->status);
        $this->assertSame('trn_settlement_webhook_123', data_get($payment->metadata, 'settlement.transfer_id'));
        $this->assertSame(Invoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
    }

    private function createPayableInvoice(): Invoice
    {
        $company = Company::query()->create([
            'name' => 'Northwind Logistics',
            'email' => 'billing@northwind.test',
        ]);

        $agent = Agent::query()->create([
            'name' => 'Casey Agent',
            'email' => 'casey@example.com',
        ]);

        $company->processingAccount()->create([
            'provider' => 'payload',
            'status' => 'verified',
            'payload_account_id' => 'acct_live_company_123',
            'verified_at' => now(),
        ]);

        $invoice = Invoice::query()->create([
            'company_id' => $company->id,
            'agent_id' => $agent->id,
            'number' => 'INV-1001',
            'status' => Invoice::STATUS_SENT,
            'title' => 'Campaign production',
            'description' => 'April scope',
            'subtotal_amount' => 100.00,
            'total_amount' => 100.00,
            'platform_fee_amount' => 1.00,
            'payload_fee_amount' => 0.00,
            'net_amount' => 0.00,
            'payment_token' => 'token-public-invoice-123',
            'payment_token_expires_at' => Carbon::now()->addWeek(),
            'sent_at' => now(),
        ]);

        InvoiceItem::query()->create([
            'invoice_id' => $invoice->id,
            'description' => 'Creative services',
            'quantity' => 1,
            'unit_amount' => 100.00,
            'line_total' => 100.00,
        ]);

        return $invoice;
    }
}
