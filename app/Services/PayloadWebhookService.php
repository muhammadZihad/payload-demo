<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProcessingAccount;
use App\Models\WebhookEvent;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayloadWebhookService
{
    public function __construct(
        private readonly PayloadApiService $payload,
        private readonly PayloadSettlementService $settlements,
    ) {}

    public function ingest(array $payload): WebhookEvent
    {
        $checksum = hash('sha256', json_encode($payload));

        $event = WebhookEvent::firstOrCreate(
            ['checksum' => $checksum],
            [
                'provider' => 'payload',
                'trigger' => (string) Arr::get($payload, 'trigger', 'unknown'),
                'triggered_object_id' => Arr::get($payload, 'triggered_on.id'),
                'triggered_object_type' => Arr::get($payload, 'triggered_on.object'),
                'triggered_value' => Arr::get($payload, 'triggered_on.value'),
                'payload' => $payload,
                'handling_status' => 'pending',
            ]
        );

        if ($event->handled_at) {
            return $event;
        }

        try {
            DB::transaction(function () use ($event) {
                $this->handle($event);

                $event->update([
                    'handling_status' => 'handled',
                    'handled_at' => now(),
                    'error_message' => null,
                ]);
            });
        } catch (\Throwable $exception) {
            $event->update([
                'handling_status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return $event;
    }

    private function handle(WebhookEvent $event): void
    {
        match ($event->trigger) {
            'processing_status' => $this->handleProcessingStatus($event),
            'payment', 'processed', 'authorized', 'decline', 'reject', 'void', 'refund', 'reversal' => $this->handleTransactionTrigger($event),
            default => null,
        };
    }

    private function handleProcessingStatus(WebhookEvent $event): void
    {
        $accountId = $event->triggered_object_id;

        if (blank($accountId)) {
            throw new RuntimeException('Payload webhook is missing a processing account id.');
        }

        $payloadAccount = $this->payload->getProcessingAccount($accountId);
        $localAccount = ProcessingAccount::query()->where('payload_account_id', $accountId)->first();

        if (! $localAccount) {
            return;
        }

        $status = match ((string) (Arr::get($payloadAccount, 'status') ?? 'incomplete')) {
            'active', 'approved', 'verified', 'complete' => ProcessingAccount::STATUS_VERIFIED,
            'pending', 'pending_review', 'in_review', 'submitted' => ProcessingAccount::STATUS_PENDING,
            'restricted', 'rejected', 'disabled' => ProcessingAccount::STATUS_RESTRICTED,
            default => ProcessingAccount::STATUS_INCOMPLETE,
        };

        $localAccount->update([
            'status' => $status,
            'verified_at' => $status === ProcessingAccount::STATUS_VERIFIED ? now() : null,
            'details' => array_merge($localAccount->details ?? [], [
                'last_webhook_sync' => now()->toIso8601String(),
                'payload_processing_account' => $payloadAccount,
            ]),
        ]);
    }

    private function handleTransactionTrigger(WebhookEvent $event): void
    {
        $transactionId = $event->triggered_object_id;

        if (blank($transactionId)) {
            throw new RuntimeException('Payload webhook is missing a transaction id.');
        }

        $transaction = $this->payload->getTransaction($transactionId);
        $type = (string) Arr::get($transaction, 'type', 'payment');

        if ($type === 'refund' || $event->trigger === 'refund') {
            $this->handleRefund($transaction);

            return;
        }

        $payment = Payment::query()->where('external_id', $transactionId)->first();

        if (! $payment) {
            return;
        }

        $payment->update([
            'status' => $this->mapTransactionStatus((string) Arr::get($transaction, 'status', 'processing')),
            'payment_channel' => Arr::get($transaction, 'source', $payment->payment_channel),
            'payload_fee_amount' => (float) Arr::get($transaction, 'fee', $payment->payload_fee_amount),
            'metadata' => array_merge($payment->metadata ?? [], [
                'payload_transaction' => $transaction,
                'last_webhook_trigger' => $event->trigger,
            ]),
            'processed_at' => Arr::get($transaction, 'processed_date') ? now() : $payment->processed_at,
        ]);

        $payment = $payment->fresh();

        if ($payment->status === Payment::STATUS_SUCCEEDED) {
            $payment = $this->settlements->settle($payment);
            $this->markPaymentableAsPaid($payment);
        } elseif ($payment->status === Payment::STATUS_FAILED) {
            $this->markPaymentableAsFailed($payment);
        }
    }

    private function handleRefund(array $transaction): void
    {
        $associatedPaymentId = collect(Arr::get($transaction, 'ledger', []))
            ->pluck('assoc_transaction_id')
            ->filter()
            ->first();

        if (! $associatedPaymentId) {
            return;
        }

        $payment = Payment::query()->where('external_id', $associatedPaymentId)->first();

        if (! $payment) {
            return;
        }

        $refunds = Arr::get($payment->metadata ?? [], 'payload_refunds', []);
        $refunds[Arr::get($transaction, 'id')] = [
            'id' => Arr::get($transaction, 'id'),
            'amount' => Arr::get($transaction, 'amount'),
            'status' => Arr::get($transaction, 'status'),
            'type' => Arr::get($transaction, 'type'),
            'created_at' => Arr::get($transaction, 'created_at'),
        ];

        $payment->update([
            'metadata' => array_merge($payment->metadata ?? [], [
                'payload_refunds' => $refunds,
            ]),
        ]);
    }

    private function mapTransactionStatus(string $status): string
    {
        return match ($status) {
            'processed' => Payment::STATUS_SUCCEEDED,
            'declined', 'rejected', 'voided' => Payment::STATUS_FAILED,
            default => Payment::STATUS_PENDING,
        };
    }

    private function markPaymentableAsPaid(Payment $payment): void
    {
        $paymentable = $payment->paymentable;

        if (! $paymentable || ! method_exists($paymentable, 'update')) {
            return;
        }

        if (! $paymentable instanceof Invoice) {
            return;
        }

        $paymentable->update([
            'status' => Invoice::STATUS_PAID,
            'payload_fee_amount' => $payment->payload_fee_amount,
            'platform_fee_amount' => $payment->platform_fee_amount,
            'net_amount' => $payment->net_amount_to_receiver,
            'paid_at' => $paymentable->paid_at ?? now(),
        ]);
    }

    private function markPaymentableAsFailed(Payment $payment): void
    {
        $paymentable = $payment->paymentable;

        if (! $paymentable || ! method_exists($paymentable, 'update')) {
            return;
        }

        if (! $paymentable instanceof Invoice) {
            return;
        }

        $paymentable->update([
            'status' => Invoice::STATUS_FAILED,
        ]);
    }
}
