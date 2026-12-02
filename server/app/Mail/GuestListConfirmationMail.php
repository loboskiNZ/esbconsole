<?php

namespace App\Mail;

use App\Models\GuestListEntry;
use App\Models\Performance;
use App\Models\Ticket;
use App\Models\TicketOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class GuestListConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $showName;

    public string $whenLabel;

    public string $placeLabel;

    /** @var Collection<int, Ticket> */
    public Collection $tickets;

    /** @var list<array{view: string, download: string}> */
    public array $ticketLinks = [];

    public function __construct(
        public Performance $performance,
        public GuestListEntry $guest,
    ) {
        $performance->loadMissing('show');

        $showName = trim((string) ($performance->show?->name ?? ''));
        $this->showName = $showName !== '' ? $showName : 'Performance';

        $date = $performance->formattedPerformanceDate();
        $time = $performance->formattedTime($performance->performance_time);
        $this->whenLabel = trim(($date !== '—' ? $date : '').($time !== '—' ? ' '.$time : ''));

        $place = $performance->locationNameLabel();
        $this->placeLabel = $place !== '—' ? $place : '';

        $order = TicketOrder::query()
            ->where('public_id', $guest->public_id)
            ->with(['tickets' => fn ($query) => $query->where('status', Ticket::STATUS_VALID)->orderBy('id')])
            ->first();

        $this->tickets = $order?->tickets ?? new Collection;
        $this->ticketLinks = $this->tickets
            ->map(fn (Ticket $ticket): array => [
                'view' => $this->ticketUrl($ticket),
                'download' => $this->ticketUrl($ticket, true),
            ])
            ->values()
            ->all();
    }

    public function envelope(): Envelope
    {
        $noun = $this->tickets->count() === 1 ? 'ticket' : 'tickets';

        return new Envelope(
            subject: 'Your '.$this->showName.' '.$noun,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.guest-list-confirmation',
        );
    }

    public function ticketUrl(Ticket $ticket, bool $download = false): string
    {
        $base = rtrim((string) config('ticketing.public_base_url'), '/');
        $url = $base.'/tickets/'.$ticket->public_id;

        return $download ? $url.'/download' : $url;
    }
}
