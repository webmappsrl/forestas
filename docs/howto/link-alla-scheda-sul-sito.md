# Mettere in opera il link alla scheda sul sito

Nella app ogni traccia ha fra i «Link utili» la voce «Scheda completa», che apre la sua pagina sul sito
(oc:9240). La voce è scritta nei file JSON delle tracce, non nel database: quelli già pubblicati vanno
riscritti una volta.

**Quando serve**

- **Al primo deploy che introduce la voce**, una volta per ambiente.
- **Dopo un ritorno indietro** a una versione precedente.
- **Quando cambia il dominio del sito.**

Non serve quando si crea o si modifica una traccia in Nova: il suo file si riscrive da solo.

## Prima del deploy

1. **Controlla `FORESTAS_WEBSITE_URL`** nel `.env` del server: solo schema e dominio, senza percorso. In
   produzione è `https://www.sardegnasentieri.it`. Se è vuota la voce non esce, senza nessun errore.
2. **In produzione, controlla che il sito abbia il filtro** che nasconde la voce, previsto in
   `wp-forestas`. **Senza il filtro non si rilascia in produzione**: ogni pagina di
   sentiero mostrerebbe, sotto «Collegamenti», un link a sé stessa. Su dev e UAT il link superfluo è accettato.

## Dopo il deploy

In Nova apri il dettaglio dell'App e lancia l'action **«Update Tracks on AWS»** (la vede solo il super admin).
Accoda un job per traccia, e Horizon riscrive i file: è finita quando la coda `aws` è vuota.

## Controllare

`<BASE>` è l'indirizzo dei file dell'ambiente: `https://wmfe.s3.eu-central-1.amazonaws.com/forestas` in produzione,
`https://forestas.uat.maphub.it/wmfe/forestasuat` su UAT, `https://forestas.dev.maphub.it/wmfe/forestasdev` su dev.

```bash
curl -s <BASE>/tracks/326.json | jq '.properties.related_url'
curl -s <BASE>/tracks/v1/326.json | jq '.properties.related_url'
```

Entrambi rispondono con «Scheda completa» per prima:

```json
{ "Scheda completa": "https://www.sardegnasentieri.it/?wmwp_detail=track&wmwp_id=326" }
```

Poi apri una traccia nella app: la voce è sotto «Link utili», dopo i download e «Apri PDF». La sezione c'è solo se
nell'App è attivo «Show Download Tracks»: spento, la voce è nei file ma nella app non si vede.

Su una traccia appena
creata il link può rispondere 404 finché il sito non rinnova il suo elenco delle tracce, circa due ore.

## Tornare indietro

Dopo il deploy della versione precedente si rilancia l'action: i file già scritti tengono la voce finché non si
riscrivono. Il database non cambia, quindi non c'è altro da ripristinare.

## Se cambia il dominio del sito

Aggiorna `FORESTAS_WEBSITE_URL`, riavvia Horizon, che legge il `.env` solo quando parte, e rilancia l'action.
