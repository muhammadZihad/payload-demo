<?php

namespace App\Data;

readonly class PayloadProcessingAccountSession
{
    public function __construct(
        public string $payloadAccountId,
        public string $status,
        public string $onboardingUrl
    ) {
    }
}
