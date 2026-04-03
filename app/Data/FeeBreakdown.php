<?php

namespace App\Data;

readonly class FeeBreakdown
{
    public function __construct(
        public float $grossAmount,
        public float $platformFeeAmount,
        public float $payloadFeeAmount,
        public float $netAmount
    ) {
    }
}
