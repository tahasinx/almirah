<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class Invitation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public User $by, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __(':name invites you to :app', ['name' => $this->by->name, 'app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invitation');
    }
}
