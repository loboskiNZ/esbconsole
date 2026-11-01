@extends('layouts.portal')

@section('title', 'Invoices — The Studio')

@section('body-attributes')
    class="esb-portal esb-portal--studio antialiased"
@endsection

@section('content')
    <main class="esb-studio__shell relative z-10 flex min-h-dvh w-full flex-col">
        @include('studio.partials._chrome-header', [
            'pageTitle' => 'Invoices',
            'pageLead' => 'Musician withdrawal invoices. Mark an invoice paid after you have paid it.',
            'breadcrumbs' => [
                ['label' => 'Studio', 'url' => route('studio')],
                ['label' => 'Invoices'],
            ],
        ])

        <div class="esb-studio__shell-body">
            @if (! $ready)
                <section class="esb-portal__panel esb-studio__card">
                    <p class="esb-studio__card-body">Musician accounts are not available on this database yet.</p>
                </section>
            @elseif ($invoices->isEmpty())
                <section class="esb-portal__panel esb-studio__card">
                    <p class="esb-studio__card-body">No invoices yet.</p>
                </section>
            @else
                <section class="esb-portal__panel esb-studio__card">
                    <div class="esb-studio__users-table-wrap">
                        <table class="esb-studio__users-table">
                            <thead>
                                <tr>
                                    <th scope="col">Invoice</th>
                                    <th scope="col">Musician</th>
                                    <th scope="col">Amount</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Requested</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($invoices as $invoice)
                                    <tr>
                                        <td>
                                            <a href="{{ route('studio.invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>
                                        </td>
                                        <td>{{ $invoice->musician?->displayLabel() ?: 'Musician' }}</td>
                                        <td>{{ $invoice->formattedAmount() }}</td>
                                        <td>{{ $invoice->statusLabel() }}</td>
                                        <td>{{ $invoice->created_at?->format('j M Y') ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>
    </main>
@endsection
