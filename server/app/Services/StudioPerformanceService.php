<?php

namespace App\Services;

use App\Models\Musician;
use App\Models\Performance;
use App\Models\PerformanceAssignment;
use App\Models\PerformanceProfit;
use App\Models\Show;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StudioPerformanceService
{
    public function __construct(
        private readonly StudioShowService $shows,
    ) {}

    /**
     * @return Collection<int, Performance>
     */
    public function performancesForPortal(?int $bandId = null): Collection
    {
        $bandId ??= (int) config('portal.band_id', 1);

        return Performance::query()
            ->with('show')
            ->where('band_id', $bandId)
            ->orderByDesc('performance_date')
            ->orderBy('performance_time')
            ->orderBy('location_name')
            ->get();
    }

    /**
     * @return Collection<int, Performance>
     */
    public function performancesForShow(int $showId, ?int $bandId = null): Collection
    {
        $bandId ??= (int) config('portal.band_id', 1);
        $this->shows->showForPortal($showId, $bandId);

        return Performance::query()
            ->where('band_id', $bandId)
            ->where('show_id', $showId)
            ->orderByDesc('performance_date')
            ->orderBy('performance_time')
            ->get();
    }

    /**
     * @return Collection<int, PerformanceAssignment>
     */
    public function availabilityAssignmentsForPerformance(int $performanceId, ?int $bandId = null): Collection
    {
        $performance = $this->performanceForPortal($performanceId, $bandId);

        return PerformanceAssignment::query()
            ->with('musician')
            ->where('performance_id', $performance->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{
     *     show_id: int,
     *     performance_type: string,
     *     status: string,
     *     location_name: string,
     *     location_address?: string|null,
     *     performance_date: string,
     *     prep_time?: string|null,
     *     performance_time?: string|null,
     *     performance_duration_minutes?: int|null,
     *     packup_time?: string|null,
     *     briefing_notes?: string|null,
     *     profit_amount_minor?: int|null,
     *     profit_currency?: string|null,
     * }  $payload
     */
    public function createPerformance(array $payload, ?int $bandId = null): Performance
    {
        $bandId ??= (int) config('portal.band_id', 1);
        $show = $this->shows->showForPortal((int) $payload['show_id'], $bandId);
        $locationName = trim($payload['location_name']);

        $performance = Performance::query()->create([
            'public_id' => (string) Str::uuid(),
            'band_id' => $bandId,
            'show_id' => $show->id,
            'performance_type' => $payload['performance_type'],
            'status' => $payload['status'],
            'venue' => $locationName,
            'location_name' => $locationName,
            'location_address' => $this->normalizeNullableString($payload['location_address'] ?? null),
            'performance_date' => $payload['performance_date'],
            'prep_time' => $this->normalizeNullableTime($payload['prep_time'] ?? null),
            'performance_time' => $this->normalizeNullableTime($payload['performance_time'] ?? null),
            'performance_duration_minutes' => $payload['performance_duration_minutes'] ?? null,
            'packup_time' => $this->normalizeNullableTime($payload['packup_time'] ?? null),
            'briefing_notes' => $this->normalizeNullableString($payload['briefing_notes'] ?? null),
        ]);

        $this->saveProfit($performance, $payload);

        return $performance;
    }

    /**
     * @param  array{
     *     show_id: int,
     *     performance_type: string,
     *     status: string,
     *     location_name: string,
     *     location_address?: string|null,
     *     performance_date: string,
     *     prep_time?: string|null,
     *     performance_time?: string|null,
     *     performance_duration_minutes?: int|null,
     *     packup_time?: string|null,
     *     briefing_notes?: string|null,
     *     profit_amount_minor?: int|null,
     *     profit_currency?: string|null,
     * }  $payload
     */
    public function updatePerformance(Performance $performance, array $payload, ?int $bandId = null): Performance
    {
        $portalPerformance = $this->performanceForPortal($performance->id, $bandId);
        $show = $this->shows->showForPortal((int) $payload['show_id'], $bandId);
        $locationName = trim($payload['location_name']);

        $portalPerformance->update([
            'show_id' => $show->id,
            'performance_type' => $payload['performance_type'],
            'status' => $payload['status'],
            'venue' => $locationName,
            'location_name' => $locationName,
            'location_address' => $this->normalizeNullableString($payload['location_address'] ?? null),
            'performance_date' => $payload['performance_date'],
            'prep_time' => $this->normalizeNullableTime($payload['prep_time'] ?? null),
            'performance_time' => $this->normalizeNullableTime($payload['performance_time'] ?? null),
            'performance_duration_minutes' => $payload['performance_duration_minutes'] ?? null,
            'packup_time' => $this->normalizeNullableTime($payload['packup_time'] ?? null),
            'briefing_notes' => $this->normalizeNullableString($payload['briefing_notes'] ?? null),
        ]);

        $this->saveProfit($portalPerformance, $payload);

        return $portalPerformance->fresh(['show']);
    }

    public function performanceForPortal(int $performanceId, ?int $bandId = null): Performance
    {
        $bandId ??= (int) config('portal.band_id', 1);

        return Performance::query()
            ->with('show')
            ->where('band_id', $bandId)
            ->findOrFail($performanceId);
    }

    /**
     * @return Collection<int, Show>
     */
    public function selectableShowsForPortal(?int $bandId = null): Collection
    {
        return $this->shows->activeShowsForPortal($bandId);
    }

    /**
     * @return Collection<int, Musician>
     */
    public function activeMusiciansForPortal(?int $bandId = null): Collection
    {
        $bandId ??= (int) config('portal.band_id', 1);

        return Musician::query()
            ->where('band_id', $bandId)
            ->where('active', true)
            ->orderBy('display_name')
            ->orderBy('last_name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<int>
     */
    public function attendingMusicianIds(int $performanceId, ?int $bandId = null): array
    {
        $performance = $this->performanceForPortal($performanceId, $bandId);

        return PerformanceAssignment::query()
            ->where('performance_id', $performance->id)
            ->where('active', true)
            ->where('availability_status', PerformanceAssignment::AVAILABILITY_AVAILABLE)
            ->pluck('musician_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveProfit(Performance $performance, array $payload): void
    {
        if (! array_key_exists('profit_amount_minor', $payload) || ! Schema::hasTable('performance_profits')) {
            return;
        }

        $amount = $payload['profit_amount_minor'];
        $existing = PerformanceProfit::query()->where('performance_id', $performance->id)->first();

        if ($amount === null) {
            if ($existing !== null) {
                $existing->amount_minor = 0;
                $existing->save();
            }

            return;
        }

        PerformanceProfit::query()->updateOrCreate(
            ['performance_id' => $performance->id],
            [
                'amount_minor' => (int) $amount,
                'currency' => (string) $payload['profit_currency'],
            ],
        );
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeNullableTime(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
