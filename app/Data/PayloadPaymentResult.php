<?php

namespace App\Data;

readonly class PayloadPaymentResult
{
    public function __construct(
        public string $externalId,
        public string $status,
        public string $paymentChannel,
        public array $metadata = []
    ) {
    }
}
