<?php

namespace App\Features\Reporting\Controllers;

use App\Features\Reporting\Actions\ManageEventRevenue;
use App\Features\Reporting\Models\EventRevenueExpense;
use App\Features\Reporting\Models\EventRevenueSetting;
use App\Features\Reporting\Requests\AddEventRevenueExpenseRequest;
use App\Features\Reporting\Requests\MediaSalesReportRequest;
use App\Features\Reporting\Requests\SaveEventRevenueRequest;
use App\Features\Reporting\Services\EventRevenueCatalogue;
use App\Features\Reporting\Services\EventRevenueCosts;
use App\Features\Reporting\Services\EventRevenueExport;
use App\Features\Reporting\Services\EventRevenueReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminEventRevenueController extends Controller
{
    public function export(MediaSalesReportRequest $request, EventRevenueReport $report, EventRevenueExport $export): StreamedResponse
    {
        $data = $report->report($request->validated());

        return response()->streamDownload(fn () => $export->write($data), 'dancepro-'.$data['kind'].'-event-revenue-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    public function show(string $kind, string $eventUuid, EventRevenueCatalogue $catalogue, EventRevenueCosts $costs, EventRevenueReport $report): Response
    {
        Gate::authorize('manageScheduling');
        $event = $catalogue->find($kind, $eventUuid);
        $setting = EventRevenueSetting::query()->where('kind', $kind)->where('event_uuid', $eventUuid)->first();
        $calculated = $costs->calculate($event, $setting);
        $summary = $report->report(['kind' => $kind])['rows']->firstWhere('uuid', $eventUuid);
        $expenses = EventRevenueExpense::query()->where('kind', $kind)->where('event_uuid', $eventUuid)->orderByDesc('expense_date')->get();

        return response()->view('admin.media.event-revenue-edit', compact('event', 'setting', 'calculated', 'expenses', 'summary'))->header('Cache-Control', 'private, no-store');
    }

    public function update(SaveEventRevenueRequest $request, string $kind, string $eventUuid, EventRevenueCatalogue $catalogue, ManageEventRevenue $action): RedirectResponse
    {
        $action->settings($request->user(), $catalogue->find($kind, $eventUuid), $request->validated());

        return back()->with('status', 'Event revenue settings saved.');
    }

    public function addExpense(AddEventRevenueExpenseRequest $request, string $kind, string $eventUuid, EventRevenueCatalogue $catalogue, ManageEventRevenue $action): RedirectResponse
    {
        $action->expense($request->user(), $catalogue->find($kind, $eventUuid), $request->validated());

        return back()->with('status', 'Expense added.');
    }

    public function voidExpense(Request $request, string $kind, string $eventUuid, EventRevenueExpense $expense, EventRevenueCatalogue $catalogue, ManageEventRevenue $action): RedirectResponse
    {
        Gate::authorize('manageScheduling');
        $action->voidExpense($request->user(), $catalogue->find($kind, $eventUuid), $expense);

        return back()->with('status', 'Expense voided. The original entry is retained.');
    }
}
