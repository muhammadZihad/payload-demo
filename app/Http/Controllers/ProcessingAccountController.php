<?php

namespace App\Http\Controllers;

use App\Services\ProcessingAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ProcessingAccountController extends Controller
{
    public function __construct(private readonly ProcessingAccountService $processingAccounts) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $owner = $user->isCompany() ? $user->company->load('processingAccount') : $user->agent->load('processingAccount');

        return view('processing.show', [
            'owner' => $owner,
            'actorType' => $user->actor_type,
            'payloadClientKey' => config('payload.client_key'),
            'payloadConfigured' => filled(config('payload.secret_key')),
            'autostart' => $request->boolean('autostart'),
            'hasExistingPayloadAccount' => filled($owner->processingAccount?->payload_account_id),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $user = $request->user();
        $owner = $user->isCompany() ? $user->company : $user->agent;
        $this->processingAccounts->begin($owner);

        return redirect()
            ->route('processing.show', ['autostart' => 1])
            ->with('status', 'Opening a new embedded Payload onboarding application.');
    }

    public function sync(Request $request): RedirectResponse
    {
        $user = $request->user();
        $owner = $user->isCompany() ? $user->company : $user->agent;
        try {
            $this->processingAccounts->sync($owner);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['processing' => $exception->getMessage()]);
        }

        return back()->with('status', 'Processing account status synced.');
    }

    public function token(Request $request): JsonResponse
    {
        $user = $request->user();
        $owner = $user->isCompany() ? $user->company : $user->agent;

        try {
            $clientToken = $this->processingAccounts->createClientToken($owner);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'client_token' => $clientToken,
        ]);
    }

    public function complete(Request $request): JsonResponse
    {
        $request->validate([
            'payload_account_id' => ['required', 'string'],
        ]);

        $user = $request->user();
        $owner = $user->isCompany() ? $user->company : $user->agent;

        try {
            $processingAccount = $this->processingAccounts->complete($owner, $request->string('payload_account_id')->toString());
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => $processingAccount->status,
        ]);
    }
}
