<?php

namespace App\Services;

use App\Exceptions\PayloadApiException;
use App\Models\Agent;
use App\Models\Company;
use App\Models\ProcessingAccount;
use Illuminate\Support\Arr;
use RuntimeException;

class ProcessingAccountService
{
    public function __construct(private readonly PayloadApiService $payload) {}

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

        $processingAccount->forceFill([
            'status' => ProcessingAccount::STATUS_INCOMPLETE,
            'onboarding_url' => '#payload-processing-account-embed',
            'details' => array_merge($processingAccount->details ?? [], [
                'latest_client_token_created_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return $this->payload->createClientToken([
            'type' => 'processing_account_plugin',
        ]);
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

        if ($this->shouldUseLocalSync($processingAccount)) {
            $processingAccount->fill([
                'verified_at' => $processingAccount->status === ProcessingAccount::STATUS_VERIFIED ? ($processingAccount->verified_at ?? now()) : null,
                'details' => array_merge($processingAccount->details ?? [], [
                    'last_synced_at' => now()->toIso8601String(),
                    'sync_source' => 'local_demo_data',
                ]),
            ])->save();

            return $processingAccount->fresh();
        }

        try {
            $response = $this->payload->getProcessingAccount($processingAccount->payload_account_id);
        } catch (PayloadApiException $exception) {
            throw new RuntimeException($this->payloadSyncErrorMessage($exception, $processingAccount));
        }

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

    private function mapPayloadStatus(string $payloadStatus): string
    {
        return match ($payloadStatus) {
            'active', 'approved', 'verified', 'complete' => ProcessingAccount::STATUS_VERIFIED,
            'pending', 'pending_review', 'in_review', 'submitted' => ProcessingAccount::STATUS_PENDING,
            'restricted', 'rejected', 'disabled' => ProcessingAccount::STATUS_RESTRICTED,
            default => ProcessingAccount::STATUS_INCOMPLETE,
        };
    }

    private function shouldUseLocalSync(ProcessingAccount $processingAccount): bool
    {
        return (bool) Arr::get($processingAccount->details ?? [], 'seeded')
            || (
                config('payload.mode') === 'demo'
                && preg_match('/^(cmp|agt)_processing_/', (string) $processingAccount->payload_account_id) === 1
            );
    }

    private function payloadSyncErrorMessage(PayloadApiException $exception, ProcessingAccount $processingAccount): string
    {
        $status = $exception->statusCode();

        if (in_array($status, [400, 404], true)) {
            return "Payload could not find processing account [{$processingAccount->payload_account_id}]. Re-run onboarding to connect a valid account.";
        }

        $message = Arr::get($exception->details(), 'error_description')
            ?? Arr::get($exception->details(), 'message')
            ?? $exception->getMessage();

        return $message
            ? "Payload sync failed: {$message}"
            : 'Payload sync failed. Please try again in a moment.';
    }
}
