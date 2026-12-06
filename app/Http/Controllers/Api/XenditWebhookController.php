<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SubscriptionService;
use App\Services\XenditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class XenditWebhookController extends Controller
{
    public function __construct(
        protected XenditService $xenditService,
        protected SubscriptionService $subscriptionService
    ) {}

    /**
     * Handle Xendit Invoice webhook callback (PAID / EXPIRED / etc.).
     */
    public function handleInvoice(Request $request)
    {
        $callbackToken = $request->header('x-callback-token');

        if (!$this->xenditService->verifyCallbackToken($callbackToken)) {
            Log::warning('Xendit webhook ditolak karena x-callback-token tidak valid.');

            return response()->json([
                'status' => false,
                'message' => 'Invalid callback token.',
            ], 401);
        }

        try {
            $transaction = $this->subscriptionService->processXenditStatusPayload($request->all());

            return response()->json([
                'status' => true,
                'message' => 'Webhook processed.',
                'data' => [
                    'external_id' => $transaction->external_id,
                    'status' => $transaction->status,
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 404);
        }
    }
}
