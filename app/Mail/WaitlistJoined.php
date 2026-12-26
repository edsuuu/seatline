<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Venue;
use App\Models\WaitlistEntry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class WaitlistJoined extends Mailable
{
    public function __construct(private readonly WaitlistEntry $entry, private readonly Venue $venue) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Você está na fila: {$this->venue->name}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.waitlist.joined', with: [
            'venueName' => $this->venue->name,
            'venuePhone' => $this->venue->phone,
            'guestName' => $this->entry->guest_name,
            'partySize' => $this->entry->party_size,
            'low' => $this->entry->quoted_low_minutes,
            'high' => $this->entry->quoted_high_minutes,
            'isInitial' => $this->entry->quote_is_initial,
            'address' => $this->entry->address(),
        ]);
    }
}
