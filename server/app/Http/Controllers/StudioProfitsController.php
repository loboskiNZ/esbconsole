<?php

namespace App\Http\Controllers;

use App\Services\PerformanceProfitReportService;
use Illuminate\View\View;

class StudioProfitsController extends Controller
{
    public function index(PerformanceProfitReportService $report): View
    {
        $ready = $report->ready();

        return view('studio.profits.index', [
            'ready' => $ready,
            'tables' => $ready ? $report->tables() : [],
        ]);
    }
}
