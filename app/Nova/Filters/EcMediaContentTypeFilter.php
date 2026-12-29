<?php

declare(strict_types=1);

namespace App\Nova\Filters;

use App\Nova\EcMedia;
use App\Services\PhotoLibraryService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Filtro della pagina «Media» dei contenuti per tipo di contenuto: tracce, POI, enti o layer (oc:9234).
 */
class EcMediaContentTypeFilter extends Filter
{
    public $component = 'select-filter';

    public function name(): string
    {
        return __('Content type');
    }

    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        // Un valore sconosciuto non trova nulla: un filtro non allarga mai i risultati.
        return array_key_exists((string) $value, PhotoLibraryService::CONTENT_MODELS)
            ? $query->where('media.model_type', $value)
            : $query->whereRaw('1 = 0');
    }

    /** @return array<string, string> */
    public function options(NovaRequest $request): array
    {
        return array_flip(EcMedia::contentTypeLabels());
    }
}
