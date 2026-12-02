<?php

namespace App\Mail;

use App\Models\GuestListEntry;
use App\Models\Performance;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GuestListConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $showName;

    public string $whenLabel;

    public string $placeLabel;

    public function __construct(
        public Performance $performance,
        public GuestListEntry $guest,
    ) {
        $performance->loadMissing('show');

        $showName = trim((string) ($performance->show?->name ?? ''));
        $this->showName = $showName !== '' ? $showName : 'the show';

        $date = $performance->formattedPerformanceDate();
        $time = $performance->formattedTime($performance->performance_time);
        $when = array_filter([
            $date !== '—' ? $date : null,
            $time !== '—' ? $time : null,
        ]);
        $this->whenLabel = implode(' · ', $when);

        $place = $performance->locationNameLabel();
        $this->placeLabel = $place !== '—' ? $place : '';
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You\'re on the guest list for '.$this->showName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.guest-list-confirmation',
        );
    }
}
