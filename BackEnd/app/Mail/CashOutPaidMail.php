<?php

namespace App\Mail;

use App\Models\RewardRedemption;
use Illuminate\Mail\Mailable;

class CashOutPaidMail extends Mailable
{
    public function __construct(public RewardRedemption $redemption)
    {
    }

    public function build(): self
    {
        return $this->subject(__('cash_out.mail_paid_subject', ['id' => $this->redemption->id]))
            ->view('emails.cash-out-paid');
    }
}
