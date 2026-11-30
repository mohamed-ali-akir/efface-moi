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
 */
final class BoundedStream implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;

    private bool $exceeded = false;

    public function __construct(private readonly int $maxBytes)
    {
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    }

    public function write(string $string): int
    {
        if ((int) $this->stream->getSize() + strlen($string) > $this->maxBytes) {
            $this->exceeded = true;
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
