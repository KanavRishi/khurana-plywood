<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\InvoiceService;
use App\Domain\Reports\ReportService;
use App\Http\Controllers\Controller;
use App\Support\Settings;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    public function __construct(private ReportService $svc) {}

    private function dates(Request $r): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $to = Carbon::parse($d['to'] ?? today());
        $from = Carbon::parse($d['from'] ?? $to->copy()->subDays(29));
        abort_if($from->diffInDays($to) > 1100, 422, 'Choose a range of three years or less.');

        return [$from, $to];
    }

    public function dashboard(Request $r) { return $this->svc->dashboard(...[...$this->dates($r), $r->user()->allows('costs.view')]) + ['missing_settings' => Settings::missing()]; }

    public function insights(Request $r) { return $this->svc->insights($r->user()->allows('costs.view')); }

    public function index(Request $r) { return ['data' => array_values(array_map(fn ($k, $v) => ['key' => $k, 'title' => $v[0]], array_keys($a = array_filter(ReportService::REPORTS, fn ($v) => ! $v[1] || $r->user()->allows('costs.view'))), $a))]; }

    public function show(Request $r, string $key, InvoiceService $pdf)
    {
        $def = ReportService::REPORTS[$key] ?? abort(404);
        abort_if($def[1] && ! $r->user()->allows('costs.view'), 403, 'Your role does not allow this.');
        [$from, $to] = $this->dates($r);
        $rep = $this->svc->run($key, $from, $to);
        $name = "$key-{$from->toDateString()}-to-{$to->toDateString()}";

        return match ($f = $r->query('format')) {
            'csv', 'xlsx' => response()->download(Sheet::write($f, array_column($rep['columns'], 1), $rep['rows']), "$name.$f")->deleteFileAfterSend(),
            'pdf' => response($pdf->pdf('pdf.report', $rep + ['from' => $from, 'to' => $to], 'landscape'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"$name.pdf\""]),
            default => $rep,
        };
    }
}
