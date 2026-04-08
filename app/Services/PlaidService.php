<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Arr;
use RuntimeException;

class PlaidService
{
    public function __construct(private readonly HttpFactory $http)
    {
    }

    public function createLinkToken(array $payload): string
    {
        $response = $this->client()->post('/link/token/create', $payload)->throw()->json();

        return Arr::get($response, 'link_token')
            ?? throw new RuntimeException('Plaid did not return a link token.');
    }

    public function exchangePublicToken(string $publicToken): array
    {
        return $this->client()
            ->post('/item/public_token/exchange', [
                'public_token' => $publicToken,
            ])
            ->throw()
            ->json();
    }

    public function getAuth(string $accessToken, string $accountId): array
    {
        return $this->client()
            ->post('/auth/get', [
                'access_token' => $accessToken,
                'options' => [
                    'account_ids' => [$accountId],
                ],
            ])
            ->throw()
            ->json();
    }

    private function client()
    {
        $clientId = config('services.plaid.client_id');
        $secret = config('services.plaid.secret');

        if (blank($clientId) || blank($secret)) {
            throw new RuntimeException('Plaid credentials are missing. Configure PLAID_CLIENT_ID and PLAID_SECRET.');
        }

        return $this->http
            ->baseUrl((string) config('services.plaid.base_url', 'https://sandbox.plaid.com'))
            ->acceptJson()
            ->asJson()
            ->withHeaders([
                'PLAID-CLIENT-ID' => (string) $clientId,
                'PLAID-SECRET' => (string) $secret,
            ]);
    }
}
