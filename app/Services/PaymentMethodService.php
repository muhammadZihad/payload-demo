<?php

namespace App\Services;

use App\Contracts\PayloadGateway;
use App\Models\Company;
use App\Models\PaymentMethod;

class PaymentMethodService
{
    public function __construct(private readonly PayloadGateway $gateway)
    {
    }

    public function create(Company $company, array $attributes): PaymentMethod
    {
        $payloadData = $this->gateway->createPaymentMethod($company, $attributes);

        if (($attributes['is_default'] ?? false) === true) {
            $company->paymentMethods()->update(['is_default' => false]);
        }

        return $company->paymentMethods()->create(array_merge($attributes, $payloadData));
    }

    public function update(PaymentMethod $paymentMethod, array $attributes): PaymentMethod
    {
        $payloadData = $this->gateway->updatePaymentMethod($paymentMethod, $attributes);

        if (($attributes['is_default'] ?? false) === true) {
            $paymentMethod->company->paymentMethods()->update(['is_default' => false]);
        }

        $paymentMethod->update(array_merge($attributes, $payloadData));

        return $paymentMethod->fresh();
    }

    public function delete(PaymentMethod $paymentMethod): void
    {
        $this->gateway->deletePaymentMethod($paymentMethod);
        $wasDefault = $paymentMethod->is_default;
        $company = $paymentMethod->company;
        $paymentMethod->delete();

        if ($wasDefault) {
            $company->paymentMethods()->latest()->first()?->update(['is_default' => true]);
        }
    }
}
