<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Mail đặt lại mật khẩu (luồng "Quên mật khẩu"). Link có hạn theo config auth.passwords.users.expire. */
class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $recipient, public string $token)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[' . config('app.name') . '] Đặt lại mật khẩu');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.password-reset',
            with: [
                'recipient' => $this->recipient,
                'resetUrl' => route('password.reset', ['token' => $this->token, 'email' => $this->recipient->email]),
                'expireMinutes' => (int) config('auth.passwords.users.expire', 60),
            ],
        );
    }
}
