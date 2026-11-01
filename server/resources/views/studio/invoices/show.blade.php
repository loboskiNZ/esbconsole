@extends('layouts.portal')

@section('title', $invoice->invoice_number.' — The Studio')

@section('body-attributes')
    class="esb-portal esb-portal--studio antialiased"
@endsection

@section('content')
    <main class="esb-studio__shell relative z-10 flex min-h-dvh w-full flex-col">
        @include('studio.partials._chrome-header', [
            'pageTitle' => $invoice->invoice_number,
            'pageLead' => ($invoice->musician?->displayLabel() ?: 'Musician').' · '.$invoice->formattedAmount(),
            'breadcrumbs' => [
                ['label' => 'Studio', 'url' => route('studio')],
                ['label' => 'Invoices', 'url' => route('studio.invoices.index')],
                ['label' => $invoice->invoice_number],
            ],
        ])

        <div class="esb-studio__shell-body">
            @if (session('invoice_paid'))
                <p class="esb-portal__success mb-4" role="status">{{ session('invoice_paid') }}</p>
            @endif

            @if (session('invoice_notice'))
                <p class="esb-portal__success mb-4" role="status">{{ session('invoice_notice') }}</p>
            @endif

            <section class="esb-portal__panel esb-studio__card">
                <p class="esb-portal__eyebrow">{{ $invoice->statusLabel() }}</p>
                <p class="esb-studio__account-amount">{{ $invoice->formattedAmount() }}</p>

                @if ($invoice->musician?->email)
                    <p class="esb-studio__card-body mt-3">{{ $invoice->musician->email }}</p>
                @endif

                @if ($invoice->recipient_email)
                    <p class="esb-studio__card-note mt-3">Sent to {{ $invoice->recipient_email }}</p>
                @endif

                <div class="esb-studio__users-table-wrap mt-4">
                    <table class="esb-studio__users-table">
                        <thead>
                            <tr>
                                <th scope="col">Performance</th>
                                <th scope="col">Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invoice->lines as $line)
                                <tr>
                                    <td>{{ $line->description }}</td>
                                    <td>{{ $invoice->formatMinor((int) $line->amount_minor) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($invoice->isPaid())
                    <p class="esb-studio__card-body mt-4">
                        Paid {{ $invoice->paid_at?->timezone(config('app.timezone'))->format('j M Y, H:i') }}.
                        The musician's balance for this amount is cleared.
                    </p>
                @else
                    <form method="POST" action="{{ route('studio.invoices.paid', $invoice) }}" class="mt-4">
                        @csrf
                        <button type="submit" class="esb-portal__button esb-portal__button--primary">Mark as paid</button>
                    </form>
                @endif
            </section>
        </div>
    </main>
@endsection
