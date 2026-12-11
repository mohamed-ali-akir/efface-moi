<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Écrit des variables dans un fichier .env : remplace la ligne « CLÉ=… » si elle existe, l'ajoute sinon.
 * Les valeurs sont toujours entre guillemets doubles (espaces, #, $ conservés tels quels).
 */
class EnvFile
{
    public function __construct(private readonly string $path) {}

    /** @param  array<string, string>  $values */
    public function set(array $values): void
    {
        $content = is_file($this->path) ? (string) file_get_contents($this->path) : '';
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";

        foreach ($values as $key => $value) {
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) !== 1) {
                throw new InvalidArgumentException("Nom de variable invalide : {$key}");
            }
            if (preg_match('/[\r\n]/', $value) === 1) {
                throw new InvalidArgumentException("La valeur de {$key} ne peut pas contenir de retour à la ligne.");
            }
            $line = $key.'="'.addcslashes($value, '"\\$').'"';
            $pattern = '/^'.$key.'=.*$/m';
            $content = preg_match($pattern, $content) === 1
                ? (string) preg_replace_callback($pattern, fn () => $line, $content, 1)
                : rtrim($content, "\r\n").($content === '' ? '' : $eol).$line.$eol;
        }

        file_put_contents($this->path, $content);
    }
}
