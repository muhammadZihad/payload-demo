<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAgentRequest;
use App\Models\Agent;
use App\Models\ProcessingAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class CompanyAgentController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->company->load('agents.processingAccount');

        return view('company.agents.index', [
            'company' => $company,
            'agents' => $company->agents->sortBy('name'),
        ]);
    }

    public function store(StoreAgentRequest $request): RedirectResponse
    {
        $company = $request->user()->company;
        $agent = Agent::create($request->validated() + [
            'payload_customer_id' => 'agt_cus_demo_'.str()->lower(str()->random(8)),
        ]);

        $agent->processingAccount()->create([
            'provider' => 'payload',
            'status' => ProcessingAccount::STATUS_INCOMPLETE,
            'details' => ['mode' => 'demo'],
        ]);

        User::create([
            'name' => $agent->name,
            'email' => $agent->email,
            'password' => Hash::make('password'),
            'actor_type' => 'agent',
            'agent_id' => $agent->id,
        ]);

        $company->agents()->syncWithoutDetaching([$agent->id]);

        return back()->with('status', 'Agent created and linked to the company.');
    }

    public function destroy(Request $request, Agent $agent): RedirectResponse
    {
        $request->user()->company->agents()->detach($agent->id);

        return back()->with('status', 'Agent removed from the company roster.');
    }
}
