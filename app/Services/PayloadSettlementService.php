<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use App\Models\Payment;
use Illuminate\Support\Arr;
use RuntimeException;

class PayloadSettlementService
{
    public function __construct(private readonly PayloadApiService $payload) {}

    public function settle(Payment $payment): Payment
    {
        if ($payment->status !== Payment::STATUS_SUCCEEDED) {
            return $payment;
        }

        if (filled(Arr::get($payment->metadata ?? [], 'settlement.transfer_id'))) {
            return $payment;
        }

        $masterProcessingAccountId = (string) config('payload.master_processing_account_id');

        if (blank($masterProcessingAccountId)) {
            throw new RuntimeException('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID is missing. Configure the master Payload processing account before settling funds.');
        }

        $chargeProcessingAccountId = (string) Arr::get($payment->metadata ?? [], 'charge_processing_account_id');

        if (filled($chargeProcessingAccountId) && $chargeProcessingAccountId !== $masterProcessingAccountId) {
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
            throw new RuntimeException('The payment is missing the recipient processing account id required for settlement.');
        }

        $destinationPaymentMethodId = $this->resolveDestinationPaymentMethodId($recipientProcessingAccountId);
        $transferAmount = round((float) $payment->net_amount_to_receiver, 2);

        if ($transferAmount <= 0) {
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

            throw new RuntimeException($message ?: 'Payload could not settle funds to the processing account.');
        }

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
