<?php

namespace App\Mail;

use App\Models\Node;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class ItemShared extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Node $node, public User $by, public Permission $permission, public ?string $note = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->by->email, $this->by->name)],
            subject: __(':name shared ":item" with you', ['name' => $this->by->name, 'item' => $this->node->name]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.shared', with: ['url' => $this->permission->email ? self::invitation($this->permission->email) : route('open', $this->node->id)]);
    }

    /** The signature proves later that the person reads the mail of this address. */
    public static function invitation(string $email): string
    {
        return URL::temporarySignedRoute('register', now()->addDays(30), ['email' => $email]);
    }
}
