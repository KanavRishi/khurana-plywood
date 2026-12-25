@extends('pdf.layout')
@section('body')
@php $sh = $o->shipping_address; @endphp
<table><tr><td><h1>Packing slip</h1>{{ \App\Support\Settings::get('store_name') }}</td><td class="r"><b style="font-size:14px">{{ $o->number }}</b><br>{{ $o->created_at->format('d M Y') }}</td></tr></table><br>
<b>@if($sh){{ $sh['name'] }}</b><br>{{ $sh['line1'] }} {{ $sh['line2'] ?? '' }}, {{ $sh['city'] }}, {{ $sh['state'] }} {{ $sh['pincode'] }}<br>{{ $sh['phone'] }}@else{{ $o->customer_name }}</b><br>Store pickup, {{ $o->phone }}@endif
@if($o->delivery_instructions)<p><b>Delivery instructions:</b> {{ $o->delivery_instructions }}</p>@endif<br><br>
<table class="g"><tr><th style="width:30px">Done</th><th>Item</th><th>SKU</th><th class="r">Ordered</th><th class="r">Left to send</th></tr>
@foreach($o->items as $i)<tr><td><div style="width:12px;height:12px;border:1px solid #333"></div></td><td><b>{{ $i->product_name }}</b><br>{{ $i->variant_label }}</td><td>{{ $i->sku }}</td><td class="r">{{ \App\Support\Num::plain($i->quantity) }} {{ $i->unit }}</td><td class="r">{{ \App\Support\Num::plain(\App\Support\Num::qty(\App\Support\Num::milli($i->base_quantity) - \App\Support\Num::milli($i->shipped_quantity))) }}</td></tr>@endforeach</table>
<br><br><table><tr><td>Packed by: ____________________</td><td class="r">Received by: ____________________</td></tr></table>
@endsection
