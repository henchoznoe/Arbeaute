<?php

declare(strict_types=1);

namespace Arbeaute\Mail;

use Arbeaute\Config;
use Arbeaute\Support\Contact;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

/**
 * L'envoi par le SMTP de la boîte Hostinger, à la place de Resend. Les
 * réponses vont à la boîte relevée par Arzu (`Reply-To`), jamais à
 * l'expéditeur technique.
 */
final readonly class SmtpMailer implements Mailer
{
    public function __construct(private Config $config)
    {
    }

    public function send(string $to, string $subject, string $text, string $html, array $attachments = []): string
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $this->config->mailHost;
            $mail->Port = $this->config->mailPort;
            $mail->Timeout = 15;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            if ($this->config->mailUser !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $this->config->mailUser;
                $mail->Password = $this->config->mailPassword;
            }
            $mail->SMTPSecure = match ($this->config->mailEncryption) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            };
            $mail->SMTPAutoTLS = $this->config->mailEncryption !== '';
            $mail->setFrom($this->config->mailFrom, Contact::NAME);
            $mail->addReplyTo(Contact::EMAIL, Contact::NAME);
            // En recette, la base est une copie de la production : aucun
            // message ne doit atteindre une vraie cliente.
            $redirect = $this->config->mailRedirectTo;
            $mail->addAddress($redirect !== '' ? $redirect : $to);
            $mail->Subject = $redirect !== '' ? "[Recette → {$to}] {$subject}" : $subject;
            $mail->isHTML();
            $mail->Body = $html;
            $mail->AltBody = $text;
            foreach ($attachments as $attachment) {
                $mail->addStringAttachment($attachment['content'], $attachment['filename'], PHPMailer::ENCODING_BASE64, $attachment['contentType']);
            }
            $mail->send();
        } catch (MailerException $exception) {
            throw new RuntimeException($exception->getMessage() !== '' ? $exception->getMessage() : $mail->ErrorInfo, 0, $exception);
        }

        return $mail->getLastMessageID();
    }
}
