<?php

namespace App\Services;

use App\Exceptions\MusicianAccountException;
use App\Mail\MusicianWithdrawalInvoiceMail;
use App\Models\Band;
use App\Models\Musician;
use App\Models\MusicianPerformanceShare;
use App\Models\MusicianWithdrawalInvoice;
use App\Models\Performance;
use App\Models\PerformanceAssignment;
use App\Models\TicketOrder;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class MusicianAccountService
{
    public function ready(): bool
    {
        return Schema::hasTable('musician_performance_shares')
            && Schema::hasTable('musician_withdrawal_invoices')
            && Schema::hasTable('musician_withdrawal_invoice_lines');
    }

    public function sync(?int $bandId = null): void
    {
        if (! $this->ready()) {
            return;
        }

        DB::transaction(function () use ($bandId): void {
            $this->writeShares($bandId);
        });
    }

    /**
     * @return array{
     *     balances: list<array{currency: string, balance_minor: int, withdrawable_minor: int, formatted_balance: string, formatted_withdrawable: string}>,
     *     shares: list<array{label: string, formatted_amount: string}>,
     *     invoices: Collection<int, MusicianWithdrawalInvoice>,
     *     can_withdraw: bool
     * }
     */
    public function summary(Musician $musician): array
    {
        $shares = MusicianPerformanceShare::query()
            ->with('performance')
            ->where('musician_id', $musician->id)
            ->get();

        $invoices = MusicianWithdrawalInvoice::query()
            ->where('musician_id', $musician->id)
            ->orderByDesc('id')
            ->get();

        $currencies = $shares->pluck('currency')
            ->merge($invoices->pluck('currency'))
            ->map(fn ($currency) => $this->currency($currency))
            ->filter(fn (string $currency) => $currency !== '')
            ->unique()
            ->sort()
            ->values();

        $balances = [];

        foreach ($currencies as $currency) {
            $earned = (int) $shares
                ->filter(fn (MusicianPerformanceShare $share) => $this->currency($share->currency) === $currency)
                ->sum('amount_minor');
            $paid = (int) $invoices
                ->filter(fn (MusicianWithdrawalInvoice $invoice) => $invoice->isPaid() && $this->currency($invoice->currency) === $currency)
                ->sum('amount_minor');
            $withdrawable = (int) $shares
                ->filter(fn (MusicianPerformanceShare $share) => $this->currency($share->currency) === $currency)
                ->sum(fn (MusicianPerformanceShare $share) => (int) $share->amount_minor - (int) $share->invoiced_minor);

            $balanceMinor = max(0, $earned - $paid);
            $withdrawableMinor = max(0, $withdrawable);

            $balances[] = [
                'currency' => $currency,
                'balance_minor' => $balanceMinor,
                'withdrawable_minor' => $withdrawableMinor,
                'formatted_balance' => $this->format($balanceMinor, $currency),
                'formatted_withdrawable' => $this->format($withdrawableMinor, $currency),
            ];
        }

        $shareRows = $shares
            ->filter(fn (MusicianPerformanceShare $share) => (int) $share->amount_minor > 0)
            ->sortBy(fn (MusicianPerformanceShare $share) => $share->performance?->performance_date?->format('Y-m-d') ?? '')
            ->values()
            ->map(fn (MusicianPerformanceShare $share) => [
                'label' => $share->performance instanceof Performance
                    ? $this->lineDescription($share->performance)
                    : 'Performance',
                'formatted_amount' => $this->format((int) $share->amount_minor, $this->currency($share->currency)),
            ])
            ->all();

        return [
            'balances' => $balances,
            'shares' => $shareRows,
            'invoices' => $invoices,
            'can_withdraw' => collect($balances)->contains(fn (array $balance) => $balance['withdrawable_minor'] > 0),
        ];
    }

    /**
     * @return list<MusicianWithdrawalInvoice>
     */
    public function withdraw(Musician $musician): array
    {
        if (! $this->ready()) {
            throw new MusicianAccountException('Accounts are not available yet.');
        }

        $invoices = DB::transaction(function () use ($musician): array {
            $this->writeShares();

            return $this->createInvoices($musician);
        });

        foreach ($invoices as $invoice) {
            $this->deliver($invoice);
        }

        return $invoices;
    }

    public function markPaid(MusicianWithdrawalInvoice $invoice, User $director): MusicianWithdrawalInvoice
    {
        if ($invoice->isPaid()) {
            return $invoice;
        }

        $invoice->forceFill([
            'status' => MusicianWithdrawalInvoice::STATUS_PAID,
            'paid_at' => now(),
            'paid_by_user_id' => $director->id,
        ])->save();

        return $invoice->refresh();
    }

    private function writeShares(?int $bandId = null): void
    {
        $bandId ??= (int) config('portal.band_id', 1);

        $performanceRows = Performance::query()
            ->where('band_id', $bandId)
            ->get(['id', 'performance_date']);

        if ($performanceRows->isEmpty()) {
            return;
        }

        $today = now()->startOfDay();
        $eligible = [];

        foreach ($performanceRows as $performance) {
            $date = $performance->performance_date;
            $eligible[(int) $performance->id] = $date !== null && $date->copy()->startOfDay()->lte($today);
        }

        $performanceIds = $performanceRows->pluck('id');
        $profit = [];

        $profitRows = TicketOrder::query()
            ->whereIn('performance_id', $performanceIds)
            ->where('status', TicketOrder::STATUS_CONFIRMED)
            ->where('payment_status', TicketOrder::PAYMENT_PAID)
            ->groupBy('performance_id', 'currency')
            ->select('performance_id', 'currency')
            ->selectRaw('SUM(amount_minor) as profit_minor')
            ->get();

        foreach ($profitRows as $row) {
            if (! ($eligible[(int) $row->performance_id] ?? false)) {
                continue;
            }

            $key = $this->poolKey((int) $row->performance_id, $row->currency);
            $profit[$key] = ($profit[$key] ?? 0) + (int) $row->profit_minor;
        }

        $participants = [];

        $assignmentRows = PerformanceAssignment::query()
            ->whereIn('performance_id', $performanceIds)
            ->where('active', true)
            ->where('availability_status', PerformanceAssignment::AVAILABILITY_AVAILABLE)
            ->get(['performance_id', 'musician_id']);

        foreach ($assignmentRows as $assignment) {
            if (! ($eligible[(int) $assignment->performance_id] ?? false)) {
                continue;
            }

            $participants[(int) $assignment->performance_id][(int) $assignment->musician_id] = (int) $assignment->musician_id;
        }

        foreach ($participants as $performanceId => $musicianIds) {
            $ids = array_values($musicianIds);
            sort($ids);
            $participants[$performanceId] = $ids;
        }

        $existing = MusicianPerformanceShare::query()
            ->whereIn('performance_id', $performanceIds)
            ->get()
            ->groupBy(fn (MusicianPerformanceShare $share) => $this->poolKey((int) $share->performance_id, $share->currency));

        $keys = collect(array_keys($profit))
            ->merge($existing->keys())
            ->unique()
            ->values();

        foreach ($keys as $key) {
            [$performanceId, $currency] = explode('|', (string) $key, 2);
            $this->syncPool(
                (int) $performanceId,
                $currency,
                $profit[$key] ?? 0,
                $participants[(int) $performanceId] ?? [],
                $existing->get($key, collect()),
            );
        }
    }

    /**
     * Each available musician's share is an equal slice of the performance profit.
     * Money already placed on an invoice is kept, then any excess is taken back
     * from shares that have not been invoiced.
     *
     * @param  list<int>  $participantIds
     * @param  Collection<int, MusicianPerformanceShare>  $existing
     */
    private function syncPool(int $performanceId, string $currency, int $profit, array $participantIds, Collection $existing): void
    {
        if ($profit < 0) {
            $profit = 0;
        }

        $existingByMusician = $existing->keyBy(fn (MusicianPerformanceShare $share) => (int) $share->musician_id);
        $ideal = $this->split($profit, $participantIds);
        $musicianIds = collect($participantIds)
            ->map(fn ($id) => (int) $id)
            ->merge($existingByMusician->keys()->map(fn ($id) => (int) $id))
            ->unique()
            ->sort()
            ->values();

        $proposed = [];

        foreach ($musicianIds as $musicianId) {
            $invoiced = (int) ($existingByMusician->get($musicianId)?->invoiced_minor ?? 0);
            $desired = (int) ($ideal[$musicianId] ?? 0);
            $proposed[$musicianId] = max($desired, $invoiced);
        }

        $excess = array_sum($proposed) - $profit;

        if ($excess > 0) {
            foreach ($musicianIds as $musicianId) {
                if ($excess <= 0) {
                    break;
                }

                $invoiced = (int) ($existingByMusician->get($musicianId)?->invoiced_minor ?? 0);
                $unlocked = $proposed[$musicianId] - $invoiced;

                if ($unlocked <= 0) {
                    continue;
                }

                $cut = min($unlocked, $excess);
                $proposed[$musicianId] -= $cut;
                $excess -= $cut;
            }
        }

        foreach ($proposed as $musicianId => $amount) {
            $share = $existingByMusician->get($musicianId);

            if (! $share instanceof MusicianPerformanceShare) {
                if ($amount === 0) {
                    continue;
                }

                MusicianPerformanceShare::query()->create([
                    'musician_id' => $musicianId,
                    'performance_id' => $performanceId,
                    'currency' => $currency,
                    'amount_minor' => $amount,
                    'invoiced_minor' => 0,
                ]);

                continue;
            }

            if ((int) $share->amount_minor !== $amount) {
                $share->amount_minor = $amount;
                $share->save();
            }
        }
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

    /**
     * @return list<MusicianWithdrawalInvoice>
     */
    private function createInvoices(Musician $musician): array
    {
        $shares = MusicianPerformanceShare::query()
            ->with('performance')
            ->where('musician_id', $musician->id)
            ->whereColumn('amount_minor', '>', 'invoiced_minor')
            ->orderBy('performance_id')
            ->lockForUpdate()
            ->get();

        if ($shares->isEmpty()) {
            throw new MusicianAccountException('There is nothing to withdraw.');
        }

        $recipient = $this->recipientEmail();
        $created = [];

        foreach ($shares->groupBy(fn (MusicianPerformanceShare $share) => $this->currency($share->currency)) as $currency => $rows) {
            $amount = (int) $rows->sum(
                fn (MusicianPerformanceShare $share) => (int) $share->amount_minor - (int) $share->invoiced_minor,
            );

            if ($amount <= 0 || $currency === '') {
                continue;
            }

            $invoice = MusicianWithdrawalInvoice::query()->create([
                'public_id' => (string) Str::uuid(),
                'invoice_number' => $this->nextInvoiceNumber(),
                'musician_id' => $musician->id,
                'currency' => $currency,
                'amount_minor' => $amount,
                'status' => MusicianWithdrawalInvoice::STATUS_OPEN,
                'recipient_email' => $recipient,
            ]);

            foreach ($rows as $share) {
                $take = (int) $share->amount_minor - (int) $share->invoiced_minor;

                if ($take <= 0) {
                    continue;
                }

                $invoice->lines()->create([
                    'musician_performance_share_id' => $share->id,
                    'performance_id' => $share->performance_id,
                    'description' => $share->performance instanceof Performance
                        ? $this->lineDescription($share->performance)
                        : 'Performance',
                    'amount_minor' => $take,
                ]);

                $share->invoiced_minor = (int) $share->invoiced_minor + $take;
                $share->save();
            }

            $created[] = $invoice->load('lines');
        }

        if ($created === []) {
            throw new MusicianAccountException('There is nothing to withdraw.');
        }

        return $created;
    }

    private function deliver(MusicianWithdrawalInvoice $invoice): void
    {
        $invoice->load(['musician', 'lines']);

        $email = $invoice->recipient_email;

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Mail::to($email)->send(new MusicianWithdrawalInvoiceMail($invoice));
            $invoice->forceFill(['sent_at' => now()])->save();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function recipientEmail(): ?string
    {
        $bandId = (int) config('portal.band_id', 1);
        $bookingEmail = Band::query()->whereKey($bandId)->value('booking_email');

        foreach ([$bookingEmail, config('mail.from.address')] as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $email = trim($candidate);

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    private function nextInvoiceNumber(): string
    {
        $latest = MusicianWithdrawalInvoice::query()
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('invoice_number');

        $sequence = 1;

        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches) === 1) {
            $sequence = (int) $matches[1] + 1;
        }

        return 'ESB-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function lineDescription(Performance $performance): string
    {
        $date = $performance->performance_date?->format('j M Y');
        $place = $performance->locationNameLabel();

        if (is_string($date) && $date !== '' && $place !== '—') {
            return $date.', '.$place;
        }

        if (is_string($date) && $date !== '') {
            return $date;
        }

        return $place;
    }

    private function format(int $minor, string $currency): string
    {
        return Money::toDecimal($minor, $currency).' '.$currency;
    }

    private function currency(mixed $currency): string
    {
        return strtoupper(trim((string) $currency));
    }

    private function poolKey(int $performanceId, mixed $currency): string
    {
        return $performanceId.'|'.$this->currency($currency);
    }
}
