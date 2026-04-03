<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Company;
use App\Models\ProcessingAccount;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Arr;
use RuntimeException;

class ProcessingAccountService
{
    public function __construct(private readonly HttpFactory $http)
    {
    }

    public function begin(Company|Agent $accountable): ProcessingAccount
    {
        return $accountable->processingAccount()->updateOrCreate([], [
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_INCOMPLETE,
            'payload_account_id' => $accountable->processingAccount?->payload_account_id,
            'onboarding_url' => '#payload-processing-account-embed',
            'verified_at' => null,
            'details' => array_merge($accountable->processingAccount?->details ?? [], [
                'mode' => config('payload.mode'),
                'embedded' => true,
            ]),
        ]);
    }

    public function createClientToken(Company|Agent $accountable): string
    {
        $processingAccount = $accountable->processingAccount()->firstOrCreate([], [
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_NOT_STARTED,
        ]);

        $response = $this->client()->post('/access_tokens', [
            'type' => 'client',
            'intent' => [
                'type' => 'processing_account_plugin',
            ],
        ])->throw()->json();

        $processingAccount->forceFill([
            'status' => ProcessingAccount::STATUS_INCOMPLETE,
            'onboarding_url' => '#payload-processing-account-embed',
            'details' => array_merge($processingAccount->details ?? [], [
                'latest_client_token_created_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return Arr::get($response, 'id') ?? Arr::get($response, 'client_token') ?? throw new RuntimeException('Payload did not return a client token.');
    }

    public function complete(Company|Agent $accountable, string $payloadAccountId): ProcessingAccount
    {
        $accountable->processingAccount()->updateOrCreate([], [
            'provider' => 'payload',
            'payload_account_id' => $payloadAccountId,
        ]);

        return $this->sync($accountable);
    }

    public function sync(Company|Agent $accountable): ProcessingAccount
    {
        $processingAccount = $accountable->processingAccount()->firstOrCreate([], [
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_NOT_STARTED,
        ]);

        if (blank($processingAccount->payload_account_id)) {
            throw new RuntimeException('No Payload processing account ID is available yet. Start onboarding first.');
        }

        $response = $this->client()
            ->get('/processing_accounts/'.$processingAccount->payload_account_id)
            ->throw()
            ->json();

        $status = $this->mapPayloadStatus((string) (Arr::get($response, 'status') ?? Arr::get($response, 'data.status') ?? 'incomplete'));
        $verifiedAt = $status === ProcessingAccount::STATUS_VERIFIED ? now() : null;

        $processingAccount->fill([
            'status' => $status,
            'verified_at' => $verifiedAt,
            'details' => array_merge($processingAccount->details ?? [], [
                'payload_response' => $response,
                'last_synced_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return $processingAccount->fresh();
    }

    private function client()
    {
        $secretKey = config('payload.secret_key');

        if (blank($secretKey)) {
            throw new RuntimeException('PAYLOAD_SECRET_KEY is missing. Configure your real Payload credentials in .env.');
        }

        return $this->http
            ->baseUrl((string) config('payload.base_url'))
            ->withBasicAuth((string) $secretKey, '')
            ->acceptJson()
            ->asJson();
    }

    private function mapPayloadStatus(string $payloadStatus): string
    {
        return match ($payloadStatus) {
            'active', 'approved', 'verified', 'complete' => ProcessingAccount::STATUS_VERIFIED,
            'pending', 'pending_review', 'in_review', 'submitted' => ProcessingAccount::STATUS_PENDING,
            'restricted', 'rejected', 'disabled' => ProcessingAccount::STATUS_RESTRICTED,
            default => ProcessingAccount::STATUS_INCOMPLETE,
        };
    }
}
