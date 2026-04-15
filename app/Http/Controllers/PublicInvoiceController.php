<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayInvoiceRequest;
use App\Models\Invoice;
// PlaidService commented out — ACH payments now use Payload.js secure fields.
// use App\Services\PlaidService;
use App\Services\PublicInvoicePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use RuntimeException as BaseRuntimeException;
use Illuminate\View\View;
use RuntimeException;

class PublicInvoiceController extends Controller
{
    public function __construct(
        private readonly PublicInvoicePaymentService $invoicePayments,
        // private readonly PlaidService $plaid,  // Plaid removed — ACH uses Payload.js directly
    ) {}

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
            $this->invoicePayments->pay($invoice, $request->validated());
        } catch (RuntimeException $exception) {
            return back()
                ->withInput()
                ->withErrors(['payment_channel' => $exception->getMessage()]);
        }

        return redirect()->route('invoices.public.result', $invoice->payment_token);
    }

    /*
     * Plaid link token endpoint commented out.
     * ACH payments now go through Payload.js secure fields which return a pl_transaction_id.
     * To re-enable Plaid: uncomment this method, restore the PlaidService dependency in the
     * constructor, and uncomment the route in routes/web.php.
     *
     * public function plaidLinkToken(string $token): JsonResponse
     * {
     *     $invoice = Invoice::query()
     *         ->with('company.processingAccount')
     *         ->where('payment_token', $token)
     *         ->firstOrFail();
     *
     *     if (! $invoice->company->processingAccount?->isVerified()) {
     *         return response()->json([
     *             'message' => 'Payment is blocked until the company completes and verifies its processing account.',
     *         ], 422);
     *     }
     *
     *     if (! $invoice->isPayable()) {
     *         return response()->json([
     *             'message' => 'This payment link is no longer active.',
     *         ], 422);
     *     }
     *
     *     try {
     *         $linkToken = $this->plaid->createLinkToken([
     *             'client_name' => config('app.name', 'Payload'),
     *             'country_codes' => ['US'],
     *             'language' => 'en',
     *             'products' => ['auth'],
     *             'user' => [
     *                 'client_user_id' => 'invoice-'.$invoice->id.'-'.substr($invoice->payment_token, 0, 12),
     *             ],
     *             'account_filters' => [
     *                 'depository' => [
     *                     'account_subtypes' => ['checking', 'savings'],
     *                 ],
     *             ],
     *         ]);
     *     } catch (BaseRuntimeException $exception) {
     *         return response()->json([
     *             'message' => $exception->getMessage(),
     *         ], 422);
     *     }
     *
     *     return response()->json([
     *         'link_token' => $linkToken,
     *     ]);
     * }
     */

    public function payloadCardToken(string $token): JsonResponse
    {
        $invoice = Invoice::query()
            ->with('company.processingAccount')
            ->where('payment_token', $token)
            ->firstOrFail();

        try {
            $clientToken = $this->invoicePayments->createCardClientToken($invoice);
        } catch (BaseRuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'client_token' => $clientToken,
        ]);
    }

    public function result(string $token): View
    {
        $invoice = Invoice::query()
            ->with(['company', 'agent', 'payments'])
            ->where('payment_token', $token)
            ->firstOrFail();

        return view('public.invoice.result', [
            'invoice' => $invoice,
            'latestPayment' => $invoice->payments->sortByDesc('created_at')->first(),
        ]);
    }
}
