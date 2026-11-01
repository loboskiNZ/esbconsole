<?php

namespace App\Services;

use App\Models\Musician;
use App\Models\Performance;
use App\Models\PerformanceAssignment;
use App\Models\PerformanceProfit;
use App\Support\Money;
use Illuminate\Support\Facades\Schema;

class PerformanceProfitReportService
{
    public function ready(): bool
    {
        return Schema::hasTable('performance_profits')
            && Schema::hasTable('performance_assignments')
            && Schema::hasTable('musicians');
    }

    /**
     * One table per currency. Musician cells are that person's share of the performance profit.
     *
     * @return list<array{
     *     currency: string,
     *     musicians: list<array{id: int, name: string}>,
     *     rows: list<array{label: string, url: string, shares: array<int, string>, profit: string}>,
     *     totals: array<int, string>,
     *     profit_total: string
     * }>
     */
    public function tables(?int $bandId = null): array
    {
        if (! $this->ready()) {
            return [];
        }

        $bandId ??= (int) config('portal.band_id', 1);
        $performanceIds = Performance::query()->where('band_id', $bandId)->pluck('id');

        if ($performanceIds->isEmpty()) {
            return [];
        }

        $profitRows = PerformanceProfit::query()
            ->whereIn('performance_id', $performanceIds)
            ->where('amount_minor', '>', 0)
            ->get()
            ->keyBy(fn (PerformanceProfit $profit) => (int) $profit->performance_id);

        if ($profitRows->isEmpty()) {
            return [];
        }

        $performances = Performance::query()
            ->whereIn('id', $profitRows->keys())
            ->orderBy('performance_date')
            ->orderBy('id')
            ->get();

        $participants = [];

        $assignments = PerformanceAssignment::query()
            ->whereIn('performance_id', $profitRows->keys())
            ->where('active', true)
            ->where('availability_status', PerformanceAssignment::AVAILABILITY_AVAILABLE)
            ->get(['performance_id', 'musician_id']);

        foreach ($assignments as $assignment) {
            $participants[(int) $assignment->performance_id][(int) $assignment->musician_id] = (int) $assignment->musician_id;
        }

        $sharesByPerformance = [];
        $musicianIds = [];

        foreach ($performances as $performance) {
            $profit = $profitRows->get($performance->id);

            if (! $profit instanceof PerformanceProfit) {
                continue;
            }

            $ids = array_values($participants[$performance->id] ?? []);
            sort($ids);
            $shares = $this->split((int) $profit->amount_minor, $ids);
            $sharesByPerformance[$performance->id] = $shares;

            foreach (array_keys($shares) as $musicianId) {
                $musicianIds[$musicianId] = $musicianId;
            }
        }

        $musicians = Musician::query()
            ->whereIn('id', array_values($musicianIds))
            ->get()
            ->sortBy(fn (Musician $musician) => mb_strtolower($musician->displayLabel()).' '.$musician->id)
            ->values();

        $grouped = [];

        foreach ($performances as $performance) {
            $profit = $profitRows->get($performance->id);

            if (! $profit instanceof PerformanceProfit) {
                continue;
            }

            $currency = strtoupper(trim((string) $profit->currency));
            $grouped[$currency][] = [
                'performance' => $performance,
                'profit_minor' => (int) $profit->amount_minor,
                'shares' => $sharesByPerformance[$performance->id] ?? [],
            ];
        }

        $tables = [];

        foreach ($grouped as $currency => $entries) {
            $columnIds = [];

            foreach ($entries as $entry) {
                foreach (array_keys($entry['shares']) as $musicianId) {
                    $columnIds[$musicianId] = $musicianId;
                }
            }

            $columns = $musicians
                ->filter(fn (Musician $musician) => isset($columnIds[$musician->id]))
                ->map(fn (Musician $musician) => [
                    'id' => (int) $musician->id,
                    'name' => $musician->displayLabel(),
                ])
                ->values()
                ->all();

            $rows = [];
            $totals = [];

            foreach ($columns as $column) {
                $totals[$column['id']] = 0;
            }

            $profitTotal = 0;

            foreach ($entries as $entry) {
                /** @var Performance $performance */
                $performance = $entry['performance'];
                $formattedShares = [];

                foreach ($columns as $column) {
                    $amount = $entry['shares'][$column['id']] ?? null;
                    $formattedShares[$column['id']] = $amount === null
                        ? '—'
                        : $this->format((int) $amount, $currency);

                    if ($amount !== null) {
                        $totals[$column['id']] += (int) $amount;
                    }
                }

                $profitTotal += $entry['profit_minor'];
                $rows[] = [
                    'label' => $this->performanceLabel($performance),
                    'url' => route('studio.performances.show', $performance),
                    'shares' => $formattedShares,
                    'profit' => $this->format($entry['profit_minor'], $currency),
                ];
            }

            $tables[] = [
                'currency' => $currency,
                'musicians' => $columns,
                'rows' => $rows,
                'totals' => array_map(
                    fn (int $amount) => $this->format($amount, $currency),
                    $totals,
                ),
                'profit_total' => $this->format($profitTotal, $currency),
            ];
        }

        usort($tables, fn (array $left, array $right) => $left['currency'] <=> $right['currency']);

        return $tables;
    }

    /**
     * @param  list<int>  $musicianIds
     * @return array<int, int>
     */
    private function split(int $total, array $musicianIds): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $musicianIds)));
        sort($ids);
        $count = count($ids);

        if ($count === 0 || $total <= 0) {
            return [];
        }

        $base = intdiv($total, $count);
        $remainder = $total % $count;
        $shares = [];

        foreach ($ids as $index => $id) {
            $shares[$id] = $base + ($index < $remainder ? 1 : 0);
        }

        return $shares;
    }

    private function performanceLabel(Performance $performance): string
    {
        $date = $performance->performance_date?->format('j M Y');
        $place = $performance->locationNameLabel();

        if (is_string($date) && $date !== '' && $place !== '—') {
            return $date.', '.$place;
        }

        return is_string($date) && $date !== '' ? $date : $place;
    }

    private function format(int $minor, string $currency): string
    {
        return Money::toDecimal($minor, $currency).' '.$currency;
    }
}
