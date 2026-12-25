@extends('pdf.layout')
@section('body')
@php $s = $inv->seller; $m = fn ($v) => '₹'.number_format((float) $v, 2); $b = $o->billing_address; $sh = $o->shipping_address; @endphp
<table><tr><td><h1>{{ $s['legal_name'] }}</h1>{{ $s['store_name'] }}<br>{{ $s['address'] }} {{ $s['city'] }} {{ $s['pincode'] }}<br>{{ $s['state'] }}<br>GSTIN: <b>{{ $s['gstin'] }}</b><br>{{ $s['phone'] }} {{ $s['email'] }}</td>
<td class="r" style="vertical-align:top"><div class="b" style="font-size:14px">TAX INVOICE</div>Invoice no: <b>{{ $inv->number }}</b><br>Date: {{ $inv->issued_at->format('d M Y') }}<br>Order: {{ $o->number }}<br>Place of supply: {{ $o->place_of_supply }}<br>Reverse charge: No</td></tr></table><br>
<table class="box"><tr><td><div class="m">Bill to</div><b>{{ $o->business_name ?: ($b['name'] ?? $o->customer_name) }}</b><br>{{ $b['line1'] ?? '' }} {{ $b['line2'] ?? '' }}<br>{{ $b['city'] ?? '' }} {{ $b['state'] ?? '' }} {{ $b['pincode'] ?? '' }}<br>{{ $o->phone }}@if($o->gstin)<br>GSTIN: <b>{{ $o->gstin }}</b>@endif</td>
<td><div class="m">Ship to</div>@if($sh)<b>{{ $sh['name'] }}</b><br>{{ $sh['line1'] }} {{ $sh['line2'] ?? '' }}<br>{{ $sh['city'] }} {{ $sh['state'] }} {{ $sh['pincode'] }}<br>{{ $sh['phone'] }}@else Collected from store @endif</td></tr></table><br>
<table class="g"><tr><th>#</th><th>Item</th><th>HSN</th><th class="r">Qty</th><th class="r">Rate (incl. GST)</th><th class="r">Discount</th><th class="r">Taxable</th><th class="r">GST</th><th class="r">Total</th></tr>
@foreach($o->items as $n => $i)<tr><td>{{ $n + 1 }}</td><td><b>{{ $i->product_name }}</b><br>{{ $i->variant_label }} <span class="m">{{ $i->sku }}</span></td><td>{{ $i->hsn_code }}</td><td class="r">{{ \App\Support\Num::plain($i->quantity) }} {{ $i->unit }}</td><td class="r">{{ $m($i->unit_price) }}</td><td class="r">{{ $m($i->discount) }}</td><td class="r">{{ $m($i->taxable_value) }}</td><td class="r">{{ $m($i->tax_amount) }}<br><span class="m">{{ \App\Support\Num::plain($i->gst_rate) }}%</span></td><td class="r">{{ $m($i->line_total) }}</td></tr>@endforeach
@if((float) $o->delivery_charge > 0)<tr><td></td><td>Delivery</td><td colspan="6"></td><td class="r">{{ $m($o->delivery_charge) }}</td></tr>@endif
</table>
<table class="tot" style="width:46%;margin-left:54%;margin-top:8px"><tr><td>Taxable value</td><td class="r">{{ $m($inv->taxable_total) }}</td></tr>
@if((float) $inv->igst > 0)<tr><td>IGST</td><td class="r">{{ $m($inv->igst) }}</td></tr>@else<tr><td>CGST</td><td class="r">{{ $m($inv->cgst) }}</td></tr><tr><td>SGST</td><td class="r">{{ $m($inv->sgst) }}</td></tr>@endif
<tr class="b" style="font-size:12px"><td style="border-top:1px solid #173F35">Total</td><td class="r" style="border-top:1px solid #173F35">{{ $m($inv->grand_total) }}</td></tr></table>
<p class="m">This is a computer-generated invoice.</p>
@endsection
