<?php

namespace App\Nova;

use Ebess\AdvancedNovaMediaLibrary\Fields\Images;
use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Nova\Layer as WmNovaLayer;

class Layer extends WmNovaLayer
{
    /**
     * I campi del package, con «Add Existing Media» sul campo «Immagine» (collection `default`), come
     * le immagini di tracce, POI ed enti (`HasForestasMediaFields`): la redazione riusa sul layer una
     * foto già caricata per un sentiero, e la libreria la copia con didascalia, autore e crediti, che
     * il campo del package ha (oc:9191). Il pulsante lo mostra solo `enable-existing-media` di
     * `config/nova-media-library.php`; il logo resta com'è.
     *
     * @return array<int, mixed>
     */
    public function fields(NovaRequest $request): array
    {
        return array_map(
            fn ($field) => $field instanceof Images && $field->attribute === 'default'
                ? $field->enableExistingMedia()
                : $field,
            parent::fields($request)
        );
    }
}
