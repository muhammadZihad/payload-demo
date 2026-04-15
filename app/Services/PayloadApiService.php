<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use Illuminate\Support\Arr;
use Payload\API;
use Payload\ARMObject;
use Payload\ClientToken;
use Payload\Customer;
use Payload\Exceptions\PayloadError;
use Payload\PaymentMethod;
use Payload\ProcessingAccount;
use Payload\Transaction;
use Payload\TransactionOperation;
use Payload\Webhook;
use RuntimeException;

class PayloadApiService
{
    public function createClientToken(array $intent): string
    {
        $response = $this->run(
            fn () => ClientToken::create([
                'intent' => $intent,
            ])
        );

        return Arr::get($response, 'id') ?? Arr::get($response, 'client_token') ?? throw new RuntimeException('Payload did not return a client token.');
    }

    public function createCustomer(array $attributes): array
    {
        return $this->run(fn () => Customer::create($attributes));
    }

    public function getTransaction(string $id): array
    {
        Transaction::setDefaultParams([
            'fields' => ['*', 'ledger', 'payment_method', 'processing_method'],
        ]);

        return $this->run(fn () => Transaction::get($id));
    }

    public function getPaymentMethod(string $id): array
    {
        return $this->run(fn () => PaymentMethod::get($id));
    }

    public function deletePaymentMethod(string $id): array
    {
        return $this->run(fn () => PaymentMethod::get($id)->delete());
    }

    public function getProcessingAccount(string $id): array
    {
        return $this->run(fn () => ProcessingAccount::get($id));
    }

    public function createTransaction(array $attributes): array
    {
        Transaction::setDefaultParams([
            'fields' => ['*', 'fee', 'conv_fee', 'ledger', 'payment_method', 'processing_method'],
        ]);

        return $this->run(fn () => Transaction::create($attributes));
    }

    public function captureTransaction(string $id): array
    {
        return $this->run(fn () => TransactionOperation::create([
            'type' => 'capture',
            'transaction_id' => $id,
        ]));
    }

    public function createWebhook(string $trigger, string $url): array
    {
        return $this->run(
            fn () => Webhook::create([
                'trigger' => $trigger,
                'url' => $url,
            ])
        );
    }

    private function configure(): void
    {
        $secretKey = config('payload.secret_key');

        if (blank($secretKey)) {
            throw new RuntimeException('PAYLOAD_SECRET_KEY is missing. Configure your real Payload credentials in .env.');
        }

        API::$api_key = (string) $secretKey;
        API::$api_url = rtrim((string) config('payload.base_url'), '/');
    }

    private function run(callable $callback): array
    {
        $this->configure();

        try {
            $result = $callback();
        } catch (PayloadError $exception) {
            throw new PayloadApiException(
                $exception->getMessage() ?: 'Payload request failed.',
                $exception::$status_code,
                $exception->details ?? [],
                $exception,
            );
        } catch (\Throwable $exception) {
            throw new PayloadApiException(
                'Payload request failed. Please try again in a moment.',
                null,
                [],
                $exception,
            );
        }

        return $this->normalize($result);
    }

    private function normalize(mixed $result): array
    {
        if ($result instanceof ARMObject) {
            return $result->data();
        }

        return is_array($result) ? $result : (array) $result;
    }
}
