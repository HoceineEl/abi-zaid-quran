<?php

namespace App\Http\Controllers;

use App\Filament\Association\Pages\AbsenceReport;
use App\Services\AbsenceReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AbsenceReportPrintController extends Controller
{
    public function show(Request $request, AbsenceReportService $service): View
    {
        abort_unless(AbsenceReport::canAccess(), 403);

        $filters = $request->validate([
            'period' => ['nullable', 'in:'.implode(',', array_keys(AbsenceReportService::PERIODS))],
            'date' => ['nullable', 'date'],
            'month' => ['nullable', 'date_format:Y-m'],
            'school_year' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'teacher_id' => ['nullable', 'integer'],
            'group_id' => ['nullable', 'integer'],
            'memorizer_id' => ['nullable', 'integer'],
        ]);

        return view('reports.absence-print', [
            'report' => $service->build($filters, $request->user()),
            'autoPrint' => ! $request->boolean('preview'),
        ]);
    }
}
