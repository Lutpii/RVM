<?php

namespace App\Mail;

use App\Models\RewardRedemption;
use Illuminate\Mail\Mailable;

class CashOutRejectedMail extends Mailable
{
    public function __construct(public RewardRedemption $redemption)
    {
    }

    public function build(): self
    {
        $key = $this->redemption->payout_status === 'failed' ? 'mail_failed_subject' : 'mail_rejected_subject';

        return $this->subject(__('cash_out.' . $key, ['id' => $this->redemption->id]))
            ->view('emails.cash-out-rejected');
    }
}
