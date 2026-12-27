<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PersonContributionSubmittedMail extends Mailable
{
    use Queueable, SerializesModels;

    public User $sender;

    /**
     * @var array<string, mixed>
     */
    public array $person;

    public ?string $note;

    public ?string $mediaUrl;

    public ?string $mediaOriginalName;

    /**
     * @param  array<string, mixed>  $person
     */
    public function __construct(
        User $sender,
        array $person,
        ?string $note = null,
        ?string $mediaUrl = null,
        ?string $mediaOriginalName = null
    ) {
        $this->sender = $sender;
        $this->person = $person;
        $this->note = $note;
        $this->mediaUrl = $mediaUrl;
        $this->mediaOriginalName = $mediaOriginalName;
    }

    public function envelope(): Envelope
    {
        $personName = $this->person['name'] ?? $this->person['id'] ?? __('Person');
        $senderName = $this->sender->name ?: $this->sender->email;

        return new Envelope(
            subject: __('[GEDCOM Archive] Contribution for :person from :sender', [
                'person' => $personName,
                'sender' => $senderName,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.person_contribution',
        );
    }
}
