<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Reservation;
use App\Models\Venue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ReservationCancelled extends Mailable
{
    public function __construct(private readonly Reservation $reservation, private readonly Venue $venue) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Reserva cancelada: {$this->venue->name}, {$this->venue->whenLabel($this->reservation->start_slot)}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reservation.cancelled', with: [
            'venueName' => $this->venue->name,
            'venuePhone' => $this->venue->phone,
            'guestName' => $this->reservation->guest_name,
            'partySize' => $this->reservation->party_size,
            'when' => $this->venue->whenLabel($this->reservation->start_slot),
        ]);
    }
}
