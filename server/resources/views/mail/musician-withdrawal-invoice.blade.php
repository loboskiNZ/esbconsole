<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
</head>
<body style="font-family: sans-serif; color: #1a1a1a; line-height: 1.5;">
    <p>{{ $bandName }}</p>
    <h1>Invoice {{ $invoice->invoice_number }}</h1>
    <p>
        {{ $invoice->musician?->displayLabel() ?: 'Musician' }}
        @if ($invoice->musician?->email)
            ({{ $invoice->musician->email }})
        @endif
        is withdrawing their balance.
    </p>
    <p><strong>{{ $invoice->formattedAmount() }}</strong></p>
    <table cellpadding="6" cellspacing="0" border="1" style="border-collapse: collapse;">
        <thead>
            <tr>
                <th align="left">Performance</th>
                <th align="right">Share</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td align="right">{{ $invoice->formatMinor((int) $line->amount_minor) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>When you have paid this invoice, mark it paid in ESB Studio. The musician's balance then returns to zero.</p>
</body>
</html>
