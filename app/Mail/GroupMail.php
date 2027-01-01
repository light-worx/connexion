<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class GroupMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $subjectLine,
        public string $body,
        public string $replyEmail,
        public ?string $file = null,
        public ?string $fileName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine, replyTo: [new Address($this->replyEmail)]);
    }

    public function content(): Content
    {
        return new Content(htmlString: Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }

    public function attachments(): array
    {
        return $this->file
            ? [Attachment::fromStorageDisk('local', $this->file)->as($this->fileName)]
            : [];
    }
}