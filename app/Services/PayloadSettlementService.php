<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use App\Models\Payment;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PayloadSettlementService
{
    public function __construct(private readonly PayloadApiService $payload) {}

    public function settle(Payment $payment): Payment
    {
        $context = [
            'payment_id' => $payment->id,
            'external_id' => $payment->external_id,
            'gross_amount' => $payment->gross_amount,
            'net_amount_to_receiver' => $payment->net_amount_to_receiver,
            'platform_fee_amount' => $payment->platform_fee_amount,
        ];

        Log::info('[Settlement:Step1] Starting settlement for payment', $context);

        // if ($payment->status !== Payment::STATUS_SUCCEEDED) {
        //     Log::info('[Settlement:Step1] Skipping settlement — payment is not in succeeded status', array_merge($context, [
        //         'payment_status' => $payment->status,
        //     ]));

        //     return $payment;
        // }

        if (filled(Arr::get($payment->metadata ?? [], 'settlement.transfer_id'))) {
            Log::info('[Settlement:Step1] Skipping settlement — already settled', array_merge($context, [
                'existing_transfer_id' => Arr::get($payment->metadata ?? [], 'settlement.transfer_id'),
            ]));

            return $payment;
        }

        $masterProcessingAccountId = (string) config('payload.master_processing_account_id');

        if (blank($masterProcessingAccountId)) {
            Log::error('[Settlement:Step1] BLOCKED — master processing account ID is not configured', $context);
            throw new RuntimeException('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID is missing. Configure the master Payload processing account before settling funds.');
        }

        $chargeProcessingAccountId = (string) Arr::get($payment->metadata ?? [], 'charge_processing_account_id');

        Log::info('[Settlement:Step2] Checking charge processing account matches master', array_merge($context, [
            'charge_processing_account_id' => $chargeProcessingAccountId,
            'master_processing_account_id' => $masterProcessingAccountId,
        ]));

        if (filled($chargeProcessingAccountId) && $chargeProcessingAccountId !== $masterProcessingAccountId) {
            Log::warning('[Settlement:Step2] Skipping settlement — charge was not on master processing account', array_merge($context, [
                'charge_processing_account_id' => $chargeProcessingAccountId,
                'master_processing_account_id' => $masterProcessingAccountId,
                'reason' => 'charge_not_on_master_processing_account',
            ]));

            $payment->update([
                'metadata' => array_merge($payment->metadata ?? [], [
                    'settlement' => [
                        'status' => 'skipped',
                        'reason' => 'charge_not_on_master_processing_account',
                        'charge_processing_account_id' => $chargeProcessingAccountId,
                        'master_processing_account_id' => $masterProcessingAccountId,
                    ],
                ]),
            ]);

            return $payment->fresh();
        }

        $recipientProcessingAccountId = (string) Arr::get($payment->metadata ?? [], 'recipient_processing_account_id');

        if (blank($recipientProcessingAccountId)) {
            Log::error('[Settlement:Step2] BLOCKED — recipient processing account ID missing from payment metadata', $context);
            throw new RuntimeException('The payment is missing the recipient processing account id required for settlement.');
        }

        Log::info('[Settlement:Step2] Charge account validated — resolving recipient payout method', array_merge($context, [
            'recipient_processing_account_id' => $recipientProcessingAccountId,
        ]));

        // Step 3: Resolve destination payout method
        $destinationPaymentMethodId = $this->resolveDestinationPaymentMethodId($recipientProcessingAccountId);
        $transferAmount = round((float) $payment->net_amount_to_receiver, 2);

        Log::info('[Settlement:Step3] Destination payout method resolved', array_merge($context, [
            'destination_payment_method_id' => $destinationPaymentMethodId,
            'transfer_amount' => $transferAmount,
            'recipient_processing_account_id' => $recipientProcessingAccountId,
        ]));

        if ($transferAmount <= 0) {
            Log::warning('[Settlement:Step3] Skipping settlement — net transfer amount is zero or negative', array_merge($context, [
                'transfer_amount' => $transferAmount,
                'reason' => 'non_positive_net_amount',
            ]));

            $payment->update([
                'metadata' => array_merge($payment->metadata ?? [], [
                    'settlement' => [
                        'status' => 'skipped',
                        'reason' => 'non_positive_net_amount',
                        'master_processing_account_id' => $masterProcessingAccountId,
                        'recipient_processing_account_id' => $recipientProcessingAccountId,
                    ],
                ]),
            ]);

            return $payment->fresh();
        }

        // Step 4: Submit credit transfer from master to recipient
        Log::info('[Settlement:Step4] Submitting credit transfer from master to recipient', array_merge($context, [
            'from_processing_account_id' => $masterProcessingAccountId,
            'to_processing_account_id' => $recipientProcessingAccountId,
            'destination_payment_method_id' => $destinationPaymentMethodId,
            'transfer_amount' => $transferAmount,
        ]));

        try {
            $transfer = $this->payload->createTransaction([
                'type' => 'credit',
                'amount' => $transferAmount,
                'processing_id' => $masterProcessingAccountId,
                'payment_method_id' => $destinationPaymentMethodId,
                'description' => 'Invoice settlement transfer',
            ]);
        } catch (PayloadApiException $exception) {
            $message = Arr::get($exception->details(), 'error_description')
                ?? Arr::get($exception->details(), 'message')
                ?? $exception->getMessage();

            Log::error('[Settlement:Step4] Credit transfer failed', array_merge($context, [
                'from_processing_account_id' => $masterProcessingAccountId,
                'to_processing_account_id' => $recipientProcessingAccountId,
                'transfer_amount' => $transferAmount,
                'error' => $message,
            ]));

            throw new RuntimeException($message ?: 'Payload could not settle funds to the processing account.');
        }

        Log::info('[Settlement:Step4] Credit transfer submitted to Payload', array_merge($context, [
            'transfer_id' => Arr::get($transfer, 'id'),
            'transfer_status' => Arr::get($transfer, 'status'),
            'transfer_amount' => $transferAmount,
            'from_processing_account_id' => $masterProcessingAccountId,
            'to_processing_account_id' => $recipientProcessingAccountId,
            'destination_payment_method_id' => $destinationPaymentMethodId,
        ]));

        // Step 5: Persist settlement metadata
        $payment->update([
            'metadata' => array_merge($payment->metadata ?? [], [
                'settlement' => [
                    'status' => (string) Arr::get($transfer, 'status', 'pending'),
                    'transfer_id' => (string) Arr::get($transfer, 'id'),
                    'amount' => $transferAmount,
                    'destination_payment_method_id' => $destinationPaymentMethodId,
                    'master_processing_account_id' => $masterProcessingAccountId,
                    'recipient_processing_account_id' => $recipientProcessingAccountId,
                    'payload_transfer' => $transfer,
                    'settled_at' => now()->toIso8601String(),
                ],
            ]),
        ]);

        Log::info('[Settlement:Step5] Settlement metadata saved — settlement complete', array_merge($context, [
            'transfer_id' => Arr::get($transfer, 'id'),
            'transfer_status' => Arr::get($transfer, 'status'),
            'transfer_amount' => $transferAmount,
            'settled_at' => now()->toIso8601String(),
        ]));

        return $payment->fresh();
    }

    private function resolveDestinationPaymentMethodId(string $recipientProcessingAccountId): string
    {
        $processingAccount = $this->payload->getProcessingAccount($recipientProcessingAccountId);
        $paymentMethods = collect(Arr::get($processingAccount, 'payment_methods', []));

        $destination = $paymentMethods
            ->filter(fn (array $method): bool => (string) Arr::get($method, 'status') === 'active')
            ->sortByDesc(fn (array $method): int => Arr::get($method, 'default_credit_method') ? 1 : 0)
            ->first(fn (array $method): bool => in_array((string) Arr::get($method, 'transfer_type'), ['receive-only', 'two-way'], true));

        if (! $destination) {
            throw new RuntimeException('The recipient processing account does not have an active payout method that can receive credits.');
        }

        return (string) Arr::get($destination, 'id');
    }
}
