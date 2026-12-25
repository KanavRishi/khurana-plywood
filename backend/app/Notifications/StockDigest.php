<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StockDigest extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $rows, public int $total) {}

    public function via(object $n): array { return ['mail']; }

    public function toMail(object $n): MailMessage
    {
        $m = (new MailMessage)->subject("$this->total items to reorder")->line('Based on recent sales, these items need ordering soon:');
        foreach ($this->rows as $r) {
            $m->line("**$r[name] $r[label]** ($r[sku]): $r[available] left, suggested order $r[suggested] $r[unit]");
        }

        return $m->action('Open reorder list', config('shop.frontend_url').'/admin/insights')->salutation('Khurana Plywood');
    }
}
