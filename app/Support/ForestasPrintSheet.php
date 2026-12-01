<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\EcPoi;
use App\Models\EcTrack;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Throwable;
use Wm\WmPackage\Models\EcTrack as WmEcTrack;
use Wm\WmPackage\Models\TaxonomyPoiType;
use Wm\WmPackage\Models\TaxonomyTerm;
use Wm\WmPackage\Services\Print\LatexText;
use Wm\WmPackage\TrailRegistry\Services\WalkabilityDetailService;
use Wm\WmPackage\TrailRegistry\Services\WalkabilityService;

/**
 * I dati di Forestas per le schede PDF (oc:8982), pronti per gli override delle view di stampa
 * (`resources/views/vendor/wm-package/print/`). Ogni stringa restituita è già LaTeX-sicura
 * (`LatexText::escape()`): la view la stampa con `{!! !!}`. Le parti senza dati
 * escono vuote (null o lista vuota) e la view non le mostra; i dati delle tabelle che il sito
 * mostra sempre escono con il trattino «—».
 *
 * Contenuti, etichette e logica delle scale seguono la pagina di dettaglio del sito WordPress
 * (tema `wp-forestas/themes/forestas-child`, `wp-package/track.php`, `wp-package/poi.php`,
 * `inc/dettaglio.php` e il registro degli stati di `inc/statuses.php`, oc:9000), che legge gli
 * stessi dati di `properties.forestas`: la scheda stampata e la pagina web dicono la stessa cosa
 * (R17). I colori sono quelli del design system SARDEGNA Sentieri, per ruolo (R16).
 */
final class ForestasPrintSheet
{
    /** Il segno dei dati mancanti, come sul sito (`forestas_dettaglio_valore()`). */
    public const MISSING = '—';

    /** Foto della scheda del POI: due righe da tre, quante ne stanno nella pagina 1 (R21). */
    public const POI_PHOTOS = 6;

    /**
     * Le attività della riga «Difficoltà» dei dati brevi, con il nome che dà il sito
     * (`forestas_dettaglio_difficolta()`): tassonomia => chiave di traduzione.
     */
    public const ACTIVITY_TAXONOMIES = [
        'hiking-difficulty' => 'Hiking',
        'mtb-difficulty' => 'Mountain bike',
        'horse-difficulty' => 'Horse riding',
        'nordic-walking-difficulty' => 'Nordic walking',
        'soft-mobility-difficulty' => 'Soft mobility',
        'educational-trails-difficulty' => 'Educational trail',
    ];

    /**
     * Scala dell'accatastamento (§5.1.1 dell'Allegato I alla Delib.G.R. n. 40/40 del 29.7.2026,
     * oc:9074): identifier => [valore-indicatore, chiave dell'etichetta]. Il valore e' quello
     * della delibera, non una posizione, e coincide con il `sort_order` del termine.
     */
    private const VALIDATION_LEVELS = [
        'validation-status-0' => [0, 'Validation: not catalogued'],
        'validation-status-1' => [1, 'Validation: first registration'],
        'validation-status-2' => [2, 'Validation: under check'],
        'validation-status-3' => [3, 'Validation: partial accreditation'],
        'validation-status-4' => [4, 'Validation: registration completed'],
        'validation-status-5' => [5, 'Validation: validated stage by stage'],
        'validation-status-6' => [6, 'Validation: complete and managed'],
    ];

    private const VALIDATION_TOTAL = 6;

    /**
     * Scala della percorribilità (§5.1.2 dell'Allegato I): suffisso dell'identifier, che e' il
     * valore-indicatore, => quello stesso valore. Le etichette qui non servono: la scheda legge
     * il nome dal termine, che la delibera scrive in italiano e in inglese.
     */
    private const WALKABILITY_LEVELS = [
        '0' => 0,
        '1' => 1,
        '2' => 2,
        '3' => 3,
        '4' => 4,
        '5' => 5,
    ];

    private const WALKABILITY_TOTAL = 5;

    /**
     * Colore di stato del design system (`st-*`, «sempre con numero ed etichetta») per fasce,
     * uguali nelle due scale: la delibera colora i valori a gruppi, non uno per uno — rosso fino
     * all'1, arancione sul 2 e sul 3, verde dal 4 in su. Sull'accatastamento il livello 0 resta
     * `ink-3`, perche' li' vuol dire «non ancora catalogato»; sulla percorribilita' no, vedi
     * `WALKABILITY_COLORS`.
     */
    private const STATUS_COLORS = [1 => 'st-1', 2 => 'st-3', 3 => 'st-3', 4 => 'st-4', 5 => 'st-4', 6 => 'st-4'];

    /**
     * La percorribilita' colora anche lo 0, perche' li' non e' un dato mancante ma «Non
     * percorribile» (oc:9077): il rosso e' lo stesso dell'1 dell'accatastamento.
     */
    private const WALKABILITY_COLORS = [0 => 'st-1'] + self::STATUS_COLORS;

    /** Gradi di accessibilità dell'Allegato H: sigla => [livello, chiave del nome esteso]. */
    private const ACCESSIBILITY_GRADES = [
        'AT' => [1, 'Accessible for tourists'],
        'AE' => [2, 'Accessible for hikers'],
        'AEE' => [3, 'Accessible for expert hikers'],
    ];

    /**
     * Le tipologie di disabilità della colonna Accessibilità: termine => [icona, chiave
     * dell'etichetta]. Le icone sono i disegni a tratto del tema in `resources/print/icons/`.
     */
    private const DISABILITIES = [
        'inclusivity-disabilities-physical' => ['disability-motor', 'Motor disability'],
        'inclusivity-disabilities-sensory' => ['disability-sensory', 'Sensory disability'],
        'inclusivity-disabilities-cognitive' => ['disability-cognitive', 'Cognitive disability'],
    ];

    /**
     * Il tipo di percorso: [tipo del sito, colore `tipo-*` del design system].
     */
    private const ROUTE_TYPES = [
        'route-type-trail' => ['sentiero', 'tipo-sentiero'],
        'route-type-itinerary' => ['itinerario', 'tipo-itinerario'],
        'route-type-walk' => ['cammino', 'tipo-cammino'],
    ];

    /** Ruoli degli enti nell'ordine del sito (`forestas_dettaglio_ruoli()`): chiave => etichetta. */
    private const ORGANIZATION_ROLES = [
        'manager' => 'Managing authority',
        'maintainer' => 'Maintaining body',
        'surveyor' => 'Surveying body',
        'operator' => 'Operator',
        'forest_complex' => 'Forest complex',
    ];

    /**
     * Il modello di Forestas: la rotta del package risolve `ec-poi` con il modello del package
     * (`wm-package.ec_poi_model` non è impostato), che non ha le relazioni di Forestas.
     */
    public static function trackModel(Model $model): EcTrack
    {
        return $model instanceof EcTrack ? $model : EcTrack::query()->findOrFail($model->getKey());
    }

    public static function poiModel(Model $model): EcPoi
    {
        return $model instanceof EcPoi ? $model : EcPoi::query()->findOrFail($model->getKey());
    }

    /**
     * @param  array<string, mixed>  $forestas  `ForestasTrackDetail::build($track)`
     * @return array<string, mixed>
     */
    public static function track(EcTrack $track, array $forestas, string $locale): array
    {
        $track->loadMissing('taxonomyTerms.parent');
        $properties = (array) $track->properties;
        $routeType = $track->term('route-type');
        [$kind, $color] = self::ROUTE_TYPES[$routeType?->identifier] ?? self::ROUTE_TYPES['route-type-trail'];
        $places = self::places((array) ($properties['taxonomy_where'] ?? []), $locale);
        $validation = self::validation($track, $locale);
        $walkability = self::walkability($track, $locale);
        $ref = self::text($properties['ref'] ?? null);

        return [
            'kind' => $kind,
            'type' => [
                'text' => ($routeType === null ? null : self::termName($routeType, $locale)) ?? self::label('Trail', $locale),
                'color' => $color,
            ],
            'ref' => $ref,
            'name' => self::displayName($track->printTranslation('name', $locale), is_scalar($properties['ref'] ?? null) ? (string) $properties['ref'] : ''),
            // Occhiello della testata coerente con il tipo: «Scheda del sentiero / dell'itinerario / del cammino».
            'sheetLabel' => self::label(['itinerario' => 'Itinerary sheet', 'cammino' => 'Walk sheet'][$kind] ?? 'Trail sheet', $locale),
            'area' => self::areaText($places['areas'], $locale),
            'location' => self::locationText($places, $locale),
            'notice' => self::notice($track, $locale),
            // Il filetto laterale dell'avviso prende il colore dello stato (README §5); senza uno
            // stato di percorribilità resta neutro.
            'noticeColor' => $walkability['color'],
            'validation' => $validation,
            'walkability' => $walkability,
            'accessibility' => self::accessibility($track, $locale),
            'inclusivity' => self::inclusivity((array) ($forestas['inclusivity'] ?? []), $locale),
            'atAGlance' => self::label(['itinerario' => 'The itinerary at a glance', 'cammino' => 'The walk at a glance'][$kind] ?? 'The trail at a glance', $locale),
            'facts' => self::facts($track, $locale),
            'dataTitle' => self::label(['itinerario' => 'Itinerary data', 'cammino' => 'Walk data'][$kind] ?? 'Register and elevation data', $locale),
            'keyData' => self::keyData($track, $kind, $forestas, $locale),
            'link' => self::link('track', $track->getKey()),
            'labels' => self::labels($locale),
        ];
    }

    /**
     * @param  array<string, mixed>  $forestas  `ForestasPoiDetail::build($poi)`
     * @return array<string, mixed>
     */
    public static function poi(EcPoi $poi, array $forestas, string $locale): array
    {
        /** @var TaxonomyPoiType|null $poiType */
        $poiType = $poi->taxonomyPoiTypes()->first();
        $typeName = $poiType === null ? null : self::text((string) $poiType->getTranslation('name', $locale));
        $places = self::places((array) ($poi->properties['taxonomy_where'] ?? []), $locale);
        $labels = self::labels($locale);

        $rows = [
            ['label' => $labels['Point type'], 'value' => $typeName ?? self::MISSING],
            ['label' => $labels['Municipality'], 'value' => $places['municipalities'] === [] ? self::MISSING : implode(', ', $places['municipalities'])],
            ['label' => $labels['Geographic area'], 'value' => $places['areas'] === [] ? self::MISSING : implode(', ', $places['areas'])],
        ];
        $code = self::text($forestas['code'] ?? null);
        if ($code !== null) {
            $rows[] = ['label' => $labels['Code'], 'value' => $code];
        }
        $rows = [...$rows, ...self::organizations((array) ($forestas['organizations'] ?? []), $locale)];

        return [
            'type' => ['text' => $typeName ?? $labels['Point of interest'], 'color' => 'tipo-da-vedere'],
            'area' => self::areaText($places['areas'], $locale),
            'location' => self::locationText($places, $locale),
            'rows' => $rows,
            'link' => self::link('poi', $poi->getKey()),
            'labels' => $labels,
        ];
    }

    /**
     * Le etichette proprie della scheda di Forestas (chiave inglese, `lang/*.json`), già escaped.
     *
     * @return array<string, string>
     */
    public static function labels(string $locale): array
    {
        $keys = [
            'Notice', 'Walkability', 'Trail register validation', 'Accessibility', 'Photogallery', 'See the page on the website',
            'Trail for everyone', 'Inclusivity score', 'Code',
            'Point of interest sheet', 'Point of interest', 'Point type', 'Municipality',
            'Geographic area', 'At a glance',
        ];
        $labels = [];
        foreach ($keys as $key) {
            $labels[$key] = self::label($key, $locale);
        }
        // Il copyright RAS chiude ogni pagina (design system, README §2, PieDiPagina).
        $labels['Footer copyright'] = self::label('© :year Autonomous Region of Sardinia · Fo.Re.S.T.A.S. Agency', $locale, ['year' => date('Y')]);

        return $labels;
    }

    /**
     * Il disegno di un'icona di `resources/print/icons/` in comandi TikZ (libreria `svg.path`):
     * XeLaTeX non legge SVG, e la cartella di lavoro del compilatore accetta solo i file che le
     * allega il package. Si leggono i soli elementi `circle` e `path` dei disegni a tratto del tema
     * (viewBox 24), con i dati del tracciato controllati: solo comandi SVG e numeri.
     */
    public static function icon(string $name): string
    {
        $path = resource_path('print/icons/'.basename($name).'.svg');
        if (! File::isFile($path)) {
            return '';
        }
        $svg = File::get($path);
        $commands = [];
        preg_match_all('/<circle\s+cx="([\d.]+)"\s+cy="([\d.]+)"\s+r="([\d.]+)"\s*\/>/', $svg, $circles, PREG_SET_ORDER);
        foreach ($circles as [, $cx, $cy, $r]) {
            $commands[] = sprintf('\draw (%spt,%spt) circle[radius=%spt];', $cx, $cy, $r);
        }
        preg_match_all('/<path\s+d="([^"]+)"\s*\/>/', $svg, $paths);
        foreach ($paths[1] as $d) {
            if (preg_match('/^[MmLlHhVvCcSsQqTtAaZz\d\s.,-]+$/', $d) === 1) {
                $commands[] = '\draw svg {'.self::svgPathForTikz($d).'};';
            }
        }

        return implode('', $commands);
    }

    /**
     * Il tracciato SVG riscritto per `svg.path` di TikZ: ogni comando con la sua lettera, e i raggi degli
     * archi ingranditi quando non bastano a unire i due estremi. Il browser li ingrandisce da sé, come
     * vuole la specifica SVG (F.6.6); TikZ no, e disegna un arco sbagliato: l'icona del cervello
     * (`disability-cognitive`) perdeva il lobo in basso, con `A3 3 0 0 0 12 18.5` a 6,5 unità di distanza.
     */
    public static function svgPathForTikz(string $d): string
    {
        $arity = ['M' => 2, 'L' => 2, 'H' => 1, 'V' => 1, 'C' => 6, 'S' => 4, 'Q' => 4, 'T' => 2, 'A' => 7, 'Z' => 0];
        preg_match_all('/[A-Za-z]|-?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/', $d, $tokens);
        $out = [];
        $x = $y = $startX = $startY = 0.0;
        $command = null;
        $tokens = $tokens[0];
        $i = 0;
        while ($i < count($tokens)) {
            if (ctype_alpha($tokens[$i])) {
                $command = $tokens[$i++];
            }
            if ($command === null) {
                return $d;
            }
            $upper = strtoupper($command);
            $relative = $command !== $upper;
            $n = $arity[$upper] ?? null;
            if ($n === null) {
                return $d;
            }
            if ($n === 0) {
                $out[] = $command;
                [$x, $y] = [$startX, $startY];
                $command = null;

                continue;
            }
            $args = array_map('floatval', array_slice($tokens, $i, $n));
            if (count($args) < $n) {
                return $d;
            }
            $i += $n;
            [$nx, $ny] = match ($upper) {
                'H' => [$relative ? $x + $args[0] : $args[0], $y],
                'V' => [$x, $relative ? $y + $args[0] : $args[0]],
                default => [($relative ? $x : 0) + $args[$n - 2], ($relative ? $y : 0) + $args[$n - 1]],
            };
            if ($upper === 'A') {
                [$args[0], $args[1]] = self::arcRadii($args[0], $args[1], $args[2], $nx - $x, $ny - $y);
            }
            $out[] = $command.implode(' ', array_map(fn (float $v) => rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.'), $args));
            [$x, $y] = [$nx, $ny];
            if ($upper === 'M') {
                [$startX, $startY] = [$x, $y];
                // Coppie in più dopo un moveto sono lineto (specifica SVG).
                $command = $relative ? 'l' : 'L';
            }
        }

        return implode('', $out);
    }

    /**
     * Raggi di un arco SVG ingranditi se non bastano a coprire la distanza fra gli estremi (specifica
     * SVG, F.6.6.2): lambda è la distanza nel sistema dell'ellisse, oltre 1 i raggi si moltiplicano per
     * la sua radice.
     *
     * @return array{0: float, 1: float}
     */
    private static function arcRadii(float $rx, float $ry, float $rotation, float $dx, float $dy): array
    {
        $rx = abs($rx);
        $ry = abs($ry);
        if ($rx == 0.0 || $ry == 0.0) {
            return [$rx, $ry];
        }
        $phi = deg2rad($rotation);
        $x1 = cos($phi) * (-$dx / 2) + sin($phi) * (-$dy / 2);
        $y1 = -sin($phi) * (-$dx / 2) + cos($phi) * (-$dy / 2);
        $lambda = ($x1 * $x1) / ($rx * $rx) + ($y1 * $y1) / ($ry * $ry);
        if ($lambda <= 1) {
            return [$rx, $ry];
        }
        // Un filo sopra il minimo: con il raggio esatto l'arco degenera e gli arrotondamenti lo spezzano.
        $scale = sqrt($lambda) * 1.0001;

        return [$rx * $scale, $ry * $scale];
    }

    /**
     * La validazione catastale (`validation-status`), sulla scala del sito.
     *
     * @return array{level: int, total: int, color: string, label: string, value: string, badge: string}
     */
    private static function validation(EcTrack $track, string $locale): array
    {
        $term = $track->term('validation-status');
        $identifier = $term === null ? 'validation-status-0' : (string) $term->identifier;
        [$level, $key] = self::VALIDATION_LEVELS[$identifier] ?? [0, null];
        $name = $key !== null
            ? self::label($key, $locale)
            : (($term === null ? null : self::scaleName(self::termName($term, $locale))) ?? self::label('Validation: not catalogued', $locale));

        return [
            'level' => $level,
            'total' => self::VALIDATION_TOTAL,
            'color' => self::STATUS_COLORS[$level] ?? 'ink-3',
            'label' => $name,
            'value' => self::scaleValue($level, self::VALIDATION_TOTAL, $name, $locale),
            'badge' => $level.' · '.$name,
        ];
    }

    /**
     * La percorribilità del Catasto (oc:8989), sulla scala del sito, più la fascia: lo stato con
     * la data dell'ultima registrazione e la nota, oppure «Dato non ancora disponibile».
     *
     * @return array{level: int, total: int, color: string, value: string, band: array{title: string, body: string|null}}
     */
    private static function walkability(EcTrack $track, string $locale): array
    {
        $missing = self::label('Not yet available', $locale);
        $term = null;
        if (config('wm-package.features.trail_registry.enabled')) {
            $term = $track->term(WalkabilityService::taxonomyIdentifier());
        }

        $level = 0;
        $color = null;
        $name = $missing;
        // Senza stato il sito scrive solo «Dato non ancora disponibile», senza «0 su 4».
        $value = $missing;
        if ($term !== null) {
            $suffix = substr((string) $term->identifier, strlen(WalkabilityService::taxonomyIdentifier()) + 1);
            $level = self::WALKABILITY_LEVELS[$suffix] ?? 0;
            $color = self::WALKABILITY_COLORS[$level];
            $name = self::scaleName(self::termName($term, $locale)) ?? $missing;
            $value = self::scaleValue($level, self::WALKABILITY_TOTAL, $name, $locale);
        }

        $band = ['title' => self::label('Walkability', $locale), 'body' => $missing];
        // La banda si riempie quando lo stato c'e', non quando il valore e' maggiore di zero: da
        // oc:9077 lo 0 e' «Non percorribile», uno stato dichiarato come gli altri.
        if ($term !== null) {
            $detail = app(WalkabilityDetailService::class)->forTrack($track);
            $date = self::date($detail['last_update'] ?? null);
            $note = self::text($detail['description'] ?? null);
            $band = [
                'title' => $name.($date === null ? '' : ' · '.self::label('status updated on', $locale).' '.$date),
                'body' => $note === null ? null : self::label('Note:', $locale).' '.$note,
            ];
        }

        return [
            'level' => $level,
            'total' => self::WALKABILITY_TOTAL,
            'color' => $color ?? 'ink-3',
            'value' => $value,
            'band' => $band,
        ];
    }

    /**
     * La colonna Accessibilità del sito: grado AT · AE · AEE (`inclusivity-difficulty`) e le tre
     * tipologie di disabilità (`inclusivity-disabilities`), accese o spente.
     *
     * @return array{level: int, total: int, color: string, value: string, grades: list<string>, disabilities: list<array{on: bool, label: string, icon: string}>}
     */
    private static function accessibility(EcTrack $track, string $locale): array
    {
        $term = $track->term('inclusivity-difficulty');
        $grade = $term === null ? '' : strtoupper((string) preg_replace('/^inclusivity-difficulty-/', '', (string) $term->identifier));
        [$level, $key] = self::ACCESSIBILITY_GRADES[$grade] ?? [0, null];

        $active = $track->terms('inclusivity-disabilities')->pluck('identifier')->all();
        $disabilities = [];
        foreach (self::DISABILITIES as $identifier => [$icon, $label]) {
            $disabilities[] = [
                'on' => in_array($identifier, $active, true),
                'label' => self::label($label, $locale),
                'icon' => self::icon($icon),
            ];
        }

        return [
            'level' => $level,
            'total' => count(self::ACCESSIBILITY_GRADES),
            // Acceso = elemento attivo dell'interfaccia: sar-blu (README §2, «checkbox attive»).
            'color' => $level > 0 ? 'sar-blu' : 'ink-3',
            'value' => $key === null ? self::label('Not classified', $locale) : $grade.' · '.self::label($key, $locale),
            'grades' => array_keys(self::ACCESSIBILITY_GRADES),
            'disabilities' => $disabilities,
        ];
    }

    private static function scaleValue(int $level, int $total, string $name, string $locale): string
    {
        return self::label(':level of :total', $locale, ['level' => $level, 'total' => $total]).' · '.$name;
    }

    /**
     * «Il sentiero in breve»: i quattro dati del sito, con il trattino se mancano.
     *
     * @return list<array{label: string, value: string}>
     */
    private static function facts(EcTrack $track, string $locale): array
    {
        $min = self::technical($track, 'ele_min');
        $max = self::technical($track, 'ele_max');

        return [
            ['label' => self::label('Length', $locale), 'value' => self::measure(self::technical($track, 'distance'), 'km', 1, $locale)],
            ['label' => self::label('Total elevation gain', $locale), 'value' => self::measure(self::technical($track, 'ascent'), 'm', 0, $locale)],
            ['label' => self::label('Walking time', $locale), 'value' => self::duration(self::technical($track, 'duration_forward'))],
            ['label' => self::label('Elevation min — max', $locale), 'value' => is_numeric($min) && is_numeric($max) ? (int) $min.' — '.(int) $max : self::MISSING],
        ];
    }

    /**
     * I dati catastali e altimetrici che stanno nella pagina 1 (oc:8982, R20): solo quelli che la
     * scheda non mostra già altrove (lunghezza, dislivello, tempo e quote sono in «In breve», lo
     * stato di validazione nel blocco di stato) e che contano per chi cammina. Le righe senza dato
     * non escono: lo spazio è poco. Itinerari e cammini non hanno i dati del catasto, come sul sito.
     *
     * @param  array<string, mixed>  $forestas  `ForestasTrackDetail::build($track)`
     * @return list<array{label: string, value: string}>
     */
    private static function keyData(EcTrack $track, string $kind, array $forestas, string $locale): array
    {
        $properties = (array) $track->properties;
        $roundtrip = isset($properties['roundtrip']) ? (bool) $properties['roundtrip'] : null;
        $difficulty = implode(', ', array_map(fn ($row) => $row['activity'].' '.$row['difficulty'], self::activities($track, $locale)));

        $rows = [
            ['label' => self::label('Start', $locale), 'value' => self::text(self::localized($properties['from'] ?? null, $locale))],
            // La meta intermedia del registro catastale, fra partenza e arrivo come nell'ordine del percorso.
            ['label' => self::label('Via', $locale), 'value' => self::text(self::localized($properties['via'] ?? null, $locale))],
            ['label' => self::label('End', $locale), 'value' => self::text(self::localized($properties['to'] ?? null, $locale))],
            ['label' => self::label('Round trip', $locale), 'value' => $roundtrip === null ? null : self::label($roundtrip ? 'Yes' : 'No', $locale)],
            ['label' => self::label('Difficulty level', $locale), 'value' => $difficulty === '' ? null : $difficulty],
        ];
        if ($kind === 'sentiero') {
            $rows[] = ['label' => self::label('Register code', $locale), 'value' => self::text($forestas['registry_code'] ?? null)];
            $rows[] = ['label' => self::label('Survey date', $locale), 'value' => self::date($forestas['survey_date'] ?? null)];
        }

        return array_values(array_filter($rows, fn (array $row) => $row['value'] !== null));
    }

    /**
     * Il rimando alla pagina di dettaglio del sito pubblico: l'URL per il QR code (caratteri speciali
     * escaped per il pacchetto `qrcode`) e lo stesso URL leggibile, con lo schema (escaped per LaTeX): chi lo ricopia a mano deve avere
     * l'indirizzo completo.
     *
     * L'URL è `<forestas.website_url>/?wmwp_detail=track|poi&wmwp_id=<id>`: il plugin del sito lo
     * risolve nella pagina di dettaglio, che non cambia se l'elemento viene rinominato e c'è anche per
     * quelli creati in Nova. Non si usa `properties.forestas.url`: è l'indirizzo di Drupal, che resta
     * per i redirect dal vecchio sito (oc:9018). Null se il dominio non è configurato o non è http(s).
     *
     * @return array{qr: string, text: string}|null
     */
    private static function link(string $detail, mixed $id): ?array
    {
        $base = rtrim(trim((string) config('forestas.website_url')), '/');
        if ($id === null || ! preg_match('#^https?://[^\s/$.?\#][^\s/?\#]*$#i', $base)) {
            return null;
        }
        $url = $base.'/?'.http_build_query(['wmwp_detail' => $detail, 'wmwp_id' => $id]);

        return [
            'qr' => strtr($url, ['\\' => '\\\\', '#' => '\\#', '%' => '\\%', '&' => '\\&', '_' => '\\_', '~' => '\\~', '$' => '\\$', '^' => '\\^', '{' => '\\{', '}' => '\\}']),
            'text' => LatexText::escape($url),
        ];
    }

    /**
     * Gli enti per ruolo (`ForestasDetailParts::organizations()`), una riga per ente.
     *
     * @param  array<string, mixed>  $organizations
     * @return list<array{label: string, value: string}>
     */
    private static function organizations(array $organizations, string $locale): array
    {
        $rows = [];
        foreach (self::ORGANIZATION_ROLES as $role => $label) {
            foreach ((array) ($organizations[$role] ?? []) as $ente) {
                $name = is_array($ente) ? self::text(self::localized($ente['name'] ?? null, $locale)) : null;
                if ($name !== null) {
                    $rows[] = ['label' => self::label($label, $locale), 'value' => $name];
                }
            }
        }

        return $rows;
    }

    /**
     * I luoghi del sito (`forestas_dettaglio_luoghi()`) da `properties.taxonomy_where`: comuni
     * (livello 8), la prima provincia (livello 6) e le aree geografiche (senza livello, nome che
     * comincia con «Area»). Le zone catastali e la regione non si mostrano.
     *
     * @param  array<string|int, mixed>  $where
     * @return array{areas: list<string>, municipalities: list<string>, province: string|null}
     */
    private static function places(array $where, string $locale): array
    {
        $places = ['areas' => [], 'municipalities' => [], 'province' => null];
        foreach ($where as $identifier => $names) {
            if (! is_array($names)) {
                continue;
            }
            $level = (int) ($names['_admin_level'] ?? 0);
            // Nello shard alcuni nomi sono l'identifier (en: «R19621461»): quei valori non contano.
            $translations = array_filter(
                $names,
                fn ($value, $key) => is_string($value) && ! str_starts_with((string) $key, '_') && $value !== (string) $identifier,
                ARRAY_FILTER_USE_BOTH,
            );
            $raw = self::localized($translations, $locale);
            $name = self::text($raw);
            if ($name === null) {
                continue;
            }
            if ($level === 8) {
                $places['municipalities'][] = $name;
            } elseif ($level === 6 && $places['province'] === null) {
                $places['province'] = $name;
            } elseif ($level === 0 && stripos((string) $raw, 'Area ') === 0) {
                $places['areas'][] = $name;
            }
        }

        return $places;
    }

    /** @param  list<string>  $areas */
    private static function areaText(array $areas, string $locale): ?string
    {
        if ($areas === []) {
            return null;
        }

        return self::label(count($areas) === 1 ? 'Geographic area' : 'Geographic areas', $locale).' '.implode(', ', $areas);
    }

    /** @param  array{municipalities: list<string>, province: string|null}  $places */
    private static function locationText(array $places, string $locale): ?string
    {
        $parts = array_filter([
            implode(', ', $places['municipalities']),
            $places['province'] === null ? '' : self::label('Province', $locale).' '.$places['province'],
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Il nome senza il codice fra parentesi in coda, quando il codice è già accanto al tipo
     * (`forestas_dettaglio_nome()`): «Anello di Munduge (B 532A)» con ref «B-532A».
     */
    private static function displayName(string $name, string $ref): string
    {
        $signs = fn (string $text): string => mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text));
        if ($signs($ref) !== '' && preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u', $name, $match) === 1
            && $signs($match[2]) === $signs($ref) && trim($match[1]) !== '') {
            $name = trim($match[1]);
        }

        return LatexText::escape($name);
    }

    /**
     * L'avviso (`not_accessible`, oc:8981): solo se pubblicato e con un testo.
     *
     * @return array{message: string, date: string|null}|null
     */
    private static function notice(EcTrack $track, string $locale): ?array
    {
        $properties = (array) $track->properties;
        if (! WmEcTrack::isNotAccessibleOn($properties['not_accessible'] ?? null)) {
            return null;
        }

        $raw = $properties['not_accessible_message'] ?? null;
        $message = WmEcTrack::notAccessibleMessageText($raw, $locale)
            ?? WmEcTrack::notAccessibleMessageText($raw, 'it');
        if ($message === null) {
            return null;
        }

        return [
            'message' => LatexText::escape($message),
            'date' => self::date($properties[WmEcTrack::NOT_ACCESSIBLE_UPDATED_AT] ?? null),
        ];
    }

    /**
     * Una riga per attività: il nome del sito e il grado (nome del termine).
     *
     * @return list<array{activity: string, difficulty: string}>
     */
    private static function activities(EcTrack $track, string $locale): array
    {
        $rows = [];
        foreach (self::ACTIVITY_TAXONOMIES as $taxonomy => $activity) {
            $term = $track->term($taxonomy);
            $difficulty = $term === null ? null : self::termName($term, $locale);
            if ($difficulty !== null) {
                $rows[] = ['activity' => self::label($activity, $locale), 'difficulty' => $difficulty];
            }
        }

        return $rows;
    }

    /**
     * Il blocco «Sentiero per tutti»: esiste solo se c'è la classe, cioè tutti e tre i punteggi.
     *
     * @param  array<string, mixed>  $inclusivity  `properties.forestas.inclusivity`
     * @return array{score: string, class: string, rows: list<array{label: string, value: string}>}|null
     */
    private static function inclusivity(array $inclusivity, string $locale): ?array
    {
        $class = self::text($inclusivity['class'] ?? null);
        if (! isset($inclusivity['score']) || $class === null) {
            return null;
        }

        $value = fn (mixed $raw) => self::text($raw) ?? self::MISSING;

        return [
            'score' => $value($inclusivity['score']),
            'class' => $class,
            'rows' => [
                ['label' => self::label('Independent use', $locale), 'value' => $value($inclusivity['independent_use'] ?? null)],
                ['label' => self::label('Assistance available', $locale), 'value' => $value($inclusivity['assistance'] ?? null)],
                ['label' => self::label('Physical accessibility', $locale), 'value' => $value($inclusivity['physical'] ?? null)],
                ['label' => self::label('Available aids', $locale), 'value' => $value($inclusivity['aids'] ?? null)],
                ['label' => self::label('Digital accessibility', $locale), 'value' => $value($inclusivity['digital'] ?? null)],
            ],
        ];
    }

    /** Valore tecnico con la precedenza del dettaglio (manuale > OSM > DEM), poi `properties`. */
    private static function technical(EcTrack $track, string $field): mixed
    {
        $value = $track->classifyField($track, $field)['currentValue'] ?? null;

        return ($value === null || $value === '') ? ($track->properties[$field] ?? null) : $value;
    }

    /** Numero con la virgola (o il punto, in inglese) e l'unità, come `number_format_i18n()`; o il trattino. */
    private static function measure(mixed $number, string $unit, int $decimals, string $locale): string
    {
        if (! is_numeric($number)) {
            return self::MISSING;
        }
        [$decimal, $thousands] = $locale === 'en' ? ['.', ','] : [',', '.'];

        return number_format((float) $number, $decimals, $decimal, $thousands).' '.$unit;
    }

    /** Minuti come «3 h 20 min», «45 min», «2 h» (`forestas_dettaglio_durata()`); o il trattino. */
    private static function duration(mixed $minutes): string
    {
        if (! is_numeric($minutes) || (int) $minutes <= 0) {
            return self::MISSING;
        }
        $hours = intdiv((int) $minutes, 60);
        $rest = (int) $minutes % 60;

        return trim(($hours > 0 ? $hours.' h ' : '').($rest > 0 ? $rest.' min' : ''));
    }

    /** @param  array<string, string|int>  $replace */
    private static function label(string $key, string $locale, array $replace = []): string
    {
        return LatexText::escape((string) __($key, $replace, $locale));
    }

    /**
     * Il nome di uno stato delle due scale, senza il valore-indicatore che da oc:9077 l'etichetta
     * porta davanti («0 — Non percorribile» diventa «Non percorribile»).
     *
     * La scheda il numero lo mostra per conto suo — «0 di 5 · …» nella scala, e nel badge dello
     * stato di accatastamento — e senza questo taglio comparirebbe due volte di fila.
     */
    private static function scaleName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        return (string) preg_replace('/^\d+\s+—\s+/u', '', $name);
    }

    private static function termName(TaxonomyTerm $term, string $locale, bool $capitalize = false): ?string
    {
        $name = self::localized($term->getTranslations('name'), $locale);
        if ($capitalize && is_string($name)) {
            $name = mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
        }

        return self::text($name);
    }

    /**
     * Il testo nella lingua chiesta, poi l'italiano, poi la prima lingua che ne ha. Una lista di
     * testi (come `info_utili`) si unisce in paragrafi.
     */
    private static function localized(mixed $value, string $locale): ?string
    {
        if (! is_array($value)) {
            return is_scalar($value) ? (string) $value : null;
        }

        foreach ([$value[$locale] ?? null, $value['it'] ?? null, ...array_values($value)] as $candidate) {
            if (is_array($candidate)) {
                $candidate = implode("\n", array_filter($candidate, 'is_string'));
            }
            if (is_string($candidate) && trim($candidate) !== '') {
                return $candidate;
            }
        }

        return null;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : LatexText::escape($text);
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->timezone('Europe/Rome')->format('d/m/Y');
        } catch (Throwable) {
            return null;
        }
    }
}
