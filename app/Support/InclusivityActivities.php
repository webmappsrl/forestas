<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\EcTrack;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quali delle due attività dell'inclusività spettano a una traccia (oc:9216).
 *
 * Le due attività non si scelgono: derivano dai dati del tab «Inclusività» della Resource Nova
 * `EcTrack`. La stessa regola vale al salvataggio in Nova e nel command
 * `forestas:align-inclusivity-activities`.
 *
 * - «Sentieri per tutti»: la traccia ha la classe di inclusività, una qualsiasi, cioè gli stessi
 *   sentieri che sul sito mostrano il blocco «Sentiero per tutti».
 * - «Sentieri accessibili»: la traccia ha almeno una disabilità accolta oppure un grado di
 *   difficoltà di accessibilità. Il grado conta perché è l'unico dato di accessibilità che
 *   l'approvazione di un'istanza del Catasto scrive sulla traccia.
 */
class InclusivityActivities
{
    public const ACCESSIBLE = 'accessible-trails';

    public const FOR_EVERYONE = 'trails-for-everyone';

    /** Le tassonomie di cui basta un termine per essere un sentiero accessibile. */
    private const ACCESSIBLE_TAXONOMIES = ['inclusivity-disabilities', 'inclusivity-difficulty'];

    /** @return list<string> */
    public static function identifiers(): array
    {
        return [self::ACCESSIBLE, self::FOR_EVERYONE];
    }

    /**
     * I termini si leggono dal database: dopo un salvataggio in Nova la relazione già caricata
     * può essere quella di prima.
     *
     * @return array<string, bool> identifier dell'attività => se la traccia la deve avere
     */
    public static function expectedFor(EcTrack $track): array
    {
        return [
            self::ACCESSIBLE => $track->taxonomyTerms()
                ->whereHas('parent', fn (Builder $query) => $query->whereIn('identifier', self::ACCESSIBLE_TAXONOMIES))
                ->exists(),
            self::FOR_EVERYONE => InclusivityScore::for($track) !== null,
        ];
    }
}
