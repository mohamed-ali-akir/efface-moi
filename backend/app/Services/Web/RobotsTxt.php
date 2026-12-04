<?php

namespace App\Services\Web;

/**
 * Interprète un fichier robots.txt (norme RFC 9309) : groupes par User-agent, règles Allow/Disallow,
 * jokers "*" et ancre de fin "$". La règle la plus longue (la plus précise) l'emporte ; à égalité, Allow gagne.
 * Classe pure, sans réseau : facile à tester.
 */
final class RobotsTxt
{
    /**
     * @param  list<array{allow: bool, path: string}>  $rules
     */
    private function __construct(private readonly array $rules) {}

    public static function allowAll(): self
    {
        return new self([]);
    }

    public static function disallowAll(): self
    {
        return new self([['allow' => false, 'path' => '/']]);
    }

    public static function parse(string $content, string $robotsToken): self
    {
        /** @var array<string, list<array{allow: bool, path: string}>> $groups */
        $groups = [];
        $agents = [];
        $lastWasAgent = false;

        // Marque d'ordre UTF-8 (BOM) en tête de fichier : la 1re ligne devenait « \u{FEFF}User-agent »,
        // ignorée, et les règles du groupe ne s'appliquaient plus.
        if (str_starts_with($content, "\u{FEFF}")) {
            $content = substr($content, 3);
        }

        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                // Seul le nom du robot compte ("EffaceMoiBot/2.0" -> "effacemoibot"). Une valeur vide ne désigne personne.
                $agent = strtolower((string) strtok($value, '/ '));
                $named = $agent === '' ? [] : [$agent];
                // Plusieurs lignes User-agent consécutives partagent le même groupe de règles.
                $agents = $lastWasAgent ? [...$agents, ...$named] : $named;
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;

            if (($field === 'allow' || $field === 'disallow') && $agents !== []) {
                // Le groupe existe dès sa première règle, même vide : « User-agent: EffaceMoiBot » suivi de
                // « Disallow: » nous autorise tout, sans retomber sur les interdictions du groupe "*".
                foreach ($agents as $agent) {
                    $groups[$agent] ??= [];
                }
                // "Disallow:" vide signifie "tout est autorisé" : on ne l'enregistre pas.
                if ($value === '') {
                    continue;
                }
                foreach ($agents as $agent) {
                    $groups[$agent][] = ['allow' => $field === 'allow', 'path' => $value];
                }
            }
        }

        // Le groupe qui nous nomme explicitement prime sur le groupe générique "*". La comparaison est exacte
        // (RFC 9309) : "User-agent: bot" ou un agent vide ne visent pas EffaceMoiBot.
        $token = strtolower($robotsToken);
        if (isset($groups[$token])) {
            return new self($groups[$token]);
        }

        return new self($groups['*'] ?? []);
    }

    public function allows(string $url): bool
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        $query = parse_url($url, PHP_URL_QUERY);
        $target = ($path === '' ? '/' : $path).(is_string($query) ? '?'.$query : '');

        $bestLength = -1;
        $allowed = true;
        foreach ($this->rules as $rule) {
            if ($this->matches($rule['path'], $target)) {
                $length = strlen($rule['path']);
                if ($length > $bestLength || ($length === $bestLength && $rule['allow'])) {
                    $bestLength = $length;
                    $allowed = $rule['allow'];
                }
            }
        }

        return $allowed;
    }

    /**
     * Comparaison sans expression régulière : une règle écrite par le site ("/*a*a*a…b") pouvait épuiser
     * la limite de retour arrière de PCRE ; preg_match renvoyait alors false et la règle Disallow était
     * ignorée. Ici, on ne revient qu'au dernier "*" vu : au pire longueur de la règle × longueur de l'URL.
     */
    private function matches(string $pattern, string $target): bool
    {
        $anchored = str_ends_with($pattern, '$');
        // Sans "$" final, la règle est un préfixe : comme si elle finissait par "*".
        $pattern = $anchored ? substr($pattern, 0, -1) : $pattern.'*';

        $p = 0;
        $t = 0;
        $star = -1;
        $resume = 0;
        $patternLength = strlen($pattern);
        $targetLength = strlen($target);

        while ($t < $targetLength) {
            if ($p < $patternLength && $pattern[$p] === '*') {
                $star = $p++;
                $resume = $t;
            } elseif ($p < $patternLength && $pattern[$p] === $target[$t]) {
                $p++;
                $t++;
            } elseif ($star !== -1) {
                // Échec après un "*" : il avale un caractère de plus, et on reprend juste après lui.
                $p = $star + 1;
                $t = ++$resume;
            } else {
                return false;
            }
        }
        while ($p < $patternLength && $pattern[$p] === '*') {
            $p++;
        }

        return $p === $patternLength;
    }
}
