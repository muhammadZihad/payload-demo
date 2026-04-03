<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayInvoiceRequest;
use App\Models\Invoice;
use App\Services\InvoicePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class PublicInvoiceController extends Controller
{
    public function __construct(private readonly InvoicePaymentService $invoicePayments)
    {
    }

    public function show(string $token): View
    {
        $invoice = Invoice::query()
            ->with(['company.processingAccount', 'agent', 'items', 'payments'])
            ->where('payment_token', $token)
            ->firstOrFail();

        return view('public.invoice.show', [
            'invoice' => $invoice,
        ]);
    }

    public function pay(PayInvoiceRequest $request, string $token): RedirectResponse
    {
        $invoice = Invoice::query()->where('payment_token', $token)->firstOrFail();

        try {
            $this->invoicePayments->pay($invoice, $request->string('payment_channel')->toString());
        } catch (RuntimeException $exception) {
            return back()->withErrors(['payment_channel' => $exception->getMessage()]);
        }

        return redirect()->route('invoices.public.result', $invoice->payment_token);
    }

    public function result(string $token): View
    {
        $invoice = Invoice::query()
            ->with(['company', 'agent', 'payments'])
            ->where('payment_token', $token)
            ->firstOrFail();

        return view('public.invoice.result', [
            'invoice' => $invoice,
        ]);
    }
}
