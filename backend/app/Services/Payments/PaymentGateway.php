<?php

namespace App\Services\Payments;

use App\Models\RechargeOrder;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /** @return array{provider:string,status:string,instructions:string} */
    public function createIntent(RechargeOrder $order): array;

    public function verifyWebhook(Request $request): bool;
}
