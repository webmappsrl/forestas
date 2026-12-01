<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Qui nasceva la famiglia della percorribilita' con il dominio (oc:8989), chiamando
     * `WalkabilityTaxonomyInstaller` del package.
     *
     * Da oc:9074 non lo fa piu': su forestas la scala e' quella del §5.1.2 dell'Allegato I alla
     * Delib.G.R. n. 40/40 del 29.7.2026, con sei valori e non quattro, e i termini li dichiara
     * `ConfigureTaxonomyTermsCommand` insieme a tutte le altre famiglie dello shard. Lasciare
     * qui l'installer del package significherebbe far nascere i quattro termini generici accanto
     * ai sei della delibera: `renameIdentifiers()` troverebbe la chiave vecchia **e** quella
     * nuova, si fermerebbe avvisando che «vanno unite a mano», e in Nova comparirebbero dieci
     * scelte.
     *
     * Il prezzo e' che su questo shard non vale piu' «accendere l'interruttore del Catasto e
     * migrare basta»: la famiglia arriva con
     * `php artisan sardegnasentieri:configure-taxonomy-terms`, che pero' l'import lancia a ogni
     * giro e il deploy esegue. Negli altri shard l'installer del package resta quello di prima.
     *
     * La migration resta, vuota: toglierla la farebbe ripartire dove e' gia' passata.
     */
    public function up(): void {}

    /**
     * Non si torna indietro: i termini potrebbero gia' avere eventi che li
     * referenziano, e le chiavi esterne della storia sono senza cascata
     * apposta. Un termine che esce di scena si marca ritirato, non si
     * cancella.
     */
    public function down(): void {}
};
