@extends('layouts.portal')

@section('title', 'Account — The Studio')

@section('body-attributes')
    class="esb-portal esb-portal--studio antialiased"
@endsection

@section('content')
    <main class="esb-studio__shell relative z-10 flex min-h-dvh w-full flex-col">
        @include('studio.partials._chrome-header', [
            'pageTitle' => 'Account',
            'pageLead' => 'After a performance, the profit entered for it is divided equally between the musicians who are available.',
            'breadcrumbs' => [
                ['label' => 'Studio', 'url' => route('studio')],
                ['label' => 'Account'],
            ],
        ])

        <div class="esb-studio__shell-body">
            @if (session('account_saved'))
                <p class="esb-portal__success mb-4" role="status">{{ session('account_saved') }}</p>
            @endif

            @if (session('account_error'))
                <p class="esb-portal__error mb-4" role="alert">{{ session('account_error') }}</p>
            @endif

            @if (! $ready)
                <section class="esb-portal__panel esb-studio__card">
                    <p class="esb-studio__card-body">Musician accounts are not available on this database yet.</p>
                </section>
            @else
                <section class="esb-portal__panel esb-studio__card esb-studio__account" aria-labelledby="studio-account-balance">
                    <h2 id="studio-account-balance" class="esb-portal__eyebrow">Balance</h2>

                    @forelse ($summary['balances'] as $balance)
                        <p class="esb-studio__account-amount">{{ $balance['formatted_balance'] }}</p>
                    @empty
                        <p class="esb-studio__account-amount">0.00</p>
                    @endforelse

                    @foreach ($summary['invoices']->where('status', \App\Models\MusicianWithdrawalInvoice::STATUS_OPEN) as $invoice)
                        <p class="esb-studio__card-body mt-3" role="status">
                            @if ($invoice->sent_at)
                                Invoice {{ $invoice->invoice_number }} for {{ $invoice->formattedAmount() }} has been sent.
                            @else
                                Invoice {{ $invoice->invoice_number }} for {{ $invoice->formattedAmount() }} is waiting. The email could not be sent.
                            @endif
                            Balance returns to zero when it is marked paid.
                        </p>
                    @endforeach

                    @if ($summary['can_withdraw'])
                        <form method="POST" action="{{ route('studio.account.withdraw') }}" class="mt-4">
                            @csrf
                            <button type="submit" class="esb-portal__button esb-portal__button--primary">Withdraw</button>
                            <p class="esb-studio__card-note mt-3">
                                Withdraw sends an invoice for
                                {{ collect($summary['balances'])->where('withdrawable_minor', '>', 0)->pluck('formatted_withdrawable')->join(' and ') }}.
                            </p>
                        </form>
                    @endif
                </section>

                <section class="esb-portal__panel esb-studio__card esb-studio__account-shares" aria-labelledby="studio-account-shares">
                    <h2 id="studio-account-shares" class="esb-studio__card-title">Performances</h2>

                    @if ($summary['shares'] === [])
                        <p class="esb-studio__card-body mt-3">No share yet. Your share appears on the day of a performance you are available for, once a profit has been entered.</p>
                    @else
                        <div class="esb-studio__users-table-wrap mt-3">
                            <table class="esb-studio__users-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Performance</th>
                                        <th scope="col">Share</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($summary['shares'] as $share)
                                        <tr>
                                            <td>{{ $share['label'] }}</td>
                                            <td>{{ $share['formatted_amount'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="esb-portal__panel esb-studio__card" aria-labelledby="studio-account-invoices">
                    <h2 id="studio-account-invoices" class="esb-studio__card-title">Invoices</h2>

                    @if ($summary['invoices']->isEmpty())
                        <p class="esb-studio__card-body mt-3">No invoices yet.</p>
                    @else
                        <div class="esb-studio__users-table-wrap mt-3">
                            <table class="esb-studio__users-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Invoice</th>
                                        <th scope="col">Amount</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Requested</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($summary['invoices'] as $invoice)
                                        <tr>
                                            <td>{{ $invoice->invoice_number }}</td>
                                            <td>{{ $invoice->formattedAmount() }}</td>
                                            <td>{{ $invoice->statusLabel() }}</td>
                                            <td>{{ $invoice->created_at?->format('j M Y') ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif
        </div>
    </main>
@endsection
