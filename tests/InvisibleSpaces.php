<?php

namespace App\Tests;

/**
 * Tous les espaces Unicode que mb_trim() retire et que trim() laisse, calculés pour n'en oublier aucun.
 */
final class InvisibleSpaces
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function all(): iterable
    {
        // Aucun caractère d'espacement n'existe au-delà de U+FFFF ; les codes D800 à DFFF ne sont pas des caractères.
        foreach ([...range(0x01, 0xD7FF), ...range(0xE000, 0xFFFF)] as $code) {
            $space = mb_chr($code);
            if ('' === mb_trim($space) && '' !== trim($space)) {
                yield sprintf('U+%04X', $code) => [$space];
            }
        }
    }
}
