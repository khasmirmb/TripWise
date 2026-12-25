<?php

namespace App\Mail;

use App\Models\DiscountCheck;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Tells the contact person what staff decided about one passenger's discount. */
class DiscountDecided extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public DiscountCheck $check, public bool $refund = false)
    {
    }

    public function build()
    {
        $approved = $this->check->state === DiscountCheck::APPROVED;

        return $this->subject(($approved ? 'Discount approved: ' : 'Regular fare applies: ') . $this->check->passenger->booking->reference_number)
            ->view('components.discount-decided', ['approved' => $approved, 'booking' => $this->check->passenger->booking]);
    }
}
