<?php

declare(strict_types=1);

use App\Nova\Cards\PlatformLinksCard;
use App\Nova\Dashboards\Main;
use Laravel\Nova\Cards\Help;
use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Models\User;
use Wm\WmPackage\Services\RolesAndPermissionsService;
use Wm\WmPackage\TrailRegistry\Nova\Cards\TaxonomyDistributionCard;
use Wm\WmPackage\TrailRegistry\Nova\Cards\TrailRegistryInconsistenciesCard;

/**
 * La dashboard di Nova mostra lo stato del Catasto al posto della pagina di
 * benvenuto (oc:8989). Le due distribuzioni sono `TaxonomyDistributionCard`
 * del package: da oc:9077 il valore-indicatore sta nell'etichetta del termine, quindi non serve
 * piu' una card di forestas che lo anteponga.
 */
it('mostra le due card delle distribuzioni del Catasto', function () {
    $cards = collect((new Main)->cards());

    expect($cards->filter(fn ($card) => $card instanceof TaxonomyDistributionCard))->toHaveCount(2);
});

/**
 * Le incongruenze catastali non servono più al cliente e sono state tolte dalla dashboard
 * (oc:9159, richiesta del dev del 16/12/2026). La card resta nel package, dove la usano gli
 * altri shard: qui non si monta.
 */
it('non mostra più le incongruenze catastali', function () {
    $cards = collect((new Main)->cards());

    expect($cards->first(fn ($card) => $card instanceof TrailRegistryInconsistenciesCard))->toBeNull();
});

it('non mostra più la pagina di benvenuto di Nova', function () {
    $cards = collect((new Main)->cards());

    expect($cards->first(fn ($card) => $card instanceof Help))->toBeNull();
});

it('si costruisce senza errori per ogni ruolo che entra in Nova', function (string $role) {
    // I ruoli non esistono in un database appena migrato: li crea il seeder del package, come
    // negli altri test che fanno agire un utente con un ruolo.
    RolesAndPermissionsService::seedDatabase();

    // Le card sono numeri d'insieme: le vede chiunque entri in Nova, senza
    // restrizione per ruolo. `Guest` e `Sus` in Nova non entrano affatto.
    $user = User::factory()->create();
    $user->assignRole($role);
    auth()->login($user);

    expect(fn () => (new Main)->cards())->not->toThrow(Exception::class);
})->with(['Administrator', 'Editor', 'Validator', 'Contributor']);

/**
 * oc:9159 — i collegamenti ai sistemi che circondano il catasto (il Drupal dismesso, la web app,
 * il sito) stanno sulla dashboard, e i loro indirizzi vengono dalla configurazione dell'ambiente.
 */
it('mostra i tre collegamenti configurati', function () {
    config(['forestas.links' => [
        'legacy' => 'https://legacy.test',
        'webapp' => 'https://map.test',
        'website' => 'https://www.test',
    ]]);

    $links = (new PlatformLinksCard)->jsonSerialize()['links'];

    expect(array_column($links, 'url'))
        ->toBe(['https://legacy.test', 'https://www.test', 'https://map.test']);
});

it('salta il collegamento il cui indirizzo non è configurato', function () {
    config(['forestas.links' => ['legacy' => '', 'webapp' => '  ', 'website' => 'https://www.test']]);

    $links = (new PlatformLinksCard)->jsonSerialize()['links'];

    expect($links)->toHaveCount(1)
        ->and($links[0]['url'])->toBe('https://www.test');
});

it('si dichiara vuota quando non è configurato nessun indirizzo', function () {
    config(['forestas.links' => ['legacy' => null, 'webapp' => '', 'website' => null]]);

    expect((new PlatformLinksCard)->jsonSerialize()['links'])->toBeEmpty();
});

/**
 * Nova mostra sulla dashboard solo le card con `onlyOnDetail` a `false` (`ResolvesCards::
 * availableCards()`), e la card del package ce l'ha a `true`: senza questa riga la card non
 * comparirebbe, e non lo direbbe nessuno.
 */
it('compare sulla dashboard e non solo nelle detail view', function () {
    expect((new PlatformLinksCard)->onlyOnDetail)->toBeFalse();
});

it('monta la card dei collegamenti esterni', function () {
    config(['forestas.links' => ['legacy' => 'https://legacy.test', 'webapp' => null, 'website' => null]]);

    expect(collect((new Main)->cards())->first(fn ($card) => $card instanceof PlatformLinksCard))
        ->not->toBeNull();
});

/**
 * Non basta che l'elenco sia vuoto: Nova monterebbe comunque il riquadro, con il solo titolo e
 * nessun bottone dentro. Senza nemmeno un indirizzo configurato la card non deve comparire.
 */
it('non si autorizza quando non ha nessun collegamento da mostrare', function () {
    config(['forestas.links' => ['legacy' => null, 'webapp' => '', 'website' => null]]);

    expect((new PlatformLinksCard)->authorize(NovaRequest::create('/nova-api/dashboards/main')))
        ->toBeFalse();
});

it('si autorizza appena un indirizzo è configurato', function () {
    config(['forestas.links' => ['legacy' => null, 'webapp' => 'https://map.test', 'website' => null]]);

    expect((new PlatformLinksCard)->authorize(NovaRequest::create('/nova-api/dashboards/main')))
        ->toBeTrue();
});
