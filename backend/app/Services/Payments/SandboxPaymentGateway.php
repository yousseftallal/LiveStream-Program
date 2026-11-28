<?php

namespace App\Services\Payments;

use App\Models\RechargeOrder;
use Illuminate\Http\Request;

class SandboxPaymentGateway implements PaymentGateway
{
    public function createIntent(RechargeOrder $order): array
    {
        return [
            'provider' => 'sandbox',
            'status' => 'pending',
            'instructions' => 'No payment was processed. Configure and verify a payment provider before accepting funds.',
        ];
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = config('payment.webhook_secret');
        $signature = $request->header('X-Sandbox-Signature');

        if (! is_string($secret) || $secret === '' || ! is_string($signature) || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $signature);
    }
}
