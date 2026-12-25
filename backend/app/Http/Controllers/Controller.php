<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function page($paginator, ?callable $map = null): array
    {
        return ['data' => $map ? array_map($map, $paginator->items()) : $paginator->items(), 'meta' => ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage(), 'total' => $paginator->total(), 'per_page' => $paginator->perPage()]];
    }

    /** Decimal text with up to $places places: keeps floats out of money and stock. */
    protected static function dec(int $places = 2, bool $positive = false): array
    {
        return ['regex:/^\d{1,10}(\.\d{1,'.$places.'})?$/', ...($positive ? ['numeric', 'gt:0'] : ['numeric'])];
    }

    protected static function gstinRule(): \Closure
    {
        return fn ($a, $v, $fail) => \App\Support\Gstin::valid($v) ? null : $fail(__('That GSTIN is not valid. Please check each character.'));
    }

    protected static function addressRules(string $p, bool $required): array
    {
        $r = $required ? 'required' : 'nullable';

        return [$p => [$r, 'array:name,phone,line1,line2,city,state,pincode'], "$p.name" => ["required_with:$p", 'string', 'max:120'], "$p.phone" => ["required_with:$p", 'regex:/^(\+?91)?[6-9]\d{9}$/'],
            "$p.line1" => ["required_with:$p", 'string', 'max:200'], "$p.line2" => ['nullable', 'string', 'max:200'], "$p.city" => ["required_with:$p", 'string', 'max:80'],
            "$p.state" => ["required_with:$p", \Illuminate\Validation\Rule::in(\App\Support\Gstin::STATES)], "$p.pincode" => ["required_with:$p", 'regex:/^[1-9]\d{5}$/']];
    }
}
