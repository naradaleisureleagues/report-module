<?php

use Illuminate\Support\Facades\Route;
use LeisureLeagues\ReportModule\Controllers\Cms\FinancialReportController as CmsFinancialReportController;

Route::prefix('api/base/cms')
    ->middleware(['auth.ll_api'])
    ->group(function () {
        Route::get('reports/financial', [CmsFinancialReportController::class, 'index'])
            ->middleware('role.permission:reports.financial');
    });
