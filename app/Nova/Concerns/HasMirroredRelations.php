<?php

declare(strict_types=1);

namespace App\Nova\Concerns;

use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Models\EcPoi as WmEcPoiModel;
use Wm\WmPackage\Models\EcTrack as WmEcTrackModel;

/**
 * I collegamenti fra contenuti non si modificano da Nova (oc:8932).
 *
 * I collegamenti fra tracce e POI e fra tracce vicine sono calcolati dalla geometria, e si
 * ricalcolano a ogni salvataggio che la cambia (`ProximityObserver`, oc:9231): un collegamento
 * aggiunto o tolto a mano sparirebbe al ricalcolo dopo senza che nessuno capisca perche'. I POI
 * correlati fra loro vengono da Drupal. Un'interfaccia che permette un'azione destinata a sparire
 * e' peggio di una che non la permette.
 *
 * Sta in un trait e non in una Resource perche' la regola vale per entrambi i capi del
 * collegamento: implementata sul solo percorso, dalla scheda del punto di interesse si poteva
 * ancora collegare un sentiero a mano.
 *
 * **Gli enti ne sono usciti con oc:9158.** Erano qui dentro per la stessa ragione, ma li collega
 * lo sportello del sentiero, sia dalla detail view dell'ente (oc:8566) sia da quella del
 * sentiero: a decidere chi può farlo sono ora `EntePolicy` e `App\Policies\EcTrackPolicy`, non
 * questo blocco. L'import non riparte da solo su nessun ambiente (oc:9139), quindi un
 * collegamento fatto a mano resta: lo riscriverebbe solo un `sardegnasentieri:import` lanciato a
 * mano, cosa che in produzione non si fa.
 */
trait HasMirroredRelations
{
    public function authorizedToAttachAny(NovaRequest $request, $model)
    {
        return ! $this->isMirroredRelation($model) && parent::authorizedToAttachAny($request, $model);
    }

    public function authorizedToAttach(NovaRequest $request, $model)
    {
        return ! $this->isMirroredRelation($model) && parent::authorizedToAttach($request, $model);
    }

    public function authorizedToDetach(NovaRequest $request, $model, $relationship)
    {
        return ! $this->isMirroredRelation($model) && parent::authorizedToDetach($request, $model, $relationship);
    }

    /**
     * I modelli il cui collegamento e' uno specchio della sorgente.
     *
     * Si guarda il tipo del modello collegato, non il nome della relazione: le Resource EC di
     * forestas non hanno nessun'altra relazione verso questi due modelli.
     */
    private function isMirroredRelation(mixed $model): bool
    {
        return is_a($model, WmEcTrackModel::class, true)
            || is_a($model, WmEcPoiModel::class, true);
    }
}
