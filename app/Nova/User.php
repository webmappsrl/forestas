<?php

namespace App\Nova;

use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\MorphToMany;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Http\Requests\NovaRequest;
use Wm\WmPackage\Models\Assignment;
use Wm\WmPackage\Nova\AbstractUserResource;

/**
 * La Resource degli utenti estende quella del package, come tutte le altre Resource di forestas.
 *
 * Fino a oggi era la Resource di default dello scheletro Nova, rimasta dal primo commit: mostrava
 * solo ID, Gravatar, nome, email e password, e si perdeva tutto quello che il package ci mette —
 * cognome, campo e filtro App, ruoli e permessi, i POI e le tracce UGC dell'utente, e la
 * disattivazione di Impersonate sulla detail view, dove un bug di Nova porta al login invece che
 * all'impersonificazione.
 */
class User extends AbstractUserResource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\User>
     */
    public static $model = \App\Models\User::class;

    /**
     * I campi del package, più gli enti assegnati a questo utente (oc:9158).
     *
     * Il package mette «Assigned apps», perché l'`App` è sua; l'`Ente` è di forestas e il campo
     * lo aggiunge lo shard. Serve il lato dell'utente oltre a quello dell'ente: aprendo la scheda
     * di un tecnico si vede a cosa è assegnato, che è l'unica cosa che gli dà dei poteri — il
     * ruolo `EcEditor` da solo non porta nessun permesso.
     *
     * @return array<int, \Laravel\Nova\Fields\Field|\Laravel\Nova\Panel>
     */
    public function fields(NovaRequest $request): array
    {
        $fields = parent::fields($request);

        // `searchable()` per la stessa ragione dei campi verso EcTrack: senza, la select di
        // «Attach» costruisce i campi della Resource per ognuno dei 93 enti.
        $fields[] = MorphToMany::make(__('Assigned entes'), 'assignedEntes', Ente::class)
            ->fields(fn () => [
                Select::make(__('Role'), 'role')
                    ->options([Assignment::ROLE_EDITOR => __('Editor')])
                    ->default(Assignment::ROLE_EDITOR)
                    ->rules('required'),
            ])
            ->searchable();

        return $fields;
    }

    /**
     * Le azioni di forestas, che non stanno nel package: la creazione del client SUS.
     *
     * @return array<int, Action>
     */
    public function actions(NovaRequest $request): array
    {
        return [
            new Actions\CreateSusClient,
        ];
    }
}
