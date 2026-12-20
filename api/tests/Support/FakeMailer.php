<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Support;

use Arbeaute\Mail\Mailer;
use RuntimeException;

/** Retient les messages au lieu de les envoyer ; peut aussi refuser. */
final class FakeMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, text: string, attachments: list<array{filename: string, contentType: string, content: string}>}> */
    public array $sent = [];
    public ?string $failure = null;

    public function send(string $to, string $subject, string $text, string $html, array $attachments = []): string
    {
        if ($this->failure !== null) {
            throw new RuntimeException($this->failure);
        }
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'text' => $text, 'attachments' => $attachments];

        return '<' . count($this->sent) . '@test>';
    }
}
