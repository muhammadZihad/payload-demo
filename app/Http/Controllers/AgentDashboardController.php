<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class AgentDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $agent = $request->user()->agent->load(['companies', 'invoices.company', 'bills.company', 'processingAccount']);

        return view('agent.dashboard', [
            'agent' => $agent,
            'recentInvoices' => $agent->invoices->sortByDesc('created_at')->take(5),
            'recentBills' => $agent->bills->sortByDesc('created_at')->take(5),
        ]);
    }
}
