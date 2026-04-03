<?php

namespace App\Services;

use App\Contracts\PayloadGateway;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Str;
use RuntimeException;

class InvoicePaymentService
{
    public function __construct(
        private readonly PayloadGateway $gateway,
        private readonly FeeCalculationService $fees
    ) {
    }

    public function prepareForDelivery(Invoice $invoice): Invoice
    {
        $invoice->forceFill([
            'payment_token' => $invoice->payment_token ?: Str::random(48),
            'payment_token_expires_at' => now()->addDays(14),
            'status' => Invoice::STATUS_SENT,
            'sent_at' => now(),
        ])->save();

        return $invoice->fresh();
    }

    public function pay(Invoice $invoice, string $paymentChannel): Payment
    {
        if (! $invoice->company->processingAccount?->isVerified()) {
            throw new RuntimeException('The company must complete and verify its Payload processing account before this invoice can be paid.');
        }

        if (! $invoice->isPayable()) {
            throw new RuntimeException('This invoice is not payable anymore.');
        }

        $feeBreakdown = $this->fees->forAmount((float) $invoice->total_amount);
        $providerResult = $this->gateway->payInvoice($invoice, $paymentChannel, $feeBreakdown);

        $payment = $invoice->payments()->create([
            'company_id' => $invoice->company_id,
            'agent_id' => $invoice->agent_id,
            'kind' => Payment::KIND_INVOICE,
            'status' => $providerResult->status,
            'payment_channel' => $providerResult->paymentChannel,
            'external_id' => $providerResult->externalId,
            'gross_amount' => $feeBreakdown->grossAmount,
            'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
            'payload_fee_amount' => $feeBreakdown->payloadFeeAmount,
            'net_amount_to_receiver' => $feeBreakdown->netAmount,
            'metadata' => $providerResult->metadata,
            'processed_at' => now(),
        ]);

        $invoice->update([
            'status' => Invoice::STATUS_PAID,
            'payload_fee_amount' => $feeBreakdown->payloadFeeAmount,
            'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
            'net_amount' => $feeBreakdown->netAmount,
            'paid_at' => now(),
        ]);

        return $payment;
    }
}
