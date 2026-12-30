<?php

declare(strict_types=1);

use App\Models\Ente;
use App\Models\User;
use App\Nova\Filters\EcMediaContentTypeFilter;
use App\Nova\Media as MediaResource;
use App\Services\Import\SardegnaSentieriImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Menu\MenuItem;
use Laravel\Nova\Nova;
use Wm\WmPackage\Models\Layer;
use Wm\WmPackage\Models\Media;

/**
 * La pagina «Media» dei contenuti di Nova (oc:9234), con le richieste che fa il browser.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = photoLibraryEditor();
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Administrator');

    $this->track = proximityTrack('9.0 40.5 0, 9.1 40.5 0', ['name' => ['it' => 'Sentiero di Cala Luna']]);
    $this->poi = proximityPoi('9.05 40.499', ['name' => ['it' => 'Fonte Su Cologone']]);
    $this->layer = Layer::factory()->createQuietly(['app_id' => SardegnaSentieriImportService::IMPORT_APP_ID, 'properties' => []]);
    $this->ente = Ente::withoutEvents(fn () => Ente::create(['sardegnasentieri_id' => 'photo-page', 'name' => ['it' => 'Comune di Dorgali'], 'properties' => []]));

    /** Gli id nella index per una query string. */
    $this->indexIds = fn (string $query = ''): array => collect($this->getJson('/nova-api/ec-media'.$query)->assertOk()->json('resources'))
        ->pluck('id.value')->all();
    /** I campi di una riga o della detail view, per nome. */
    $this->byName = fn (array $fields): array => collect($fields)->mapWithKeys(fn (array $field) => [$field['name'] => $field['value']])->all();
});

it('la aprono Administrator ed Editor', function () {
    $photo = addPhotoTo($this->track);

    foreach ([$this->admin, $this->editor] as $user) {
        $this->actingAs($user);
        expect(($this->indexIds)())->toBe([$photo->id]);
        $this->getJson("/nova-api/ec-media/{$photo->id}")->assertOk();
    }
});

it('gli altri ruoli non la aprono, nemmeno dall\'indirizzo', function (string $role) {
    $photo = addPhotoTo($this->track);
    $user = User::factory()->create();
    $role === 'EcEditor'
        ? $user->assignRole($role, SardegnaSentieriImportService::IMPORT_APP_ID)
        : $user->assignRole($role);

    $this->actingAs($user);
    $this->getJson('/nova-api/ec-media')->assertForbidden();
    $this->getJson("/nova-api/ec-media/{$photo->id}")->assertForbidden();
})->with(['EcEditor', 'Validator', 'Contributor', 'Guest']);

it('la voce del menu segue la stessa regola', function () {
    $ecEditor = User::factory()->create();
    $ecEditor->assignRole('EcEditor', SardegnaSentieriImportService::IMPORT_APP_ID);
    // Nova registra Resource e menu quando serve il backoffice.
    $this->actingAs($this->admin)->getJson('/nova-api/ec-media')->assertOk();

    $sees = function (User $user): bool {
        $request = NovaRequest::create('/nova', 'GET');
        $request->setUserResolver(fn () => $user);

        return collect(call_user_func(Nova::$mainMenuCallback, $request))
            ->flatMap(fn ($section) => $section->items ?? [])
            ->filter(fn ($item) => $item instanceof MenuItem && str_contains((string) $item->path, '/resources/ec-media'))
            ->contains(fn (MenuItem $item) => $item->authorizedToSee($request));
    };

    expect($sees($this->admin))->toBeTrue()
        ->and($sees($this->editor))->toBeTrue()
        ->and($sees($ecEditor))->toBeFalse();
});

it('la voce si chiama «Media» e sta in «EC», subito dopo i layer', function () {
    $this->actingAs($this->admin)->getJson('/nova-api/ec-media')->assertOk();
    $request = NovaRequest::create('/nova', 'GET');
    $request->setUserResolver(fn () => $this->admin);

    $section = collect(call_user_func(Nova::$mainMenuCallback, $request))->firstWhere('name', 'EC');
    $items = collect($section->items)->filter(fn ($item) => $item instanceof MenuItem)->values();
    $position = $items->search(fn (MenuItem $item) => str_ends_with((string) $item->path, '/resources/ec-media'));

    expect($items[$position]->name)->toBe('Media')
        ->and((string) $items[$position - 1]->path)->toEndWith('/resources/layers');
});

it('la voce «Media» di «Admin» e i suoi permessi non cambiano', function () {
    $photo = addPhotoTo($this->track);
    $validator = User::factory()->create();
    $validator->assignRole('Validator');
    $this->actingAs($this->admin)->getJson('/nova-api/media')->assertOk();

    expect(Nova::resourceForModel(Media::class))->toBe(MediaResource::class)
        ->and(Gate::forUser($this->admin)->allows('update', $photo))->toBeTrue()
        ->and(Gate::forUser($validator)->allows('delete', $photo))->toBeTrue()
        ->and(Gate::forUser($this->editor)->allows('viewAny', Media::class))->toBeFalse()
        ->and(Gate::forUser($this->editor)->allows('delete', $photo))->toBeFalse();
});

it('la index mostra anteprima, didascalia, contenuto e copertina', function () {
    $cover = addPhotoTo($this->track, 'cala-luna.png', ['caption' => 'La spiaggia al tramonto']);
    $second = addPhotoTo($this->track, 'grotta.png', ['caption' => ['it' => 'La grotta', 'en' => 'The cave']]);

    $this->actingAs($this->editor);
    $rows = collect($this->getJson('/nova-api/ec-media')->assertOk()->json('resources'));
    // Dalla più recente.
    expect($rows->pluck('id.value')->all())->toBe([$second->id, $cover->id]);

    $row = ($this->byName)($rows[1]['fields']);
    expect($row['Photo'])->toContain('<img')->toContain('cala-luna.png')
        ->and($row['Name'])->toBe('cala-luna')
        ->and($row['Caption'])->toBe('La spiaggia al tramonto')
        ->and($row['Used in'])->toContain('Sentiero di Cala Luna')->toContain("/resources/ec-tracks/{$this->track->id}\"")
        ->and($row['Cover'])->toBeTrue();

    $row = ($this->byName)($rows[0]['fields']);
    expect($row['Caption'])->toBe('The cave')
        ->and($row['Cover'])->toBeFalse();
});

it('senza miniatura mostra l\'originale, con la miniatura usa quella', function () {
    $photo = addPhotoTo($this->track, 'cala-luna.png');
    $this->actingAs($this->editor);
    $image = fn (): string => ($this->byName)($this->getJson('/nova-api/ec-media')->json('resources.0.fields'))['Photo'];

    expect($image())->toContain('cala-luna.png')
        ->and($image())->not->toContain('thumbnail_400_200');

    DB::table('media')->where('id', $photo->id)->update(['generated_conversions' => json_encode(['thumbnail_400_200' => true])]);

    expect($image())->toContain('thumbnail_400_200');
});

it('nomi e didascalie con HTML escono come testo', function () {
    DB::table('ec_tracks')->where('id', $this->track->id)->update(['name' => json_encode(['it' => 'Sentiero <script>alert(1)</script>'])]);
    $photo = addPhotoTo($this->track, 'foto.png');
    addPhotoTo($this->poi, 'foto.png');
    DB::table('ec_pois')->where('id', $this->poi->id)->update(['name' => json_encode(['it' => 'Fonte <img src=x onerror=alert(1)>'])]);

    $this->actingAs($this->editor);
    $detail = $this->getJson("/nova-api/ec-media/{$photo->id}")->assertOk()->json('resource.fields');

    foreach (collect($detail)->where('asHtml', true)->pluck('value')->filter() as $html) {
        expect($html)->not->toContain('<script>')
            ->and($html)->not->toContain('<img src=x');
    }
    expect(($this->byName)($detail)['Used in'])->toContain('&lt;script&gt;');
});

it('si cerca per didascalia e si filtra per tipo di contenuto', function () {
    $trackPhoto = addPhotoTo($this->track, 'a.png', ['caption' => 'La spiaggia al tramonto']);
    $poiPhoto = addPhotoTo($this->poi, 'b.png', ['caption' => 'La sorgente']);
    $layerPhoto = addPhotoTo($this->layer, 'c.png');
    $entePhoto = addPhotoTo($this->ente, 'd.png');
    $this->actingAs($this->editor);

    expect(($this->indexIds)('?search='.urlencode('tramonto spiaggia')))->toBe([$trackPhoto->id]);

    foreach ([
        'App\Models\EcTrack' => $trackPhoto,
        'App\Models\EcPoi' => $poiPhoto,
        'App\Models\Layer' => $layerPhoto,
        'App\Models\Ente' => $entePhoto,
    ] as $type => $photo) {
        $filters = base64_encode((string) json_encode([[EcMediaContentTypeFilter::class => $type]]));
        expect(($this->indexIds)('?filters='.urlencode($filters)))->toBe([$photo->id]);
    }
});

it('la detail view elenca gli altri contenuti con la stessa foto', function () {
    $photo = addPhotoTo($this->track, 'cala-luna.png', ['caption' => 'La cala vista dal mare', 'author' => 'Autore della foto', 'credits' => 'Archivio']);
    addPhotoTo($this->poi, 'cala-luna.png');

    $this->actingAs($this->editor);
    $detail = ($this->byName)($this->getJson("/nova-api/ec-media/{$photo->id}")->assertOk()->json('resource.fields'));

    // I due campi dicono entrambi dove si trova la foto: stanno uno dopo l'altro.
    $names = array_keys($detail);
    expect($names[array_search('Used in', $names, true) + 1])->toBe('Same photo also in');

    expect($detail['Same photo also in'])->toContain('Fonte Su Cologone')->toContain("/resources/ec-pois/{$this->poi->id}\"")
        ->and($detail['Same photo also in'])->not->toContain('Sentiero di Cala Luna')
        ->and($detail['Author'])->toBe('Autore della foto')
        ->and($detail['Credits'])->toBe('Archivio')
        ->and($detail['Caption'])->toBe('La cala vista dal mare')
        // La foto intera, non la miniatura della index.
        ->and($detail['Photo'])->toContain('<img src="'.e($photo->getUrl()).'"')->toContain('max-height:480px');
});

it('avvisa nella detail view della copertina, e solo lì', function () {
    $cover = addPhotoTo($this->track, 'prima.png');
    $second = addPhotoTo($this->track, 'seconda.png');
    $this->actingAs($this->editor);
    $body = fn (Media $photo): string => (string) $this->getJson("/nova-api/ec-media/{$photo->id}")->assertOk()->getContent();

    expect($body($cover))->toContain('if you delete it, the next photo takes its place')
        ->and($body($second))->not->toContain('if you delete it, the next photo takes its place');
});

it('un media fuori elenco non si apre', function () {
    $document = $this->track->addMediaFromString('%PDF-1.4')->usingFileName('scheda.pdf')->toMediaCollection('attachments');

    $this->actingAs($this->admin);
    expect($this->getJson("/nova-api/ec-media/{$document->id}")->status())->toBeIn([403, 404]);
});

it('non si modifica da qui, ma dal contenuto', function () {
    $photo = addPhotoTo($this->track, 'cala-luna.png', ['caption' => 'Originale']);

    foreach ([$this->admin, $this->editor] as $user) {
        $this->actingAs($user);
        $this->putJson("/nova-api/ec-media/{$photo->id}", ['name' => 'altro'])->assertForbidden();

        expect(($this->byName)($this->getJson("/nova-api/ec-media/{$photo->id}")->json('resource.fields'))['Edit caption and crop'])
            ->toContain("/resources/ec-tracks/{$this->track->id}/edit\"");
    }

    expect($photo->fresh()->name)->toBe('cala-luna');
});

it('se la foto è l\'unica avvisa che il contenuto resta senza foto', function () {
    $photo = addPhotoTo($this->track);
    $this->actingAs($this->editor);

    $detail = ($this->byName)($this->getJson("/nova-api/ec-media/{$photo->id}")->assertOk()->json('resource.fields'));

    expect($detail['Before deleting'])->toContain('the only photo');
});
