<?php

namespace App\Domain\Orders;

use App\Models\Invoice;
use App\Models\Order;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Sequence;
use App\Support\Settings;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    /** Issued once goods have been confirmed. The number and seller details never change afterwards. */
    public function issue(Order $order): Invoice
    {
        return DB::transaction(function () use ($order) {
            $o = Order::with('items')->lockForUpdate()->findOrFail($order->id);
            if ($inv = $o->invoice) {
                return $inv;
            }
            if (in_array($o->status, ['pending', 'payment_processing', 'cancelled'], true)) {
                throw new BusinessException('The invoice is ready once the order is confirmed.', 'invoice');
            }
            if (array_intersect(Settings::missing(), ['legal_name', 'gstin', 'state'])) {
                throw new BusinessException('Tax invoices need the shop\'s legal name, GSTIN and state. Add them in Settings.', 'invoice');
            }
            $t = $this->tax($o);

            return Invoice::create(['number' => Sequence::invoice(), 'order_id' => $o->id, 'issued_at' => now(), 'grand_total' => $o->grand_total,
                'seller' => array_intersect_key(Settings::all(), array_flip(['legal_name', 'store_name', 'address', 'city', 'state', 'pincode', 'phone', 'email', 'gstin']))] + $t);
        });
    }

    /** Same state as the shop: half CGST, half SGST. Different state: IGST. */
    public function tax(Order $o): array
    {
        $tax = Num::paise($o->tax_total);
        $inter = strcasecmp((string) $o->place_of_supply, (string) Settings::get('state')) !== 0;
        $half = intdiv($tax, 2);

        return ['taxable_total' => Num::money(Num::paise($o->grand_total) - $tax), 'cgst' => Num::money($inter ? 0 : $half), 'sgst' => Num::money($inter ? 0 : $tax - $half), 'igst' => Num::money($inter ? $tax : 0)];
    }

    public function pdf(string $view, array $data, string $orientation = 'portrait'): string
    {
        $d = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'isPhpEnabled' => false]);
        $d->loadHtml(view($view, $data)->render(), 'UTF-8');
        $d->setPaper('A4', $orientation);
        $d->render();

        return $d->output();
    }
}
