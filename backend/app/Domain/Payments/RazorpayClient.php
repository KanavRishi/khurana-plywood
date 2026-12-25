<?php

namespace App\Domain\Payments;

use App\Support\BusinessException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RazorpayClient
{
    private function http(): PendingRequest
    {
        $c = config('shop.razorpay');

        return Http::baseUrl($c['base_url'])->withBasicAuth($c['key_id'], $c['key_secret'])->timeout(20)->acceptJson()->asJson();
    }

    private function ok(Response $r): array
    {
        if ($r->failed()) {
            Log::error('Razorpay request failed', ['status' => $r->status(), 'code' => $r->json('error.code'), 'description' => $r->json('error.description')]);
            throw new BusinessException('The payment service did not respond as expected. Please try again.', 'gateway', 502);
        }

        return $r->json();
    }

    public function createOrder(int $paise, string $receipt): array
    {
        return $this->ok($this->http()->post('/orders', ['amount' => $paise, 'currency' => 'INR', 'receipt' => $receipt]));
    }

    public function payment(string $id): array { return $this->ok($this->http()->get("/payments/$id")); }

    public function capture(string $id, int $paise): array { return $this->ok($this->http()->post("/payments/$id/capture", ['amount' => $paise, 'currency' => 'INR'])); }

    public function refund(string $paymentId, int $paise, string $key): array
    {
        return $this->ok($this->http()->withHeaders(['X-Refund-Idempotency' => $key])->post("/payments/$paymentId/refund", ['amount' => $paise, 'receipt' => $key]));
    }

    public function validCheckoutSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', "$orderId|$paymentId", (string) config('shop.razorpay.key_secret')), $signature);
    }

    public function validWebhookSignature(string $rawBody, string $signature): bool
    {
        $secret = (string) config('shop.razorpay.webhook_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }
}
