<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Mail mời nhân viên đặt mật khẩu cho tài khoản vừa được cấp. KHÔNG chứa mật khẩu —
 * chỉ có link đặt mật khẩu một lần (broker 'invites'). Xem StaffAccountService::sendInvitation().
 */
class StaffAccountInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $recipient, public string $setupUrl, public int $expireDays)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[' . config('app.name') . '] Kích hoạt tài khoản của bạn');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.staff-account-invitation',
            with: [
                'recipient' => $this->recipient,
                'setupUrl' => $this->setupUrl,
                'loginUrl' => route('login'),
                'expireDays' => $this->expireDays,
            ],
        );
    }
}
