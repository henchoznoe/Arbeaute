<?php

declare(strict_types=1);

namespace Arbeaute;

/**
 * Lecture des variables d'environnement, qu'elles viennent du serveur ou du
 * fichier `.env` chargé par phpdotenv. Une valeur vide vaut « absente ».
 */
final class Env
{
    public static function get(string $name): ?string
    {
        $value = getenv($name);
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $fromDotenv = $_ENV[$name] ?? null;

        return is_string($fromDotenv) && $fromDotenv !== '' ? $fromDotenv : null;
    }

    public static function require(string $name): string
    {
        return self::get($name) ?? throw new \RuntimeException("Variable d'environnement manquante : {$name}");
    }
}
