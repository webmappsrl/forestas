<?php

declare(strict_types=1);

namespace App\Nova\Concerns;

use App\Models\User;
use App\Nova\EcMedia;
use App\Services\PhotoLibraryService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Nova\Fields\FormData;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Nova;
use Spatie\MediaLibrary\HasMedia;

/**
 * La scelta del contenuto nella pagina «Media» dei contenuti (oc:9234), per «Crea Media» e «Assegna a…»: prima il tipo, poi il contenuto
 * fra quelli che l'utente può modificare.
 *
 * Il valore del contenuto è `tipo:id`. Con il solo id, cambiando tipo Nova terrebbe selezionato il contenuto
 * che ha per caso lo stesso id, e il server non potrebbe accorgersene.
 */
trait HasPhotoContentFields
{
    /** @return list<Select> */
    protected function contentFields(): array
    {
        return [
            Select::make(__('Content type'), 'content_type')
                ->options(EcMedia::contentTypeLabels())
                ->rules('required', 'in:'.implode(',', array_keys(PhotoLibraryService::CONTENT_MODELS))),
            Select::make(__('Content'), 'content_id')
                ->searchable()
                // Senza, cambiando tipo Nova selezionerebbe da sola il primo contenuto dell'elenco.
                ->nullable()
                ->options([])
                ->rules('required', function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! str_starts_with($value, request()->input('content_type').':')) {
                        $fail(__('Choose the content again: it does not match the selected type.'));
                    }
                })
                ->dependsOn('content_type', function (Select $field, NovaRequest $request, FormData $data): void {
                    $type = $data->get('content_type');
                    $user = Nova::user($request);
                    $field->options($user instanceof User && is_string($type)
                        ? app(PhotoLibraryService::class)->editableContentOptions($user, $type)
                        : []);
                }),
        ];
    }

    protected static function selectedContent(mixed $type, mixed $value): (Model&HasMedia)|null
    {
        return app(PhotoLibraryService::class)->findContent(
            (string) $type,
            (int) Str::afterLast((string) $value, ':')
        );
    }
}
