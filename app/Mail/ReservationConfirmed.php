<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Reservation;
use App\Models\Venue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ReservationConfirmed extends Mailable
{
    public function __construct(private readonly Reservation $reservation, private readonly Venue $venue) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Reserva confirmada: {$this->venue->name}, {$this->venue->whenLabel($this->reservation->start_slot)}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reservation.confirmed', with: [
            'venueName' => $this->venue->name,
            'venuePhone' => $this->venue->phone,
            'guestName' => $this->reservation->guest_name,
            'partySize' => $this->reservation->party_size,
            'when' => $this->venue->whenLabel($this->reservation->start_slot),
            'cancelUntilMinutes' => $this->venue->cancel_until_minutes,
            'address' => route('booking.show', ['token' => $this->reservation->token_encrypted]),
        ]);
    }
}
