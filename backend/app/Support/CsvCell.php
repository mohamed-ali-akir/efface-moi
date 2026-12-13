<?php

namespace App\Support;

/**
 * Cellule d'export CSV sans formule : un tableur exécute une cellule qui commence par = + - @ (ou tabulation,
 * retour chariot). Une apostrophe en tête la fait lire comme du texte (recommandation OWASP « CSV Injection »).
 */
final class CsvCell
{
    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return list<mixed>
     */
    public static function row(array $row): array
    {
        return array_map(self::safe(...), array_values($row));
    }
}
