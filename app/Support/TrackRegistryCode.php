<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Wm\WmPackage\TrailRegistry\Enums\TrailCodeStatus;
use Wm\WmPackage\TrailRegistry\Models\TrailRegistryCode;
use Wm\WmPackage\TrailRegistry\TrailRegistryClasses;

/**
 * Il codice del Catasto di una traccia, come lo mostra Forestas (oc:9160).
 *
 * La fonte è sempre il registro (`trail_registry_codes`). Il `ref` della traccia ne è una copia
 * ridotta ad area e numero, `G-602E`: la forma che i redattori scrivevano nei titoli, e la più corta
 * che non si ripete fra i sentieri. «Codice catastale» e la ricerca usano la forma completa,
 * `Z-SS-G-602E`. Il package scrive il codice senza trattini, quindi le due forme stanno qui.
 */
final class TrackRegistryCode
{
    /** La riga che oggi dà un codice alla traccia; una riga liberata non conta. */
    public static function activeFor(int $trackId): ?TrailRegistryCode
    {
        return TrailRegistryClasses::code()::query()
            ->where('ec_track_id', $trackId)
            ->whereIn('status', TrailCodeStatus::active())
            ->first();
    }

    /** Area e numero: `G-602E`. */
    public static function short(TrailRegistryCode $code): string
    {
        return "{$code->area}-{$code->sector}{$code->label}";
    }

    /** Il codice completo: `Z-SS-G-602E`. */
    public static function full(TrailRegistryCode $code): string
    {
        return "{$code->region}-{$code->province}-".self::short($code);
    }

    /**
     * Le altre forme con cui si cerca un `ref` (oc:9253): senza trattino, senza l'area, senza la
     * lettera finale. `G-100A` dà `G100A`, `G100`, `100A` e `100`. Servono perché Elasticsearch
     * divide «G-100A» in `g` e `100a`: «G100» e «100» non lo troverebbero.
     *
     * @return list<string> vuoto se il `ref` manca o non ha la forma area-numero
     */
    public static function searchVariants(?string $ref): array
    {
        if (preg_match('/^([A-Z]+)-(\d+)([A-Z]*)$/', mb_strtoupper(trim((string) $ref)), $matches) !== 1) {
            return [];
        }

        [, $area, $number, $suffix] = $matches;

        return array_values(array_unique([$area.$number.$suffix, $area.$number, $number.$suffix, $number]));
    }

    /**
     * Le colonne del registro di un codice completo: l'inverso di `full()`.
     *
     * @return array{region: string, province: string, area: string, sector: string, number: int, variant: string}
     */
    public static function columns(string $fullCode): array
    {
        [$region, $province, $area, $digits] = explode('-', $fullCode);

        return [
            'region' => $region,
            'province' => $province,
            'area' => $area,
            'sector' => $digits[0],
            'number' => (int) substr($digits, 1, 2),
            'variant' => $digits[3] ?? '0',
        ];
    }

    /**
     * Porta il `ref` della traccia al codice che ha nel registro, o lo toglie se non ne ha uno.
     *
     * Una query mirata e non un salvataggio del modello: `properties` si riscriverebbe per intero,
     * con le modifiche fatte da altri nel frattempo. Non ripubblica la traccia.
     *
     * @return bool vero se il `ref` è cambiato
     */
    public static function syncRef(int $trackId): bool
    {
        $code = self::activeFor($trackId);

        if ($code === null) {
            return DB::update(
                "UPDATE ec_tracks SET properties = properties - 'ref' WHERE id = ? AND jsonb_exists(properties, 'ref')",
                [$trackId]
            ) > 0;
        }

        $ref = self::short($code);

        // Una traccia con le `properties` vuote le ha salvate come array JSON (`[]`), su cui
        // `jsonb_set` non può aggiungere una chiave: si parte da un oggetto vuoto.
        return DB::update(
            "UPDATE ec_tracks SET properties = jsonb_set(
                CASE WHEN properties = '[]'::jsonb THEN '{}'::jsonb ELSE properties END,
                '{ref}', to_jsonb(?::text)
            ) WHERE id = ? AND properties->>'ref' IS DISTINCT FROM ?",
            [$ref, $trackId, $ref]
        ) > 0;
    }
}
