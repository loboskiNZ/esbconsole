<?php

namespace Tests\Feature;

use App\Mail\MusicianWithdrawalInvoiceMail;
use App\Models\MusicianPerformanceShare;
use App\Models\MusicianWithdrawalInvoice;
use App\Models\Performance;
use App\Models\PerformanceAssignment;
use App\Models\Show;
use App\Models\TicketOrder;
use App\Models\User;
use App\Services\StudioPerformanceService;
use App\Services\StudioShowService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\AssignsStudioRoles;
use Tests\Concerns\EnsuresPortalBand;
use Tests\TestCase;

class StudioMusicianAccountTest extends TestCase
{
    use AssignsStudioRoles;
    use EnsuresPortalBand;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.band_id' => 1]);
        $this->ensurePortalBand();
        DB::table('bands')->where('id', 1)->update(['booking_email' => 'ed@example.com']);
        Mail::fake();
    }

    public function test_paid_ticket_sales_are_split_across_available_musicians_and_shown_as_balance(): void
    {
        [$ada, $adaId] = $this->createMusicianUser('Ada');
        [$bo, $boId] = $this->createMusicianUser('Bo');
        [$cio] = $this->createMusicianUser('Cio');
        [$dee] = $this->createMusicianUser('Dee');
        $performance = $this->seedLivePerformance();

        $this->assignAvailability($performance, $adaId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assignAvailability($performance, $boId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assignAvailability($performance, $this->musicianIdFor($cio), PerformanceAssignment::AVAILABILITY_UNAVAILABLE);
        $this->assignAvailability($performance, $this->musicianIdFor($dee), PerformanceAssignment::AVAILABILITY_MAYBE);
        $this->seedOrder($performance, 5000, TicketOrder::PAYMENT_PAID, TicketOrder::STATUS_CONFIRMED);
        $this->seedOrder($performance, 2000, TicketOrder::PAYMENT_UNPAID, TicketOrder::STATUS_PENDING);
        $this->seedOrder($performance, 8000, TicketOrder::PAYMENT_REFUNDED, TicketOrder::STATUS_REFUNDED);

        $this->actingAs($ada)->get('/studio')
            ->assertOk()
            ->assertSee('Balance', false)
            ->assertSee('25.00 NZD', false);

        $this->actingAs($ada)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('Balance', false)
            ->assertSee('25.00 NZD', false)
            ->assertSee('12 Jun 2026, Seed Venue', false)
            ->assertSee('Withdraw', false);

        $this->actingAs($bo)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('25.00 NZD', false);

        $this->actingAs($cio)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('0.00', false)
            ->assertDontSee('25.00 NZD', false)
            ->assertDontSee('Withdraw', false);

        $this->actingAs($dee)->get(route('studio.account'))
            ->assertOk()
            ->assertDontSee('25.00 NZD', false);

        $shares = MusicianPerformanceShare::query()->orderBy('musician_id')->get();
        $this->assertCount(2, $shares);
        $this->assertSame(2500, (int) $shares[0]->amount_minor);
        $this->assertSame(2500, (int) $shares[1]->amount_minor);
    }

    public function test_odd_minor_units_go_to_the_lowest_musician_id(): void
    {
        [$ada, $adaId] = $this->createMusicianUser('Ada');
        [$bo, $boId] = $this->createMusicianUser('Bo');
        [$cio, $cioId] = $this->createMusicianUser('Cio');
        $performance = $this->seedLivePerformance();

        $this->assignAvailability($performance, $adaId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assignAvailability($performance, $boId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assignAvailability($performance, $cioId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->seedOrder($performance, 100, TicketOrder::PAYMENT_PAID, TicketOrder::STATUS_CONFIRMED);

        $this->actingAs($ada)->get(route('studio.account'))->assertOk();

        $shares = MusicianPerformanceShare::query()->orderBy('musician_id')->pluck('amount_minor')->map(fn ($amount) => (int) $amount)->all();
        $lowestId = min($adaId, $boId, $cioId);

        $this->assertSame(100, array_sum($shares));
        $this->assertSame(34, (int) MusicianPerformanceShare::query()->where('musician_id', $lowestId)->value('amount_minor'));
        $this->assertSame([33, 33], array_values(array_filter($shares, fn (int $amount) => $amount === 33)));
    }

    public function test_withdraw_sends_an_invoice_and_marking_it_paid_returns_the_balance_to_zero(): void
    {
        [$ada, $adaId] = $this->createMusicianUser('Ada');
        [$bo, $boId] = $this->createMusicianUser('Bo');
        $director = $this->createDirectorUser();
        $performance = $this->seedLivePerformance();

        $this->assignAvailability($performance, $adaId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assignAvailability($performance, $boId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->seedOrder($performance, 5000, TicketOrder::PAYMENT_PAID, TicketOrder::STATUS_CONFIRMED);

        $this->actingAs($ada)->get(route('studio.account'))->assertOk();
        $this->actingAs($ada)
            ->post(route('studio.account.withdraw'), ['_token' => session()->token()])
            ->assertRedirect(route('studio.account'))
            ->assertSessionHas('account_saved', 'Invoice ESB-0001 sent.');

        $invoice = MusicianWithdrawalInvoice::query()->firstOrFail();
        $this->assertSame('ESB-0001', $invoice->invoice_number);
        $this->assertSame(2500, (int) $invoice->amount_minor);
        $this->assertSame('NZD', $invoice->currency);
        $this->assertSame(MusicianWithdrawalInvoice::STATUS_OPEN, $invoice->status);
        $this->assertSame('ed@example.com', $invoice->recipient_email);
        $this->assertNotNull($invoice->sent_at);
        $this->assertSame('12 Jun 2026, Seed Venue', $invoice->lines()->firstOrFail()->description);

        Mail::assertSent(MusicianWithdrawalInvoiceMail::class, function (MusicianWithdrawalInvoiceMail $mail): bool {
            $html = $mail->render();

            return $mail->hasTo('ed@example.com')
                && str_contains($html, 'Invoice ESB-0001')
                && str_contains($html, 'Ada')
                && str_contains($html, '25.00 NZD')
                && str_contains($html, '12 Jun 2026, Seed Venue');
        });

        $this->actingAs($ada)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('25.00 NZD', false)
            ->assertSee('Invoice ESB-0001', false)
            ->assertDontSee('Withdraw', false);

        $this->actingAs($ada)
            ->post(route('studio.account.withdraw'), ['_token' => session()->token()])
            ->assertRedirect()
            ->assertSessionHas('account_error', 'There is nothing to withdraw.');
        $this->assertSame(1, MusicianWithdrawalInvoice::query()->count());

        $this->actingAs($ada)
            ->get(route('studio.invoices.index'))
            ->assertForbidden();
        $this->actingAs($ada)
            ->post(route('studio.invoices.paid', $invoice), ['_token' => session()->token()])
            ->assertForbidden();

        $this->actingAs($director)->get(route('studio.invoices.index'))
            ->assertOk()
            ->assertSee('ESB-0001', false)
            ->assertSee('Ada', false)
            ->assertSee('25.00 NZD', false)
            ->assertSee('Waiting for payment', false);

        $this->actingAs($director)->get(route('studio.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Mark as paid', false)
            ->assertSee('ed@example.com', false);

        $this->actingAs($director)
            ->post(route('studio.invoices.paid', $invoice), ['_token' => session()->token()])
            ->assertRedirect(route('studio.invoices.show', $invoice))
            ->assertSessionHas('invoice_paid', 'ESB-0001 marked paid.');

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $this->assertSame($director->id, (int) $invoice->paid_by_user_id);

        $this->actingAs($ada)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('0.00 NZD', false)
            ->assertSee('Paid', false);

        $this->actingAs($bo)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('25.00 NZD', false)
            ->assertSee('Withdraw', false);

        $this->seedOrder($performance, 2000, TicketOrder::PAYMENT_PAID, TicketOrder::STATUS_CONFIRMED);

        $this->actingAs($ada)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('10.00 NZD', false);

        $this->actingAs($bo)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('35.00 NZD', false);
    }

    public function test_an_invoiced_share_stays_when_that_musician_is_no_longer_available(): void
    {
        [$ada, $adaId] = $this->createMusicianUser('Ada');
        [$bo, $boId] = $this->createMusicianUser('Bo');
        $performance = $this->seedLivePerformance();

        $adaAssignment = $this->assignAvailability($performance, $adaId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->assignAvailability($performance, $boId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
        $this->seedOrder($performance, 10000, TicketOrder::PAYMENT_PAID, TicketOrder::STATUS_CONFIRMED);

        $this->actingAs($ada)->get(route('studio.account'))->assertOk();
        $this->actingAs($ada)
            ->post(route('studio.account.withdraw'), ['_token' => session()->token()])
            ->assertRedirect();

        $adaAssignment->update(['availability_status' => PerformanceAssignment::AVAILABILITY_UNAVAILABLE]);

        $this->actingAs($bo)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('50.00 NZD', false);

        $this->actingAs($ada)->get(route('studio.account'))
            ->assertOk()
            ->assertSee('50.00 NZD', false);

        $this->assertSame(5000, (int) MusicianWithdrawalInvoice::query()->firstOrFail()->amount_minor);
        $this->assertSame(10000, (int) MusicianPerformanceShare::query()->sum('amount_minor'));
    }

    public function test_ticket_sales_stay_out_of_the_balance_until_the_performance_date(): void
    {
        Carbon::setTestNow('2026-06-01 09:00:00');

        try {
            [$ada, $adaId] = $this->createMusicianUser('Ada');
            $performance = $this->seedLivePerformance();
            $this->assignAvailability($performance, $adaId, PerformanceAssignment::AVAILABILITY_AVAILABLE);
            $this->seedOrder($performance, 5000, TicketOrder::PAYMENT_PAID, TicketOrder::STATUS_CONFIRMED);

            $this->actingAs($ada)->get(route('studio.account'))
                ->assertOk()
                ->assertSee('0.00', false)
                ->assertDontSee('25.00 NZD', false);

            Carbon::setTestNow('2026-06-12 09:00:00');

            $this->actingAs($ada)->get(route('studio.account'))
                ->assertOk()
                ->assertSee('50.00 NZD', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_a_user_without_a_musician_profile_cannot_open_an_account(): void
    {
        $user = User::factory()->create();
        $this->assignMusicianRole($user);

        $this->actingAs($user)->get(route('studio.account'))->assertForbidden();
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function createMusicianUser(string $displayName): array
    {
        $user = User::factory()->create();
        $this->assignMusicianRole($user);

        $musicianId = (int) DB::table('musicians')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'band_id' => 1,
            'user_id' => $user->id,
            'first_name' => $displayName,
            'last_name' => 'Player',
            'display_name' => $displayName,
            'email' => strtolower($displayName).'@example.com',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, $musicianId];
    }

    private function musicianIdFor(User $user): int
    {
        return (int) DB::table('musicians')->where('user_id', $user->id)->value('id');
    }

    private function seedLivePerformance(): Performance
    {
        $show = app(StudioShowService::class)->createShow([
            'name' => 'Seed Show',
            'lifecycle_state' => Show::STATE_DRAFT,
        ]);

        return app(StudioPerformanceService::class)->createPerformance([
            'show_id' => $show->id,
            'performance_type' => Performance::TYPE_LIVE,
            'status' => Performance::STATUS_CONFIRMED,
            'location_name' => 'Seed Venue',
            'performance_date' => '2026-06-12',
        ]);
    }

    private function assignAvailability(Performance $performance, int $musicianId, string $status): PerformanceAssignment
    {
        return PerformanceAssignment::query()->create([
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
        $existing = DB::table('instrument_parts')->where('band_id', 1)->where('name', 'Roster availability')->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('instrument_parts')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'band_id' => 1,
            'name' => 'Roster availability',
            'description' => 'Placeholder instrument part for schedule RSVP availability records.',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedOrder(Performance $performance, int $amountMinor, string $paymentStatus, string $status): void
    {
        TicketOrder::query()->create([
            'public_id' => (string) Str::uuid(),
            'performance_id' => $performance->id,
            'channel' => TicketOrder::CHANNEL_PUBLIC,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'amount_minor' => $amountMinor,
            'currency' => 'NZD',
            'quantity' => 1,
            'paid_at' => $paymentStatus === TicketOrder::PAYMENT_PAID ? now() : null,
            'buyer_name' => 'Guest',
            'buyer_email' => 'guest@example.com',
        ]);
    }
}
