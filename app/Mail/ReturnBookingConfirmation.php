<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Booking;

// Requires Deployment
class ReturnBookingConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public $booking;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(Booking $booking)
    {
        $this->booking = $booking;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $route = "{$this->booking->schedule->departure_port} to {$this->booking->schedule->arrival_port}, {$this->booking->schedule->departsAt()->format('j M Y')}";
        $payBy = $this->booking->heldUntil()->format('g:i A, j M');

        return $this->subject($this->booking->status === 'Paid' ? "Your return ticket: $route" : "Return trip not paid yet, pay by $payBy: $route")
            ->view('components.booking_confirmation', ['return' => true]);
    }
}

