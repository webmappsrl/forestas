> Ticket: oc:9253
> Stato: seguito senza divergenze

# Piano oc:9253: ricerca dei percorsi senza descrizione e con le varianti del codice

Tutto in forestas, sul branch della PR #160. Nessun commit durante il lavoro.

## 1. Test delle varianti (prima del codice)
- In `tests/Feature/TrailRegistry/TrackRegistryCodeTest.php`, che ha già il test sul codice nell'indice.
- G-100A → `G100A`, `G100`, `100A`, `100`; G-100 → `G100`, `100` ([R2](overview.md#r2), [R6](overview.md#r6)).
- `ref` vuoto o di forma diversa → nessuna variante e nessun errore ([R7](overview.md#r7)).
- In `searchable` restano codice completo ed enti gestori; `ref` non cambia ([R3](overview.md#r3)).
- Con «Track Search In» senza description, il testo della descrizione non è in `searchable` ([R3](overview.md#r3)).
- Prima di lanciarli verifico che usino `forestas_testing` e `SCOUT_DRIVER=collection`.

## 2. Codice
- `app/Support/TrackRegistryCode.php`: nuovo metodo `searchVariants(?string $ref): array`.
- `app/Models/EcTrack.php`, `toSearchableArray()`: aggiunge le varianti a `searchable`, prima degli enti gestori, così il test di oc:9228 resta valido.
- Nessun campo nuovo nell'indice; controller, rotte e `wm-package` non si toccano ([R4](overview.md#r4), [R5](overview.md#r5)).

## 3. Documentazione
- Nuovo `docs/howto/` con i passi del rilascio: deploy, «Track Search In» in Nova (Name, REF, Wheres, Activity), `scout:import`, controlli, come tornare indietro.
- `docs/knowledge/catasto-sentieri.md`: aggiorno la riga «ricerca» con le varianti.
- `notes.md` della feature. La riga d'indice del `CLAUDE.md` la preparo da girare a chi può modificarlo.

## 4. Prova in locale
- Tolgo `EC_TRACK_MODEL` dal `.env`, svuoto la cache della configurazione, riavvio Horizon.
- Imposto «Track Search In» sull'App 1: **cambia un valore nel DB locale**, oggi `[]`; le tracce non si toccano.
- `scout:import`, poi cerco «G100», «G-100», «486», «oliena», «ginepro» e un ente gestore.
- In locale molti `ref` sono vuoti o vecchi: il caso esatto di G-100 si vede su dev.

## 5. Chiusura
- Stile, PHPStan e test in locale; poi la dev rivede il diff e fa il primo commit.
- Prova su dev con il branch, senza merge, su sito e web app.
- PR pronta per la review e note dev con i passi del rilascio.
