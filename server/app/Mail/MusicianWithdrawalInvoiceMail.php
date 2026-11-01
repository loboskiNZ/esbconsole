<?php

namespace App\Mail;

use App\Models\Band;
use App\Models\MusicianWithdrawalInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MusicianWithdrawalInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $bandName;

    public function __construct(public MusicianWithdrawalInvoice $invoice)
    {
        $name = Band::query()->find((int) config('portal.band_id', 1))?->name;

        $this->bandName = is_string($name) && trim($name) !== ''
            ? trim($name)
            : 'Ed and the Shadow Boys';
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Invoice '.$this->invoice->invoice_number,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.musician-withdrawal-invoice',
        );
    }
}
