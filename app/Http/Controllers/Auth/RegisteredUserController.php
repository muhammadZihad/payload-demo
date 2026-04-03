<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Company;
use App\Models\ProcessingAccount;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'organization_name' => ['required', 'string', 'max:255'],
            'actor_type' => ['required', Rule::in(['company', 'agent'])],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($request) {
            if ($request->string('actor_type')->toString() === 'company') {
                $company = Company::create([
                    'name' => $request->string('organization_name')->toString(),
                    'email' => $request->string('email')->toString(),
                    'payload_customer_id' => 'cmp_cus_demo_'.str()->lower(str()->random(8)),
                ]);

                $company->processingAccount()->create([
                    'provider' => 'payload',
                    'status' => ProcessingAccount::STATUS_NOT_STARTED,
                    'details' => ['mode' => 'demo'],
                ]);

                return User::create([
                    'name' => $request->string('name')->toString(),
                    'email' => $request->string('email')->toString(),
                    'password' => Hash::make($request->string('password')->toString()),
                    'actor_type' => 'company',
                    'company_id' => $company->id,
                ]);
            }

            $agent = Agent::create([
                'name' => $request->string('organization_name')->toString(),
                'email' => $request->string('email')->toString(),
                'payload_customer_id' => 'agt_cus_demo_'.str()->lower(str()->random(8)),
            ]);

            $agent->processingAccount()->create([
                'provider' => 'payload',
                'status' => ProcessingAccount::STATUS_NOT_STARTED,
                'details' => ['mode' => 'demo'],
            ]);

            return User::create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => Hash::make($request->string('password')->toString()),
                'actor_type' => 'agent',
                'agent_id' => $agent->id,
            ]);
        });

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
