<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Bill;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ProcessingAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('company_agent')->delete();
        User::query()->delete();
        Payment::query()->delete();
        Bill::query()->delete();
        Invoice::query()->delete();
        PaymentMethod::query()->delete();
        ProcessingAccount::query()->delete();
        Company::query()->delete();
        Agent::query()->delete();

        $companies = collect(range(1, 3))->map(function (int $index): Company {
            $company = Company::create([
                'name' => "Company {$index}",
                'email' => "company{$index}@example.com",
                'payload_customer_id' => "cmp_cus_seed_{$index}",
                'payload_processing_account_id' => "cmp_acct_seed_{$index}",
            ]);

            $company->processingAccount()->create([
                'provider' => 'payload',
                'status' => $index === 3 ? ProcessingAccount::STATUS_PENDING : ProcessingAccount::STATUS_VERIFIED,
                'payload_account_id' => "cmp_processing_{$index}",
                'verified_at' => $index === 3 ? null : now(),
                'details' => ['seeded' => true],
            ]);

            User::create([
                'name' => "{$company->name} Owner",
                'email' => $company->email,
                'password' => Hash::make('password'),
                'actor_type' => 'company',
                'company_id' => $company->id,
                'email_verified_at' => now(),
            ]);

            return $company;
        });

        $agents = collect(range(1, 10))->map(function (int $index): Agent {
            $agent = Agent::create([
                'name' => "Agent {$index}",
                'email' => "agent{$index}@example.com",
                'payload_customer_id' => "agt_cus_seed_{$index}",
                'payload_processing_account_id' => "agt_acct_seed_{$index}",
            ]);

            $status = match (true) {
                $index <= 5 => ProcessingAccount::STATUS_VERIFIED,
                $index <= 8 => ProcessingAccount::STATUS_PENDING,
                default => ProcessingAccount::STATUS_INCOMPLETE,
            };

            $agent->processingAccount()->create([
                'provider' => 'payload',
                'status' => $status,
                'payload_account_id' => "agt_processing_{$index}",
                'verified_at' => $status === ProcessingAccount::STATUS_VERIFIED ? now() : null,
                'details' => ['seeded' => true],
            ]);

            User::create([
                'name' => $agent->name,
                'email' => $agent->email,
                'password' => Hash::make('password'),
                'actor_type' => 'agent',
                'agent_id' => $agent->id,
                'email_verified_at' => now(),
            ]);

            return $agent;
        });

        $companies[0]->agents()->sync($agents->slice(0, 4)->pluck('id'));
        $companies[1]->agents()->sync($agents->slice(4, 3)->pluck('id'));
        $companies[2]->agents()->sync($agents->slice(7, 3)->pluck('id'));

        $companies[0]->paymentMethods()->createMany([
            [
                'type' => 'card',
                'label' => 'Corporate Visa',
                'provider_reference' => 'pm_seed_card_1',
                'brand' => 'Visa',
                'last_four' => '4242',
                'status' => 'active',
                'is_default' => true,
                'metadata' => ['seeded' => true],
            ],
            [
                'type' => 'bank_account',
                'label' => 'Main ACH Account',
                'provider_reference' => 'pm_seed_bank_1',
                'bank_name' => 'Demo Federal',
                'last_four' => '6789',
                'status' => 'active',
                'is_default' => false,
                'metadata' => ['seeded' => true],
            ],
        ]);

        $companies[1]->paymentMethods()->create([
            'type' => 'card',
            'label' => 'Operations Card',
            'provider_reference' => 'pm_seed_card_2',
            'brand' => 'Mastercard',
            'last_four' => '5454',
            'status' => 'active',
            'is_default' => true,
            'metadata' => ['seeded' => true],
        ]);

        $invoiceOne = $companies[0]->invoices()->create([
            'agent_id' => $agents[0]->id,
            'number' => 'INV-00001',
            'status' => Invoice::STATUS_SENT,
            'title' => 'March commission payout request',
            'description' => 'Commission invoice ready for public payment-link demo.',
            'subtotal_amount' => 500,
            'total_amount' => 500,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 14.80,
            'net_amount' => 484.20,
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_token' => Str::random(48),
            'payment_token_expires_at' => now()->addDays(14),
            'sent_at' => now()->subDay(),
        ]);

        $invoiceOne->items()->createMany([
            ['description' => 'Lead generation services', 'quantity' => 1, 'unit_amount' => 300, 'line_total' => 300],
            ['description' => 'Closing bonus', 'quantity' => 2, 'unit_amount' => 100, 'line_total' => 200],
        ]);

        $invoiceTwo = $companies[0]->invoices()->create([
            'agent_id' => $agents[1]->id,
            'number' => 'INV-00002',
            'status' => Invoice::STATUS_PAID,
            'title' => 'February referral invoice',
            'description' => 'Already-paid invoice for demo history.',
            'subtotal_amount' => 350,
            'total_amount' => 350,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 10.45,
            'net_amount' => 338.55,
            'due_date' => now()->subDays(5)->toDateString(),
            'payment_token' => Str::random(48),
            'payment_token_expires_at' => now()->addDays(5),
            'sent_at' => now()->subDays(10),
            'paid_at' => now()->subDays(4),
        ]);

        $invoiceTwo->items()->create([
            'description' => 'Referral fee',
            'quantity' => 1,
            'unit_amount' => 350,
            'line_total' => 350,
        ]);

        $invoiceTwo->payments()->create([
            'company_id' => $companies[0]->id,
            'agent_id' => $agents[1]->id,
            'kind' => Payment::KIND_INVOICE,
            'status' => Payment::STATUS_SUCCEEDED,
            'payment_channel' => 'card',
            'external_id' => 'pay_seed_invoice_1',
            'gross_amount' => 350,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 10.45,
            'net_amount_to_receiver' => 338.55,
            'metadata' => ['seeded' => true],
            'processed_at' => now()->subDays(4),
        ]);

        $invoiceThree = $companies[2]->invoices()->create([
            'agent_id' => $agents[8]->id,
            'number' => 'INV-00003',
            'status' => Invoice::STATUS_SENT,
            'title' => 'Blocked invoice example',
            'description' => 'This invoice is blocked because the company is not yet verified.',
            'subtotal_amount' => 275,
            'total_amount' => 275,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 8.28,
            'net_amount' => 265.72,
            'due_date' => now()->addDays(10)->toDateString(),
            'payment_token' => Str::random(48),
            'payment_token_expires_at' => now()->addDays(14),
            'sent_at' => now(),
        ]);

        $invoiceThree->items()->create([
            'description' => 'Field support services',
            'quantity' => 1,
            'unit_amount' => 275,
            'line_total' => 275,
        ]);

        $billOne = $companies[0]->bills()->create([
            'agent_id' => $agents[2]->id,
            'number' => 'BILL-00001',
            'status' => Bill::STATUS_READY,
            'title' => 'Agent reimbursement',
            'description' => 'Ready-to-pay bill using a stored payment method.',
            'amount' => 425,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 12.63,
            'net_amount' => 411.37,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        $billTwo = $companies[0]->bills()->create([
            'agent_id' => $agents[0]->id,
            'number' => 'BILL-00002',
            'status' => Bill::STATUS_PAID,
            'title' => 'Travel stipend',
            'description' => 'Paid bill for timeline history.',
            'amount' => 180,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 5.52,
            'net_amount' => 173.48,
            'due_date' => now()->subDays(6)->toDateString(),
            'paid_at' => now()->subDays(5),
        ]);

        $billTwo->payments()->create([
            'company_id' => $companies[0]->id,
            'agent_id' => $agents[0]->id,
            'payment_method_id' => $companies[0]->paymentMethods()->first()->id,
            'kind' => Payment::KIND_BILL,
            'status' => Payment::STATUS_SUCCEEDED,
            'payment_channel' => 'card',
            'external_id' => 'pay_seed_bill_1',
            'gross_amount' => 180,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 5.52,
            'net_amount_to_receiver' => 173.48,
            'metadata' => ['seeded' => true],
            'processed_at' => now()->subDays(5),
        ]);

        $companies[1]->bills()->create([
            'agent_id' => $agents[7]->id,
            'number' => 'BILL-00003',
            'status' => Bill::STATUS_READY,
            'title' => 'Blocked processing account bill',
            'description' => 'Demonstrates a blocked payment because the agent is not verified yet.',
            'amount' => 240,
            'platform_fee_amount' => 1,
            'payload_fee_amount' => 7.26,
            'net_amount' => 231.74,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
    }
}
