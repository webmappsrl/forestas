<?php

namespace App\Console\Commands;

use App\Services\Import\Source\SardegnaSentieriSource;
use App\Services\Import\TaxonomyImageImporter;
use Illuminate\Console\Command;

/**
 * Carica sulle tassonomie di `taxonomy_terms` l'immagine che hanno su Drupal (oc:9080).
 *
 * Gira anche dentro `sardegnasentieri:import`, ed è idempotente: un'immagine già presa da quello
 * stesso indirizzo non si riscarica. Se la copia del database Drupal non risponde esce con un
 * avviso e senza errore, perché non deve far fallire l'import (la copia «non c'è per forza»).
 *
 * Aggiunge soltanto: un'immagine tolta su Drupal non cancella quella già caricata di qua, che
 * potrebbe essere stata messa a mano in Nova. Le icone non le tocca: non vengono da Drupal, e
 * stanno in `ConfigureTaxonomyTermsCommand` accanto ai nomi concordati delle attività.
 */
class ImportTaxonomyImagesCommand extends Command
{
    protected $signature = 'sardegnasentieri:import-taxonomy-images
                            {--dry-run : Stampa cosa farebbe, senza caricare nulla}';

    protected $description = "Carica sulle tassonomie l'immagine del termine corrispondente su Drupal";

    public function handle(TaxonomyImageImporter $importer, SardegnaSentieriSource $source): int
    {
        $vocabularies = $importer->vocabularies();
        $activityVocabularies = $importer->activityVocabularies();

        if ($vocabularies === [] && $activityVocabularies === []) {
            $this->warn('Nessun vocabolario configurato in forestas.sardegnasentieri.');

            return self::SUCCESS;
        }

        if (! $source->isAvailable()) {
            $this->warn('Copia del database Drupal non raggiungibile: immagini delle tassonomie saltate.');

            return self::SUCCESS;
        }

        $pending = [];

        foreach ($vocabularies as $vocabulary) {
            $pending = array_merge($pending, $importer->pending($source->getTaxonomy($vocabulary)));
        }

        foreach ($activityVocabularies as $vocabulary) {
            $pending = array_merge($pending, $importer->pendingActivities($source->getTaxonomy($vocabulary)));
        }

        $this->info(sprintf(
            'Vocabolari dei termini: %s. Vocabolari delle attività: %s. Da caricare: %d.',
            implode(', ', $vocabularies) ?: '-',
            implode(', ', $activityVocabularies) ?: '-',
            count($pending)
        ));

        if ($pending === []) {
            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($pending as $item) {
                $this->line('  '.$item['term']->identifier.' ← '.$item['url']);
            }

            return self::SUCCESS;
        }

        $done = 0;

        foreach ($pending as $item) {
            try {
                $importer->import($item['term'], $item['url']);
                $done++;
            } catch (\Throwable $e) {
                // Un'immagine che non si scarica non deve fermare le altre.
                $this->error('  '.$item['term']->identifier.': '.$e->getMessage());
            }
        }

        $this->info("Immagini caricate: {$done} su ".count($pending).'.');

        return self::SUCCESS;
    }
}
