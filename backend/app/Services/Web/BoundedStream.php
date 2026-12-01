<?php

namespace App\Services\Web;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Flux temporaire où cURL écrit le corps de la réponse, borné à $maxBytes.
 *
 * L'écriture qui dépasserait la limite échoue : cURL arrête alors le téléchargement. On compte les octets
 * après décompression, si bien qu'une petite page compressée qui gonfle à plusieurs gigaoctets
 * (« bombe gzip ») est coupée aussi.
 *
 * Avec $keepFirstBytes, les octets qui tiennent encore dans la limite sont gardés avant l'arrêt :
 * le flux contient alors exactement le début de la réponse.
 */
final class BoundedStream implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;

    private bool $exceeded = false;

    public function __construct(private readonly int $maxBytes, private readonly bool $keepFirstBytes = false)
    {
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    }

    public function write(string $string): int
    {
        $room = $this->maxBytes - (int) $this->stream->getSize();
        if (strlen($string) > $room) {
            $this->exceeded = true;
            if ($this->keepFirstBytes && $room > 0) {
                $this->stream->write(substr($string, 0, $room));
            }
            throw new RuntimeException('Réponse trop grande.');
        }

        return $this->stream->write($string);
    }

    /** Vrai si une écriture a été refusée parce qu'elle dépassait la limite. */
    public function exceeded(): bool
    {
        return $this->exceeded;
    }
}
