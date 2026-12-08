# T-005 — Pest con Postgres e Redis di test

- **Stato:** completato
- **Milestone:** M1 — Ambiente di sviluppo
- **Data di apertura:** 2026-10-31
- **Data di chiusura:** 2026-12-08

## Contesto

Pest è già presente nel progetto Laravel, ma `backend/phpunit.xml` usava SQLite in memoria e la cache `array`. T-003 crea `app_test`; T-004 rende Postgres e Redis raggiungibili dal servizio `app`. Dipende da T-004.

Nota emersa in implementazione: la premessa "configurazione attuale SQLite/array" non è osservabile nel container. Per le variabili già definite nell'ambiente Compose, le voci `<env>` di phpunit.xml non raggiungono l'applicazione, che quindi girava già su pgsql/`app`/Redis. Il RED effettivo è stato quello di precedenza (vedi "Risultati dei controlli" e "Decisioni emerse").

## Obiettivo

Configurare Pest per usare il Postgres reale `app_test` e Redis reale DB `2` con prefisso `test_`, poi verificare con dati temporanei che le letture e scritture funzionino e restino separate dall'ambiente di sviluppo.

## Fuori scope

- Creazione del database `app_test` e avvio dei servizi, coperti da T-003.
- Configurazione del servizio Compose `app`, coperta da T-004.
- Test di funzionalità di prodotti/categorie o endpoint API non ancora implementati.
- Test con servizi simulati al posto di Postgres e Redis reali.
- Verifica dello schema del database `app`: `RefreshDatabase` migra solo `app_test`, mentre lo schema di sviluppo è coperto da T-004.

## File modificabili

- `backend/phpunit.xml`
- `backend/tests/Pest.php` e `backend/tests/Feature/**`
- Eventuale configurazione test strettamente necessaria in `backend/config/**`, da motivare.

## File non modificabili

- File Compose, Dockerfile, script Postgres e configurazione nginx, salvo correzione direttamente necessaria e registrata.
- `backend/app/**` e codice di prodotto, fuori scope per un test di infrastruttura.
- `.env` locale e credenziali.

## Requisiti

- Mantenere Pest come framework e verificare che il comando funzioni dentro `app`.
- Configurare `DB_CONNECTION=pgsql`, `DB_HOST=postgres`, `DB_DATABASE=app_test`, `CACHE_STORE=redis`, `REDIS_CACHE_DB=2` e `CACHE_PREFIX=test_`.
- Prima della configurazione, scrivere il test di raggiungibilità e osservare un RED dovuto alla configurazione attuale SQLite/array o all'assenza della connessione prevista; registrare il motivo preciso dell'errore.
- Portare il test a GREEN eseguendo una scrittura e una lettura Postgres con dati temporanei e una scrittura/lettura tramite la cache Laravel su Redis reale. Usare la cache Laravel per verificare anche il prefisso `test_`.
- Tenere separati il caso Postgres e il caso cache Redis: un test per comportamento, Arrange/Act/Assert e un solo Act per test.
- Dimostrare che il test usa `app_test` e Redis DB `2` con prefisso `test_`, senza scrivere sul database `app` o sui Redis DB `0` e `1` dello sviluppo.
- Pulire o isolare i dati temporanei perché esecuzioni successive non interferiscano.

## Strategia di test

RED/GREEN con test d'integrazione separati per Postgres e cache Redis, un Act ciascuno e vere operazioni di scrittura/lettura; per Redis si usa la cache Laravel così viene applicato `CACHE_PREFIX`. Riformulazione emersa: il RED osservato prima della configurazione è quello di precedenza Compose/phpunit (il test puntava all'ambiente di sviluppo), non quello SQLite/array previsto dalla stesura del task, perché nel container la configurazione "attuale" era già quella di Compose.

## Comandi da eseguire

Tutti i comandi `docker compose` usano `--env-file compose.env`.

- `git status --short`
- `git diff --stat`
- `git diff --check`
- `docker compose --env-file compose.env exec app composer show pestphp/pest`
- `docker compose --env-file compose.env exec app vendor/bin/pest`
- `docker compose --env-file compose.env exec redis redis-cli -n 2 keys '*'` (nomi raw delle chiavi di test)
- `docker compose --env-file compose.env exec redis redis-cli -n 1 keys '*'` (isolamento: DB di sviluppo)
- `docker compose --env-file compose.env exec postgres psql -U <utente> -d app -c '\dt'` e con `-d app_test` (schema dei due database)
- `docker compose --env-file compose.env exec app vendor/bin/pint --test`
- `docker compose --env-file compose.env exec app vendor/bin/phpstan analyse --memory-limit=1G`

## Criteri di accettazione

- [x] RED osservato prima della configurazione, con causa riformulata: il RED reale è "il test puntava all'ambiente di sviluppo" (expected `app_test`, actual `app`; expected `2`, actual `1`), causato dal canale `<env>` che non raggiunge l'app. Un RED da SQLite/array non è osservabile nel container: la premessa era scritta per un'app non containerizzata.
- [x] Il test passa usando Postgres `app_test` e Redis DB `2` con prefisso `test_`.
- [x] Vere operazioni di scrittura e lettura su Postgres (factory + rilettura) e sulla cache Laravel (`Cache::put`/`get`), con dati temporanei.
- [x] Nessun test usa `backend/.env` per puntare al database `app` o al Redis DB `1`: le scritture avvengono su `app_test`/DB `2`; `pgsql_dev`, `cache_dev` e `default` servono solo agli assert di assenza (sola lettura).
- [x] La suite Pest completa passa dentro il container: verde con i warning attesi del bootstrap phpdotenv (condizione accettata, vedi Decisioni emerse).

## Rischi e assunzioni

- `app_test` deve esistere già; l'inizializzazione del volume Postgres è one-shot e T-003 documenta il caso volume preesistente.
- Redis non offre rollback transazionale equivalente a `RefreshDatabase`; le chiavi di prova sono isolate e pulite (`afterEach` + TTL).
- Un test che legge solo i valori di configurazione senza eseguire operazioni reali non dimostra la raggiungibilità dei servizi (i due smoke di configurazione restano in suite come scelta esplicita, non come prova di raggiungibilità).
- Le voci `<env>` di phpunit.xml non raggiungono l'app per le variabili già definite nell'ambiente Compose: la regola è "variabile presente in Compose → `<server>` in phpunit.xml".
- tinker eredita l'ambiente Compose: simulare i test in tinker scrive sui database di sviluppo (episodio registrato nei Risultati).
- Su connessioni prefissate il pattern di `keys()` è un nome logico: un nome completo (grezzo) viene prefissato due volte e non matcha mai, producendo `[]` silenzioso. Tre episodi documentati in sessione.
- `RefreshDatabase` va armato solo dopo aver dimostrato su quale database punta il processo di test: nella prima run il trait era globale e l'ambiente risolveva `app`, quindi il setup ha eseguito `migrate:fresh` sul database di sviluppo (tabelle vuote, nessun dato perso).
- Il warning phpdotenv (.env assente) scala con ogni test Feature: un warning futuro non atteso va distinto da questi.

## Verifica manuale

Eseguita in sessione: `redis-cli` nel container `redis` (DB `1` e DB `2`), ispezione dello schema di `app` e `app_test` via psql, esperimenti in tinker sul comportamento di `keys()` con `OPT_PREFIX` attivo.

## Decisioni emerse

1. Il RED registrato per il criterio 1 è quello di precedenza: run con expected `app_test`/DB `2` e actual `app`/DB `1`. La narrazione "SQLite/array attuali" è stata corretta sul verbale.
2. Meccanismo `<env>` vs `<server>`: le voci `<env>` non vincono contro le variabili già presenti nell'ambiente del processo (Compose); le voci `<server>` scrivono dove l'applicazione legge per primo. Regola operativa: ogni variabile presente in Compose va dichiarata `<server>` in phpunit.xml; le assenti possono restare `<env>`. L'attributo `force` esiste nel `namedValueType` di phpunit.xsd (verificato sul sorgente).
3. Convertite a `<server>`: `APP_ENV`, `CACHE_STORE`, `REDIS_CACHE_DB`, `DB_DATABASE`, `DB_CONNECTION`, `SESSION_DRIVER`. `CACHE_PREFIX` resta `<env>` perché Compose non la imposta.
4. `SESSION_DRIVER=array` nei test: eccezione cosciente alla regola dei servizi reali (la sessione non è oggetto del task).
5. Warning phpdotenv accettato e documentato: `file_get_contents(/var/www/html/.env)` da `vendor/vlucas/phpdotenv/src/Store/File/Reader.php:73`. Benigno per design (`@` a riga 73, file mancante gestito) e l'assenza del file è una scelta di T-004. PHPUnit segnala anche i warning soppressi con `@`; artisan resta pulito. "Suite passa" significa: verde con questi warning attesi.
6. `RefreshDatabase` applicato per file in `DatabaseTest.php` (`uses()`), non globale: `migrate:fresh` una volta per run, poi ogni test in transazione con rollback → pulizia strutturale dei dati temporanei su Postgres.
7. Pulizia lato Redis: `afterEach` con `Cache::forget` (gira anche a test fallito) più TTL 60 secondi come cintura di sicurezza.
8. Connessioni di verifica in `config/database.php`: `pgsql_dev` (database `app`) e `cache_dev` (DB `1`), target cablati come fatti fissi dell'infrastruttura; abbandonata l'idea delle variabili esclusive di phpunit.
9. Composizione della chiave: prefisso di connessione (`redisphp-database-`, da `APP_NAME`) + prefisso di store (`test_` in test, `redisphp-cache-` in sviluppo). Con phpredis e `OPT_PREFIX`: pattern logico in ingresso, risultati raw da `keys()`. Un pattern con il nome completo produce doppio prefisso e `[]` silenzioso.
10. Assert di assenza con predicato esatto (il nome logico della chiave su ciascuna connessione), non emptiness con wildcard: un wildcard matcha anche dati estranei (lezione del residuo di sviluppo).
11. Bug "refer" (`SQLSTATE[08006] missing "=" after "refer"` su `pgsql_dev`): errore di copia-incolla nel blocco di connessione; risolto riscrivendo il blocco sul modello della connessione `pgsql` dello skeleton.
12. I due smoke di configurazione restano in suite per scelta esplicita dello sviluppatore, con nomi a comportamento.

## File modificati

- `backend/phpunit.xml` — voci `<server>` per `APP_ENV`, `CACHE_STORE`, `REDIS_CACHE_DB`, `DB_DATABASE`, `DB_CONNECTION`, `SESSION_DRIVER`; `<env>` per `CACHE_PREFIX`; rimossi `DB_URL` e i residui sperimentali.
- `backend/tests/Feature/DatabaseTest.php` — nuovo: due smoke di configurazione, il test Postgres (factory, rilettura, assenza su `pgsql_dev`) e il test cache (round-trip, chiave raw con prefisso, assenza su `cache_dev` e `default`).
- `backend/config/database.php` — connessioni `pgsql_dev` e `cache_dev` per gli assert di isolamento.

## Risultati dei controlli

Tutti i comandi sono stati eseguiti dallo sviluppatore nel container; l'agente non ne ha lanciato alcuno (regola di sola lettura).

1. **RED** — `vendor/bin/pest` con phpunit.xml su `<env>`: FAILED "expected 'app_test', actual 'app'" e "asserting that 1 is identical to 2" ("2 failed, 1 warning, 1 passed, 4 assertions"). Causa: le voci `<env>` non raggiungono l'app, l'ambiente Compose vince.
2. **Schema phpunit** — grep su `vendor/phpunit/phpunit/phpunit.xsd`: `namedValueType` con `name`, `value`, `verbatim`, `force` condiviso da `env` e `server`.
3. **Run con `<server>`** — nessun FAILED; asserzioni verdi sotto i warning phpdotenv ("3 warnings, 1 passed").
4. **Esperimenti tinker** — `keys()` restituisce nomi raw con pattern logico in ingresso. Discriminante del doppio prefisso: `keys('test_prova')` → match; `keys('redisphp-database-test_prova')` → `[]`.
5. **Incidente tinker** — `redis-cli -n 1 keys '*'` → `redisphp-database-test_prova` nel DB `1` di sviluppo: la simulazione in tinker aveva scritto nel DB di sviluppo perché tinker eredita Compose. Chiave ripulita a mano.
6. **Schema dei database** — via psql: `app_test` senza relazioni prima del trait; `app` con tabelle del batch 1 (ricostruite dalla run con il trait armato e ambiente su `app`); dopo la run con il trait per-file, `app_test` con lo schema delle migrazioni.
7. **Bug "refer"** — `SQLSTATE[08006] [7] missing "=" after "refer"` su `pgsql_dev`: copia-incolla errato nel blocco di connessione; corretto riscrivendo il blocco dallo skeleton.
8. **GREEN finale** — `vendor/bin/pest`: "5 warnings, 1 passed (11 assertions)", ~0,8s. Warning attesi (phpdotenv su `.env` assente). Isolamento con predicato esatto: `app` (exists sull'email), DB `1` (`cache_dev`), DB `0` (`default`).
9. **Pint (fix)** — `vendor/bin/pint`: 28 file, 1 style issue corretto in `DatabaseTest.php` (single_quote, concat_space, single_space_around_construct); pest rieseguito dopo il fix: verde.
10. **Larastan** — `phpstan analyse --memory-limit=1G`: 20/20, "No errors". Nota: eseguito una volta senza `--env-file compose.env` (WARN di variabili non impostate, nessun effetto sull'analisi statica); la forma canonica resta con `--env-file`.
11. **Pint (gate di chiusura)** — `vendor/bin/pint --test`: PASS, 28 file, nessuna violazione residua.

Non eseguito:

- Esperimento di falsificazione dell'assert di assenza (iniezione della chiave di test nel DB `1`) — facoltativo: dimostrherebbe operativamente che l'assert rileva una fuga reale. Gli assert correnti usano il pattern logico esatto e possono fallire per costruzione.

## Problemi residui

- Il warning phpdotenv scala con ogni test Feature: condizione accettata; un warning nuovo va riconosciuto come tale.
- Scostamento dal ciclo di vita: il task è stato implementato mentre il file era in `proposed/`, senza istruzione di spostamento in `active/`.
- L'esperimento di falsificazione resta facoltativo e non eseguito.

## Riepilogo finale

L'ambiente di test punta ai servizi reali: Postgres `app_test` e cache Redis su DB `2` con prefisso `test_`, configurati via `<server>` in phpunit.xml secondo la regola di precedenza emersa. Il ciclo RED/GREEN è documentato con il RED riformulato (test contro l'ambiente di sviluppo per colpa del canale `<env>`) e il GREEN finale con undici asserzioni. Isolamento dimostrato con predicati esatti su `app`, DB `1` e DB `0` tramite le connessioni di verifica `pgsql_dev` e `cache_dev`. Pulizia: transazione per test su Postgres, `afterEach` + TTL su Redis. Warning del bootstrap accettato e documentato. Pint (`--test`: PASS) e Larastan senza errori. Resta facoltativa la falsificazione pratica dell'assert di assenza.
