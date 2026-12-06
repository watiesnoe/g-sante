<?php

namespace App\Support;

/**
 * Exports CSV et Excel (audit sécurité du 06/12/2026) : une cellule saisie par un
 * utilisateur qui commence par =, +, -, @, tabulation ou retour chariot devient une
 * formule à l'ouverture dans Excel ou LibreOffice (injection de formules). Elle est
 * préfixée d'une apostrophe pour rester du texte. Les nombres sont laissés intacts.
 */
class Tableur
{
    public static function cellule(mixed $valeur): mixed
    {
        if (!is_string($valeur) || $valeur === '' || is_numeric($valeur)) {
            return $valeur;
        }

        return in_array($valeur[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $valeur : $valeur;
    }

    /** @param array<int|string, mixed> $ligne */
    public static function ligne(array $ligne): array
    {
        return array_map([self::class, 'cellule'], $ligne);
    }

    /** @param array<int, array<int|string, mixed>> $lignes */
    public static function lignes(array $lignes): array
    {
        return array_map([self::class, 'ligne'], $lignes);
    }
}
