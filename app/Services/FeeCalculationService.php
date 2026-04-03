<?php

namespace App\Services;

use App\Data\FeeBreakdown;

class FeeCalculationService
{
    public function forAmount(float $grossAmount): FeeBreakdown
    {
        $platformFee = (float) config('payload.platform_fee', 1);
        $payloadFee = round(($grossAmount * (float) config('payload.processing_fee_rate', 0.029)) + (float) config('payload.processing_fee_fixed', 0.30), 2);
        $netAmount = max(round($grossAmount - $platformFee - $payloadFee, 2), 0);

        return new FeeBreakdown(
            grossAmount: round($grossAmount, 2),
            platformFeeAmount: $platformFee,
            payloadFeeAmount: $payloadFee,
            netAmount: $netAmount,
        );
    }
}
