<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentMethodRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Services\PaymentMethodService;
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
        ]);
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
