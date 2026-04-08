<?php

namespace App\Console\Commands;

use App\Services\PayloadApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:register-payload-webhooks {--url=}')]
#[Description('Register Payload webhook triggers for processing accounts, payments, and refunds')]
class RegisterPayloadWebhooks extends Command
{
    public function __construct(private readonly PayloadApiService $payload)
    {
        parent::__construct();
    }

    public function handle()
    {
        $baseWebhookUrl = $this->option('url') ?: config('payload.webhook_url') ?: route('webhooks.payload');

        if (blank(config('payload.secret_key'))) {
            $this->error('PAYLOAD_SECRET_KEY is missing.');

            return self::FAILURE;
        }

        if (blank($baseWebhookUrl)) {
            $this->error('Unable to determine the webhook URL. Set PAYLOAD_WEBHOOK_URL or pass --url.');

            return self::FAILURE;
        }

        foreach (config('payload.webhook_triggers', []) as $trigger) {
            try {
                $this->payload->createWebhook($trigger, $baseWebhookUrl);
                $this->info("Registered trigger [{$trigger}] => {$baseWebhookUrl}");
            } catch (\Throwable $exception) {
                $this->error("Failed to register [{$trigger}]: {$exception->getMessage()}");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
