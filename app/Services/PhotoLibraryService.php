<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EcPoi;
use App\Models\EcTrack;
use App\Models\Ente;
use App\Models\User;
use App\Support\TrackPublisher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Throwable;
use Wm\WmPackage\Jobs\UpdateAppConfigJob;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;
use Wm\WmPackage\Nova\Fields\ImageCredits;

/**
 * Le regole della pagina «Media» dei contenuti di Nova (oc:9234): quali foto entrano, qual è la copertina di un
 * contenuto, dove c'è la stessa foto e chi può toccare il contenuto. Resource, policy e action
 * passano tutte da qui.
 */
class PhotoLibraryService
{
    public const COLLECTION = 'default';

    /**
     * Da `media.model_type` alla classe con cui caricare il contenuto. Non si usa `$media->model`:
     * la morphMap del package risolve tracce e POI nelle classi del package, e gli observer di
     * forestas stanno sulle nostre.
     *
     * @var array<string, class-string<Model&HasMedia>>
     */
    public const CONTENT_MODELS = [
        'App\Models\EcTrack' => EcTrack::class,
        'App\Models\EcPoi' => EcPoi::class,
        'App\Models\Ente' => Ente::class,
        'App\Models\Layer' => Layer::class,
    ];

    /**
     * Restringe una query sui media alle foto dei quattro contenuti che esistono ancora, e aggiunge
     * `is_cover`. È una sottoquery: la index non fa una query in più per ogni riga.
     */
    public function scopeToPhotos(Builder $query): Builder
    {
        return $query
            ->select('media.*')
            ->selectRaw(
                'NOT EXISTS (SELECT 1 FROM media AS earlier'
                .' WHERE earlier.model_type = media.model_type AND earlier.model_id = media.model_id'
                .' AND earlier.collection_name = media.collection_name'
                .' AND (COALESCE(earlier.order_column, 0), earlier.id) < (COALESCE(media.order_column, 0), media.id)) AS is_cover'
            )
            ->where('media.collection_name', self::COLLECTION)
            ->where('media.mime_type', 'like', 'image/%')
            ->whereHasMorph('model', array_keys(self::CONTENT_MODELS));
    }

    /**
     * Se il media è una delle foto della pagina. Quelli letti con `scopeToPhotos()` si riconoscono da
     * `is_cover`, senza un'altra query: la policy lo chiede per ogni riga della index.
     */
    public function isPhoto(Media $media): bool
    {
        return array_key_exists('is_cover', $media->getAttributes())
            || $this->scopeToPhotos(Media::query())->whereKey($media->getKey())->exists();
    }

    /** Se il contenuto non ha altre foto: cancellandola resterebbe senza. */
    public function isOnlyPhoto(Media $media): bool
    {
        return $this->scopeToPhotos(Media::query())
            ->where('media.model_type', $media->model_type)
            ->where('media.model_id', $media->model_id)
            ->whereKeyNot($media->getKey())
            ->doesntExist();
    }

    public function contentOf(Media $media): (Model&HasMedia)|null
    {
        return $this->findContent((string) $media->model_type, (int) $media->model_id);
    }

    public function findContent(string $type, int $id): (Model&HasMedia)|null
    {
        $class = self::CONTENT_MODELS[$type] ?? null;

        return $class === null ? null : $class::query()->find($id);
    }

    /**
     * Il nome del contenuto nella lingua corrente, poi in italiano, infine l'id: quasi tutti i contenuti
     * hanno solo il nome italiano, e con Nova in inglese il nome risulterebbe vuoto.
     */
    public static function contentName(Model $content): string
    {
        $name = $content->getAttribute('name');
        if (blank($name) && method_exists($content, 'getTranslation')) {
            $name = $content->getTranslation('name', 'it', false);
        }

        return is_string($name) && $name !== '' ? $name : '#'.$content->getKey();
    }

    public function canEditContent(User $user, Model $content): bool
    {
        return Gate::forUser($user)->allows('update', $content);
    }

    /**
     * Le foto uguali a questa sugli altri contenuti. Originale e copia non hanno un collegamento: si
     * riconoscono da nome del file e dimensione, quindi una copia ritagliata non si trova.
     *
     * @return Collection<int, Media>
     */
    public function samePhotoElsewhere(Media $media): Collection
    {
        /** @var Collection<int, Media> $photos */
        $photos = $this->scopeToPhotos(Media::query())
            ->where('media.file_name', $media->file_name)
            ->where('media.size', $media->size)
            ->whereNot(fn (Builder $query) => $query
                ->where('media.model_type', $media->model_type)
                ->where('media.model_id', $media->model_id))
            ->with('model')
            ->orderBy('media.id')
            ->get();

        return $photos;
    }

    public function contentHasPhoto(Model $content, Media $media): bool
    {
        return $this->scopeToPhotos(Media::query())
            ->where('media.model_type', $content->getMorphClass())
            ->where('media.model_id', $content->getKey())
            ->where('media.file_name', $media->file_name)
            ->where('media.size', $media->size)
            ->exists();
    }

    /**
     * I contenuti di un tipo che l'utente può modificare, per la scelta nei form. Il permesso dipende
     * dall'app e non dal singolo contenuto, quindi si chiede una volta per app.
     *
     * @return array<string, string> da «tipo:id» a «nome (#id)»: i nomi non sono unici
     */
    public function editableContentOptions(User $user, string $type): array
    {
        $class = self::CONTENT_MODELS[$type] ?? null;
        if ($class === null) {
            return [];
        }

        $columns = $class === Ente::class ? ['id', 'name'] : ['id', 'name', 'app_id'];

        return $class::query()->get($columns)
            ->groupBy(fn (Model $content) => (string) $content->getAttribute('app_id'))
            ->filter(fn ($contents) => $this->canEditContent($user, $contents->first()))
            ->flatten(1)
            ->mapWithKeys(fn (Model $content) => [$type.':'.$content->getKey() => self::contentName($content).' (#'.$content->getKey().')'])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->all();
    }

    /**
     * Aggiunge le foto in fondo a quelle del contenuto, così la copertina non cambia.
     *
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, string>  $credits  didascalia, autore e crediti, uguali per tutte
     * @return Collection<int, Media>
     *
     * @throws AuthorizationException se l'utente non può modificare il contenuto
     */
    public function addPhotos(User $user, Model&HasMedia $content, array $files, array $credits = []): Collection
    {
        $this->authorizeContent($user, $content);

        /** @var Collection<int, Media> $photos */
        $photos = new Collection;
        try {
            foreach ($files as $file) {
                /** @var Media $photo */
                $photo = $content->addMedia($file)->withCustomProperties($credits)->toMediaCollection(self::COLLECTION);
                $photos->push($photo);
            }
        } catch (Throwable $e) {
            // Un rollback annulla le righe ma non i file: senza questo resterebbero sullo storage per sempre.
            $photos->each(fn (Media $photo) => rescue(fn () => $photo->delete()));

            throw $e;
        }
        $this->publishContent($content);

        return $photos;
    }

    /**
     * Copia una foto su un altro contenuto, in fondo alle sue. Con la copia vanno solo didascalia, autore
     * e crediti: con le chiavi dell'import passerebbe per una foto importata.
     *
     * @throws AuthorizationException se l'utente non può modificare il contenuto
     * @throws FileCannotBeAdded se il file manca o è troppo grande
     * @throws FilesystemException se lo storage non risponde
     */
    public function assignPhoto(User $user, Media $photo, Model&HasMedia $content): Media
    {
        $this->authorizeContent($user, $content);

        // Senza questo controllo `copy()` creerebbe una foto vuota, invisibile in questa pagina.
        $path = $photo->getPathRelativeToRoot();
        if (! Storage::disk($photo->disk)->exists($path)) {
            throw FileDoesNotExist::create($path);
        }

        /** @var Media $copy */
        $copy = $photo->copy($content, self::COLLECTION, fileAdderCallback: fn (FileAdder $file) => $file
            // `copy()` porta anche la posizione dell'originale: una copertina diventerebbe copertina anche qui.
            ->setOrder(null)
            ->withCustomProperties(array_filter(ImageCredits::of($photo), fn ($value) => $value !== null)));
        $this->publishContent($content);

        return $copy;
    }

    /** @throws AuthorizationException */
    private function authorizeContent(User $user, Model $content): void
    {
        if (! $this->canEditContent($user, $content)) {
            throw new AuthorizationException;
        }
    }

    /**
     * Porta ad app e sito le foto cambiate di un contenuto. Serve perché gli observer dei media
     * coprono solo i layer, e prima del commit, e la prima foto delle tracce. Parte dopo il commit di Nova, così i job leggono i dati nuovi, e un errore non annulla la modifica già salvata.
     */
    public function publishContent(Model $content): void
    {
        DB::afterCommit(function () use ($content): void {
            try {
                $failures = match (true) {
                    $content instanceof EcTrack => TrackPublisher::republishLinks([$content->id]),
                    // I loro observer rigenerano i file dei POI e l'indice degli enti.
                    $content instanceof EcPoi, $content instanceof Ente => $content->touch() ? [] : ['non salvato'],
                    $content instanceof Layer => $this->publishLayer($content),
                    default => [],
                };
            } catch (Throwable $e) {
                $failures = [$e->getMessage()];
            }

            if ($failures !== []) {
                Log::error('Foto cambiate ma contenuto non ripubblicato', [
                    'content' => $content::class,
                    'id' => $content->getKey(),
                    'errors' => $failures,
                ]);
            }
        });
    }

    /**
     * L'observer dei media del package accoda già questo job, ma dentro la transazione: con un caricamento lento può
     * partire prima del commit e non vedere le foto. L'attesa è la stessa, per dare tempo alle miniature;
     * il job è unico, quindi se il primo è ancora in coda non se ne aggiunge un altro.
     *
     * @return list<string>
     */
    private function publishLayer(Layer $layer): array
    {
        // Nel package il tipo è `int`, ma un layer può non avere ancora l'app.
        $appId = $layer->getAttribute('app_id');
        if ($appId !== null) {
            UpdateAppConfigJob::dispatch((int) $appId)->delay(now()->addSeconds(10))->onQueue('default');
        }

        return [];
    }
}
