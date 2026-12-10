<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DailyDigestMail extends Mailable
{
    /** @param array<string, int> $counts */
    public function __construct(public readonly string $day, public readonly string $timezone, public readonly array $counts) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Rasin daily summary · {$this->day}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.daily-digest');
    }
}
