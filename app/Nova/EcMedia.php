<?php

declare(strict_types=1);

namespace App\Nova;

use App\Models\User;
use App\Nova\Actions\AssignPhoto;
use App\Nova\Concerns\HasPhotoContentFields;
use App\Nova\Fields\PhotoUpload;
use App\Nova\Filters\EcMediaContentTypeFilter;
use App\Policies\EcMediaPolicy;
use App\Services\PhotoLibraryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\DeleteResourceRequest;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Nova;
use Laravel\Nova\Resource as NovaResource;
use Spatie\MediaLibrary\MediaCollections\Exceptions\DiskCannotBeAccessed;
use Wm\WmPackage\Models\Media as MediaModel;
use Wm\WmPackage\Nova\Fields\ImageCredits;
use Wm\WmPackage\Nova\Media as WmNovaMedia;
use Wm\WmPackage\Services\Models\MediaService;

/**
 * La pagina «Media» dei contenuti (oc:9234): tutte le foto di tracce, POI, enti e layer, con l'anteprima e il
 * contenuto a cui appartengono. Da qui si aggiungono, si assegnano e si cancellano; ritaglio e dati si
 * modificano dal contenuto. Le regole stanno in `PhotoLibraryService`, i permessi in `EcMediaPolicy`.
 *
 * Usa lo stesso modello della voce «Media» della sezione «Admin», `App\Nova\Media`, che resta agli
 * Administrator con i dati tecnici dei file ed è la Resource predefinita del modello: lo fissa
 * `NovaServiceProvider::boot()`.
 *
 * @property MediaModel $resource
 */
class EcMedia extends WmNovaMedia
{
    use HasPhotoContentFields;

    /** L'attributo del campo di caricamento nel form «Crea Media». */
    private const PHOTOS = 'photos';

    /** @var class-string<EcMediaPolicy> */
    public static $policy = EcMediaPolicy::class;

    public static $title = 'name';

    /** Per gli Administrator le stesse foto uscirebbero due volte, anche dalla voce «Media» di «Admin». L'Editor cerca dalla pagina. */
    public static $globallySearchable = false;

    /** @var list<string> */
    public static $with = ['model'];

    public static function label(): string
    {
        return __('Media');
    }

    public static function singularLabel(): string
    {
        return __('Media');
    }

    public static function uriKey(): string
    {
        return 'ec-media';
    }

    /** @return array<string, string> da `media.model_type` all'etichetta della Resource */
    public static function contentTypeLabels(): array
    {
        return array_map(
            fn (string $model) => (string) Nova::resourceForModel($model)::singularLabel(),
            PhotoLibraryService::CONTENT_MODELS
        );
    }

    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return app(PhotoLibraryService::class)->scopeToPhotos($query);
    }

    public static function detailQuery(NovaRequest $request, Builder $query): Builder
    {
        return app(PhotoLibraryService::class)->scopeToPhotos($query);
    }

    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),
            Text::make(__('Photo'), fn () => $this->imageHtml(large: false))->asHtml()->onlyOnIndex(),
            Text::make(__('Photo'), fn () => $this->imageHtml(large: true))->asHtml()->onlyOnDetail(),
            Text::make(__('Name'), 'name'),
            Text::make(__('Caption'), fn () => $this->credit(ImageCredits::CAPTION)),
            Text::make(__('Author'), fn () => $this->credit(ImageCredits::AUTHOR))->onlyOnDetail(),
            Text::make(__('Credits'), fn () => $this->credit(ImageCredits::CREDITS))->onlyOnDetail(),
            Text::make(__('Content'), fn () => $this->contentLink($this->resource))->asHtml(),
            Boolean::make(__('Cover'), fn () => (bool) $this->resource->getAttribute('is_cover')),
            Text::make(__('Before deleting'), fn () => app(PhotoLibraryService::class)->isOnlyPhoto($this->resource)
                ? __('This is the only photo of the content: if you delete it, the content has no photo left.')
                : __('This is the cover photo: if you delete it, the next photo takes its place.'))
                ->onlyOnDetail()
                ->canSee(fn () => (bool) $this->resource->getAttribute('is_cover')),
            Text::make(__('Edit caption and crop'), fn () => $this->editLink())
                ->asHtml()
                ->onlyOnDetail()
                ->canSee(fn (Request $request) => $this->canEditContent($request)),
            Text::make(__('Same photo also in'), fn () => $this->samePhotoLinks())->asHtml()->onlyOnDetail(),
        ];
    }

    /**
     * Le foto si cancellano una alla volta: il file non si recupera. Si ferma l'intera richiesta, come
     * in `EcPoi`, perché Nova scarta in silenzio i record non autorizzati.
     */
    public function authorizedToDelete(Request $request)
    {
        if ($request instanceof DeleteResourceRequest && ! $request->isForSingleResource()) {
            abort(500, __('Photos are deleted one at a time: select only one.'));
        }

        return parent::authorizedToDelete($request);
    }

    /** @param  MediaModel  $model */
    public static function afterDelete(NovaRequest $request, Model $model)
    {
        $library = app(PhotoLibraryService::class);
        $content = $library->contentOf($model);
        if ($content !== null) {
            $library->publishContent($content);
        }
    }

    public function filters(NovaRequest $request): array
    {
        return [new EcMediaContentTypeFilter];
    }

    public function actions(NovaRequest $request): array
    {
        return [new AssignPhoto];
    }

    /**
     * Il form «Crea Media»: solo ciò che serve a chi carica. I dati tecnici del file li scrive Spatie.
     *
     * @return array<int, mixed>
     */
    public function fieldsForCreate(NovaRequest $request): array
    {
        return [
            ...$this->contentFields(),
            PhotoUpload::make(__('Photos'), self::PHOTOS)->required(),
            ...array_map(
                fn (Text $field) => $field->nullable()->rules('nullable', 'string')
                    ->help(__('If you upload several photos, this applies to all of them.')),
                ImageCredits::fields()
            ),
        ];
    }

    public static function validatorForCreation(NovaRequest $request): Validator
    {
        // Le regole guardano l'attributo del campo, i file invece arrivano in `__media__`.
        $request->merge([self::PHOTOS => PhotoUpload::filesFrom($request, self::PHOTOS)]);

        return parent::validatorForCreation($request);
    }

    /**
     * Le foto le crea Spatie, che scrive anche il file: a Nova torna l'ultima, già salvata, e il suo
     * `save()` non cambia nulla.
     *
     * @param  MediaModel  $model
     * @return array{MediaModel, array<int, callable>}
     */
    public static function fill(NovaRequest $request, $model): array
    {
        $content = self::selectedContent($request->input('content_type'), $request->input('content_id'));
        if ($content === null) {
            throw ValidationException::withMessages(['content_id' => __('This content no longer exists.')]);
        }

        /** @var User $user */
        $user = Nova::user($request);
        $credits = array_filter(
            $request->only([ImageCredits::CAPTION, ImageCredits::AUTHOR, ImageCredits::CREDITS]),
            fn ($value) => filled($value)
        );

        try {
            $photos = app(PhotoLibraryService::class)
                ->addPhotos($user, $content, PhotoUpload::filesFrom($request, self::PHOTOS), $credits);
        } catch (AuthorizationException) {
            throw ValidationException::withMessages(['content_id' => __('You cannot change the photos of this content.')]);
        } catch (DiskCannotBeAccessed) {
            // L'eccezione annulla anche le foto dello stesso invio già salvate.
            throw ValidationException::withMessages([self::PHOTOS => __('The photo storage is not responding: nothing was saved. Try again later.')]);
        }

        return [$photos->last(), []];
    }

    /** Con più foto si torna alla index, che le mostra per prime. */
    public static function redirectAfterCreate(NovaRequest $request, NovaResource $resource)
    {
        return count(PhotoUpload::filesFrom($request, self::PHOTOS)) > 1
            ? '/resources/'.static::uriKey()
            : parent::redirectAfterCreate($request, $resource);
    }

    /**
     * L'immagine, con il link all'originale nella detail view. La miniatura nasce in coda: finché non
     * c'è si mostra l'originale, invece di un'immagine rotta.
     */
    private function imageHtml(bool $large): string
    {
        $original = e($this->resource->getUrl());
        if ($large) {
            return '<a href="'.$original.'" target="_blank"><img src="'.$original.'" alt="" style="max-width:100%;max-height:480px"></a>';
        }

        $mediaService = MediaService::make();
        $url = $this->resource->hasGeneratedConversion($mediaService->thumbnailConversionName())
            ? e($mediaService->getThumbnailUrl($this->resource))
            : $original;

        return '<img src="'.$url.'" alt="" loading="lazy" style="width:120px;height:60px;object-fit:cover">';
    }

    /** Un valore scritto sulla foto. La didascalia può avere le lingue: vale la corrente, poi l'italiano. */
    private function credit(string $key): ?string
    {
        $value = ImageCredits::of($this->resource)[$key];
        if (is_array($value)) {
            $value = $value[app()->getLocale()] ?? $value['it'] ?? reset($value);
        }

        return is_scalar($value) ? (string) $value : null;
    }

    /** @return class-string<NovaResource>|null */
    private static function contentResource(MediaModel $media): ?string
    {
        $model = PhotoLibraryService::CONTENT_MODELS[$media->model_type] ?? null;

        return $model === null ? null : Nova::resourceForModel($model);
    }

    private function contentLink(MediaModel $media): string
    {
        $resource = self::contentResource($media);
        $content = $media->getRelationValue('model');
        if ($resource === null || ! $content instanceof Model) {
            return '';
        }

        return self::linkHtml(
            '/resources/'.$resource::uriKey().'/'.$content->getKey(),
            $resource::singularLabel().': '.PhotoLibraryService::contentName($content)
        );
    }

    private function editLink(): string
    {
        $resource = self::contentResource($this->resource);
        if ($resource === null) {
            return '';
        }

        return self::linkHtml('/resources/'.$resource::uriKey().'/'.$this->resource->model_id.'/edit', __('Open the content that shows this photo'));
    }

    private function samePhotoLinks(): string
    {
        return app(PhotoLibraryService::class)->samePhotoElsewhere($this->resource)
            ->map(fn (MediaModel $media) => $this->contentLink($media))
            ->implode('<br>');
    }

    private function canEditContent(Request $request): bool
    {
        $content = $this->resource->getRelationValue('model');

        $user = Nova::user($request);

        return $user instanceof User && $content instanceof Model && app(PhotoLibraryService::class)->canEditContent($user, $content);
    }

    private static function linkHtml(string $path, string $label): string
    {
        return '<a class="link-default" href="'.e(Nova::url($path)).'">'.e($label).'</a>';
    }
}
