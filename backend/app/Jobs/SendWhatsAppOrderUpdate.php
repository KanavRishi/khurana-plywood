<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;

/** Sends the approved "order update" template: {{1}} name, {{2}} order number, {{3}} status. Does nothing until WhatsApp is configured. */
class SendWhatsAppOrderUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 300];

    public function __construct(public int $orderId, public string $status) { $this->afterCommit(); }

    public function handle(): void
    {
        $c = config('shop.whatsapp');
        if (! $c['token'] || ! $c['phone_number_id']) {
            return;
        }
        $o = Order::findOrFail($this->orderId);
        $to = preg_replace('/\D/', '', $o->phone);
        $text = fn ($t) => ['type' => 'text', 'text' => $t];
        Http::withToken($c['token'])->timeout(15)->post("$c[base_url]/$c[phone_number_id]/messages", ['messaging_product' => 'whatsapp', 'to' => strlen($to) === 10 ? "91$to" : $to, 'type' => 'template',
            'template' => ['name' => $c['order_template'], 'language' => ['code' => $o->locale], 'components' => [['type' => 'body', 'parameters' => [$text($o->customer_name), $text($o->number), $text(__("order.status.$this->status", [], $o->locale))]]]]])->throw();
    }
}
