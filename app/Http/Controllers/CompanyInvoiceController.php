<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvoiceRequest;
use App\Mail\InvoicePaymentLinkMail;
use App\Models\Invoice;
use App\Services\FeeCalculationService;
use App\Services\InvoicePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class CompanyInvoiceController extends Controller
{
    public function __construct(
        private readonly InvoicePaymentService $invoicePayments,
        private readonly FeeCalculationService $fees
    ) {
    }

    public function index(Request $request): View
    {
        $company = $request->user()->company;

        return view('company.invoices.index', [
            'company' => $company,
            'invoices' => $company->invoices()->with('agent')->latest()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $company = $request->user()->company->load('agents');

        return view('company.invoices.create', [
            'company' => $company,
            'agents' => $company->agents->sortBy('name'),
        ]);
    }

    public function store(StoreInvoiceRequest $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_unless($company->agents()->whereKey($request->integer('agent_id'))->exists(), 403);

        $invoice = DB::transaction(function () use ($request, $company) {
            $subtotal = collect($request->validated('items'))
                ->sum(fn (array $item): float => (int) $item['quantity'] * (float) $item['unit_amount']);

            $fees = $this->fees->forAmount($subtotal);

            $invoice = $company->invoices()->create([
                'agent_id' => $request->integer('agent_id'),
                'number' => 'INV-'.str_pad((string) ((Invoice::max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
                'status' => $request->boolean('send_now') ? Invoice::STATUS_SENT : Invoice::STATUS_DRAFT,
                'title' => $request->string('title')->toString(),
                'description' => $request->string('description')->toString(),
                'subtotal_amount' => $subtotal,
                'total_amount' => $subtotal,
                'platform_fee_amount' => $fees->platformFeeAmount,
                'payload_fee_amount' => $fees->payloadFeeAmount,
                'net_amount' => $fees->netAmount,
                'due_date' => $request->input('due_date'),
            ]);

            foreach ($request->validated('items') as $item) {
                $invoice->items()->create([
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_amount' => $item['unit_amount'],
                    'line_total' => (int) $item['quantity'] * (float) $item['unit_amount'],
                ]);
            }

            if ($request->boolean('send_now')) {
                $invoice = $this->invoicePayments->prepareForDelivery($invoice);
                Mail::to($invoice->agent->email)->send(new InvoicePaymentLinkMail($invoice));
            }

            return $invoice;
        });

        return redirect()->route('company.invoices.show', $invoice)->with('status', 'Invoice created successfully.');
    }

    public function show(Request $request, Invoice $invoice): View
    {
        abort_unless($invoice->company_id === $request->user()->company_id, 403);

        return view('company.invoices.show', [
            'invoice' => $invoice->load(['company', 'agent', 'items', 'payments']),
        ]);
    }
}
