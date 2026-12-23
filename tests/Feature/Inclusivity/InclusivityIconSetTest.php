<?php

declare(strict_types=1);

use App\Services\InclusivityIconSet;
use Illuminate\Support\Facades\Storage;
use Wm\WmPackage\Services\IconSvgService;

/*
 * Le icone delle due attività dell'inclusività aggiunte al set IcoMoon dello shard (oc:9216).
 */

beforeEach(fn () => resetIconSetMemory());

/** Il set nei due formati di IcoMoon che il package sa leggere. */
dataset('icon set formats', [
    'icon-set' => ['icon-set'],
    'selection' => ['selection'],
]);

it('aggiunge le icone che mancano, leggibili dal package, senza cambiare quelle che ci sono', function (string $format) {
    putIconSet($format);
    $before = json_decode(Storage::disk('wmfe')->get(iconSetPath()));

    expect(app(InclusivityIconSet::class)->addMissing())->toBe(InclusivityIconSet::ICONS);

    $after = json_decode(Storage::disk('wmfe')->get(iconSetPath()));
    expect($after->icons)->toHaveCount(4)
        ->and(json_encode($after->icons[0]))->toBe(json_encode($before->icons[0]));
    if ($format === 'icon-set') {
        expect($after->selection)->toHaveCount(4)
            ->and(json_encode($after->selection[0]))->toBe(json_encode($before->selection[0]))
            ->and(array_column(array_slice($after->selection, 1), 'code'))->toBe([60419, 60420, 60421]);
    }

    $service = new IconSvgService;
    expect($service->getSvgByName('txn-hiking'))->toContain('d="M0 0z"');
    foreach (InclusivityIconSet::ICONS as $name) {
        preg_match('/ d="([^"]+)"/', file_get_contents(resource_path("icons/{$name}.svg")), $match);
        expect($service->getPathsByName($name))->toBe([$match[1]]);
    }
})->with('icon set formats');

it('salva una copia del set di prima', function () {
    putIconSet();
    $before = Storage::disk('wmfe')->get(iconSetPath());

    app(InclusivityIconSet::class)->addMissing();

    $backups = array_values(array_filter(Storage::disk('wmfe')->files(dirname(iconSetPath())), fn ($file) => str_contains($file, 'icons-backup-')));
    expect($backups)->toHaveCount(1)
        ->and(Storage::disk('wmfe')->get($backups[0]))->toBe($before);
});

it('rilanciato non riscrive il file e lascia un disegno cambiato in IcoMoon', function () {
    putIconSet();
    app(InclusivityIconSet::class)->addMissing();
    $set = json_decode(Storage::disk('wmfe')->get(iconSetPath()));
    $set->icons[1]->paths = ['M9 9z'];
    Storage::disk('wmfe')->put(iconSetPath(), json_encode($set));
    $before = Storage::disk('wmfe')->get(iconSetPath());

    expect(app(InclusivityIconSet::class)->addMissing())->toBe([])
        ->and(Storage::disk('wmfe')->get(iconSetPath()))->toBe($before);
});

it('si ferma senza scrivere se il set manca o non è quello atteso', function (?string $content) {
    if ($content !== null) {
        Storage::disk('wmfe')->put(iconSetPath(), $content);
    }

    expect(fn () => app(InclusivityIconSet::class)->addMissing())->toThrow(RuntimeException::class);
    expect(Storage::disk('wmfe')->exists(iconSetPath()) ? Storage::disk('wmfe')->get(iconSetPath()) : null)->toBe($content);
})->with([
    'manca' => [null],
    'non è json' => ['rotto'],
    'vuoto' => ['{"height":1024,"icons":[]}'],
    'icone e nomi non corrispondono' => ['{"icons":[{"paths":["M0 0z"]}],"selection":[]}'],
    'griglia diversa' => ['{"height":512,"icons":[{"paths":["M0 0z"]}],"selection":[{"name":"a"}]}'],
]);
