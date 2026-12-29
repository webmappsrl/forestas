<?php

namespace App\Providers;

use App\Models\User;
use App\Nova\App as NovaApp;
use App\Nova\Dashboards\Main;
use App\Nova\EcMedia;
use App\Nova\EcPoi;
use App\Nova\EcTrack;
use App\Nova\Ente;
use App\Nova\FeatureCollection;
use App\Nova\Layer;
use App\Nova\Media as NovaMedia;
use App\Nova\RegistroCatastaleRow;
use App\Nova\TaxonomyActivity;
use App\Nova\TaxonomyPoiType;
use App\Nova\TaxonomyTerm;
use App\Nova\TaxonomyTheme as NovaTaxonomyTheme;
use App\Nova\TaxonomyWhere;
use App\Nova\Tile as NovaTile;
use App\Nova\UgcPoi;
use App\Nova\UgcTrack;
use App\Nova\User as NovaUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Features;
use Laravel\Nova\Dashboard;
use Laravel\Nova\Menu\MenuItem;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaApplicationServiceProvider;
use Laravel\Nova\Tool;
use Wm\WmPackage\Models\FeatureCollection as FeatureCollectionModel;
use Wm\WmPackage\Models\Layer as LayerModel;
use Wm\WmPackage\Models\Media as MediaModel;
use Wm\WmPackage\Nova\Menu\TaxonomyTermsMenu;
use Wm\WmPackage\Services\RolesAndPermissionsService;

class NovaServiceProvider extends NovaApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        Nova::style('nova-custom', resource_path('css/nova.css'));

        $this->getFooter();

        // Due Resource usano il modello `Media` (oc:9234). Senza questa riga Nova prenderebbe come
        // predefinita la prima in ordine alfabetico, `EcMedia`, che ha regole e permessi suoi.
        Nova::$resourcesByModel[MediaModel::class] = NovaMedia::class;

        Nova::mainMenu(function (Request $request) {
            return [
                MenuSection::dashboard(Main::class)->icon('chart-bar'),

                // Catasto Sentieri (oc:8489). Dichiarata qui, e vuota, solo
                // per fissarne la POSIZIONE: le voci le aggiunge il package
                // (WmPackageServiceProvider::injectMenuSectionItems()) e solo
                // a dominio acceso. Senza questa riga la sezione esisterebbe
                // lo stesso, ma in fondo al menu.
                MenuSection::make(__('Trail registry'), [
                    // Le righe del registro catastale (oc:8700): le voci del
                    // package (Istanze, Codici, Anomalie) le mette prima il
                    // package; questa segue, e la documentazione API resta in coda.
                    MenuItem::resource(RegistroCatastaleRow::class),
                    // Documentazione delle API SUS generata da Scribe (oc:8333),
                    // consegnata a Engineering per l'integrazione con il SUS.
                    // Sta qui e non piu' fra gli strumenti: e' la stessa
                    // materia del catasto — le istanze arrivano da quelle API.
                    MenuItem::externalLink(__('SUS API documentation'), url('/docs/api/sus'))
                        ->openInNewTab()
                        ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator')),
                ])
                    ->icon('map')
                    ->collapsedByDefault(),

                MenuSection::make(__('Admin'), [
                    MenuItem::resource(NovaApp::class)
                        ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator')),
                    MenuItem::resource(NovaUser::class)
                        ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator')),
                    MenuItem::resource(NovaMedia::class)
                        ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator')),
                    MenuItem::resource(NovaTile::class)
                        ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator')),
                ])->icon('user')
                    ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator'))
                    ->collapsedByDefault(),

                MenuSection::make('UGC', [
                    MenuItem::resource(UgcPoi::class),
                    MenuItem::resource(UgcTrack::class),
                ])->icon('document')
                    ->collapsedByDefault(),

                MenuSection::make('EC', [
                    MenuItem::resource(EcPoi::class),
                    MenuItem::resource(EcTrack::class),
                    MenuItem::resource(Ente::class),
                    // Struttura dell'app, non contenuto: la voce la vede chi la può aprire, e
                    // lo dice la policy — così la regola sta in un posto solo e il menu non
                    // promette una pagina che poi risponde 403 (oc:9158).
                    MenuItem::resource(Layer::class)
                        ->canSee(fn (Request $request) => Gate::forUser($request->user())->allows('viewAny', LayerModel::class)),
                    // Le foto di tracce, POI, enti e layer (oc:9234): la voce segue `EcMediaPolicy`.
                    MenuItem::resource(EcMedia::class)
                        ->canSee(fn (Request $request) => EcMedia::authorizedToViewAny($request)),
                    MenuItem::resource(FeatureCollection::class)
                        ->canSee(fn (Request $request) => Gate::forUser($request->user())->allows('viewAny', FeatureCollectionModel::class)),
                ])->icon('document')
                    ->collapsedByDefault(),

                MenuSection::make('Taxonomies', [
                    MenuItem::resource(TaxonomyPoiType::class),
                    MenuItem::resource(TaxonomyActivity::class),
                    MenuItem::resource(NovaTaxonomyTheme::class),
                    MenuItem::resource(TaxonomyWhere::class),
                    // Le viste dedicate a una tassonomia di termini (Avvertenze, e quelle che
                    // verranno) le elenca il package guardando chi estende
                    // AbstractTaxonomyTermsResource: una tassonomia nuova non richiede di tornare qui.
                    ...TaxonomyTermsMenu::items($request),
                    MenuItem::resource(TaxonomyTerm::class),
                ])->icon('document')
                    // Le classificazioni valgono per tutto lo shard, non per una singola app:
                    // le apre chi ha `view-taxonomies`, non chi lavora sui contenuti di
                    // un'app sola. Qui il `canSee` chiede il permesso invece della policy,
                    // perché la sezione raggruppa modelli diversi (oc:9158).
                    ->canSee(fn (Request $request) => $request->user()?->can(RolesAndPermissionsService::VIEW_TAXONOMIES) ?? false)
                    ->collapsedByDefault(),

                MenuSection::make(__('Files'), [
                    MenuItem::externalLink(__('Icons'), route('icons.upload.show'))->openInNewTab(),
                ])->icon('folder')
                    ->canSee(fn (Request $request) => $request->user()->hasRole('Administrator'))
                    ->collapsedByDefault(),

                // Sezione Tools: wm-package cerca una MenuSection con questo nome
                // e vi appende Horizon, Minio, Kibana e i comandi DB
                // (WmPackageServiceProvider:519-556). Se non la trova la crea lui
                // con icona 'briefcase' — dichiararla qui permette di aggiungere
                // voci di progetto, mantenendo lo stesso aspetto.
                //
                // Il package ricostruisce la sezione per accodarvi le proprie
                // voci e conserva icona, richiudibilita', stato iniziale e
                // canSee() (oc:8700). Mostra la sezione solo se almeno una
                // voce e' visibile: un canSee() messo qui resta in AND con
                // quella regola (injectMenuSectionItems() / visibleWhenAnyItemIs()).
                MenuSection::make(__('Tools'), [])
                    ->icon('briefcase')
                    ->collapsedByDefault(),
            ];
        });
    }

    /**
     * Register the configurations for Laravel Fortify.
     */
    protected function fortify(): void
    {
        Nova::fortify()
            ->features([
                Features::updatePasswords(),
                // Features::emailVerification(),
                // Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
            ])
            ->register();
    }

    /**
     * Register the Nova routes.
     */
    protected function routes(): void
    {
        Nova::routes()
            ->withAuthenticationRoutes(default: true)
            ->withPasswordResetRoutes()
            ->withoutEmailVerificationRoutes()
            ->register();
    }

    /**
     * Register the Nova gate.
     *
     * This gate determines who can access Nova in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define('viewNova', function (User $user) {
            // Il client SUS (oc:8333) e' un canale programmatico verso un ente
            // esterno: non deve accedere al backoffice. Il gate resta una
            // blacklist di ruoli — portarlo a can('access-nova') escluderebbe
            // Validator e Contributor, che oggi passano.
            return ! $user->hasAnyRole(['Guest', 'Sus']);
        });
    }

    /**
     * Get the dashboards that should be listed in the Nova sidebar.
     *
     * @return array<int, Dashboard>
     */
    protected function dashboards(): array
    {
        return [
            new Main,
        ];
    }

    /**
     * Get the tools that should be listed in the Nova sidebar.
     *
     * @return array<int, Tool>
     */
    public function tools(): array
    {
        return [];
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        parent::register();

        //
    }

    private function getFooter()
    {
        Nova::footer(function () {
            return Blade::render('nova/footer');
        });
    }
}
