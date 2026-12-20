<?php

declare(strict_types=1);

namespace Arbeaute\Mail;

/** Ce qui remet un message au serveur d'envoi ; un double le remplace dans les tests. */
interface Mailer
{
    /**
     * @param list<array{filename: string, contentType: string, content: string}> $attachments contenu brut
     * @return string l'identifiant du message (`Message-ID`)
     * @throws \RuntimeException quand le serveur refuse ou ne répond pas
     */
    public function send(string $to, string $subject, string $text, string $html, array $attachments = []): string;
}
