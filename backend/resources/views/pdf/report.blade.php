@extends('pdf.layout')
@section('body')
<h1>{{ $title }}</h1><p class="m">{{ \App\Support\Settings::get('store_name') }}, {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}</p>
<table class="g"><tr>@foreach($columns as $c)<th class="{{ in_array($c[2], ['money','qty','int']) ? 'r' : '' }}">{{ $c[1] }}</th>@endforeach</tr>
@forelse($rows as $r)<tr>@foreach($columns as $c)<td class="{{ in_array($c[2], ['money','qty','int']) ? 'r' : '' }}">{{ $c[2] === 'money' ? '₹'.number_format((float) $r[$c[0]], 2) : ($c[2] === 'qty' ? \App\Support\Num::plain($r[$c[0]]) : $r[$c[0]]) }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">Nothing to report for these dates.</td></tr>@endforelse</table>
@endsection
