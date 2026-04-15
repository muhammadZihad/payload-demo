<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use RuntimeException;

// PlaidService dependency removed — ACH payments now go through Payload.js secure fields,
// which return a pl_transaction_id just like card payments.
// use App\Services\PlaidService;
// use Payload\PaymentMethod as PayloadPaymentMethod;

class PublicInvoicePaymentService
{
    public function __construct(
        private readonly PayloadApiService $payload,
        // private readonly PlaidService $plaid,  // Plaid removed — ACH uses Payload.js directly
        private readonly FeeCalculationService $fees,
        private readonly PayloadSettlementService $settlements,
    ) {
    }

    public function pay(Invoice $invoice, array $paymentDetails): Payment
    {
        $context = [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->number,
            'company_id' => $invoice->company_id,
            'total_amount' => $invoice->total_amount,
            'payment_channel' => $paymentDetails['payment_channel'] ?? 'unknown',
        ];

        Log::info('[Payment:Step1] Starting invoice payment — validating prerequisites', $context);

        $invoice->loadMissing('company.processingAccount');

        if (! $invoice->company->processingAccount?->isVerified()) {
            Log::warning('[Payment:Step1] BLOCKED — company processing account is not verified', $context);
            throw new RuntimeException('The company must complete and verify its Payload processing account before this invoice can be paid.');
        }

        if (! $invoice->isPayable()) {
            Log::warning('[Payment:Step1] BLOCKED — invoice is not in a payable state', array_merge($context, [
                'invoice_status' => $invoice->status,
            ]));
            throw new RuntimeException('This invoice is not payable anymore.');
        }

        $recipientProcessingAccountId = $invoice->company->processingAccount?->payload_account_id;

        if (blank($recipientProcessingAccountId)) {
            Log::warning('[Payment:Step1] BLOCKED — company has no live Payload processing account', $context);
            throw new RuntimeException('This company does not have a live Payload processing account yet.');
        }

        Log::info('[Payment:Step1] Prerequisites passed — processing account verified', array_merge($context, [
            'recipient_processing_account_id' => $recipientProcessingAccountId,
        ]));

        // Step 2: Calculate fees
        $feeBreakdown = $this->fees->forAmount((float) $invoice->total_amount);
        $chargeProcessingAccountId = $this->masterProcessingAccountId();

        Log::info('[Payment:Step2] Fee breakdown calculated — charging master processing account', array_merge($context, [
            'gross_amount' => $feeBreakdown->grossAmount,
            'platform_fee' => $feeBreakdown->platformFeeAmount,
            'payload_fee' => $feeBreakdown->payloadFeeAmount,
            'net_to_receiver' => $feeBreakdown->netAmount,
            'charge_processing_account_id' => $chargeProcessingAccountId,
            'recipient_processing_account_id' => $recipientProcessingAccountId,
        ]));

        // Step 3: Submit transaction to Payload
        Log::info('[Payment:Step3] Submitting transaction to Payload', array_merge($context, [
            'charge_processing_account_id' => $chargeProcessingAccountId,
            'amount' => $feeBreakdown->grossAmount,
        ]));

        try {
            $transaction = $this->resolveTransaction($invoice, $paymentDetails, $chargeProcessingAccountId);
        } catch (PayloadApiException $exception) {
            Log::error('[Payment:Step3] Payload transaction failed', array_merge($context, [
                'error' => $this->payloadErrorMessage($exception),
            ]));
            throw new RuntimeException($this->payloadErrorMessage($exception));
        }

        $resolvedChargeProcessingAccountId = (string) Arr::get($transaction, 'processing_id', $chargeProcessingAccountId);
        $transactionStatus = (string) Arr::get($transaction, 'status', 'pending');

        Log::info('[Payment:Step3] Payload transaction response received', array_merge($context, [
            'transaction_id' => Arr::get($transaction, 'id'),
            'transaction_status' => $transactionStatus,
            'resolved_charge_processing_account_id' => $resolvedChargeProcessingAccountId,
            'payload_fee' => Arr::get($transaction, 'fee'),
        ]));

        // Step 4: Persist payment record
        $payment = $invoice->payments()->create([
            'company_id' => $invoice->company_id,
            'agent_id' => $invoice->agent_id,
            'kind' => Payment::KIND_INVOICE,
            'status' => $this->mapTransactionStatus($transactionStatus),
            'payment_channel' => (string) Arr::get($transaction, 'payment_method.type', $paymentDetails['payment_channel']),
            'external_id' => (string) Arr::get($transaction, 'id'),
            'gross_amount' => $feeBreakdown->grossAmount,
            'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
            'payload_fee_amount' => (float) Arr::get($transaction, 'fee', $feeBreakdown->payloadFeeAmount),
            'net_amount_to_receiver' => $feeBreakdown->netAmount,
            'metadata' => [
                'payer_email' => Arr::get($paymentDetails, 'payer_email'),
                'account_holder_name' => $paymentDetails['account_holder_name'],
                'payload_status' => $transactionStatus,
                'payload_status_reason' => Arr::get($transaction, 'status_reason'),
                'payload_transaction' => $transaction,
                'payment_summary' => $this->paymentSummary($transaction, $paymentDetails),
                'charge_processing_account_id' => $resolvedChargeProcessingAccountId,
                'recipient_processing_account_id' => $recipientProcessingAccountId,
            ],
            'processed_at' => Arr::has($transaction, 'processed_date') ? now() : null,
        ]);

        Log::info('[Payment:Step4] Payment record created', array_merge($context, [
            'payment_id' => $payment->id,
            'payment_status' => $payment->status,
            'external_id' => $payment->external_id,
            'gross_amount' => $payment->gross_amount,
            'platform_fee_amount' => $payment->platform_fee_amount,
            'payload_fee_amount' => $payment->payload_fee_amount,
            'net_amount_to_receiver' => $payment->net_amount_to_receiver,
        ]));

        // Step 5: Post-payment actions based on status
        if ($payment->status === Payment::STATUS_SUCCEEDED || $transactionStatus === 'authorized') {
            Log::info('[Payment:Step5] Payment succeeded — initiating settlement transfer', array_merge($context, [
                'payment_id' => $payment->id,
                'net_amount_to_receiver' => $payment->net_amount_to_receiver,
                'recipient_processing_account_id' => $recipientProcessingAccountId,
            ]));

            $payment = $this->settlements->settle($payment);

            $invoice->update([
                'status' => Invoice::STATUS_PAID,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
                'net_amount' => $feeBreakdown->netAmount,
                'paid_at' => now(),
            ]);

            Log::info('[Payment:Step5] Invoice marked as paid', array_merge($context, [
                'payment_id' => $payment->id,
                'invoice_status' => Invoice::STATUS_PAID,
            ]));
        } elseif ($payment->status === Payment::STATUS_FAILED) {
            Log::warning('[Payment:Step5] Payment failed — marking invoice as failed', array_merge($context, [
                'payment_id' => $payment->id,
                'transaction_status_reason' => Arr::get($transaction, 'status_reason'),
            ]));

            $invoice->update([
                'status' => Invoice::STATUS_FAILED,
            ]);

            throw new RuntimeException($this->transactionFailureMessage($transaction));
        } else {
            Log::info('[Payment:Step5] Payment is pending — awaiting webhook confirmation', array_merge($context, [
                'payment_id' => $payment->id,
                'payment_status' => $payment->status,
            ]));
        }

        return $payment;
    }

    public function createCardClientToken(Invoice $invoice): string
    {
        $invoice->loadMissing('company.processingAccount');

        if (! $invoice->company->processingAccount?->isVerified()) {
            throw new RuntimeException('Payment is blocked until the company completes and verifies its processing account.');
        }

        if (! $invoice->isPayable()) {
            throw new RuntimeException('This payment link is no longer active.');
        }

        if (blank($invoice->company->processingAccount?->payload_account_id)) {
            throw new RuntimeException('This company does not have a live Payload processing account yet.');
        }

        return $this->payload->createClientToken([
            'payment_form' => [
                'payment' => [
                    'amount' => (float) $invoice->total_amount,
                    'description' => "Invoice {$invoice->number}: {$invoice->title}",
                    'processing_id' => $this->masterProcessingAccountId(),
                ],
            ],
        ]);
    }

    private function buildTransactionPayload(Invoice $invoice, array $paymentDetails, string $processingAccountId): array
    {
        return [
            'amount' => (float) $invoice->total_amount,
            'type' => 'payment',
            'processing_id' => $processingAccountId,
            'description' => "Invoice {$invoice->number}: {$invoice->title}",
            'payment_method' => $this->buildPaymentMethod($paymentDetails),
        ];
    }

    private function resolveTransaction(Invoice $invoice, array $paymentDetails, string $processingAccountId): array
    {
        // Both card and bank_account channels return a pl_transaction_id from Payload.js.
        // If present, retrieve the already-created transaction from Payload instead of creating a new one.
        if (filled($paymentDetails['pl_transaction_id'] ?? null)) {
            return $this->payload->getTransaction($paymentDetails['pl_transaction_id']);
        }

        return $this->payload->createTransaction(
            $this->buildTransactionPayload($invoice, $paymentDetails, $processingAccountId)
        );
    }

    private function buildPaymentMethod(array $paymentDetails): mixed
    {
        // Plaid-based ACH path is commented out — Payload.js secure fields handle ACH directly.
        // This method is only reached if pl_transaction_id is absent (legacy / non-Payload.js flow).

        /*
        if ($paymentDetails['payment_channel'] === 'bank_account') {
            $bankAccount = $this->resolvePlaidBankAccount($paymentDetails);

            return new \Payload\PaymentMethod([
                'type' => 'bank_account',
                'bank_account' => [
                    'account_number' => $bankAccount['account_number'],
                    'routing_number' => $bankAccount['routing_number'],
                    'account_type' => $bankAccount['account_type'],
                ],
                'account_holder' => $paymentDetails['account_holder_name'],
            ]);
        }
        */

        return new \Payload\PaymentMethod([
            'type' => 'card',
            'card' => [
                'card_number' => $paymentDetails['card_number'],
                'expiry' => $paymentDetails['card_expiry'],
                'card_code' => $paymentDetails['card_cvc'],
            ],
            'billing_address' => [
                'postal_code' => $paymentDetails['billing_postal_code'],
            ],
        ]);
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

    private function paymentSummary(array $transaction, array $paymentDetails): array
    {
        $paymentMethod = Arr::get($transaction, 'payment_method', []);
        $channel = $paymentDetails['payment_channel'] ?? 'card';

        if ($channel === 'bank_account') {
            return [
                'type' => 'bank_account',
                'last_four' => Arr::get($paymentMethod, 'bank_account.last_four'),
                'account_type' => Arr::get($paymentMethod, 'bank_account.account_type'),
                // Plaid-specific fields commented out:
                // 'institution_name' => Arr::get($paymentDetails, 'plaid_institution_name'),
                // 'account_name' => Arr::get($paymentDetails, 'plaid_account_name'),
            ];
        }

        return [
            'type' => 'card',
            'brand' => Arr::get($paymentMethod, 'card.brand'),
            'last_four' => Arr::get($paymentMethod, 'card.last_four')
                ?? substr((string) ($paymentDetails['card_number'] ?? ''), -4),
        ];
    }

    private function payloadErrorMessage(PayloadApiException $exception): string
    {
        return Arr::get($exception->details(), 'error_description')
            ?? Arr::get($exception->details(), 'message')
            ?? $exception->getMessage();
    }

    private function transactionFailureMessage(array $transaction): string
    {
        return Arr::get($transaction, 'status_reason')
            ?? Arr::get($transaction, 'message')
            ?? 'The payment was not approved. Please review the payment details and try again.';
    }

    /*
     * Plaid bank account resolution commented out.
     * ACH now goes through Payload.js secure fields which return a pl_transaction_id directly.
     * To re-enable Plaid: uncomment this method, restore the PlaidService dependency in the
     * constructor, and update buildPaymentMethod() to call it for bank_account channel.
     *
     * private function resolvePlaidBankAccount(array $paymentDetails): array
     * {
     *     try {
     *         $exchange = $this->plaid->exchangePublicToken($paymentDetails['plaid_public_token']);
     *         $auth = $this->plaid->getAuth((string) Arr::get($exchange, 'access_token'), $paymentDetails['plaid_account_id']);
     *     } catch (\Throwable $exception) {
     *         throw new RuntimeException('Plaid could not verify the selected bank account. Please reconnect your bank and try again.', 0, $exception);
     *     }
     *
     *     $achAccount = collect(Arr::get($auth, 'numbers.ach', []))
     *         ->firstWhere('account_id', $paymentDetails['plaid_account_id']);
     *
     *     if (! $achAccount) {
     *         throw new RuntimeException('Plaid did not return ACH details for the selected bank account.');
     *     }
     *
     *     $account = collect(Arr::get($auth, 'accounts', []))
     *         ->firstWhere('account_id', $paymentDetails['plaid_account_id']);
     *
     *     return [
     *         'account_number' => (string) Arr::get($achAccount, 'account'),
     *         'routing_number' => (string) Arr::get($achAccount, 'routing'),
     *         'account_type' => $this->mapPlaidAccountType((string) Arr::get($account, 'subtype', 'checking')),
     *     ];
     * }
     *
     * private function mapPlaidAccountType(string $subtype): string
     * {
     *     return $subtype === 'savings' ? 'savings' : 'checking';
     * }
     */

    private function masterProcessingAccountId(): string
    {
        $processingAccountId = (string) config('payload.master_processing_account_id');

        if (blank($processingAccountId)) {
            throw new RuntimeException('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID is missing. Configure the master Payload processing account before accepting payments.');
        }

        return $processingAccountId;
    }
}
