> Ticket: oc:9129
> Stato: approvata il 2026-12-11

# Segnalazioni nel wm-package (da Sardegna Sentieri) — parte di forestas

## Cosa cambia

Forestas monta la versione del wm-package con le segnalazioni, ne pubblica la migrazione e ha il
token con cui il sito WordPress potrà inviarle. Il funzionamento è
descritto nell'overview del package:
`wm-package/docs/features/9129-segnalazioni-nel-wm-package-da-sardegna-sentieri/overview.md`.

## Perché

Il Drupal di Sardegna Sentieri, su Acquia, verrà spento, e con lui il webform delle segnalazioni.
La funzionalità va nel package (decisione dello scrum del 2026-12-11), ma è forestas il primo
shard che la usa: il sito WordPress di Garofalo deve trovare l'App configurata e un token con cui
chiamare l'API.

## Punto di partenza

- Forestas non ha nulla sulle segnalazioni. `docs/features/8932-…/overview.md` le aveva lasciate
  fuori dall'import da Drupal («in prima istanza su WordPress», 29/10): la decisione di oggi la
  supera per la funzionalità, non per i dati.
- Il sito WordPress chiama già lo shard con un token di server (`WP_API_TOKEN`,
  `VerifyWpApiToken`, oc:8965).
- Il webform `segnalazione` del Drupal ha questi campi, tutti facoltativi: sentiero, comune o zona
  di provenienza, nome o nickname, email, testo della segnalazione, file multipli.

## Requisiti

- <a id="r1"></a>**R1** — Forestas punta alla versione del wm-package con le segnalazioni e ha la
  loro migrazione pubblicata; il gate `publish-missing-migrations` della CI passa.
- <a id="r2"></a>**R2** — Il token di client server delle segnalazioni ha lo stesso valore di
  `WP_API_TOKEN`: il sito WordPress ha un solo segreto. La variabile è in `.env-example` e
  `.env-deploy` ed è documentata insieme agli altri valori che il sito usa.
- <a id="r3"></a>**R3** — Sul collaudo il reset notturno azzera le segnalazioni, come gli avvisi:
  la tabella si svuota insieme a `ec_tracks`, e prima si cancellano gli allegati delle
  segnalazioni, così nessuna segnalazione nuova eredita i file di una vecchia con lo stesso id.

## Rischi

- **Ordine dei merge**: la parte del package va mergiata prima, poi forestas aggiorna il puntatore
  e pubblica la migrazione nello stesso lavoro (regola del `CLAUDE.md` del package). Il bump
  porta in forestas anche il lavoro di altri ticket già in `develop` del package.
- **Token dimenticato o non ricaricato**: senza la variabile sul server, o senza un nuovo
  `php artisan optimize` dopo averla impostata o ruotata, il form di WordPress riceve 401/403 e lo
  shard non lo segnala.
- **Condizioni del passaggio da Drupal**, da decidere con chi coordina lo spegnimento di Acquia:
  le segnalazioni vere vanno solo su un server con `SARDEGNASENTIERI_DAILY_RESET` spento, perché
  il reset le cancella ([R3](#r3)); Acquia si spegne dopo l'ultimo import delle segnalazioni
  storiche, altrimenti quelle arrivate fra l'ultimo dump e lo spegnimento si perdono.
- **Dati personali**: il testo privacy del webform Drupal dice che nessun dato resterà sui sistemi
  di Forestas, mentre ora email, nomi e allegati restano su un server Webmapp, con gli allegati nel
  bucket pubblico come le foto degli UGC. Da portare a Bonfanti.

## Out of scope

- La configurazione dell'App di Sardegna Sentieri (segnalazioni accese e schema con i campi del
  webform Drupal): la fa il team a mano, dopo che il lavoro è arrivato in `main`.
- La parte WordPress (form, CAPTCHA, chiamata all'API), le recensioni e l'import delle 81
  segnalazioni storiche: vedi l'overview del package.

## Moduli toccati

Previsti:

- puntatore del submodule `wm-package`;
- migrazione pubblicata in `database/migrations/`;
- `.env-example`, `.env-deploy` e documentazione del token;
- `ImportSardegnaSentieriCommand::resetData()` per gli allegati delle segnalazioni.
