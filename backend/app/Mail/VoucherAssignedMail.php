<?php

namespace App\Mail;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VoucherAssignedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public User $user,
        public Voucher $voucher
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $discountText = $this->voucher->discount_type === 'percentage'
          ? "{$this->voucher->discount_amount}%"
          : 'Rp '.number_format((float) $this->voucher->discount_amount, 0, ',', '.');

        return new Envelope(
            subject: "[Gamezygo] Voucher Diskon {$discountText} Baru Untuk Anda: {$this->voucher->code}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.voucher_assigned',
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
