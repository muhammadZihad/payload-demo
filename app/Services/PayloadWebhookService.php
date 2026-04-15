<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProcessingAccount;
use App\Models\WebhookEvent;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        $trigger = (string) Arr::get($payload, 'trigger', 'unknown');
        $objectId = Arr::get($payload, 'triggered_on.id');
        $objectType = Arr::get($payload, 'triggered_on.object');

        Log::info('[Webhook:Step1] Received Payload webhook', [
            'trigger' => $trigger,
            'triggered_object_id' => $objectId,
            'triggered_object_type' => $objectType,
            'triggered_value' => Arr::get($payload, 'triggered_on.value'),
            'checksum' => $checksum,
        ]);

        $event = WebhookEvent::firstOrCreate(
            ['checksum' => $checksum],
            [
                'provider' => 'payload',
                'trigger' => $trigger,
                'triggered_object_id' => $objectId,
                'triggered_object_type' => $objectType,
                'triggered_value' => Arr::get($payload, 'triggered_on.value'),
                'payload' => $payload,
                'handling_status' => 'pending',
            ]
        );

        if ($event->handled_at) {
            Log::info('[Webhook:Step1] Duplicate webhook — already handled, skipping', [
                'event_id' => $event->id,
                'trigger' => $trigger,
                'triggered_object_id' => $objectId,
                'handled_at' => $event->handled_at,
            ]);

            return $event;
        }

        Log::info('[Webhook:Step2] Processing webhook event', [
            'event_id' => $event->id,
            'trigger' => $trigger,
            'triggered_object_id' => $objectId,
        ]);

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
            Log::error('[Webhook:Step2] Webhook handling failed', [
                'event_id' => $event->id,
                'trigger' => $trigger,
                'triggered_object_id' => $objectId,
                'error' => $exception->getMessage(),
            ]);

            $event->update([
                'handling_status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        Log::info('[Webhook:Step2] Webhook event handled successfully', [
            'event_id' => $event->id,
            'trigger' => $trigger,
            'triggered_object_id' => $objectId,
        ]);

        return $event;
    }

    private function handle(WebhookEvent $event): void
    {
        Log::info('[Webhook:Step3] Dispatching event to handler', [
            'event_id' => $event->id,
            'trigger' => $event->trigger,
            'triggered_object_id' => $event->triggered_object_id,
        ]);

        match ($event->trigger) {
            'processing_status' => $this->handleProcessingStatus($event),
            'payment', 'processed', 'authorized', 'decline', 'reject', 'void', 'refund', 'reversal' => $this->handleTransactionTrigger($event),
            default => Log::info('[Webhook:Step3] No handler for trigger — ignoring', [
                'event_id' => $event->id,
                'trigger' => $event->trigger,
            ]),
        };
    }

    private function handleProcessingStatus(WebhookEvent $event): void
    {
        $accountId = $event->triggered_object_id;

        Log::info('[Webhook:Step4/ProcessingStatus] Handling processing account status update', [
            'event_id' => $event->id,
            'payload_account_id' => $accountId,
        ]);

        if (blank($accountId)) {
            Log::error('[Webhook:Step4/ProcessingStatus] Missing processing account ID in webhook', [
                'event_id' => $event->id,
            ]);
            throw new RuntimeException('Payload webhook is missing a processing account id.');
        }

        $payloadAccount = $this->payload->getProcessingAccount($accountId);
        $localAccount = ProcessingAccount::query()->where('payload_account_id', $accountId)->first();

        if (! $localAccount) {
            Log::info('[Webhook:Step4/ProcessingStatus] No local processing account found — skipping', [
                'event_id' => $event->id,
                'payload_account_id' => $accountId,
            ]);

            return;
        }

        $rawStatus = (string) (Arr::get($payloadAccount, 'status') ?? 'incomplete');
        $status = match ($rawStatus) {
            'active', 'approved', 'verified', 'complete' => ProcessingAccount::STATUS_VERIFIED,
            'pending', 'pending_review', 'in_review', 'submitted' => ProcessingAccount::STATUS_PENDING,
            'restricted', 'rejected', 'disabled' => ProcessingAccount::STATUS_RESTRICTED,
            default => ProcessingAccount::STATUS_INCOMPLETE,
        };

        Log::info('[Webhook:Step4/ProcessingStatus] Updating local processing account status', [
            'event_id' => $event->id,
            'payload_account_id' => $accountId,
            'local_account_id' => $localAccount->id,
            'raw_payload_status' => $rawStatus,
            'mapped_status' => $status,
        ]);

        $localAccount->update([
            'status' => $status,
            'verified_at' => $status === ProcessingAccount::STATUS_VERIFIED ? now() : null,
            'details' => array_merge($localAccount->details ?? [], [
                'last_webhook_sync' => now()->toIso8601String(),
                'payload_processing_account' => $payloadAccount,
            ]),
        ]);

        Log::info('[Webhook:Step4/ProcessingStatus] Processing account status updated', [
            'event_id' => $event->id,
            'payload_account_id' => $accountId,
            'local_account_id' => $localAccount->id,
            'new_status' => $status,
        ]);
    }

    private function handleTransactionTrigger(WebhookEvent $event): void
    {
        $transactionId = $event->triggered_object_id;

        Log::info('[Webhook:Step4/Transaction] Handling transaction trigger', [
            'event_id' => $event->id,
            'trigger' => $event->trigger,
            'transaction_id' => $transactionId,
        ]);

        if (blank($transactionId)) {
            Log::error('[Webhook:Step4/Transaction] Missing transaction ID in webhook', [
                'event_id' => $event->id,
                'trigger' => $event->trigger,
            ]);
            throw new RuntimeException('Payload webhook is missing a transaction id.');
        }

        $transaction = $this->payload->getTransaction($transactionId);
        $type = (string) Arr::get($transaction, 'type', 'payment');
        $transactionStatus = (string) Arr::get($transaction, 'status', 'processing');

        Log::info('[Webhook:Step4/Transaction] Transaction fetched from Payload', [
            'event_id' => $event->id,
            'transaction_id' => $transactionId,
            'type' => $type,
            'status' => $transactionStatus,
            'amount' => Arr::get($transaction, 'amount'),
            'fee' => Arr::get($transaction, 'fee'),
            'processing_id' => Arr::get($transaction, 'processing_id'),
        ]);

        if ($type === 'refund' || $event->trigger === 'refund') {
            Log::info('[Webhook:Step4/Transaction] Routing to refund handler', [
                'event_id' => $event->id,
                'transaction_id' => $transactionId,
                'type' => $type,
            ]);
            $this->handleRefund($transaction);

            return;
        }

        if ($type === 'credit') {
            Log::info('[Webhook:Step4/Transaction] Routing to settlement transfer handler', [
                'event_id' => $event->id,
                'transaction_id' => $transactionId,
                'type' => $type,
                'status' => $transactionStatus,
            ]);
            $this->handleSettlementTransfer($transaction, $event);

            return;
        }

        $payment = Payment::query()->where('external_id', $transactionId)->first();

        if (! $payment) {
            Log::info('[Webhook:Step4/Transaction] No local payment found for transaction — skipping', [
                'event_id' => $event->id,
                'transaction_id' => $transactionId,
            ]);

            return;
        }

        if ($event->trigger === 'authorized' && $type === 'payment') {
            Log::info('[Webhook:Step5/Transaction] Authorized card transaction — submitting capture', [
                'event_id' => $event->id,
                'payment_id' => $payment->id,
                'transaction_id' => $transactionId,
            ]);

            try {
                $this->payload->captureTransaction($transactionId);

                Log::info('[Webhook:Step5/Transaction] Capture submitted — awaiting processed webhook', [
                    'event_id' => $event->id,
                    'payment_id' => $payment->id,
                    'transaction_id' => $transactionId,
                ]);
            } catch (\Throwable $exception) {
                Log::error('[Webhook:Step5/Transaction] Capture failed', [
                    'event_id' => $event->id,
                    'payment_id' => $payment->id,
                    'transaction_id' => $transactionId,
                    'error' => $exception->getMessage(),
                ]);

                throw $exception;
            }

            return;
        }

        $previousStatus = $payment->status;
        $newStatus = $this->mapTransactionStatus($transactionStatus);

        Log::info('[Webhook:Step5/Transaction] Updating payment record from webhook', [
            'event_id' => $event->id,
            'payment_id' => $payment->id,
            'transaction_id' => $transactionId,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'trigger' => $event->trigger,
            'payload_fee' => Arr::get($transaction, 'fee'),
        ]);

        $payment->update([
            'status' => $newStatus,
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
            Log::info('[Webhook:Step6/Transaction] Payment succeeded — initiating settlement', [
                'event_id' => $event->id,
                'payment_id' => $payment->id,
                'net_amount_to_receiver' => $payment->net_amount_to_receiver,
            ]);

            $payment = $this->settlements->settle($payment);
            $this->markPaymentableAsPaid($payment);
        } elseif ($payment->status === Payment::STATUS_FAILED) {
            Log::warning('[Webhook:Step6/Transaction] Payment failed — marking paymentable as failed', [
                'event_id' => $event->id,
                'payment_id' => $payment->id,
                'transaction_status' => $transactionStatus,
            ]);

            $this->markPaymentableAsFailed($payment);
        } else {
            Log::info('[Webhook:Step6/Transaction] Payment still pending — no further action', [
                'event_id' => $event->id,
                'payment_id' => $payment->id,
                'payment_status' => $payment->status,
            ]);
        }
    }

    private function handleSettlementTransfer(array $transaction, WebhookEvent $event): void
    {
        $transferId = (string) Arr::get($transaction, 'id');
        $transferStatus = (string) Arr::get($transaction, 'status', 'unknown');

        Log::info('[Webhook:Step5/SettlementTransfer] Processing settlement transfer update', [
            'event_id' => $event->id,
            'transfer_id' => $transferId,
            'transfer_status' => $transferStatus,
            'amount' => Arr::get($transaction, 'amount'),
            'processing_id' => Arr::get($transaction, 'processing_id'),
        ]);

        $payment = Payment::query()
            ->whereJsonContains('metadata->settlement->transfer_id', $transferId)
            ->first();

        if (! $payment) {
            Log::info('[Webhook:Step5/SettlementTransfer] No local payment found for transfer ID — skipping', [
                'event_id' => $event->id,
                'transfer_id' => $transferId,
            ]);

            return;
        }

        Log::info('[Webhook:Step5/SettlementTransfer] Matching payment found — updating settlement status', [
            'event_id' => $event->id,
            'payment_id' => $payment->id,
            'transfer_id' => $transferId,
            'previous_settlement_status' => Arr::get($payment->metadata ?? [], 'settlement.status'),
            'new_settlement_status' => $transferStatus,
        ]);

        $payment->update([
            'metadata' => array_merge($payment->metadata ?? [], [
                'settlement' => array_merge($payment->metadata['settlement'] ?? [], [
                    'status' => $transferStatus,
                    'last_webhook_trigger' => $event->trigger,
                    'payload_transfer' => $transaction,
                    'last_updated_at' => now()->toIso8601String(),
                ]),
            ]),
        ]);

        Log::info('[Webhook:Step5/SettlementTransfer] Settlement transfer status updated', [
            'event_id' => $event->id,
            'payment_id' => $payment->id,
            'transfer_id' => $transferId,
            'settlement_status' => $transferStatus,
        ]);
    }

    private function handleRefund(array $transaction): void
    {
        $refundId = (string) Arr::get($transaction, 'id');

        Log::info('[Webhook:Step5/Refund] Processing refund transaction', [
            'refund_id' => $refundId,
            'refund_status' => Arr::get($transaction, 'status'),
            'refund_amount' => Arr::get($transaction, 'amount'),
        ]);

        $associatedPaymentId = collect(Arr::get($transaction, 'ledger', []))
            ->pluck('assoc_transaction_id')
            ->filter()
            ->first();

        if (! $associatedPaymentId) {
            Log::info('[Webhook:Step5/Refund] No associated original transaction ID found in ledger — skipping', [
                'refund_id' => $refundId,
            ]);

            return;
        }

        $payment = Payment::query()->where('external_id', $associatedPaymentId)->first();

        if (! $payment) {
            Log::info('[Webhook:Step5/Refund] No local payment found for original transaction — skipping', [
                'refund_id' => $refundId,
                'original_transaction_id' => $associatedPaymentId,
            ]);

            return;
        }

        Log::info('[Webhook:Step5/Refund] Attaching refund record to payment', [
            'refund_id' => $refundId,
            'payment_id' => $payment->id,
            'original_transaction_id' => $associatedPaymentId,
            'refund_amount' => Arr::get($transaction, 'amount'),
            'refund_status' => Arr::get($transaction, 'status'),
        ]);

        $refunds = Arr::get($payment->metadata ?? [], 'payload_refunds', []);
        $refunds[$refundId] = [
            'id' => $refundId,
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

        Log::info('[Webhook:Step5/Refund] Refund recorded on payment', [
            'refund_id' => $refundId,
            'payment_id' => $payment->id,
            'total_refunds_recorded' => count($refunds),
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
            Log::info('[Webhook:Step7] No paymentable found — skipping paid status update', [
                'payment_id' => $payment->id,
            ]);

            return;
        }

        if ($paymentable instanceof Invoice) {
            Log::info('[Webhook:Step7] Marking invoice as paid', [
                'payment_id' => $payment->id,
                'invoice_id' => $paymentable->id,
                'invoice_number' => $paymentable->number,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $payment->platform_fee_amount,
                'net_amount_to_receiver' => $payment->net_amount_to_receiver,
            ]);

            $paymentable->update([
                'status' => Invoice::STATUS_PAID,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $payment->platform_fee_amount,
                'net_amount' => $payment->net_amount_to_receiver,
                'paid_at' => $paymentable->paid_at ?? now(),
            ]);

            Log::info('[Webhook:Step7] Invoice marked as paid', [
                'payment_id' => $payment->id,
                'invoice_id' => $paymentable->id,
                'invoice_status' => Invoice::STATUS_PAID,
            ]);

            return;
        }

        if ($paymentable instanceof Bill) {
            Log::info('[Webhook:Step7] Marking bill as paid', [
                'payment_id' => $payment->id,
                'bill_id' => $paymentable->id,
                'bill_number' => $paymentable->number,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $payment->platform_fee_amount,
                'net_amount_to_receiver' => $payment->net_amount_to_receiver,
            ]);

            $paymentable->update([
                'status' => Bill::STATUS_PAID,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $payment->platform_fee_amount,
                'net_amount' => $payment->net_amount_to_receiver,
                'paid_at' => $paymentable->paid_at ?? now(),
            ]);

            Log::info('[Webhook:Step7] Bill marked as paid', [
                'payment_id' => $payment->id,
                'bill_id' => $paymentable->id,
                'bill_status' => Bill::STATUS_PAID,
            ]);

            return;
        }

        Log::info('[Webhook:Step7] Paymentable is not an invoice or bill — skipping paid status update', [
            'payment_id' => $payment->id,
            'paymentable_type' => get_class($paymentable),
        ]);
    }

    private function markPaymentableAsFailed(Payment $payment): void
    {
        $paymentable = $payment->paymentable;

        if (! $paymentable || ! method_exists($paymentable, 'update')) {
            Log::info('[Webhook:Step7] No paymentable found — skipping failed status update', [
                'payment_id' => $payment->id,
            ]);

            return;
        }

        if ($paymentable instanceof Invoice) {
            Log::warning('[Webhook:Step7] Marking invoice as failed', [
                'payment_id' => $payment->id,
                'invoice_id' => $paymentable->id,
                'invoice_number' => $paymentable->number,
            ]);

            $paymentable->update([
                'status' => Invoice::STATUS_FAILED,
            ]);

            Log::warning('[Webhook:Step7] Invoice marked as failed', [
                'payment_id' => $payment->id,
                'invoice_id' => $paymentable->id,
                'invoice_status' => Invoice::STATUS_FAILED,
            ]);

            return;
        }

        if ($paymentable instanceof Bill) {
            Log::warning('[Webhook:Step7] Marking bill as failed', [
                'payment_id' => $payment->id,
                'bill_id' => $paymentable->id,
                'bill_number' => $paymentable->number,
            ]);

            $paymentable->update([
                'status' => Bill::STATUS_FAILED,
            ]);

            Log::warning('[Webhook:Step7] Bill marked as failed', [
                'payment_id' => $payment->id,
                'bill_id' => $paymentable->id,
                'bill_status' => Bill::STATUS_FAILED,
            ]);

            return;
        }

        Log::info('[Webhook:Step7] Paymentable is not an invoice or bill — skipping failed status update', [
            'payment_id' => $payment->id,
            'paymentable_type' => get_class($paymentable),
        ]);
    }
}
