<?php

namespace App\Http\Controllers;

use App\Exceptions\MusicianAccountException;
use App\Models\Musician;
use App\Models\MusicianWithdrawalInvoice;
use App\Services\MusicianAccountService;
use App\Services\StudioMusicianResolverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StudioAccountController extends Controller
{
    public function show(
        StudioMusicianResolverService $musicians,
        MusicianAccountService $accounts,
    ): View {
        $musician = $this->musician($musicians);

        if (! $accounts->ready()) {
            return view('studio.account.show', [
                'ready' => false,
                'musician' => $musician,
                'summary' => null,
            ]);
        }

        $accounts->sync();

        return view('studio.account.show', [
            'ready' => true,
            'musician' => $musician,
            'summary' => $accounts->summary($musician),
        ]);
    }

    public function withdraw(
        StudioMusicianResolverService $musicians,
        MusicianAccountService $accounts,
    ): RedirectResponse {
        $musician = $this->musician($musicians);

        try {
            $invoices = $accounts->withdraw($musician);
        } catch (MusicianAccountException $exception) {
            return back()->with('account_error', $exception->getMessage());
        }

        return redirect()
            ->route('studio.account')
            ->with('account_saved', $this->withdrawMessage($invoices));
    }

    private function musician(StudioMusicianResolverService $musicians): Musician
    {
        $user = auth()->user();
        $musician = $user ? $musicians->musicianForUser($user) : null;

        abort_if($musician === null, 403, 'Your account is not linked to a musician profile yet.');

        return $musician;
    }

    /**
     * @param  list<MusicianWithdrawalInvoice>  $invoices
     */
    private function withdrawMessage(array $invoices): string
    {
        $numbers = collect($invoices)->pluck('invoice_number')->join(', ');
        $label = count($invoices) === 1 ? 'Invoice' : 'Invoices';
        $sent = collect($invoices)->every(fn (MusicianWithdrawalInvoice $invoice) => $invoice->sent_at !== null);

        if ($sent) {
            return $label.' '.$numbers.' sent.';
        }

        return $label.' '.$numbers.' created. The email could not be sent.';
    }
}
