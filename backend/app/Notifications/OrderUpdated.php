<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId, public string $status) { $this->afterCommit(); }

    public function via(object $n): array { return $n instanceof \App\Models\User ? ['mail', 'database'] : ['mail']; }

    public function toMail(object $n): MailMessage
    {
        $o = Order::findOrFail($this->orderId);
        $prefix = $o->locale === 'en' ? '' : "/$o->locale";

        return (new MailMessage)->subject(__('order.subject', ['number' => $o->number, 'status' => __("order.status.$this->status")]))
            ->greeting(__('order.greeting', ['name' => $o->customer_name]))
            ->line(__("order.line.$this->status"))
            ->line(__('order.total', ['amount' => '₹'.number_format((float) $o->grand_total, 2)]))
            ->action(__('order.view'), config('shop.frontend_url')."$prefix/order/$o->access_token")
            ->salutation('Khurana Plywood');
    }

    public function toArray(object $n): array { return ['order_id' => $this->orderId, 'number' => Order::whereKey($this->orderId)->value('number'), 'status' => $this->status]; }
}
