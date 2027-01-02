<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class RosterMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $subjectLine, public string $body, public array $pdfs) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(htmlString: Str::markdown($this->body, ['html_input' => 'strip']));
    }

    public function attachments(): array
    {
        return collect($this->pdfs)
            ->map(fn (string $pdf, string $name) => Attachment::fromData(fn () => base64_decode($pdf), $name)
                ->withMime('application/pdf'))
            ->values()->all();
    }
}