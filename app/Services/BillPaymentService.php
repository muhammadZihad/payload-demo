<?php

namespace App\Services;

use App\Contracts\PayloadGateway;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentMethod;
use RuntimeException;

class BillPaymentService
{
    public function __construct(
        private readonly PayloadGateway $gateway,
        private readonly FeeCalculationService $fees
    ) {
    }

    public function pay(Bill $bill, PaymentMethod $paymentMethod): Payment
    {
        if (! $bill->agent->processingAccount?->isVerified()) {
            throw new RuntimeException('The agent must complete and verify their Payload processing account before this bill can be paid.');
        }

        if (! $bill->isPayable()) {
            throw new RuntimeException('This bill is not payable anymore.');
        }

        if ($paymentMethod->company_id !== $bill->company_id) {
            throw new RuntimeException('The selected payment method does not belong to this company.');
        }

        $feeBreakdown = $this->fees->forAmount((float) $bill->amount);
        $providerResult = $this->gateway->payBill($bill, $paymentMethod, $feeBreakdown);

        $payment = $bill->payments()->create([
            'company_id' => $bill->company_id,
            'agent_id' => $bill->agent_id,
            'payment_method_id' => $paymentMethod->id,
            'kind' => Payment::KIND_BILL,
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

        $bill->update([
            'status' => Bill::STATUS_PAID,
            'payload_fee_amount' => $feeBreakdown->payloadFeeAmount,
            'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
            'net_amount' => $feeBreakdown->netAmount,
            'paid_at' => now(),
        ]);

        return $payment;
    }
}
