<?php

declare(strict_types=1);

namespace Arbeaute\Admin;

use RuntimeException;

/** Refus métier d'une écriture de l'administration ; le contrôleur le traduit en message. */
final class AdminException extends RuntimeException
{
    public const string NOT_FOUND = 'NOT_FOUND';
    public const string INVALID_TRANSITION = 'INVALID_TRANSITION';
    public const string OVERLAP = 'OVERLAP';
    public const string SERVICE_NOT_FOUND = 'SERVICE_NOT_FOUND';
    public const string PACKAGE_UNAVAILABLE = 'PACKAGE_UNAVAILABLE';
    public const string INVALID_SERIES = 'INVALID_SERIES';
    /** Le rendez-vous a changé depuis l'affichage de l'écran. */
    public const string CHANGED = 'CHANGED';
    /** L'heure choisie n'est plus proposée. */
    public const string UNAVAILABLE = 'UNAVAILABLE';
    /** L'adresse est déjà celle d'une autre personne. */
    public const string IDENTITY_CONFLICT = 'IDENTITY_CONFLICT';

    public function __construct(
        public readonly string $reason,
        /** Heure du rendez-vous déjà en place, pour la nommer à l'écran. */
        public readonly ?string $conflictTime = null,
    ) {
        parent::__construct($reason);
    }
}
