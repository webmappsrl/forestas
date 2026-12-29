<?php

declare(strict_types=1);

namespace App\Nova\Fields;

use Closure;
use Ebess\AdvancedNovaMediaLibrary\Fields\Images as EbessImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Il campo di caricamento delle foto nel form «Crea Media» (oc:9234). Usa la stessa finestra del campo foto
 * dei contenuti, che accetta più file insieme, ma non legge né salva: il contenuto si sceglie nello
 * stesso form, e a salvare è `EcMedia::fill()` con i file di `filesFrom()`.
 */
class PhotoUpload extends EbessImages
{
    /**
     * @param  string  $name
     * @param  string|null  $attribute
     */
    public function __construct($name, $attribute = null, ?callable $resolveCallback = null)
    {
        parent::__construct($name, $attribute, $resolveCallback);

        // `multiple()` del pacchetto non fa nulla: il valore lo calcola `resolve()`, che qui non legge un contenuto.
        $this->withMeta(['multiple' => true])->croppable(false);
        // In KB: la finestra avvisa già alla scelta del file.
        $this->setMaxFileSize(intdiv(self::maxBytes(), 1024));
        $this->help(__('Up to :count photos at a time, :size MB each and :total MB in total.', [
            'count' => self::maxFiles(),
            'size' => intdiv(self::maxBytes(), 1024 * 1024),
            'total' => intdiv(ini_parse_quantity((string) ini_get('post_max_size')), 1024 * 1024),
        ]));
    }

    /** @param  mixed  $resource */
    public function resolve($resource, ?string $attribute = null): void
    {
        $this->value = [];
    }

    /**
     * Il controllo di ogni file sta nella regola dell'attributo, così l'errore compare sotto il campo.
     *
     * @return array<string, array<int, mixed>>
     */
    public function getCreationRules(NovaRequest $request): array
    {
        return [
            $this->attribute => ['required', 'array', 'min:1', function (string $attribute, mixed $files, Closure $fail): void {
                if (count((array) $files) > self::maxFiles()) {
                    $fail(__('You can upload up to :count photos at a time.', ['count' => self::maxFiles()]));

                    return;
                }
                foreach ((array) $files as $file) {
                    if ($file instanceof UploadedFile && (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file->getSize() > self::maxBytes())) {
                        $fail(__('The photo «:name» is too large: the limit is :size MB.', [
                            'name' => $file->getClientOriginalName(),
                            'size' => intdiv(self::maxBytes(), 1024 * 1024),
                        ]));

                        return;
                    }
                    if (! $file instanceof UploadedFile || Validator::make(['file' => $file], ['file' => 'image'])->fails()) {
                        $fail(__('You can only upload images.'));

                        return;
                    }
                }
            }],
        ];
    }

    /**
     * Uno in meno del limite di PHP, che scarta in silenzio i file in più: quando ne arrivano quanti il
     * limite non si sa se l'invio era più lungo.
     */
    private static function maxFiles(): int
    {
        return max(1, (int) ini_get('max_file_uploads') - 1);
    }

    /** Il più basso fra il limite di Spatie e quello di PHP. */
    private static function maxBytes(): int
    {
        return (int) min(config('media-library.max_file_size'), UploadedFile::getMaxFilesize());
    }

    /**
     * I file inviati: la finestra li manda in `__media__`, non nell'attributo del campo.
     *
     * @return array<int, mixed>
     */
    public static function filesFrom(NovaRequest $request, string $attribute): array
    {
        $files = $request->all()['__media__'][$attribute] ?? [];

        return is_array($files) ? array_values($files) : [];
    }

    /**
     * Una protezione: le foto le salva `EcMedia::fill()`, e il metodo del campo ebess le salverebbe una seconda volta.
     *
     * @param  mixed  $requestAttribute
     * @param  mixed  $model
     * @param  mixed  $attribute
     */
    protected function fillAttributeFromRequest(NovaRequest $request, $requestAttribute, $model, $attribute)
    {
        return null;
    }
}
