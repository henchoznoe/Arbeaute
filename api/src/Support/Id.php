<?php

declare(strict_types=1);

namespace Arbeaute\Support;

/**
 * Identifiant de ligne, même forme que les cuid de Prisma (une lettre puis des
 * caractères base 36, 25 en tout) : anciens et nouveaux identifiants
 * cohabitent sans que rien ne les distingue.
 */
final class Id
{
    public static function generate(): string
    {
        $alphabet = '0123456789abcdefghijklmnopqrstuvwxyz';
        $id = 'c';
        foreach (str_split(random_bytes(24)) as $byte) {
            $id .= $alphabet[ord($byte) % 36];
        }

        return $id;
    }
}
