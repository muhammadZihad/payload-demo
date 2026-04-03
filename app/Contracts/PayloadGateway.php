<?php

namespace App\Contracts;

use App\Data\FeeBreakdown;
use App\Data\PayloadPaymentResult;
use App\Data\PayloadProcessingAccountSession;
use App\Models\Bill;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;

interface PayloadGateway
{
    public function beginProcessingAccountSetup(Model $accountable): PayloadProcessingAccountSession;

    public function syncProcessingAccount(Model $accountable, ?string $status = null): array;

    public function createPaymentMethod(Company $company, array $attributes): array;

    public function updatePaymentMethod(PaymentMethod $paymentMethod, array $attributes): array;

    public function deletePaymentMethod(PaymentMethod $paymentMethod): void;

    public function payInvoice(Invoice $invoice, string $paymentChannel, FeeBreakdown $fees): PayloadPaymentResult;

    public function payBill(Bill $bill, PaymentMethod $paymentMethod, FeeBreakdown $fees): PayloadPaymentResult;
}
