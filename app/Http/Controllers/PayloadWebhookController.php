<?php

namespace App\Http\Controllers;

use App\Services\PayloadWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class PayloadWebhookController extends Controller
{
    public function __construct(private readonly PayloadWebhookService $webhooks) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $event = $this->webhooks->ingest($request->all());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage(),
            ], 500);
        }

        return response()->json([
            'ok' => true,
            'event_id' => $event->id,
            'status' => $event->handling_status,
        ]);
    }
}
