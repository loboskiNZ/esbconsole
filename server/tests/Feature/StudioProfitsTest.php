<?php

namespace Tests\Feature;

use App\Models\Performance;
use App\Models\PerformanceAssignment;
use App\Models\PerformanceProfit;
use App\Models\Show;
use App\Models\User;
use App\Services\StudioPerformanceService;
use App\Services\StudioShowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\AssignsStudioRoles;
use Tests\Concerns\EnsuresPortalBand;
use Tests\TestCase;

class StudioProfitsTest extends TestCase
{
    use AssignsStudioRoles;
    use EnsuresPortalBand;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.band_id' => 1]);
        $this->ensurePortalBand();
    }

    public function test_director_sees_shares_per_performance_and_column_totals(): void
    {
        $director = $this->createDirectorUser();
        $show = $this->seedShow();
        $first = $this->seedPerformance($show, [
            'location_name' => 'First Hall',
            'performance_date' => '2026-06-01',
        ]);
        $second = $this->seedPerformance($show, [
            'location_name' => 'Second Hall',
            'performance_date' => '2026-06-02',
        ]);
        $ada = $this->seedMusician('Ada');
        $bo = $this->seedMusician('Bo');
        $cio = $this->seedMusician('Cio');

        $this->assign($first, $ada, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assign($first, $bo, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assign($first, $cio, PerformanceAssignment::AVAILABILITY_MAYBE);
        $this->assign($second, $ada, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->setProfit($first, 10000, 'NZD');
        $this->setProfit($second, 3000, 'NZD');

        $this->actingAs($director)->get(route('studio.profits.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Performance',
                'Ada',
                'Bo',
                'Profit',
                '1 Jun 2026, First Hall',
                '50.00 NZD',
                '50.00 NZD',
                '100.00 NZD',
                '2 Jun 2026, Second Hall',
                '30.00 NZD',
                '—',
                '30.00 NZD',
                'Total',
                '80.00 NZD',
                '50.00 NZD',
                '130.00 NZD',
            ], false)
            ->assertDontSee('Cio', false);
    }

    public function test_each_currency_has_its_own_totals(): void
    {
        $director = $this->createDirectorUser();
        $show = $this->seedShow();
        $nzd = $this->seedPerformance($show, [
            'location_name' => 'Auckland Hall',
            'performance_date' => '2026-07-01',
        ]);
        $eur = $this->seedPerformance($show, [
            'location_name' => 'Madrid Hall',
            'performance_date' => '2026-07-02',
        ]);
        $ada = $this->seedMusician('Ada');

        $this->assign($nzd, $ada, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assign($eur, $ada, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->setProfit($nzd, 2000, 'NZD');
        $this->setProfit($eur, 2000, 'EUR');

        $this->actingAs($director)->get(route('studio.profits.index'))
            ->assertOk()
            ->assertSee('20.00 NZD', false)
            ->assertSee('20.00 EUR', false);
    }

    public function test_musician_cannot_open_profits(): void
    {
        $musician = User::factory()->create();
        $this->assignMusicianRole($musician);

        $this->actingAs($musician)->get(route('studio.profits.index'))->assertForbidden();
    }

    private function seedShow(): Show
    {
        return app(StudioShowService::class)->createShow([
            'name' => 'Profit Show',
            'lifecycle_state' => Show::STATE_DRAFT,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function seedPerformance(Show $show, array $overrides): Performance
    {
        return app(StudioPerformanceService::class)->createPerformance(array_merge([
            'show_id' => $show->id,
            'performance_type' => Performance::TYPE_LIVE,
            'status' => Performance::STATUS_CONFIRMED,
            'location_name' => 'Seed Venue',
            'performance_date' => '2026-08-01',
        ], $overrides));
    }

    private function seedMusician(string $name): int
    {
        return (int) DB::table('musicians')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'band_id' => 1,
            'user_id' => null,
            'first_name' => $name,
            'last_name' => 'Player',
            'display_name' => $name,
            'email' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assign(Performance $performance, int $musicianId, string $status): void
    {
        PerformanceAssignment::query()->create([
            'public_id' => (string) Str::uuid(),
            'performance_id' => $performance->id,
            'musician_id' => $musicianId,
            'instrument_part_id' => $this->instrumentPartId(),
            'active' => true,
            'availability_status' => $status,
            'responded_at' => now(),
        ]);
    }

    private function instrumentPartId(): int
    {
        $existing = DB::table('instrument_parts')->where('band_id', 1)->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('instrument_parts')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'band_id' => 1,
            'name' => 'Roster availability',
            'description' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function setProfit(Performance $performance, int $amountMinor, string $currency): void
    {
        PerformanceProfit::query()->create([
            'performance_id' => $performance->id,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
        ]);
    }
}
