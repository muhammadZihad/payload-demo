<?php

namespace App\Services\Payload;

use App\Contracts\PayloadGateway;
use App\Data\FeeBreakdown;
use App\Data\PayloadPaymentResult;
use App\Data\PayloadProcessingAccountSession;
use App\Models\Bill;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\PayloadApiService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use RuntimeException;

class LivePayloadGateway implements PayloadGateway
{
    public function __construct(private readonly PayloadApiService $payload) {}

    /**
     * Processing account onboarding is handled via the embedded Payload.js SDK in ProcessingAccountService.
     * This method satisfies the interface contract but the active onboarding path bypasses it.
     */
    public function beginProcessingAccountSetup(Model $accountable): PayloadProcessingAccountSession
    {
        return new PayloadProcessingAccountSession(
            payloadAccountId: '',
            status: 'incomplete',
            onboardingUrl: '#payload-processing-account-embed',
        );
    }

    /**
     * Processing account sync is handled directly by ProcessingAccountService via PayloadApiService.
     * This method satisfies the interface contract but the active sync path bypasses it.
     */
    public function syncProcessingAccount(Model $accountable, ?string $status = null): array
    {
        return [
            'status' => $status ?? 'incomplete',
            'verified_at' => null,
            'details' => [],
        ];
    }

    /**
     * With Payload.js, payment methods are always created client-side and the provider_reference
     * is submitted to PaymentMethodService::createFromProviderReference. This path is not used
     * in the active Payload.js flow.
     */
    public function createPaymentMethod(Company $company, array $attributes): array
    {
        throw new RuntimeException('Payment methods must be created via the Payload.js secure form. Ensure the form submits a valid provider_reference.');
    }

    /**
     * Label-only updates are handled locally; Payload does not require a remote call for label changes.
     */
    public function updatePaymentMethod(PaymentMethod $paymentMethod, array $attributes): array
    {
        return [
            'label' => $attributes['label'] ?? $paymentMethod->label,
            'brand' => $paymentMethod->brand,
            'bank_name' => $paymentMethod->bank_name,
            'last_four' => $paymentMethod->last_four,
            'metadata' => $paymentMethod->metadata ?? [],
        ];
    }

    public function deletePaymentMethod(PaymentMethod $paymentMethod): void
    {
        if (filled($paymentMethod->provider_reference)) {
            $this->payload->deletePaymentMethod($paymentMethod->provider_reference);
        }
    }

    public function payInvoice(Invoice $invoice, string $paymentChannel, FeeBreakdown $fees): PayloadPaymentResult
    {
        $masterProcessingAccountId = (string) config('payload.master_processing_account_id');

        if (blank($masterProcessingAccountId)) {
            throw new RuntimeException('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID is missing. Configure the master Payload processing account before accepting payments.');
        }

        $transaction = $this->payload->createTransaction([
            'type' => 'payment',
            'amount' => $fees->grossAmount,
            'processing_id' => $masterProcessingAccountId,
            'description' => "Invoice {$invoice->number}: {$invoice->title}",
        ]);

        return new PayloadPaymentResult(
            externalId: (string) Arr::get($transaction, 'id'),
            status: $this->mapTransactionStatus((string) Arr::get($transaction, 'status', 'pending')),
            paymentChannel: $paymentChannel,
            metadata: [
                'payload_status' => Arr::get($transaction, 'status'),
                'payload_transaction' => $transaction,
            ],
        );
    }

    public function payBill(Bill $bill, PaymentMethod $paymentMethod, FeeBreakdown $fees): PayloadPaymentResult
    {
        $masterProcessingAccountId = (string) config('payload.master_processing_account_id');

        if (blank($masterProcessingAccountId)) {
            throw new RuntimeException('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID is missing. Configure the master Payload processing account before accepting payments.');
        }

        $transaction = $this->payload->createTransaction([
            'type' => 'payment',
            'amount' => $fees->grossAmount,
            'processing_id' => $masterProcessingAccountId,
            'payment_method_id' => $paymentMethod->provider_reference,
            'description' => "Bill {$bill->number}: {$bill->title}",
        ]);

        return new PayloadPaymentResult(
            externalId: (string) Arr::get($transaction, 'id'),
            status: $this->mapTransactionStatus((string) Arr::get($transaction, 'status', 'pending')),
            paymentChannel: $paymentMethod->type,
            metadata: [
                'payload_status' => Arr::get($transaction, 'status'),
                'payload_transaction' => $transaction,
            ],
        );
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
}
