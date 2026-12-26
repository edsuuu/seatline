<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Venue;
use App\Models\WaitlistEntry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class WaitlistCalled extends Mailable
{
    public function __construct(private readonly WaitlistEntry $entry, private readonly Venue $venue) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Sua mesa está pronta: {$this->venue->name}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.waitlist.called', with: [
            'venueName' => $this->venue->name,
            'venuePhone' => $this->venue->phone,
            'guestName' => $this->entry->guest_name,
            'minutes' => $this->venue->call_tolerance_minutes,
            'address' => $this->entry->address(),
        ]);
    }
}
