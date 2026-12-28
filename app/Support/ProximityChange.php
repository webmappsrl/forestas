<?php

declare(strict_types=1);

namespace App\Support;

/** Cosa ha cambiato il ricalcolo dei collegamenti di un POI o di una traccia (oc:9231). */
final readonly class ProximityChange
{
    /**
     * @param  list<int>  $trackIds  le tracce da ripubblicare: quelle collegate prima e quelle di adesso
     * @param  bool  $changed  se i collegamenti o le loro distanze sono diversi da prima
     */
    public function __construct(public array $trackIds, public bool $changed) {}
}
