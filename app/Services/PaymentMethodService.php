<?php

namespace App\Services;

use App\Contracts\PayloadGateway;
use App\Models\Company;
use App\Models\PaymentMethod;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentMethodService
{
    public function __construct(
        private readonly PayloadGateway $gateway,
        private readonly PayloadApiService $payload,
        private readonly PayloadCustomerService $payloadCustomers,
    )
    {
    }

    public function create(Company $company, array $attributes): PaymentMethod
    {
        $requestedDefault = filter_var($attributes['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $shouldBeDefault = $requestedDefault || ! $company->paymentMethods()->exists();

        if (filled($attributes['provider_reference'] ?? null)) {
            return $this->createFromProviderReference($company, array_merge($attributes, [
                'is_default' => $shouldBeDefault,
            ]));
        }

        $payloadData = $this->gateway->createPaymentMethod($company, $attributes);

        if ($shouldBeDefault) {
            $company->paymentMethods()->update(['is_default' => false]);
        }

        return $company->paymentMethods()->create(array_merge($attributes, $payloadData, [
            'is_default' => $shouldBeDefault,
        ]));
    }

    public function update(PaymentMethod $paymentMethod, array $attributes): PaymentMethod
    {
        $shouldBeDefault = filter_var($attributes['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($shouldBeDefault) {
            $paymentMethod->company->paymentMethods()->update(['is_default' => false]);
        }

        $paymentMethod->update([
            'label' => $attributes['label'],
            'is_default' => $shouldBeDefault ? true : $paymentMethod->is_default,
        ]);

        return $paymentMethod->fresh();
    }

    public function delete(PaymentMethod $paymentMethod): void
    {
        if (filled($paymentMethod->provider_reference) && filled(config('payload.secret_key'))) {
            $this->payload->deletePaymentMethod($paymentMethod->provider_reference);
        } else {
            $this->gateway->deletePaymentMethod($paymentMethod);
        }

        $wasDefault = $paymentMethod->is_default;
        $company = $paymentMethod->company;
        $paymentMethod->delete();

        if ($wasDefault) {
            $company->paymentMethods()->latest()->first()?->update(['is_default' => true]);
        }
    }

    public function createClientTokenPayload(Company $company): array
    {
        $customerId = $this->payloadCustomers->ensureCustomer($company);
        $paymentMethodIntent = [
            'transfer_type' => 'send-only',
            'customer_id' => $customerId,
        ];

        return [
            'client_token' => $this->payload->createClientToken([
                'payment_method_form' => [
                    'payment_method' => $paymentMethodIntent,
                ],
            ]),
            'customer_id' => $customerId,
        ];
    }

    private function createFromProviderReference(Company $company, array $attributes): PaymentMethod
    {
        $providerPaymentMethod = $this->payload->getPaymentMethod($attributes['provider_reference']);
        $localAttributes = $this->mapProviderPaymentMethod($providerPaymentMethod, $attributes);

        if (($attributes['is_default'] ?? false) === true) {
            $company->paymentMethods()->update(['is_default' => false]);
        }

        return $company->paymentMethods()->create($localAttributes);
    }

    private function mapProviderPaymentMethod(array $providerPaymentMethod, array $attributes): array
    {
        $type = (string) Arr::get($providerPaymentMethod, 'type', PaymentMethod::TYPE_CARD);
        $lastFourSource = $type === PaymentMethod::TYPE_CARD
            ? (string) Arr::get($providerPaymentMethod, 'card.card_number', '')
            : (string) Arr::get($providerPaymentMethod, 'bank_account.account_number', '');
        $lastFour = substr(preg_replace('/\D+/', '', $lastFourSource) ?: '', -4);

        if ($lastFour === false || $lastFour === '') {
            throw new RuntimeException('Payload did not return a masked payment method identifier.');
        }

        return [
            'type' => $type,
            'label' => $attributes['label'],
            'provider_reference' => (string) Arr::get($providerPaymentMethod, 'id', $attributes['provider_reference']),
            'brand' => $type === PaymentMethod::TYPE_CARD
                ? Str::of((string) Arr::get($providerPaymentMethod, 'card.card_brand', 'card'))->replace('_', ' ')->headline()->value()
                : null,
            'bank_name' => $type === PaymentMethod::TYPE_BANK
                ? Arr::get($providerPaymentMethod, 'bank_name')
                : null,
            'last_four' => $lastFour,
            'status' => (string) Arr::get($providerPaymentMethod, 'status', 'active'),
            'is_default' => (bool) ($attributes['is_default'] ?? false),
            'metadata' => array_filter([
                'verification_status' => Arr::get($providerPaymentMethod, 'verification_status'),
                'transfer_type' => Arr::get($providerPaymentMethod, 'transfer_type'),
                'account_type' => Arr::get($providerPaymentMethod, 'bank_account.account_type'),
                'account_class' => Arr::get($providerPaymentMethod, 'bank_account.account_class'),
                'payload_customer_id' => Arr::get($providerPaymentMethod, 'customer_id'),
            ], fn ($value) => filled($value)),
        ];
    }
}
