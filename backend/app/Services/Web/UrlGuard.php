<?php

namespace App\Services\Web;

/**
 * Protection SSRF (Server-Side Request Forgery).
 *
 * Le serveur lit des URL fournies par les utilisateurs. Sans contrôle, quelqu'un pourrait lui faire
 * lire http://127.0.0.1/…, l'adresse de métadonnées du cloud (169.254.169.254) ou une machine du réseau
 * interne. On n'autorise donc que :
 *  - http et https, sur les ports 80 et 443, sans identifiants dans l'URL ;
 *  - des noms d'hôte dont TOUTES les adresses IP sont publiques.
 */
class UrlGuard
{
    private const ALLOWED_PORTS = ['http' => 80, 'https' => 443];

    public function __construct(private readonly HostResolver $resolver) {}

    /**
     * @throws UnsafeUrlException
     */
    public function check(string $url): GuardedUrl
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeUrlException('URL invalide.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! isset(self::ALLOWED_PORTS[$scheme])) {
            throw new UnsafeUrlException('Seuls les liens http et https sont lus.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('Les identifiants dans une URL ne sont pas acceptés.');
        }

        $port = $parts['port'] ?? self::ALLOWED_PORTS[$scheme];
        if ($port !== self::ALLOWED_PORTS[$scheme]) {
            throw new UnsafeUrlException('Port non autorisé.');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        // Nom non ASCII (internationalisé, caractère ambigu) : cURL pourrait le lire autrement que parse_url()
        // et résoudre lui-même un autre hôte que celui vérifié ici (OWASP-M1). Les noms en punycode (xn--) passent.
        if (preg_match('/[^\x21-\x7e]/', $host) === 1) {
            throw new UnsafeUrlException('Nom de domaine non ASCII refusé (utilisez sa forme xn--).');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);
        if ($ips === []) {
            throw new UnsafeUrlException('Nom de domaine introuvable.');
        }

        foreach ($ips as $ip) {
            if (! $this->isPublic($ip)) {
                throw new UnsafeUrlException('Adresse non publique refusée.');
            }
        }

        return new GuardedUrl($url, $scheme, $host, $port, $ips[0]);
    }

    /**
     * Refuse les plages privées (10/8, 172.16/12, 192.168/16, fc00::/7…) et réservées
     * (127/8, 0/8, 169.254/16, ::1, fe80::/10…). IPv6 contenant une IPv4 (::ffff:127.0.0.1) : on teste l'IPv4.
     */
    public function isPublic(string $ip): bool
    {
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) === 1) {
            $ip = $m[1];
        }

        // IPv6 qui transportent une IPv4 et que PHP laisse passer : passerelle NAT64 (64:ff9b::/96, qui joint
        // l'IPv4 écrite dans les 4 derniers octets), ancienne forme « compatible » (::/96) et forme SIIT
        // (::ffff:0:0/96, par exemple ::ffff:0:7f00:1 pour 127.0.0.1). On teste l'IPv4.
        // Le préfixe NAT64 d'usage local (64:ff9b:1::/48) mène au réseau interne : refusé.
        $bytes = str_contains($ip, ':') ? @inet_pton($ip) : false;
        if (is_string($bytes) && strlen($bytes) === 16) {
            if (str_starts_with($bytes, "\x00\x64\xff\x9b\x00\x01")) {
                return false;
            }
            $prefix = substr($bytes, 0, 12);
            $carriesIpv4 = [
                "\x00\x64\xff\x9b".str_repeat("\x00", 8),
                str_repeat("\x00", 12),
                str_repeat("\x00", 8)."\xff\xff\x00\x00",
            ];
            if (in_array($prefix, $carriesIpv4, true)) {
                $ip = (string) inet_ntop(substr($bytes, 12));
            }
        }

        // GLOBAL_RANGE (PHP 8.2+) couvre aussi des plages que les deux autres options laissent passer,
        // par exemple 100.64.0.0/10 (réseaux d'opérateurs) ou 192.0.0.0/24.
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE;

        return filter_var($ip, FILTER_VALIDATE_IP, ['flags' => $flags]) !== false;
    }
}
