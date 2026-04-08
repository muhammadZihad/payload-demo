<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentMethodRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Services\PaymentMethodService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyPaymentMethodController extends Controller
{
    public function __construct(private readonly PaymentMethodService $paymentMethods)
    {
    }

    public function index(Request $request): View
    {
        return view('company.payment-methods.index', [
            'methods' => $request->user()->company->paymentMethods()->latest()->get(),
            'payloadConfigured' => filled(config('payload.secret_key')),
            'payloadCustomerId' => $request->user()->company->payload_customer_id,
        ]);
    }

    public function token(Request $request): JsonResponse
    {
        abort_unless(filled(config('payload.secret_key')), 422, 'Payload payment-method setup is unavailable until PAYLOAD_SECRET_KEY is configured.');

        return response()->json(
            $this->paymentMethods->createClientTokenPayload($request->user()->company)
        );
    }

    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        $this->paymentMethods->create($request->user()->company, $request->validated());

        return back()->with('status', 'Payment method saved.');
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $payment_method): RedirectResponse
    {
        abort_unless($payment_method->company_id === $request->user()->company_id, 403);
        $this->paymentMethods->update($payment_method, $request->validated());

        return back()->with('status', 'Payment method updated.');
    }

    public function destroy(Request $request, PaymentMethod $payment_method): RedirectResponse
    {
        abort_unless($payment_method->company_id === $request->user()->company_id, 403);
        $this->paymentMethods->delete($payment_method);

        return back()->with('status', 'Payment method removed.');
    }
}
