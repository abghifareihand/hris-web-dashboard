<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces SaaS subscription status (expired blocker), feature locks, and resource quotas on Mobile API routes.
 */
class CheckApiSubscription
{
    public function __construct(protected SubscriptionService $subscriptionService) {}

    /**
     * @param  string|null  $mode  null (expired check only) | 'feature' | 'quota'
     * @param  string|null  $target feature key or resource name
     */
    public function handle(Request $request, Closure $next, ?string $mode = null, ?string $target = null): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        $company = $user->getCompany();
        if (!$company) {
            return $next($request);
        }

        $subscription = $this->subscriptionService->resolveSubscription($company);

        if ($subscription->effective_status === 'expired') {
            return response()->json([
                'status' => false,
                'code' => 'SUBSCRIPTION_EXPIRED',
                'subscription_status' => 'expired',
                'message' => 'Langganan akun perusahaan Anda telah berakhir. Silakan perpanjang langganan atau beralih ke akun Free untuk melanjutkan.',
            ], 403);
        }

        if ($mode === 'feature' && $target) {
            $check = $this->subscriptionService->checkFeatureAccess($company, $target);
            if (!$check['allowed']) {
                return response()->json([
                    'status' => false,
                    'code' => $check['code'],
                    'feature' => $target,
                    'subscription_status' => $subscription->effective_status,
                    'message' => $check['message'],
                ], 403);
            }
        }

        if ($mode === 'quota' && $target) {
            $check = $this->subscriptionService->checkResourceQuota($company, $target);
            if (!$check['allowed']) {
                return response()->json([
                    'status' => false,
                    'code' => $check['code'],
                    'resource' => $target,
                    'limit' => $check['limit'],
                    'current' => $check['current'],
                    'subscription_status' => $subscription->effective_status,
                    'message' => $check['message'],
                ], 403);
            }
        }

        return $next($request);
    }
}
