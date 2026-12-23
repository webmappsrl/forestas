<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\EcTrack;

/**
 * Le 8 tracce che sui cartelli hanno un codice sbagliato (oc:9160).
 *
 * Il codice nomina un settore del Catasto in cui il sentiero non passa: è un errore del passato, e
 * resta così finché Forestas non rifà la segnaletica. Il registro lo rifiuterebbe, quindi queste 8
 * righe le scrive `forestas:clean-track-titles`, e in Nova un messaggio dice che è un'eccezione. Il
 * messaggio è solo per Nova: non va nelle API, nei file su AWS, nel PDF né sul sito.
 *
 * L'elenco è chiuso: i codici nuovi li genera il registro, sempre nel settore giusto.
 */
final class SignageCodeExceptions
{
    /**
     * Il nid di Drupal, perché l'id della traccia cambia fra gli ambienti => il codice dei cartelli e
     * il settore in cui il sentiero si trova davvero.
     */
    public const CODES = [
        2576 => ['Z-SS-G-602C', 'Z-SS-G-5'],
        2246 => ['Z-SU-D-132', 'Z-SU-D-3'],
        690 => ['Z-OR-T-611', 'Z-OR-T-5'],
        2256 => ['Z-SU-D-131', 'Z-SU-D-3'],
        4081 => ['Z-SS-E-207', 'Z-SS-E-3'],
        674 => ['Z-OR-G-611', 'Z-OR-T-5'],
        683 => ['Z-OR-G-611B', 'Z-OR-T-5'],
        685 => ['Z-OR-G-611C', 'Z-OR-T-5'],
    ];

    /**
     * Il messaggio per la detail view, o null se la traccia non è un'eccezione. Vale finché la traccia
     * ha il codice dell'elenco: quando lo cambia il messaggio sparisce da solo.
     */
    public static function messageFor(?int $trackId): ?string
    {
        $nid = $trackId === null ? null : EcTrack::query()->find($trackId)?->properties['sardegnasentieri_id'] ?? null;
        [$fullCode, $sector] = self::CODES[(int) $nid] ?? [null, null];
        if ($fullCode === null) {
            return null;
        }

        $code = TrackRegistryCode::activeFor($trackId);
        if ($code === null || TrackRegistryCode::full($code) !== $fullCode) {
            return null;
        }

        return __('Exception: the code :code is the one on the signs, but the trail lies in sector :sector. It stays this way until the signs are redone.', [
            'code' => $fullCode,
            'sector' => $sector,
        ]);
    }
}
