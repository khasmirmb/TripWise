<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use App\Models\ContactPerson;
use App\Models\Schedules;

// Require Deployment
class TripNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $contactPerson;
    public $schedule;

    /**
     * Create a new message instance.
     *
     * @param  \App\Models\ContactPerson  $contactPerson
     * @param  \App\Models\Schedules  $schedule
     * @return void
     */
    public function __construct(ContactPerson $contactPerson, Schedules $schedule)
    {
        $this->contactPerson = $contactPerson;
        $this->schedule = $schedule;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('Your ferry to ' . $this->schedule->arrival_port . ' leaves at ' . $this->schedule->departsAt()->format('g:i A'))
            ->view('components.send-notification');
    }
}
