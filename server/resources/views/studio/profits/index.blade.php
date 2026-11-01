@extends('layouts.portal')

@section('title', 'Profits — The Studio')

@section('body-attributes')
    class="esb-portal esb-portal--studio antialiased"
@endsection

@section('content')
    <main class="esb-studio__shell relative z-10 flex min-h-dvh w-full flex-col">
        @include('studio.partials._chrome-header', [
            'pageTitle' => 'Profits',
            'pageLead' => 'Each performance profit is divided equally between the musicians who are RSVP Yes.',
            'breadcrumbs' => [
                ['label' => 'Studio', 'url' => route('studio')],
                ['label' => 'Profits'],
            ],
        ])

        <div class="esb-studio__shell-body">
            @if (! $ready)
                <section class="esb-portal__panel esb-studio__card">
                    <p class="esb-studio__card-body">Profits are not available on this database yet.</p>
                </section>
            @elseif ($tables === [])
                <section class="esb-portal__panel esb-studio__card">
                    <p class="esb-studio__card-body">No profits yet.</p>
                </section>
            @else
                @foreach ($tables as $table)
                    <section class="esb-portal__panel esb-studio__card esb-studio__profits" aria-labelledby="studio-profits-{{ $table['currency'] }}">
                        <h2 id="studio-profits-{{ $table['currency'] }}" class="esb-studio__card-title">{{ $table['currency'] }}</h2>
                        <div class="esb-studio__users-table-wrap mt-3">
                            <table class="esb-studio__users-table esb-studio__profits-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Performance</th>
                                        @foreach ($table['musicians'] as $musician)
                                            <th scope="col" class="esb-studio__profits-money">{{ $musician['name'] }}</th>
                                        @endforeach
                                        <th scope="col" class="esb-studio__profits-money">Profit</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($table['rows'] as $row)
                                        <tr>
                                            <th scope="row">
                                                <a href="{{ $row['url'] }}">{{ $row['label'] }}</a>
                                            </th>
                                            @foreach ($table['musicians'] as $musician)
                                                <td class="esb-studio__profits-money">{{ $row['shares'][$musician['id']] }}</td>
                                            @endforeach
                                            <td class="esb-studio__profits-money">{{ $row['profit'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="esb-studio__profits-total">
                                        <th scope="row">Total</th>
                                        @foreach ($table['musicians'] as $musician)
                                            <td class="esb-studio__profits-money">{{ $table['totals'][$musician['id']] }}</td>
                                        @endforeach
                                        <td class="esb-studio__profits-money">{{ $table['profit_total'] }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>
                @endforeach
            @endif
        </div>
    </main>
@endsection
