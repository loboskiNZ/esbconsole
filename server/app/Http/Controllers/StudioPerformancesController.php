<?php

namespace App\Http\Controllers;

use App\Exceptions\StudioMusicianNotLinkedException;
use App\Http\Requests\StorePerformanceRsvpRequest;
use App\Http\Requests\StoreStudioPerformanceRequest;
use App\Http\Requests\UpdateStudioPerformanceRequest;
use App\Models\Performance;
use App\Services\PerformanceCapacityService;
use App\Services\PerformanceIcsExportService;
use App\Services\StudioMusicianResolverService;
use App\Services\StudioPerformanceRsvpService;
use App\Services\StudioPerformanceService;
use App\Services\StudioScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StudioPerformancesController extends Controller
{
    public function index(StudioPerformanceService $performances): View
    {
        return view('studio.performances.index', [
            'performances' => $performances->performancesForPortal(),
            'isDirector' => auth()->user()?->isDirector() ?? false,
        ]);
    }

    public function create(Request $request, StudioPerformanceService $performances): View
    {
        return view('studio.performances.create', [
            'shows' => $performances->selectableShowsForPortal(),
            'musicians' => $performances->activeMusiciansForPortal(),
            'attendingMusicianIds' => [],
            'prefillDate' => $this->resolvePrefillDate($request->query('date')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncAttendance(StudioPerformanceRsvpService $rsvp, Performance $performance, array $payload): void
    {
        if (! array_key_exists('attending_musician_ids', $payload)) {
            return;
        }

        $rsvp->syncDirectorAttendance($performance, $payload['attending_musician_ids']);
    }

    private function profitLabel(Performance $performance): ?string
    {
        if (! Schema::hasTable('performance_profits')) {
            return null;
        }

        $performance->loadMissing('recordedProfit');
        $profit = $performance->recordedProfit;

        if ($profit === null || (int) $profit->amount_minor <= 0) {
            return '—';
        }

        return $profit->formatted();
    }

    private function resolvePrefillDate(mixed $date): ?string
    {
        if (! is_string($date) || $date === '') {
            return null;
        }

        $parsed = \DateTime::createFromFormat('Y-m-d', $date);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $date;
    }

    public function store(
        StoreStudioPerformanceRequest $request,
        StudioPerformanceService $performances,
        StudioPerformanceRsvpService $rsvp,
    ): RedirectResponse {
        $payload = $request->validatedPayload();
        $performance = $performances->createPerformance($payload);
        $this->syncAttendance($rsvp, $performance, $payload);

        return redirect()
            ->route('studio.performances.show', $performance)
            ->with('performance_created', true);
    }

    public function show(
        Performance $performance,
        StudioPerformanceService $performances,
        StudioMusicianResolverService $musicians,
        StudioPerformanceRsvpService $rsvp,
        StudioScheduleService $schedule,
        PerformanceCapacityService $capacity,
    ): View {
        $user = auth()->user();
        $musician = $musicians->musicianForUser($user);
        $portalPerformance = $performances->performanceForPortal($performance->id);
        $assignment = $rsvp->assignmentForMusician($portalPerformance, $musician);

        return view('studio.performances.show', [
            'performance' => $portalPerformance,
            'availabilityAssignments' => $performances->availabilityAssignmentsForPerformance($performance->id),
            'isDirector' => $user?->isDirector() ?? false,
            'hasMusicianLink' => $musician !== null,
            'rsvpAssignment' => $assignment,
            'rsvpLabel' => $rsvp->rsvpLabelForAssignment($assignment),
            'scheduleCard' => $schedule->serializePerformanceCard($portalPerformance, $assignment),
            'ticketingCapacity' => ($user?->isDirector() ?? false) ? $capacity->snapshot($portalPerformance) : null,
            'profitLabel' => $this->profitLabel($portalPerformance),
        ]);
    }

    public function edit(Performance $performance, StudioPerformanceService $performances): View
    {
        $portalPerformance = $performances->performanceForPortal($performance->id);

        if (Schema::hasTable('performance_profits')) {
            $portalPerformance->load('recordedProfit');
        }

        return view('studio.performances.edit', [
            'performance' => $portalPerformance,
            'shows' => $performances->selectableShowsForPortal(),
            'musicians' => $performances->activeMusiciansForPortal(),
            'attendingMusicianIds' => $performances->attendingMusicianIds($portalPerformance->id),
        ]);
    }

    public function update(
        UpdateStudioPerformanceRequest $request,
        Performance $performance,
        StudioPerformanceService $performances,
        StudioPerformanceRsvpService $rsvp,
    ): RedirectResponse {
        $payload = $request->validatedPayload();
        $updated = $performances->updatePerformance($performance, $payload);
        $this->syncAttendance($rsvp, $updated, $payload);

        return redirect()
            ->route('studio.performances.show', $updated)
            ->with('performance_updated', true);
    }

    public function rsvp(
        StorePerformanceRsvpRequest $request,
        Performance $performance,
        StudioPerformanceRsvpService $rsvp,
    ): RedirectResponse {
        try {
            $rsvp->submitRsvp(auth()->user(), $performance, $request->validatedPayload());
        } catch (StudioMusicianNotLinkedException $exception) {
            return back()->with('rsvp_error', $exception->getMessage());
        }

        return back()->with('rsvp_saved', true);
    }

    public function calendar(
        Performance $performance,
        StudioPerformanceService $performances,
        PerformanceIcsExportService $ics,
    ): Response {
        $portalPerformance = $performances->performanceForPortal($performance->id);
        $body = $ics->build($portalPerformance);

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="performance-'.$portalPerformance->public_id.'.ics"',
        ]);
    }
}
