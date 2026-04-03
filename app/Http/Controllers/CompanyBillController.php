<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayBillRequest;
use App\Http\Requests\StoreBillRequest;
use App\Models\Bill;
use App\Models\PaymentMethod;
use App\Services\BillPaymentService;
use App\Services\FeeCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class CompanyBillController extends Controller
{
    public function __construct(
        private readonly BillPaymentService $billPayments,
        private readonly FeeCalculationService $fees
    ) {
    }

    public function index(Request $request): View
    {
        return view('company.bills.index', [
            'bills' => $request->user()->company->bills()->with('agent')->latest()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $company = $request->user()->company->load('agents');

        return view('company.bills.create', [
            'company' => $company,
            'agents' => $company->agents->sortBy('name'),
        ]);
    }

    public function store(StoreBillRequest $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_unless($company->agents()->whereKey($request->integer('agent_id'))->exists(), 403);

        $fees = $this->fees->forAmount((float) $request->input('amount'));

        $bill = $company->bills()->create([
            'agent_id' => $request->integer('agent_id'),
            'number' => 'BILL-'.str_pad((string) ((Bill::max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
            'status' => Bill::STATUS_READY,
            'title' => $request->string('title')->toString(),
            'description' => $request->string('description')->toString(),
            'amount' => $request->input('amount'),
            'platform_fee_amount' => $fees->platformFeeAmount,
            'payload_fee_amount' => $fees->payloadFeeAmount,
            'net_amount' => $fees->netAmount,
            'due_date' => $request->input('due_date'),
        ]);

        return redirect()->route('company.bills.show', $bill)->with('status', 'Bill created successfully.');
    }

    public function show(Request $request, Bill $bill): View
    {
        abort_unless($bill->company_id === $request->user()->company_id, 403);

        return view('company.bills.show', [
            'bill' => $bill->load(['company', 'agent', 'payments', 'agent.processingAccount']),
            'paymentMethods' => $request->user()->company->paymentMethods()->orderByDesc('is_default')->get(),
        ]);
    }

    public function pay(PayBillRequest $request, Bill $bill): RedirectResponse
    {
        abort_unless($bill->company_id === $request->user()->company_id, 403);

        try {
            $paymentMethod = PaymentMethod::query()
                ->where('company_id', $request->user()->company_id)
                ->findOrFail($request->integer('payment_method_id'));

            $this->billPayments->pay($bill, $paymentMethod);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['payment_method_id' => $exception->getMessage()]);
        }

        return back()->with('status', 'Bill paid successfully.');
    }
}
