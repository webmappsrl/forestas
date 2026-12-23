<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Il codice del Catasto scritto in fondo al titolo di una traccia (oc:9160): «(G 602E)»,
 * «(Trail G 602E)», «(Z-SS-G-602E)», «(602)», «G-602E».
 *
 * Senza parentesi vale solo con la lettera dell'area: «Statale 389» e il bivio «b. 111-111A»
 * finiscono con tre cifre e non sono codici.
 */
final class TrackTitleCode
{
    private const PATTERN = '/^(?P<title>.*?)[\s\-–—]*(?P<open>\(?)\s*(?:Trail\s+)?'
        .'(?P<code>(?<![A-Za-zÀ-ÿ])(?:Z[ \-]*[A-Z]{2}[ \-]*)?(?P<area>[A-Za-z]?)[ \-–]*(?<!\d)\d{3}[ \-–]*[A-Za-z]?)'
        .'\s*(?P<close>\)?)\s*$/su';

    /**
     * Il titolo senza il codice in fondo, o null se non c'è, non è `$number` o il titolo resterebbe
     * vuoto.
     *
     * @param  string  $number  settore, numero e variante del codice nel registro, «602E»
     */
    public static function strip(string $title, string $number): ?string
    {
        $match = self::match($title);
        if ($match === null || $match['title'] === '') {
            return null;
        }

        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $match['code']));
        preg_match('/\d{3}[A-Z]?$/', $code, $found);

        return ($found[0] ?? null) === $number ? $match['title'] : null;
    }

    /** Il titolo finisce con un codice: fra parentesi, o senza ma con la lettera dell'area. */
    public static function endsWithCode(string $title): bool
    {
        return self::match($title) !== null;
    }

    /** @return array{title: string, code: string}|null */
    private static function match(string $title): ?array
    {
        if (preg_match(self::PATTERN, $title, $match) !== 1) {
            return null;
        }

        $inBrackets = $match['open'] !== '' && $match['close'] !== '';
        $withoutBrackets = $match['open'] === '' && $match['close'] === '' && $match['area'] !== '';

        return $inBrackets || $withoutBrackets ? ['title' => $match['title'], 'code' => $match['code']] : null;
    }
}
