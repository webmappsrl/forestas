<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Wm\WmPackage\Helpers\GlobalFileHelper;
use Wm\WmPackage\Services\StorageService;

/**
 * Aggiunge al set di icone dello shard quelle delle due attività dell'inclusività (oc:9216) o, se
 * chi chiama ne passa i nomi, altre disegnate in `resources/icons` (oc:9231).
 *
 * Il set è `<shard>/json/icons.json`, un export di IcoMoon che di solito si carica a mano da
 * `/icons-upload`: lo leggono Nova, il sito e `AppIconsService`, che ne ricava l'`icons.json` di
 * ogni app. I disegni stanno in `resources/icons/<nome>.svg`: un solo `<path>` sulla griglia 1024,
 * la stessa del set.
 *
 * Aggiunge soltanto: un'icona che nel set c'è già resta com'è, anche se qualcuno l'ha ridisegnata
 * in IcoMoon. Un set caricato in seguito da `/icons-upload` sostituisce tutto il file: se non ha
 * queste icone, si rimettono rilanciando il command.
 */
class InclusivityIconSet
{
    /**
     * «Sentieri per tutti», la sua alternativa da scegliere in Nova, e «Sentieri accessibili».
     *
     * L'ultima è il disegno del sito (`wp-forestas`, oc:8969), caricato a mano su dev e UAT: qui
     * serve agli ambienti che non l'hanno.
     */
    public const ICONS = ['txn-trails-for-everyone', 'txn-trails-for-everyone-alt', 'txn-disability-motor'];

    private const GRID = 1024;

    public function __construct(private readonly StorageService $storage) {}

    /**
     * @param  list<string>  $names
     * @return list<string>
     *
     * @throws RuntimeException se il set manca o non si può estendere senza rischi
     */
    public function missing(array $names = self::ICONS): array
    {
        return array_values(array_diff($names, $this->names($this->read())));
    }

    /**
     * @param  list<string>  $names
     * @return list<string> le icone aggiunte
     *
     * @throws RuntimeException se il set manca o non si può estendere, o se la scrittura fallisce
     */
    public function addMissing(array $names = self::ICONS): array
    {
        // Anche senza niente da aggiungere: la cache dura un'ora e un upload non la svuota.
        GlobalFileHelper::clearCache('icons.json');

        $set = $this->read();
        $missing = array_values(array_diff($names, $this->names($set)));
        if ($missing === []) {
            return [];
        }

        foreach ($missing as $name) {
            $this->append($set, $name);
        }
        $json = json_encode($set, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        $backup = dirname($this->path()).'/icons-backup-'.now()->format('Ymd-His').'.json';
        if (! Storage::disk('wmfe')->copy($this->path(), $backup)) {
            throw new RuntimeException("Set di icone: copia di sicurezza non riuscita ({$backup}), set non modificato");
        }
        if ($this->storage->storeIcons($json) === false) {
            throw new RuntimeException('Set di icone: scrittura non riuscita');
        }

        return $missing;
    }

    private function path(): string
    {
        return $this->storage->getShardBasePath().'json/icons.json';
    }

    /** Come oggetti e non come array: riscritto, un `{}` diventerebbe `[]`. */
    private function read(): object
    {
        $content = Storage::disk('wmfe')->exists($this->path()) ? Storage::disk('wmfe')->get($this->path()) : null;
        if ($content === null) {
            throw new RuntimeException("Set di icone non trovato: {$this->path()}");
        }

        $set = json_decode($content);
        $icons = is_object($set) ? ($set->icons ?? null) : null;
        if (! is_object($set) || ! is_array($icons) || $icons === []) {
            throw new RuntimeException("Set di icone vuoto o illeggibile: {$this->path()}");
        }
        if ((int) ($set->height ?? self::GRID) !== self::GRID) {
            throw new RuntimeException("Set di icone con una griglia diversa da 1024: {$this->path()}");
        }
        // Nel formato con `selection` nome e disegno si abbinano per posizione.
        if (! isset($icons[0]->properties) && (! is_array($set->selection ?? null) || count($set->selection) !== count($icons))) {
            throw new RuntimeException("Set di icone con nomi e disegni che non corrispondono: {$this->path()}");
        }

        return $set;
    }

    /** @return list<string> */
    private function names(object $set): array
    {
        return array_map(fn (object $entry) => (string) ($entry->name ?? ''), $this->entries($set));
    }

    /**
     * Nome, codice e ordine di ogni icona, nei due formati di IcoMoon che `IconSvgService` legge.
     *
     * @return list<object>
     */
    private function entries(object $set): array
    {
        return isset($set->icons[0]->properties) ? array_column($set->icons, 'properties') : $set->selection;
    }

    private function append(object $set, string $name): void
    {
        $entries = $this->entries($set);
        $codes = [];
        foreach ($entries as $entry) {
            array_push($codes, (int) ($entry->code ?? 0), ...($entry->codes ?? []));
        }
        $code = max($codes) + 1;
        $order = max(array_map(fn (object $entry) => (int) ($entry->order ?? 0), $entries)) + 1;
        $drawing = ['paths' => [$this->drawing($name)], 'attrs' => [], 'grid' => 0, 'tags' => [$name]];

        if (! isset($set->icons[0]->properties)) {
            $set->icons[] = (object) [...$drawing, 'defaultCode' => $code];
            $set->selection[] = (object) ['order' => $order, 'name' => $name, 'prevSize' => 32, 'code' => $code];

            return;
        }

        $last = $set->icons[count($set->icons) - 1];
        $set->icons[] = (object) [
            'icon' => (object) $drawing,
            'attrs' => [],
            'properties' => (object) [
                'order' => $order,
                'id' => max(array_map(fn (object $entry) => (int) ($entry->id ?? 0), $entries)) + 1,
                'name' => $name,
                'prevSize' => 32,
                'code' => $code,
            ],
            'setIdx' => $last->setIdx ?? 0,
            'setId' => $last->setId ?? 0,
            'iconIdx' => ($last->iconIdx ?? 0) + 1,
        ];
    }

    private function drawing(string $name): string
    {
        $svg = (string) file_get_contents(resource_path("icons/{$name}.svg"));
        if (preg_match('/<path d="([^"]+)"/', $svg, $match) !== 1) {
            throw new RuntimeException("Disegno senza <path>: resources/icons/{$name}.svg");
        }

        return $match[1];
    }
}
