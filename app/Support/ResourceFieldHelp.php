<?php

declare(strict_types=1);

namespace App\Support;

use App\Nova\EcTrack;
use App\Nova\Ente;
use Kongulov\NovaTabTranslatable\NovaTabTranslatable;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Panel;

/**
 * I testi guida sotto i campi dei form delle Resource Nova `EcTrack`, `EcPoi` ed `Ente` (oc:9162).
 *
 * Stanno tutti qui, anche per i campi definiti in `wm-package`: il package è condiviso fra
 * progetti, e questi testi dicono dove il valore si vede sul sito, nel PDF e nell'app di Forestas.
 * I significati li ha dedotti Webmapp dal nome dei campi e dal codice che li mostra; Forestas li
 * rivede dopo.
 *
 * Al massimo 160 caratteri per lingua, senza tag: Nova stampa l'help come HTML.
 */
final class ResourceFieldHelp
{
    /**
     * Mette i testi sotto i campi, anche dentro panel, tab e campi traducibili. Un campo fuori
     * elenco, per esempio una famiglia creata da Nova, resta com'è.
     *
     * @param  array<int, mixed>  $fields
     * @param  array<string, string>  $texts  attributo => testo, da uno dei metodi `*Texts()`
     * @return array<int, mixed> gli stessi oggetti, nello stesso ordine
     */
    public static function apply(array $fields, array $texts): array
    {
        self::applyTexts($fields, $texts);

        return $fields;
    }

    /**
     * @param  iterable<mixed>  $fields
     * @param  array<string, string>  $texts
     */
    private static function applyTexts(iterable $fields, array $texts): void
    {
        foreach ($fields as $field) {
            if ($field instanceof Panel) {
                self::applyTexts($field->data, $texts);
            } elseif ($field instanceof NovaTabTranslatable) {
                // Il form disegna le copie per lingua, non l'originale. Dentro un tab Nova mostra i
                // loro help solo se il contenitore ne ha uno non nullo (`TabsPanel.vue`): basta vuoto.
                $field->help('');
                self::applyTexts($field->data, $texts);
            } elseif ($field instanceof Field) {
                $text = $texts[self::originalAttribute($field)] ?? null;
                if ($text !== null) {
                    $field->help($text);
                }
            }
        }
    }

    /** L'attributo senza `translations_` e lingua, che `NovaTabTranslatable` aggiunge alle copie. */
    private static function originalAttribute(Field $field): string
    {
        $attribute = (string) $field->attribute;
        $locale = $field->meta['locale'] ?? null;

        return is_string($locale) && str_starts_with($attribute, 'translations_')
            ? substr($attribute, strlen('translations_'), -strlen('_'.$locale))
            : $attribute;
    }

    /**
     * @return array<string, string> attributo del campo => testo nella lingua corrente
     */
    public static function trackTexts(): array
    {
        return [
            // Testa del form
            'name' => __('The route name. It is the title on website, PDF, app and webapp, and the search finds it.'),
            'app' => __('The app the route is published in.'),
            'user' => __('The Nova user who owns the route. The body that manages it is linked under «Enti» instead.'),
            'geometry' => __('The route on the map. Distance, elevations, durations and zones are calculated from it.'),

            // Classificazioni: Generale
            'taxonomy_route_type' => __('The kind of route. It decides which sections the website page shows and the PDF heading.'),
            'taxonomy_itinerary_type' => __('The theme of the route. The website uses it in the filters and, for walks, as «Theme».'),
            'taxonomy_warnings' => __('Dangers and nuisances walkers should know about. On the website they are under «Activities and warnings».'),

            // Classificazioni: Attività
            'legacy_taxonomy_activities' => __('The activities people can do on this route. Shown on website, PDF, app and webapp. Some are assigned from the data in the Inclusivity tab.'),
            'taxonomy_primary_activity' => __('The main one among the activities chosen above. Not shown on website and PDF. For trails created from a SUS application it is chosen on approval.'),
            'taxonomy_hiking_difficulty' => __('How difficult it is on foot. Shown on website and PDF.'),
            'taxonomy_mtb_difficulty' => __('How difficult it is by mountain bike. Shown on website and PDF.'),
            'taxonomy_horse_difficulty' => __('How difficult it is on horseback. Shown on website and PDF.'),
            'taxonomy_nordic_walking_difficulty' => __('How demanding it is for Nordic Walking. Shown on website and PDF.'),
            'taxonomy_soft_mobility_difficulty' => __('How difficult it is for soft mobility. Shown on website and PDF.'),
            'taxonomy_educational_trails_difficulty' => __('How demanding it is as an educational trail. Shown on website and PDF.'),

            // Classificazioni: Inclusività
            'taxonomy_inclusivity_difficulty' => __('How difficult it is for people with disabilities. On website and PDF, not for itineraries.'),
            'taxonomy_inclusivity_disabilities' => __('Which disabilities the route suits. Icons on website and PDF, not for itineraries.'),
            'forestas_inclusivity_physical' => __('From :min to :max: physical accessibility. «Trail for everyone» appears on website and PDF only with all three scores, not for itineraries.', self::range('physical')),
            'forestas_inclusivity_aids' => __('From :min to :max: available aids. «Trail for everyone» appears on website and PDF only with all three scores, not for itineraries.', self::range('aids')),
            'forestas_inclusivity_digital' => __('From :min to :max: digital accessibility. «Trail for everyone» appears on website and PDF only with all three scores, not for itineraries.', self::range('digital')),
            'properties->forestas->inclusivity_independent_use' => __('Whether and how it can be used without help. On website and PDF only with all three scores, not for itineraries. Maximum :max characters.', ['max' => EcTrack::INCLUSIVITY_TEXT_MAX_LENGTH]),
            'properties->forestas->inclusivity_assistance' => __('What help is available on the route. On website and PDF only with all three scores, not for itineraries. Maximum :max characters.', ['max' => EcTrack::INCLUSIVITY_TEXT_MAX_LENGTH]),

            // Classificazioni: Stato
            'validation_status' => __('Where the trail registry procedure stands. Ground conditions go under «Walkability», below. On website and PDF, not for itineraries.'),
            'validation_note' => __('Why the status changed: it stays in the history, with your name and the date. It is saved only if you also change the status.'),
            'walkability_status' => __('Ground conditions. The trail registry procedure goes under «Trail validation», above. On website and PDF, not for itineraries.'),
            'walkability_note' => __('What you saw on the ground. It is public: shown on website and PDF. It is saved in the history only if you also change the status.'),
            'properties->not_accessible' => __('Shows the notice on website, PDF, app and webapp. If you turn it off the message stays saved but is not shown.'),
            'properties->not_accessible_message' => __('What is happening and where. Always write it in Italian: without it the notice appears neither on the website nor in the Italian PDF.'),

            // Blocchi Dettaglio
            'properties->config_detail' => __('Blocks with title and text, for example one per stage. On the website they are the «Stage description (roadbook)»; also on app and webapp.'),

            // Dettagli: Forestas
            'forestas_registry_code' => __('The code imported from the old website: it cannot be edited here. Website and PDF show the one in the trail registry, which may be different.'),
            'forestas_survey_date' => __('When the route was surveyed. Imported from the old website, it cannot be edited here. On website and PDF, only for trails.'),
            'properties->sardegnasentieri_id' => __('The route number on the old website. It comes from the import and cannot be edited here.'),
            'properties->forestas->source_id' => __('The number the import uses to recognise the route on the old website. It cannot be edited here.'),
            'properties->forestas->url' => __('The route address on the old website. It takes whoever uses it to the new page. It cannot be edited here.'),
            'properties->forestas->updated_at' => __('The last change on the old website, not in Nova. It cannot be edited here.'),
            'properties->forestas->created_at' => __('When it was created on the old website, not in Nova. It cannot be edited here.'),
            'properties->forestas->info_utili' => __('The «Useful information» on the website. Imported from the old website, it cannot be edited here.'),
            'default' => __('The first one is the main photo. Caption, author and credits are written by opening the photo. Shown on website, app and webapp.'),
            'attachments' => __('Useful documents, for example PDFs. On the website they are under «Attachments».'),
            'videos' => __('Video files. On the website they are under «Attachments», after the documents.'),

            // Dettagli: Info
            'properties->description' => __('The text that introduces the route. Shown on website, app and webapp, not in the PDF.'),
            'properties->related_url' => __('Useful links: the text to show on the left, the full address on the right. Shown on website (under «Links»), app and webapp.'),

            // Dettagli: DEM
            'properties->dem_data->round_trip' => __('Calculated from the terrain model: do not fill it in. It is not shown anywhere and the next recalculation overwrites it.'),
            'properties->manual_data->ascent' => __('In metres. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp.'),
            'properties->manual_data->ele_max' => __('In metres. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp.'),
            'properties->manual_data->ele_min' => __('In metres. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp.'),
            'properties->manual_data->descent' => __('In metres. If filled in, it replaces the calculated value. Shown on website, app and webapp.'),
            'properties->manual_data->ele_from' => __('In metres. If filled in, it replaces the calculated value. Shown on app and webapp.'),
            'properties->manual_data->ele_to' => __('In metres. If filled in, it replaces the calculated value. Shown on app and webapp.'),
            'properties->manual_data->distance' => __('In km. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp.'),
            'properties->manual_data->duration_forward' => __('In minutes. If filled in, it replaces the calculated value. Shown on website, PDF, app and webapp.'),
            'properties->manual_data->duration_backward' => __('In minutes. If filled in, it replaces the calculated value. Shown on app and webapp.'),
            'properties->dem_data->duration_forward_bike' => __('Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Forward».'),
            'properties->dem_data->duration_backward_bike' => __('Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Backward».'),
            'properties->dem_data->duration_forward_hiking' => __('Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Forward».'),
            'properties->dem_data->duration_backward_hiking' => __('Calculated, not shown, and the next recalculation overwrites it. To correct the duration use «Duration Backward».'),

            // Proprietà
            'properties->excerpt' => __('A one or two sentence summary. Shown at the top of the page on app and webapp, and the search finds it.'),
            'properties->ref' => __('The trail code: area and number. Copied from the trail registry, it cannot be edited here. Next to the name on website and PDF, and the search finds it.'),
            'properties->from' => __('The starting place. Shown on website, PDF, app and webapp.'),
            'properties->via' => __('A place between start and end. Shown only in the PDF.'),
            'properties->to' => __('The end place. Shown on website, PDF, app and webapp.'),
            'properties->geohub_id' => __('Automatic number from Geohub, the previous platform. Do not edit it by hand.'),
            'properties->taxonomy_where' => __('Municipalities and areas calculated from the geometry. Do not edit it by hand: the next recalculation overwrites it.'),
        ];
    }

    /**
     * «Mostra immagine sulla mappa» e «Globale» non sono qui: l'help lo scrive il package.
     *
     * @return array<string, string>
     */
    public static function poiTexts(): array
    {
        return [
            'name' => __('The name of the point of interest. It is the title on website, PDF, app and webapp, and the search finds it.'),
            'app' => __('The app the point of interest is published in.'),
            'user' => __('The Nova user who owns the point of interest.'),
            'geometry' => __('The position on the map. Municipalities, areas and nearby routes are worked out from it.'),
            'legacy_taxonomy_poi_types' => __('What is here: on website, app, webapp and PDF (first only). «Warnings»: a problem at this point; general notices and fixed risks go in the track.'),
            'legacy_taxonomy_activities' => __('The activities linked to this point. They are used by the app and webapp filters: not shown on website and PDF.'),
            'properties->config_detail' => __('Blocks with title and text. Shown on app and webapp, not on the website or in the PDF.'),
            'properties->description' => __('The text that introduces the point of interest. Shown on website, app and webapp, not in the PDF.'),
            'properties->contact_email' => __('Shown on app and webapp, under «Informazioni». It is not on the website or in the PDF.'),
            'properties->contact_phone' => __('Separate several numbers with a comma. Shown on app and webapp, under «Informazioni». It is not on the website or in the PDF.'),
            'properties->opening_hours' => __('It is not shown anywhere: if the public needs the opening hours, write them in the description.'),
            'properties->addr_locality' => __('The town or place. Shown on app and webapp only if the complete address is empty.'),
            'properties->addr_housenumber' => __('It is not shown anywhere: write the house number in the complete address.'),
            'properties->related_url' => __('Useful links: the text to show on the left, the full address on the right. Shown on website (under «Links»), app and webapp.'),
            'properties->addr_complete' => __('Street, number and place. Shown on app and webapp, under «Informazioni». It is not on the website or in the PDF.'),
            'properties->out_source_feature_id' => __('The number of the point of interest on the old website. It comes from the import and cannot be edited here.'),
            'properties->forestas->codice' => __('The code of the point of interest. Shown only in the PDF.'),
            'properties->forestas->come_arrivare' => __('How to reach the point. Shown on the website. Imported from the old website, it cannot be edited here.'),
            'properties->forestas->url' => __('The address of the point of interest on the old website. It cannot be edited here.'),
            'properties->forestas->updated_at' => __('The last change on the old website, not in Nova. It cannot be edited here.'),
            'properties->forestas->created_at' => __('When it was created on the old website, not in Nova. It cannot be edited here.'),
            'default' => __('The first one is the main photo. Caption, author and credits are written by opening the photo. On website, app and webapp; in the PDF at most :max photos.', ['max' => ForestasPrintSheet::POI_PHOTOS]),
            'attachments' => __('Useful documents, for example PDFs. On the website they are under «Attachments».'),
            'videos' => __('Video files. On the website they are under «Attachments», after the documents.'),
        ];
    }

    /**
     * I sei campi delle tracce per ruolo non sono qui: Nova non mostra l'help sulle relazioni.
     *
     * @return array<string, string>
     */
    public static function enteTexts(): array
    {
        return [
            'name' => __('The name of the body. It is the title of its page on the website, and the search finds it.'),
            'sardegnasentieri_id' => __('The number of the body on the old website. It comes from the import and cannot be edited here.'),
            'contatti' => __('Address, phone, email. Shown on the body\'s page on the website.'),
            'pagina_web' => __('The full address, with https://. Shown on the body\'s page on the website.'),
            'pagina_web_title' => __('The text of the link to the web page. If empty, the website shows the address.'),
            'slug' => __('The last part of the page address on the website: changing it changes the address. If empty it comes from the name. Maximum :max characters.', ['max' => Ente::SLUG_MAX_LENGTH]),
            'drupal_created_at' => __('When it was created on the old website. Shown at the bottom of the body\'s page. It cannot be edited here.'),
            'properties->related_url' => __('Useful links, under «Links» on the website. Imported from the old website, they cannot be edited here.'),
            'tipo_ente' => __('What kind of body it is. Shown on the body\'s page and used to filter the list on the website.'),
            'default' => __('The first one is the photo at the top of the page. Caption, author and credits are written by opening the photo.'),
            'attachments' => __('The body\'s documents. They are not shown on the website.'),
            'videos' => __('The body\'s videos. They are not shown on the website.'),
            'description' => __('The text that introduces the body. Shown on its page on the website.'),
            'geometry' => __('The position of the body. It is not shown on the website.'),
        ];
    }

    /**
     * L'intervallo di un punteggio, dalla stessa fonte della regola di validazione.
     *
     * @return array{min: int, max: int}
     */
    private static function range(string $score): array
    {
        return [
            'min' => (int) config("forestas.inclusivity_ranges.{$score}.min"),
            'max' => (int) config("forestas.inclusivity_ranges.{$score}.max"),
        ];
    }
}
