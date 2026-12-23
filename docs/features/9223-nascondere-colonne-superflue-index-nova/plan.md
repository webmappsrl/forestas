> Ticket: oc:9223
> Stato: seguito senza divergenze

# Piano — colonne delle index di EC Tracce, EC POI, Layer ed Enti

**Spec:** [overview.md](overview.md)

### Task 1: il trait `HasIndexColumns`

`app/Nova/Concerns/HasIndexColumns.php` ridefinisce `indexFields()`: prende le colonne preparate
da Nova, tiene quelle elencate da `indexColumns()` e le mette in quell'ordine ([R7](overview.md#r7)),
più i campi del pivot ([R6](overview.md#r6)). Non usa `fieldsForIndex()`, che farebbe costruire i campi
una volta in più per riga ([R9](overview.md#r9)).

### Task 2: le colonne delle quattro Resource

`indexColumns()` in `EcTrack` ([R1](overview.md#r1)), `EcPoi` ([R2](overview.md#r2)), `Layer`
([R3](overview.md#r3)) ed `Ente` ([R4](overview.md#r4)), senza toccare il package
([R8](overview.md#r8)).

### Task 3: i test

`tests/Feature/Nova/IndexColumnsTest.php` chiama le rotte `nova-api`: colonne e ordine, detail view,
form di creazione e filtro App ([R5](overview.md#r5)), relazioni con il ruolo ([R6](overview.md#r6)), numero di
costruzioni dei campi per riga ([R9](overview.md#r9)).
