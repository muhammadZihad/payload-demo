<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BillPaymentService
{
    public function __construct(
        private readonly PayloadApiService $payload,
        private readonly PayloadSettlementService $settlements,
        private readonly FeeCalculationService $fees,
    ) {}

    public function pay(Bill $bill, PaymentMethod $paymentMethod): Payment
    {
        $context = [
            'bill_id' => $bill->id,
            'bill_number' => $bill->number,
            'company_id' => $bill->company_id,
            'agent_id' => $bill->agent_id,
            'bill_amount' => $bill->amount,
            'payment_method_id' => $paymentMethod->id,
            'payment_method_type' => $paymentMethod->type,
        ];

        Log::info('[BillPayment:Step1] Starting bill payment — validating prerequisites', $context);

        $bill->loadMissing('agent.processingAccount');

        if (! $bill->agent->processingAccount?->isVerified()) {
            Log::warning('[BillPayment:Step1] BLOCKED — agent processing account is not verified', $context);
            throw new RuntimeException('The agent must complete and verify their Payload processing account before this bill can be paid.');
        }

        if (! $bill->isPayable()) {
            Log::warning('[BillPayment:Step1] BLOCKED — bill is not in a payable state', array_merge($context, [
                'bill_status' => $bill->status,
            ]));
            throw new RuntimeException('This bill is not payable anymore.');
        }

        if ($paymentMethod->company_id !== $bill->company_id) {
            Log::warning('[BillPayment:Step1] BLOCKED — payment method does not belong to this company', $context);
            throw new RuntimeException('The selected payment method does not belong to this company.');
        }

        if (blank($paymentMethod->provider_reference)) {
            Log::warning('[BillPayment:Step1] BLOCKED — payment method has no provider reference', $context);
            throw new RuntimeException('This payment method is not linked to a payment provider. Please add a valid payment method.');
        }

        $recipientProcessingAccountId = (string) ($bill->agent->processingAccount?->payload_account_id ?? '');

        if (blank($recipientProcessingAccountId)) {
            Log::error('[BillPayment:Step1] BLOCKED — agent has no Payload processing account ID', $context);
            throw new RuntimeException('The agent does not have a configured Payload processing account.');
        }

        Log::info('[BillPayment:Step1] Prerequisites passed — agent account verified', array_merge($context, [
            'recipient_processing_account_id' => $recipientProcessingAccountId,
        ]));

        // Step 2: Calculate fees and resolve charge account
        $feeBreakdown = $this->fees->forAmount((float) $bill->amount);
        $chargeProcessingAccountId = $this->masterProcessingAccountId();

        Log::info('[BillPayment:Step2] Fee breakdown calculated', array_merge($context, [
            'gross_amount' => $feeBreakdown->grossAmount,
            'platform_fee' => $feeBreakdown->platformFeeAmount,
            'payload_fee' => $feeBreakdown->payloadFeeAmount,
            'net_to_receiver' => $feeBreakdown->netAmount,
            'charge_processing_account_id' => $chargeProcessingAccountId,
            'recipient_processing_account_id' => $recipientProcessingAccountId,
        ]));

        // Step 3: Submit transaction to Payload using the stored payment method
        Log::info('[BillPayment:Step3] Submitting transaction to Payload', array_merge($context, [
            'charge_processing_account_id' => $chargeProcessingAccountId,
            'provider_reference' => $paymentMethod->provider_reference,
            'amount' => $feeBreakdown->grossAmount,
        ]));

        try {
            $transaction = $this->payload->createTransaction([
                'type' => 'payment',
                'amount' => $feeBreakdown->grossAmount,
                'processing_id' => $chargeProcessingAccountId,
                'payment_method_id' => $paymentMethod->provider_reference,
                'description' => "Bill {$bill->number}: {$bill->title}",
            ]);
        } catch (PayloadApiException $exception) {
            $message = Arr::get($exception->details(), 'error_description')
                ?? Arr::get($exception->details(), 'message')
                ?? $exception->getMessage();

            Log::error('[BillPayment:Step3] Payload transaction failed', array_merge($context, [
                'error' => $message,
            ]));

            throw new RuntimeException($message ?: 'Payload could not process the payment.');
        }

        $transactionStatus = (string) Arr::get($transaction, 'status', 'pending');
        $resolvedChargeProcessingAccountId = (string) Arr::get($transaction, 'processing_id', $chargeProcessingAccountId);

        Log::info('[BillPayment:Step3] Payload transaction response received', array_merge($context, [
            'transaction_id' => Arr::get($transaction, 'id'),
            'transaction_status' => $transactionStatus,
            'resolved_charge_processing_account_id' => $resolvedChargeProcessingAccountId,
            'payload_fee' => Arr::get($transaction, 'fee'),
        ]));

        // Step 4: Persist payment record
        $payment = $bill->payments()->create([
            'company_id' => $bill->company_id,
            'agent_id' => $bill->agent_id,
            'payment_method_id' => $paymentMethod->id,
            'kind' => Payment::KIND_BILL,
            'status' => $this->mapTransactionStatus($transactionStatus),
            'payment_channel' => (string) Arr::get($transaction, 'payment_method.type', $paymentMethod->type),
            'external_id' => (string) Arr::get($transaction, 'id'),
            'gross_amount' => $feeBreakdown->grossAmount,
            'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
            'payload_fee_amount' => (float) Arr::get($transaction, 'fee', $feeBreakdown->payloadFeeAmount),
            'net_amount_to_receiver' => $feeBreakdown->netAmount,
            'metadata' => [
                'payload_status' => $transactionStatus,
                'payload_status_reason' => Arr::get($transaction, 'status_reason'),
                'payload_transaction' => $transaction,
                'charge_processing_account_id' => $resolvedChargeProcessingAccountId,
                'recipient_processing_account_id' => $recipientProcessingAccountId,
            ],
            'processed_at' => Arr::has($transaction, 'processed_date') ? now() : null,
        ]);

        Log::info('[BillPayment:Step4] Payment record created', array_merge($context, [
            'payment_id' => $payment->id,
            'payment_status' => $payment->status,
            'external_id' => $payment->external_id,
            'gross_amount' => $payment->gross_amount,
            'platform_fee_amount' => $payment->platform_fee_amount,
            'payload_fee_amount' => $payment->payload_fee_amount,
            'net_amount_to_receiver' => $payment->net_amount_to_receiver,
        ]));

        // Step 5: Post-payment actions based on status
        if ($payment->status === Payment::STATUS_SUCCEEDED) {
            Log::info('[BillPayment:Step5] Payment succeeded — initiating settlement transfer', array_merge($context, [
                'payment_id' => $payment->id,
                'net_amount_to_receiver' => $payment->net_amount_to_receiver,
                'recipient_processing_account_id' => $recipientProcessingAccountId,
            ]));

            $payment = $this->settlements->settle($payment);

            $bill->update([
                'status' => Bill::STATUS_PAID,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
                'net_amount' => $feeBreakdown->netAmount,
                'paid_at' => now(),
            ]);

            Log::info('[BillPayment:Step5] Bill marked as paid', array_merge($context, [
                'payment_id' => $payment->id,
                'bill_status' => Bill::STATUS_PAID,
            ]));
        } elseif ($payment->status === Payment::STATUS_FAILED) {
            Log::warning('[BillPayment:Step5] Payment failed — marking bill as failed', array_merge($context, [
                'payment_id' => $payment->id,
                'transaction_status_reason' => Arr::get($transaction, 'status_reason'),
            ]));

            $bill->update([
                'status' => Bill::STATUS_FAILED,
            ]);

            $message = Arr::get($transaction, 'status_reason')
                ?? Arr::get($transaction, 'message')
                ?? 'The payment was not approved. Please review the payment details and try again.';

            throw new RuntimeException($message);
        } else {
            Log::info('[BillPayment:Step5] Payment is pending — awaiting webhook confirmation', array_merge($context, [
                'payment_id' => $payment->id,
                'payment_status' => $payment->status,
            ]));
        }

        return $payment;
    }

    private function mapTransactionStatus(string $status): string
    {
        return match ($status) {
            'processed', 'approved' => Payment::STATUS_SUCCEEDED,
            'authorized', 'pending', 'pending_review', 'in_review', 'submitted' => Payment::STATUS_PENDING,
            'declined', 'rejected', 'voided' => Payment::STATUS_FAILED,
            default => Payment::STATUS_PENDING,
        };
    }

    private function masterProcessingAccountId(): string
    {
        $processingAccountId = (string) config('payload.master_processing_account_id');

        if (blank($processingAccountId)) {
            throw new RuntimeException('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID is missing. Configure the master Payload processing account before accepting payments.');
        }

        return $processingAccountId;
    }
}
