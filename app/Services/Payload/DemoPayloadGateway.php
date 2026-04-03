<?php

namespace App\Services\Payload;

use App\Contracts\PayloadGateway;
use App\Data\FeeBreakdown;
use App\Data\PayloadPaymentResult;
use App\Data\PayloadProcessingAccountSession;
use App\Models\Bill;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class DemoPayloadGateway implements PayloadGateway
{
    public function beginProcessingAccountSetup(Model $accountable): PayloadProcessingAccountSession
    {
        return new PayloadProcessingAccountSession(
            payloadAccountId: 'acct_demo_'.Str::lower(Str::random(12)),
            status: 'pending_verification',
            onboardingUrl: '#payload-embedded-demo',
        );
    }

    public function syncProcessingAccount(Model $accountable, ?string $status = null): array
    {
        $nextStatus = $status ?: 'verified';

        return [
            'status' => $nextStatus,
            'verified_at' => $nextStatus === 'verified' ? now() : null,
            'details' => [
                'mode' => 'demo',
                'synced_at' => now()->toDateTimeString(),
                'accountable' => class_basename($accountable),
            ],
        ];
    }

    public function createPaymentMethod(Company $company, array $attributes): array
    {
        return [
            'provider_reference' => 'pm_demo_'.Str::lower(Str::random(10)),
            'brand' => $attributes['type'] === 'card' ? ($attributes['brand'] ?? 'Visa') : null,
            'bank_name' => $attributes['type'] === 'bank_account' ? ($attributes['bank_name'] ?? 'Demo Bank') : null,
            'last_four' => $attributes['last_four'],
            'metadata' => ['mode' => 'demo'],
        ];
    }

    public function updatePaymentMethod(PaymentMethod $paymentMethod, array $attributes): array
    {
        return [
            'label' => $attributes['label'],
            'brand' => $attributes['type'] === 'card' ? ($attributes['brand'] ?? $paymentMethod->brand) : null,
            'bank_name' => $attributes['type'] === 'bank_account' ? ($attributes['bank_name'] ?? $paymentMethod->bank_name) : null,
            'last_four' => $attributes['last_four'],
            'metadata' => array_merge($paymentMethod->metadata ?? [], ['updated_in_demo' => true]),
        ];
    }

    public function deletePaymentMethod(PaymentMethod $paymentMethod): void
    {
    }

    public function payInvoice(Invoice $invoice, string $paymentChannel, FeeBreakdown $fees): PayloadPaymentResult
    {
        return new PayloadPaymentResult(
            externalId: 'pay_demo_'.Str::lower(Str::random(12)),
            status: 'succeeded',
            paymentChannel: $paymentChannel,
            metadata: [
                'mode' => 'demo',
                'invoice_number' => $invoice->number,
                'fees' => [
                    'gross_amount' => $fees->grossAmount,
                    'platform_fee_amount' => $fees->platformFeeAmount,
                    'payload_fee_amount' => $fees->payloadFeeAmount,
                    'net_amount' => $fees->netAmount,
                ],
            ],
        );
    }

    public function payBill(Bill $bill, PaymentMethod $paymentMethod, FeeBreakdown $fees): PayloadPaymentResult
    {
        return new PayloadPaymentResult(
            externalId: 'pay_demo_'.Str::lower(Str::random(12)),
            status: 'succeeded',
            paymentChannel: $paymentMethod->type,
            metadata: [
                'mode' => 'demo',
                'bill_number' => $bill->number,
                'payment_method' => $paymentMethod->maskedLabel(),
                'fees' => [
                    'gross_amount' => $fees->grossAmount,
                    'platform_fee_amount' => $fees->platformFeeAmount,
                    'payload_fee_amount' => $fees->payloadFeeAmount,
                    'net_amount' => $fees->netAmount,
                ],
            ],
        );
    }
}
