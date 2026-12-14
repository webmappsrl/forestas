<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Import\SardegnaSentieriImportService;
use App\Services\Import\SardegnaSentieriMediaSyncService;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Services\StorageService;

/**
 * Toglie dal bucket le cartelle dei media che a database non esistono piu'.
 *
 * E' l'arretrato di oc:9093: per mesi la cancellazione di un media ha lasciato
 * sul disco le sue dodici conversioni, e il reset notturno ne cancellava e
 * ricreava circa 5.600 a notte. Su UAT erano 260.885 cartelle e 192 GB, con
 * Elasticsearch bloccato dalla *high watermark*. La causa e' corretta altrove
 * — nel path generator del package e nell'import — e questo comando serve solo
 * a recuperare lo spazio gia' perso.
 *
 * Si lancia a mano e non e' schedulato: cancella file che nessun comando puo'
 * ricreare, e l'unica rete che ha sono le sue guardie.
 */
class CleanOrphanMediaFilesCommand extends Command
{
    protected $signature = 'sardegnasentieri:clean-orphan-media
                            {--dry-run : Mostra cosa toglierebbe senza cancellare niente}
                            {--force : Non chiede conferma, per un uso non interattivo}';

    protected $description = 'Rimuove dal bucket le cartelle dei media che non hanno piu una riga a database';

    /**
     * Quanti media vivi si cercano sul bucket per stabilire che database e
     * bucket sono dello stesso ambiente.
     */
    private const ENVIRONMENT_SAMPLE_SIZE = 20;

    public function handle(): int
    {
        $diskName = config('wm-media-library.disk_name');
        $disk = Storage::disk($diskName);
        $appId = SardegnaSentieriImportService::IMPORT_APP_ID;
        $prefix = trim(StorageService::make()->getShardBasePath($appId), '/').'/media';

        $mediaModel = config('media-library.media_model');
        $rows = $mediaModel::query()->count();
        // L'id piu' alto a database: una cartella con un id piu' grande e' di
        // un media nato dopo questa lettura — un import in corso — e non si
        // tocca. Vale piu' di un controllo sulla data: su S3 la data di una
        // cartella non esiste, e leggerla file per file su centinaia di
        // migliaia di cartelle costerebbe ore.
        $maxId = (int) $mediaModel::query()->max('id');

        $directories = $disk->directories($prefix);

        $this->line('Endpoint: '.(config("filesystems.disks.{$diskName}.endpoint") ?: '(default)'));
        $this->line('Bucket:   '.config("filesystems.disks.{$diskName}.bucket"));
        $this->line('Prefisso: '.$prefix);
        $this->line('Righe nella tabella media: '.$rows.' (id piu alto: '.$maxId.')');
        $this->line('Cartelle sul bucket:       '.count($directories));

        if ($rows === 0) {
            $this->error('La tabella media e\' vuota: o e\' il database sbagliato, o non c\'e\' niente da confrontare. Non cancello niente.');

            return self::FAILURE;
        }

        if (! $this->sameEnvironment($mediaModel, $disk, $prefix)) {
            $this->error('Nessun media vivo ha la sua cartella sul bucket: database e bucket non sono dello stesso ambiente. Non cancello niente.');

            return self::FAILURE;
        }

        $liveIds = array_flip($mediaModel::query()->pluck('id')->map('intval')->all());

        $orphans = [];
        foreach ($directories as $directory) {
            $id = (int) basename($directory);
            if ($id === 0 || $id > $maxId || isset($liveIds[$id])) {
                continue;
            }

            $orphans[] = $directory;
        }

        $this->line('Cartelle senza riga: '.count($orphans));
        $this->reportImportedMedia($mediaModel);

        if ($orphans === []) {
            $this->info('Niente da togliere.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($orphans as $directory) {
                $this->line('  '.$directory);
            }
            $this->info('Dry run: nessuna cartella cancellata.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Cancello '.count($orphans).' cartelle dal bucket '.config("filesystems.disks.{$diskName}.bucket").'?')) {
            $this->info('Annullato.');

            return self::SUCCESS;
        }

        $logFile = storage_path('logs/clean-orphan-media-'.now()->format('Y-m-d_His').'.txt');
        $deleted = 0;

        foreach ($orphans as $directory) {
            // Riletta una per una e subito prima di cancellare: fra la lista
            // degli id e questo momento un import puo' aver creato la riga.
            if ($mediaModel::query()->whereKey((int) basename($directory))->exists()) {
                continue;
            }

            $disk->deleteDirectory($directory);
            file_put_contents($logFile, $directory.PHP_EOL, FILE_APPEND);
            $deleted++;
        }

        $this->info($deleted.' cartelle rimosse. Elenco in '.$logFile);

        return self::SUCCESS;
    }

    /**
     * Un campione di media vivi deve trovare le proprie cartelle sul bucket.
     *
     * E' la guardia che impedisce il danno peggiore: un `.env` con le righe
     * `AWS_*` di un altro ambiente farebbe confrontare il database di qui con
     * il bucket di la', e tutte le foto vive risulterebbero orfane.
     *
     * @param  class-string  $mediaModel
     */
    private function sameEnvironment(string $mediaModel, Filesystem $disk, string $prefix): bool
    {
        $sample = $mediaModel::query()
            ->orderByDesc('id')
            ->limit(self::ENVIRONMENT_SAMPLE_SIZE)
            ->pluck('id');

        foreach ($sample as $id) {
            if ($disk->directories($prefix.'/'.$id) !== [] || $disk->files($prefix.'/'.$id) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le due righe che dicono come sta andando il passaggio al nid: i media
     * importati che non ce l'hanno ancora, e quelli rimasti staccati da un
     * import che non li ha ripresi.
     *
     * @param  class-string  $mediaModel
     */
    private function reportImportedMedia(string $mediaModel): void
    {
        $withoutNid = $mediaModel::query()
            ->whereRaw("custom_properties->>'sardegnasentieri_import' = 'true'")
            ->whereRaw("custom_properties->>'".SardegnaSentieriMediaSyncService::SOURCE_NID."' IS NULL")
            ->count();

        $detached = $mediaModel::query()
            ->where('model_id', SardegnaSentieriMediaSyncService::DETACHED_MODEL_ID)
            ->count();

        $this->line('Media importati senza nid: '.$withoutNid);
        $this->line('Media staccati (model_id = 0): '.$detached);
    }
}
