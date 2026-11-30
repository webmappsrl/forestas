> Ticket: oc:9062
> Stato: seguito, con 1 divergenza annotata in notes.md

# Annullamento dell'istanza dal canale SUS — piano di Forestas

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** esporre la chiamata di annullamento sul canale SUS, seguire la rinomina della motivazione
di chiusura nella rotta di collaudo, raccontare entrambe le cose nella pagina delle API, e allineare
i database che la tabella ce l'hanno già.

**Architecture:** la rotta punta direttamente al controller del package, come le altre cinque, e
entra nello stesso gruppo con `auth:api`, `LogSusRequest`, il ruolo `Sus` e `throttle:30,1`.
Nessuna sottoclasse nello shard.

**Tech Stack:** Laravel 12, PostgreSQL + PostGIS, Scramble, Pest.

**Spec:** [overview.md](overview.md) — e, per il comportamento,
[quella del package](../../../wm-package/docs/features/9062-annullamento-dell-istanza-dal-canale-sus/overview.md).

## Global Constraints

- I task di questo piano presuppongono il package già aggiornato: si eseguono dopo i suoi.
- Nessun commit durante l'esecuzione: i blocchi «Commit» sono istruzioni per il developer.
- La suite dello shard si lancia **solo dopo** aver verificato l'isolamento del database, secondo
  [.claude/rules/test.md](../../../.claude/rules/test.md): `.env.testing` presente e puntato a
  `forestas_testing`, e quel database esistente. Se l'isolamento non è verificabile, non si lancia.
- Branch: un branch del ticket aperto da `feature/sus-2026-seconda-revisione`, PR verso quel branch.

## Review Focus

1. **Il client senza ruolo `Sus`** sulla rotta nuova — deve ricevere lo stesso diniego delle altre
   cinque, non un `404` del router. Test in Task 2.
2. **La rotta nuova dentro il limite di frequenza** — se finisse fuori dal gruppo `throttle:30,1`
   nessun test la coglierebbe. Test in Task 2.
3. **La rotta di collaudo con il nome vecchio del campo** — chi manda ancora `rejection_reason`
   deve ricevere `422`, non un rigetto con motivazione vuota. Test in Task 3.
4. **La documentazione che non nomina lo stato nuovo** — la pagina si genera comunque, e il buco si
   vede solo leggendo. Test in Task 4.
5. **Il database non allineato** — nessun test lo vede, per costruzione: è il Task 1, e la verifica
   è una query.

---

### Task 1: Allineare i database che hanno già la tabella

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-allineare-i-database-che-hanno-già-la-tabella)

Non realizza un requisito: rende eseguibile tutto il resto. Senza, sui database esistenti
l'annullamento è rifiutato dal `CHECK` e ogni scrittura della motivazione fallisce — compreso il
rigetto, che oggi funziona.

**Files:** nessuno. È un'operazione sui database.

- [ ] **Step 1: verificare lo stato di partenza del database locale**

Run:
```bash
docker exec postgres-forestas psql -U forestas -d forestas \
  -c "\d trail_applications" | grep -E "rejection_reason|closure_reason"
```
Expected: `rejection_reason` — cioè il database non è ancora allineato.

- [ ] **Step 2: eseguire l'allineamento in locale**

```sql
ALTER TABLE trail_applications RENAME COLUMN rejection_reason TO closure_reason;
ALTER TABLE trail_applications DROP CONSTRAINT trail_applications_status_check;
ALTER TABLE trail_applications ADD CONSTRAINT trail_applications_status_check
  CHECK (status IN ('under_compilation','under_review','rejected','approved','cancelled'));
```

- [ ] **Step 3: verificare l'esito**

Run:
```bash
docker exec postgres-forestas psql -U forestas -d forestas \
  -c "SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname='trail_applications_status_check';"
```
Expected: il `CHECK` elenca cinque valori, `cancelled` compreso.

- [ ] **Step 4: segnalare il passo per dev.forestas e UAT**

Lo stesso statement va eseguito a mano su entrambi: lo stub non li tocca
(`Schema::hasTable` esce subito) e il gate `publish-missing-migrations` non lo segnala. Va scritto
dove il team lo trova al momento dell'aggiornamento, non solo qui.

---

### Task 2: La rotta dell'annullamento

Realizza [R1](overview.md#r1).

**Files:**
- Modify: `routes/sus.php` (l'`use` del controller, la rotta dentro il gruppo `throttle:30,1`, il commento del conto)
- Test: `tests/Feature/Sus/SusApplicationRoutesTest.php`

**Interfaces:**
- Consumes: `Wm\WmPackage\Http\Controllers\Api\TrailRegistry\CancelApplicationController` dal package.
- Produces: la rotta `applications.cancel`.

- [ ] **Step 1: scrivere i test che falliscono**

```php
it('exposes the cancel route to the sus client', function () { /* rotta esistente, 200 su domanda in compilazione */ });
it('denies the cancel route to a user without the Sus role', function () { /* stesso diniego delle altre cinque */ });
it('keeps the cancel route inside the shared rate limit', function () { /* il gruppo di middleware della rotta contiene throttle:30,1 */ });
```

- [ ] **Step 2: verificare che falliscano**

Run: `vendor/bin/pest tests/Feature/Sus/SusApplicationRoutesTest.php`
Expected: FAIL — la rotta non esiste.

- [ ] **Step 3: aggiungere la rotta**

```php
Route::post('/trail-applications/{application}/cancel', CancelApplicationController::class)
    ->name('applications.cancel');
```

Dentro il gruppo `throttle:30,1`, accanto alla conferma. Nel commento che spiega il conto, dire che
l'annullamento non alza il caso peggiore perché una domanda o si conferma o si annulla, mai
entrambe.

- [ ] **Step 4: verificare che passino**

Run: `vendor/bin/pest tests/Feature/Sus`
Expected: PASS.

- [ ] **Step 5: Commit**

```
feat(oc:9062): la rotta di annullamento sul canale SUS
```

---

### Task 3: La rotta di collaudo segue la rinomina

Realizza [R2](overview.md#r2).

**Files:**
- Modify: `app/Http/Controllers/Api/Sus/SusTestDecisionController.php` (validazione, variabile, chiave della risposta)
- Test: `tests/Feature/Sus/SusTestDecisionTest.php`

**Interfaces:**
- Consumes: Task 1 del package (`closure_reason`).
- Produces: il campo `closure_reason` in ingresso e in uscita sulla rotta di collaudo del rigetto.

- [ ] **Step 1: scrivere i test che falliscono**

```php
it('rejects a test application with closure_reason', function () { /* 200, la motivazione finisce sulla domanda */ });
it('refuses the old field name', function () { /* rejection_reason: 422, closure_reason mancante */ });
```

- [ ] **Step 2: verificare che falliscano**

Run: `vendor/bin/pest tests/Feature/Sus/SusTestDecisionTest.php`
Expected: FAIL.

- [ ] **Step 3: rinominare il campo in entrambe le direzioni**

La regola diventa `'closure_reason' => ['required', 'string', 'max:2000']` — resta obbligatoria,
come oggi — e la chiave della risposta segue. Il valore passato a `reject()` non cambia.

- [ ] **Step 4: verificare che passino**

Run: `vendor/bin/pest tests/Feature/Sus`
Expected: PASS.

- [ ] **Step 5: Commit**

```
feat(oc:9062): la rotta di collaudo della decisione usa closure_reason
```

---

### Task 4: La pagina delle API

Realizza [R3](overview.md#r3) e [R4](overview.md#r4).

**Files:**
- Modify: `config/scramble.php` (righe 119-168, la prosa del canale e la tabella dei passi; riga 305, la decisione)
- Test: `tests/Feature/Sus/SusApiDocumentationTest.php`

**Interfaces:**
- Consumes: Task 2, Task 3, e il docblock del controller nuovo scritto nel package.
- Produces: niente di nuovo.

- [ ] **Step 1: scrivere i test che falliscono**

Che la documentazione generata contenga la rotta di annullamento, il valore `cancelled` fra gli
stati e il nome `closure_reason`; e che `rejection_reason` non compaia più.

- [ ] **Step 2: verificare che falliscano**

Run: `vendor/bin/pest tests/Feature/Sus/SusApiDocumentationTest.php`
Expected: FAIL.

- [ ] **Step 3: scrivere la prosa**

Nella descrizione del canale: l'annullamento come esito possibile della compilazione, accanto alla
conferma; che da `cancelled` non si torna indietro; che il riferimento della pratica resta legato
alla domanda annullata, quindi una creazione con lo stesso riferimento continua a rispondere `422`.

Il cambio di nome va detto in modo che chi integra non possa non vederlo: che il campo della
motivazione si chiama ora `closure_reason`, che vale sia per il rigetto deciso da Forestas sia per
l'annullamento deciso dal canale, e che **nella rotta di collaudo della decisione il nome cambia
anche in ingresso** — chi manda ancora il nome vecchio riceve un `422`. Senza numeri di ticket: la
motivazione si scrive per esteso.

- [ ] **Step 4: verificare che passino**

Run: `vendor/bin/pest tests/Feature/Sus`
Expected: PASS.

- [ ] **Step 5: Commit**

```
feat(oc:9062): la pagina delle API racconta l'annullamento e il campo rinominato
```

---

### Task 5: Verifica finale dello shard

- [ ] **Step 1: la suite del canale**

Run: `vendor/bin/pest tests/Feature/Sus`
Expected: PASS. Prima di lanciarla, l'isolamento del database va verificato come dice
[.claude/rules/test.md](../../../.claude/rules/test.md).

- [ ] **Step 2: PHPStan**

Run: `vendor/bin/phpstan analyse`
Expected: nessun errore nuovo rispetto alla baseline — è lo stesso controllo che gira in CI.

- [ ] **Step 3: formattazione, solo sui file toccati**

Run: `vendor/bin/pint <i file di questo lavoro>`
Expected: nessuna modifica fuori dai file della feature.
