<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown when an atomic quota or subscription check fails inside a transaction.
 */
class SubscriptionQuotaException extends RuntimeException
{
    /**
     * @param  array{allowed: bool, code: ?string, message: ?string, limit: ?int, current: int, subscription_status?: ?string}  $check
     */
    public function __construct(
        public readonly string $resource,
        public readonly array $check,
    ) {
        parent::__construct($check['message'] ?? 'Kuota paket perusahaan Anda telah tercapai.');
    }

    public function toApiResponse(): JsonResponse
    {
        return response()->json([
            'status' => false,
            'code' => $this->check['code'],
            'resource' => $this->resource,
            'limit' => $this->check['limit'],
            'current' => $this->check['current'],
            'subscription_status' => $this->check['subscription_status'] ?? null,
            'message' => $this->getMessage(),
        ], 403);
    }
}
