<?php

declare(strict_types=1);

namespace App\Services\Import;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Wm\WmPackage\Nova\Fields\ImageCredits;

class SardegnaSentieriMediaSyncService
{
    private const COLLECTION = 'default';

    /**
     * Collection degli allegati (PDF e altri documenti) e dei video caricati.
     * Mai `default`: è quella delle immagini, da cui si legge la copertina
     * indicizzata delle tracce.
     */
    public const ATTACHMENTS_COLLECTION = 'attachments';

    public const VIDEOS_COLLECTION = 'videos';

    /**
     * Chiave dei `custom_properties` con il nid del contenuto Drupal da cui
     * la foto viene.
     *
     * Serve perche' `model_id` non sopravvive al reset: `resetData()` fa
     * `TRUNCATE ... RESTART IDENTITY` sulle tabelle dei contenuti, mentre la
     * tabella `media` non viene toccata, quindi dopo il reset i media si
     * trovano su contenuti che hanno solo ereditato il loro id. Il nid invece
     * identifica il contenuto alla fonte e non cambia mai (oc:9093).
     */
    public const SOURCE_NID = 'sardegnasentieri_nid';

    /**
     * `model_id` dei media staccati da ogni contenuto per la durata di un
     * import con `--reset`. Lo zero non e' l'id di nessun contenuto, quindi
     * `getMedia()` non li restituisce a nessuno: sono invisibili finche' il
     * contenuto a cui appartengono non se li riprende per nid.
     *
     * E' una sentinella e non un `null` perche' `model_id` e `model_type` sono
     * `not null` e la create della tabella sta nel package: una colonna
     * nullable andrebbe propagata a tutti gli shard, per uno stato che dura le
     * ore di un import (oc:9093).
     */
    public const DETACHED_MODEL_ID = 0;

    /**
     * Limite di dimensione, in byte, per i soli file scaricati dall'import.
     * Il limite generale dello shard (20 MB) resta invariato: lo alza solo
     * lo scaricamento, perché il file più grande da importare è un video da
     * 78,2 MB.
     */
    public const IMPORT_MAX_FILE_SIZE = 1024 * 1024 * 80;

    /**
     * Nid del contenuto Drupal da cui il modello proviene, o `null` se non ne
     * ha uno.
     *
     * Sta in tre posti diversi secondo il modello, e qui si guardano tutti e
     * tre: le tracce lo tengono in `properties.sardegnasentieri_id`, i POI in
     * `properties.out_source_feature_id` — nessun POI ha l'altra chiave — e
     * gli enti in una colonna propria.
     */
    public function sourceNid(Model $model): ?string
    {
        $properties = (array) ($model->properties ?? []);

        $nid = $properties['sardegnasentieri_id']
            ?? $properties['out_source_feature_id']
            ?? $model->getAttribute('sardegnasentieri_id');

        if ($nid === null) {
            return null;
        }

        $nid = trim((string) $nid);

        return $nid !== '' ? $nid : null;
    }

    /**
     * @param  list<array{url: string, autore: string, credits: string, caption?: string, order: int}>  $items
     */
    public function syncImportedImages(Model&HasMedia $model, array $items): void
    {
        $this->syncCollection($model, self::COLLECTION, $items);
    }

    /**
     * Allegati o video: come le immagini, in una collection a parte e con il
     * titolo che Drupal mostra. Con la lista vuota si tolgono i file importati
     * che Drupal non ha più.
     *
     * @param  list<array{url: string, title: string, order: int}>  $files
     */
    public function syncImportedFiles(Model&HasMedia $model, string $collection, array $files): void
    {
        $this->syncCollection($model, $collection, array_map(
            fn (array $file) => $file + ['autore' => '', 'credits' => ''],
            $files,
        ));
    }

    /**
     * @param  list<array{url: string, autore: string, credits: string, caption?: string, order: int, title?: string}>  $items
     */
    private function syncCollection(Model&HasMedia $model, string $collection, array $items): void
    {
        $manifestUrls = [];

        foreach ($items as $item) {
            $url = $item['url'];
            $manifestUrls[$url] = true;

            try {
                $this->syncOne($model, $collection, $item);
            } catch (\Throwable $e) {
                Log::warning('SardegnaSentieri media import failed for single URL', [
                    'model' => $model::class,
                    'model_id' => $model->getKey(),
                    'url' => $url,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->pruneRemoved($model, $collection, array_keys($manifestUrls));
        $this->pruneDuplicates($model, $collection);
    }

    /**
     * @param  array{url: string, autore: string, credits: string, caption?: string, order: int, title?: string}  $item
     */
    private function syncOne(Model&HasMedia $model, string $collection, array $item): void
    {
        $url = $item['url'];
        $disk = config('wm-media-library.disk_name');

        $existing = $this->mediaForSource($model, $collection)
            ->first(function ($media) use ($url) {
                $props = $media->custom_properties ?? [];

                return ($props['sardegnasentieri_import'] ?? false) === true
                    && ($props['sardegnasentieri_source_url'] ?? '') === $url;
            });

        $customProps = [
            'sardegnasentieri_import' => true,
            'sardegnasentieri_source_url' => $url,
            // Autore e credits con le chiavi del package, che li porta con la foto nel
            // dettaglio e li fa correggere in Nova (oc:8959).
            ImageCredits::AUTHOR => $item['autore'],
            ImageCredits::CREDITS => $item['credits'],
        ];
        // La didascalia sta a parte dal `name`, che resta il nome del file. Se
        // Drupal non ne ha una, la chiave non si scrive e quella già salvata
        // non si tocca.
        $caption = trim((string) ($item['caption'] ?? ''));
        if ($caption !== '') {
            $customProps[ImageCredits::CAPTION] = $caption;
        }
        $title = trim((string) ($item['title'] ?? ''));
        if ($title !== '') {
            $customProps['sardegnasentieri_title'] = $title;
        }
        // Come la didascalia: se il contenuto non ha un nid la chiave non si
        // scrive, cosi' il merge non sovrascrive con `null` un nid gia' salvato.
        if (($nid = $this->sourceNid($model)) !== null) {
            $customProps[self::SOURCE_NID] = $nid;
        }

        if ($existing !== null) {
            $existing->updateQuietly([
                ...($title !== '' ? ['name' => $title] : []),
                'order_column' => $item['order'],
                'custom_properties' => array_merge((array) $existing->custom_properties, $customProps),
            ]);

            return;
        }

        $fileName = $this->sanitizeFileName($url);

        // Spatie legge il limite al momento dell'aggiunta. Non si può metterlo
        // in config/wm-media-library.php: il package lo riversa in
        // `media-library` e varrebbe anche per Nova e per le foto dell'app.
        $previousLimit = config('media-library.max_file_size');
        config(['media-library.max_file_size' => self::IMPORT_MAX_FILE_SIZE]);

        try {
            $mediaItem = $model->addMediaFromUrl($url)
                ->usingName($title !== '' ? $title : (pathinfo($fileName, PATHINFO_FILENAME) ?: 'image'))
                ->usingFileName($fileName)
                ->withCustomProperties($customProps)
                ->toMediaCollection($collection, $disk);
        } finally {
            config(['media-library.max_file_size' => $previousLimit]);
        }

        $mediaItem->updateQuietly(['order_column' => $item['order']]);
    }

    /**
     * @param  list<string>  $manifestUrls
     */
    private function pruneRemoved(Model&HasMedia $model, string $collection, array $manifestUrls): void
    {
        $keep = array_flip($manifestUrls);

        foreach ($this->mediaForSource($model, $collection) as $media) {
            $props = $media->custom_properties ?? [];
            if (($props['sardegnasentieri_import'] ?? false) !== true) {
                continue;
            }

            $src = (string) ($props['sardegnasentieri_source_url'] ?? '');
            if ($src === '' || isset($keep[$src])) {
                continue;
            }

            $media->delete();
        }
    }

    /**
     * Tiene una sola riga per indirizzo di origine, dentro lo stesso contenuto e la stessa
     * collection (oc:8932).
     *
     * `syncOne()` riconosce un file gia' scaricato leggendo i media che il modello ha in memoria:
     * due esecuzioni dello stesso job non si vedono fra loro, controllano insieme e scaricano
     * entrambe. Sui dati veri sono nate cosi' 120 righe doppie su 57 file, a mezzo minuto l'una
     * dall'altra e con lo stesso `order_column`; in 46 casi una copia aveva la didascalia e
     * l'altra no, e la scheda mostrava due volte la stessa foto.
     *
     * Si tiene la copia con la didascalia — e a parita', la piu' vecchia — perche' e' quella che
     * porta il dato. Gira a ogni sync, quindi riassorbe anche le righe doppie gia' create prima.
     * La sovrapposizione dei job e' impedita a monte, ma questa resta la rete: un media duplicato
     * non si nota finche' qualcuno non apre la scheda.
     */
    private function pruneDuplicates(Model&HasMedia $model, string $collection): void
    {
        $byUrl = [];

        foreach ($this->mediaForSource($model, $collection) as $media) {
            $props = $media->custom_properties ?? [];
            if (($props['sardegnasentieri_import'] ?? false) !== true) {
                continue;
            }

            $src = (string) ($props['sardegnasentieri_source_url'] ?? '');
            if ($src === '') {
                continue;
            }

            $byUrl[$src][] = $media;
        }

        foreach ($byUrl as $copies) {
            if (count($copies) < 2) {
                continue;
            }

            usort($copies, function ($a, $b) {
                $captionOf = fn ($m) => trim((string) (($m->custom_properties ?? [])[ImageCredits::CAPTION] ?? '')) !== '' ? 0 : 1;

                return [$captionOf($a), $a->id] <=> [$captionOf($b), $b->id];
            });

            foreach (array_slice($copies, 1) as $duplicate) {
                $duplicate->delete();
            }
        }

        $model->unsetRelation('media');
    }

    /**
     * I media su cui il sync di questo contenuto puo' lavorare.
     *
     * Non sono «i media del modello»: `model_id` e' il numero che il reset
     * ricicla, e dopo un `TRUNCATE ... RESTART IDENTITY` un contenuto si
     * ritrova addosso le foto di un altro. Il perimetro giusto e' il nid, e
     * comprende tre insiemi:
     *
     * - i media che portano il nid di questo contenuto, su qualunque
     *   `model_id` si trovino — zero compreso, cioe' staccati dal reset o
     *   rimasti tali per un job fallito: si riagganciano qui, e il file non si
     *   muove perche' il suo path dipende dall'id del media, non da quello del
     *   contenuto;
     * - i media attaccati al contenuto che non hanno ancora la chiave del nid,
     *   lasciati dagli import precedenti: si riconoscono per URL come prima e
     *   `syncOne()` scrive loro il nid senza riscaricarli;
     * - niente altro: un media attaccato a questo contenuto ma con il nid di
     *   un altro non e' suo, e lo reclamera' il job di quel contenuto.
     *
     * Il filtro sul tipo usa `getMorphClass()`: il package salva `model_type`
     * come `App\Models\<Classe>` (oc:9093).
     *
     * @return Collection<int, Media>
     */
    private function mediaForSource(Model&HasMedia $model, string $collection): Collection
    {
        $nid = $this->sourceNid($model);

        $ownModel = $model->getMedia($collection)
            ->filter(function ($media) use ($nid) {
                $mediaNid = ($media->custom_properties ?? [])[self::SOURCE_NID] ?? null;

                return $mediaNid === null || $mediaNid === $nid;
            });

        if ($nid === null) {
            return collect($ownModel->all());
        }

        $mediaModel = config('media-library.media_model');

        $byNid = $mediaModel::query()
            ->where('collection_name', $collection)
            ->where('model_type', $model->getMorphClass())
            ->whereRaw('custom_properties->>? = ?', [self::SOURCE_NID, $nid])
            ->get();

        foreach ($byNid as $media) {
            if ((int) $media->model_id !== (int) $model->getKey()) {
                $media->updateQuietly(['model_id' => $model->getKey()]);
                $model->unsetRelation('media');
            }
        }

        return collect($ownModel->all())
            ->concat($byNid->all())
            ->unique(fn ($media) => $media->id)
            ->values();
    }

    private function sanitizeFileName(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $base = is_string($path) ? basename($path) : 'image';
        $base = $base !== '' ? $base : 'image';
        $sanitized = preg_replace('/[^a-zA-Z0-9._-]/', '_', $base) ?? 'image';

        if ($sanitized === '_' || strpos($sanitized, '.') === false) {
            $sanitized = 'sardegnasentieri_'.Str::random(8).'.jpg';
        }

        return $sanitized;
    }
}
