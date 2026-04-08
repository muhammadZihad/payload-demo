<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Company;
use Illuminate\Support\Arr;
use RuntimeException;

class PayloadCustomerService
{
    public function __construct(private readonly PayloadApiService $payload)
    {
    }

    public function ensureCustomer(Company|Agent $accountable): string
    {
        if (filled($accountable->payload_customer_id)) {
            return $accountable->payload_customer_id;
        }

        $customer = $this->payload->createCustomer([
            'name' => $accountable->name,
            'email' => $accountable->email,
        ]);

        $customerId = Arr::get($customer, 'id');

        if (! is_string($customerId) || $customerId === '') {
            throw new RuntimeException('Payload did not return a customer ID.');
        }

        $accountable->forceFill([
            'payload_customer_id' => $customerId,
        ])->save();

        return $customerId;
    }
}
