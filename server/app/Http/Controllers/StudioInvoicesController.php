<?php

namespace App\Http\Controllers;

use App\Models\MusicianWithdrawalInvoice;
use App\Services\MusicianAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StudioInvoicesController extends Controller
{
    public function index(MusicianAccountService $accounts): View
    {
        $invoices = collect();

        if ($accounts->ready()) {
            $invoices = MusicianWithdrawalInvoice::query()
                ->with('musician')
                ->orderByDesc('id')
                ->get();
        }

        return view('studio.invoices.index', [
            'ready' => $accounts->ready(),
            'invoices' => $invoices,
        ]);
    }

    public function show(MusicianWithdrawalInvoice $invoice, MusicianAccountService $accounts): View
    {
        abort_unless($accounts->ready(), 404);

        $invoice->load(['musician', 'lines', 'paidBy']);

        return view('studio.invoices.show', [
            'invoice' => $invoice,
        ]);
    }

    public function markPaid(MusicianWithdrawalInvoice $invoice, MusicianAccountService $accounts): RedirectResponse
    {
        abort_unless($accounts->ready(), 404);

        $director = auth()->user();
        abort_if($director === null, 403);

        if ($invoice->isPaid()) {
            return redirect()
                ->route('studio.invoices.show', $invoice)
                ->with('invoice_notice', $invoice->invoice_number.' is already paid.');
        }

        $accounts->markPaid($invoice, $director);

        return redirect()
            ->route('studio.invoices.show', $invoice)
            ->with('invoice_paid', $invoice->invoice_number.' marked paid.');
    }
}
