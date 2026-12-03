<?php

namespace App\Mail;

use App\Models\GameRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GameRequestStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public GameRequest $gameRequest,
        public string $status
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $gameName = $this->gameRequest->product_name ?? 'Game Request';
        $normalized = strtolower($this->status);
        $subject = $normalized === 'accepted'
            ? "[Gamezygo] Permintaan Game Disetujui: {$gameName}"
            : "[Gamezygo] Pembaruan Permintaan Game: {$gameName}";

        return new Envelope(
            subject: $subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.game_request_status',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
