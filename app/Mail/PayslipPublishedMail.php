<?php

namespace App\Mail;

use App\Models\Payslip;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Báo nhân viên có phiếu lương mới. Mặc định CHỈ chứa liên kết đăng nhập, không có số tiền. */
class PayslipPublishedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Payslip $payslip, public bool $includeAmounts = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.config('app.name').'] Phiếu lương tháng '.$this->payslip->period?->periodLabel());
    }

    public function content(): Content
    {
        $line = $this->payslip->line;

        return new Content(view: 'emails.payslip-published', with: [
            'payslip' => $this->payslip, 'name' => $this->payslip->employee?->name, 'monthLabel' => $this->payslip->period?->periodLabel(),
            'url' => route('my-payslips.show', $this->payslip), 'net' => $this->includeAmounts ? $line?->money('net') : null,
        ]);
    }
}
