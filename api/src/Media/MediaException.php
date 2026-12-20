<?php

declare(strict_types=1);

namespace Arbeaute\Media;

use RuntimeException;

/** Refus d'un fichier envoyé ; le contrôleur le traduit en phrase. */
final class MediaException extends RuntimeException
{
    public const string INVALID_IMAGE = 'invalid-image';
    public const string IMAGE_TOO_LARGE = 'image-too-large';
    public const string INVALID_PDF = 'invalid-pdf';
    public const string UNSUPPORTED = 'images-unsupported';
    public const string WRITE_FAILED = 'write-failed';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
