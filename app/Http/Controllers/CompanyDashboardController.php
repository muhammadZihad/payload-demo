<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $company = $request->user()->company->load(['agents', 'invoices.agent', 'bills.agent', 'paymentMethods', 'processingAccount']);

        return view('company.dashboard', [
            'company' => $company,
            'recentInvoices' => $company->invoices->sortByDesc('created_at')->take(5),
            'recentBills' => $company->bills->sortByDesc('created_at')->take(5),
        ]);
    }
}
