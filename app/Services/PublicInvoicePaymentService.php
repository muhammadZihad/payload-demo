<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Arr;
use Payload\PaymentMethod as PayloadPaymentMethod;
use RuntimeException;

class PublicInvoicePaymentService
{
    public function __construct(
        private readonly PayloadApiService $payload,
        private readonly PlaidService $plaid,
        private readonly FeeCalculationService $fees,
        private readonly PayloadSettlementService $settlements,
    ) {
    }

    public function pay(Invoice $invoice, array $paymentDetails): Payment
    {
        $invoice->loadMissing('company.processingAccount');

        if (! $invoice->company->processingAccount?->isVerified()) {
            throw new RuntimeException('The company must complete and verify its Payload processing account before this invoice can be paid.');
        }

        if (! $invoice->isPayable()) {
            throw new RuntimeException('This invoice is not payable anymore.');
        }

        $recipientProcessingAccountId = $invoice->company->processingAccount?->payload_account_id;

        if (blank($recipientProcessingAccountId)) {
            throw new RuntimeException('This company does not have a live Payload processing account yet.');
        }

        $feeBreakdown = $this->fees->forAmount((float) $invoice->total_amount);
        $chargeProcessingAccountId = $this->masterProcessingAccountId();

        try {
            $transaction = $this->resolveTransaction($invoice, $paymentDetails, $chargeProcessingAccountId);
        } catch (PayloadApiException $exception) {
            throw new RuntimeException($this->payloadErrorMessage($exception));
        }

        $resolvedChargeProcessingAccountId = (string) Arr::get($transaction, 'processing_id', $chargeProcessingAccountId);

        $payment = $invoice->payments()->create([
            'company_id' => $invoice->company_id,
            'agent_id' => $invoice->agent_id,
            'kind' => Payment::KIND_INVOICE,
            'status' => $this->mapTransactionStatus((string) Arr::get($transaction, 'status', 'pending')),
            'payment_channel' => (string) Arr::get($transaction, 'payment_method.type', $paymentDetails['payment_channel']),
            'external_id' => (string) Arr::get($transaction, 'id'),
            'gross_amount' => $feeBreakdown->grossAmount,
            'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
            'payload_fee_amount' => (float) Arr::get($transaction, 'fee', $feeBreakdown->payloadFeeAmount),
            'net_amount_to_receiver' => $feeBreakdown->netAmount,
            'metadata' => [
                'payer_email' => Arr::get($paymentDetails, 'payer_email'),
                'account_holder_name' => $paymentDetails['account_holder_name'],
                'payload_status' => (string) Arr::get($transaction, 'status', 'pending'),
                'payload_status_reason' => Arr::get($transaction, 'status_reason'),
                'payload_transaction' => $transaction,
                'payment_summary' => $this->paymentSummary($transaction, $paymentDetails),
                'charge_processing_account_id' => $resolvedChargeProcessingAccountId,
                'recipient_processing_account_id' => $recipientProcessingAccountId,
            ],
            'processed_at' => Arr::has($transaction, 'processed_date') ? now() : null,
        ]);

        if ($payment->status === Payment::STATUS_SUCCEEDED) {
            $payment = $this->settlements->settle($payment);

            $invoice->update([
                'status' => Invoice::STATUS_PAID,
                'payload_fee_amount' => $payment->payload_fee_amount,
                'platform_fee_amount' => $feeBreakdown->platformFeeAmount,
                'net_amount' => $feeBreakdown->netAmount,
                'paid_at' => now(),
            ]);
        } elseif ($payment->status === Payment::STATUS_FAILED) {
            $invoice->update([
                'status' => Invoice::STATUS_FAILED,
            ]);

            throw new RuntimeException($this->transactionFailureMessage($transaction));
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
                    'processing_id' => (string) $invoice->company->processingAccount?->payload_account_id,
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
        if (($paymentDetails['payment_channel'] ?? null) === 'card' && filled($paymentDetails['pl_transaction_id'] ?? null)) {
            return $this->payload->getTransaction($paymentDetails['pl_transaction_id']);
        }

        return $this->payload->createTransaction(
            $this->buildTransactionPayload($invoice, $paymentDetails, $processingAccountId)
        );
    }

    private function buildPaymentMethod(array $paymentDetails): PayloadPaymentMethod
    {
        if ($paymentDetails['payment_channel'] === 'bank_account') {
            $bankAccount = $this->resolvePlaidBankAccount($paymentDetails);

            return new PayloadPaymentMethod([
                'type' => 'bank_account',
                'bank_account' => [
                    'account_number' => $bankAccount['account_number'],
                    'routing_number' => $bankAccount['routing_number'],
                    'account_type' => $bankAccount['account_type'],
                ],
                'account_holder' => $paymentDetails['account_holder_name'],
            ]);
        }

        return new PayloadPaymentMethod([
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

        if (($paymentDetails['payment_channel'] ?? null) === 'bank_account') {
            return [
                'type' => 'bank_account',
                'last_four' => Arr::get($paymentMethod, 'bank_account.last_four')
                    ?? Arr::get($paymentDetails, 'plaid_account_mask'),
                'account_type' => Arr::get($paymentMethod, 'bank_account.account_type'),
                'institution_name' => Arr::get($paymentDetails, 'plaid_institution_name'),
                'account_name' => Arr::get($paymentDetails, 'plaid_account_name'),
            ];
        }

        return [
            'type' => 'card',
            'brand' => Arr::get($paymentMethod, 'card.brand'),
            'last_four' => Arr::get($paymentMethod, 'card.last_four')
                ?? substr((string) $paymentDetails['card_number'], -4),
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

    private function resolvePlaidBankAccount(array $paymentDetails): array
    {
        try {
            $exchange = $this->plaid->exchangePublicToken($paymentDetails['plaid_public_token']);
            $auth = $this->plaid->getAuth((string) Arr::get($exchange, 'access_token'), $paymentDetails['plaid_account_id']);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Plaid could not verify the selected bank account. Please reconnect your bank and try again.', 0, $exception);
        }

        $achAccount = collect(Arr::get($auth, 'numbers.ach', []))
            ->firstWhere('account_id', $paymentDetails['plaid_account_id']);

        if (! $achAccount) {
            throw new RuntimeException('Plaid did not return ACH details for the selected bank account.');
        }

        $account = collect(Arr::get($auth, 'accounts', []))
            ->firstWhere('account_id', $paymentDetails['plaid_account_id']);

        return [
            'account_number' => (string) Arr::get($achAccount, 'account'),
            'routing_number' => (string) Arr::get($achAccount, 'routing'),
            'account_type' => $this->mapPlaidAccountType((string) Arr::get($account, 'subtype', 'checking')),
        ];
    }

    private function mapPlaidAccountType(string $subtype): string
    {
        return $subtype === 'savings' ? 'savings' : 'checking';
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
