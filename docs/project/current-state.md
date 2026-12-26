# Stato corrente

- **Ultimo aggiornamento:** 2026-12-26
- **Milestone:** M1 — Ambiente di sviluppo completata il 2026-12-26, rilasciata come `0.1.0`. Prossima: M2 — CRUD prodotti e categorie (`0.2.0`), da aprire con un grill.
- **Task attivo:** nessuno. [T-006 — nginx e smoke test HTTP](../tasks/completed/T-006-nginx-smoke-test.md) è completato con tutti i criteri verificati.
- **Task proposti:** nessuno.

## Stato delle feature

| Feature | Stato |
| --- | --- |
| Ambiente Docker | Completato (M1, `0.1.0`): `app` PHP-FPM 8.5, nginx, Postgres e Redis in Compose; binding solo loopback `127.0.0.1:8080`; immagini ancorate per digest; smoke test HTTP superato (T-006) |
| Pest, Pint e Larastan | Completato (M1): Pint e Larastan verificati (T-004); Pest su Postgres `app_test` e cache Redis DB `2` con prefisso `test_` (T-005) |
| CRUD prodotti e categorie | Da fare (M2) |
| Filtri e paginazione a cursore | Da fare (M3) |
| Cache Redis | Da fare (M4) |
| Autenticazione | Opzionale, da valutare più avanti (M5) |

## Decisioni

- `compose.env` è l'unica sorgente delle variabili d'ambiente: valori che possono cambiare e segreti lì dentro (documentati da `compose.env.example`), valori fissi e secondari cablati in `compose.yml`. `backend/.env` e `backend/.env.example` sono rimossi in T-004.
- `phpunit.xml` segue la regola di precedenza emersa in T-005: le voci `<env>` non vincono contro le variabili già definite nell'ambiente Compose. Le variabili presenti in Compose sono dichiarate `<server>` (`APP_ENV`, `CACHE_STORE`, `DB_CONNECTION`, `DB_DATABASE`, `REDIS_CACHE_DB`, `SESSION_DRIVER`); `CACHE_PREFIX` resta `<env>` perché Compose non la imposta.
- I test usano Postgres `app_test` e cache Redis DB `2` con prefisso `test_`. Sviluppo: Redis DB `0` (connessione `default`) e DB `1` (cache).
- `SESSION_DRIVER=array` nei test: eccezione cosciente alla regola dei servizi reali. In sviluppo `SESSION_DRIVER=database` è esplicito in `compose.yml` (T-006): lo smoke test dipende da quel driver (tabella `sessions`).
- Warning accettato: ogni test Feature segnala `file_get_contents(/var/www/html/.env)` da phpdotenv (`Reader.php:73`), benigno per design (`@` e file mancante gestito) e conseguenza della scelta di T-004. "Suite passa" = verde con questi warning attesi.
- `RefreshDatabase` è per-file in `tests/Feature/DatabaseTest.php`: `migrate:fresh` una volta per run, poi ogni test in transazione con rollback → pulizia strutturale dei dati temporanei su Postgres.
- Le connessioni di verifica `pgsql_dev` (database `app`) e `cache_dev` (DB `1`) in `config/database.php` servono solo agli assert di isolamento, in sola lettura, con target cablati come fatti fissi dell'infrastruttura.
- phpredis con `OPT_PREFIX`: il pattern di `keys()` è un nome logico e i risultati tornano raw; un nome completo come pattern produce doppio prefisso e `[]` silenzioso. Composizione della chiave: `redisphp-database-` (connessione, da `APP_NAME`) + `test_` (store, test) o `redisphp-cache-` (store, sviluppo).
- tinker eredita l'ambiente Compose: prima di usarlo per simulare i test, verificare l'ambiente in cui gira. L'incidente di T-005 (chiave di test scritta nel DB `1` di sviluppo) è stato un errore d'uso, non un difetto dello strumento; il promemoria resta valido per il lavoro sulla cache di M4.
- Il volume della cache Composer è montato sul default di Composer (`/root/.composer/cache`), decisione A di T-004: nessuna variabile da mantenere allineata al mount, in cambio la verifica della cache passa dall'osservazione del contenuto. Il volume è popolato e in uso: la reinstallazione di `psr/clock` non ha scaricato nulla.
- `APP_NAME=RedisPHP` resta cablata: alimenta i prefissi delle chiavi Redis.
- Larastan gira nel container solo con `--memory-limit` esplicito: il default 128M del php.ini è insufficiente per il processo parallelo (256M basta). Compatibilità con Laravel 13 e PHP 8.5 verificata.
- Le migrazioni del database `app` sono eseguite e l'ambiente è ricostruibile da zero: dopo `down -v` e `up -d`, `composer install` ricostruisce `vendor` e `migrate` ricrea lo schema.
- `APP_KEY` in `compose.env` è stata rigenerata in T-006 con `key:generate --show` in un container temporaneo, sostituendo il residuo del defunto `backend/.env` mai usato (nessuna porta HTTP pubblicata prima di T-006): nessuna sessione o cookie preesistente, impatto zero.
- `APP_URL` resta cablato in `compose.yml` (ripartizione del 25 novembre 2026) e vale `http://127.0.0.1:8080`, la porta pubblicata da nginx solo su loopback.
- Il servizio `app` gira come root e i worker FPM come www-data: i file scritti nel bind mount di `backend/` (log, Blade compilate, cache) arrivano sull'host con quegli UID. Caratteristica accettata nel grill T-006 (scelta (a)): nessuna azione; riesame solo se i permessi diventano un attrito frequente. Lo smoke test di T-006 ha prodotto i primi file www-data.
- Il nome corto `Redis` collide tra la classe dell'estensione phpredis e il facade Laravel: nei test serve l'import del facade (applicato in `DatabaseTest.php`).
- Porta nginx 8080, verificata libera (`ss`, 2026-12-20); scelta per evitare collisioni future con `artisan serve` (8000). Pubblicata solo su `127.0.0.1`: nginx è l'unico servizio con una porta pubblicata e l'intero stack è host-only; `APP_URL`, curl e browser puntano a `http://127.0.0.1:8080` per eliminare l'ambiguità IPv6 di `localhost` contro un binding solo IPv4. Assunzione del grill: l'altro progetto che usa la 8080 su questa macchina non gira mai in contemporanea con questo stack.
- nginx inoltra a FPM via FastCGI su TCP `app:9000` (`php-fpm -tt`: `listen = 9000`, `allowed_clients` illimitato); configurazione completa in `docker/nginx/nginx.conf`, mount `./backend` in sola lettura, serving statico standard Laravel. nginx risolve l'upstream statico solo al proprio avvio: il recreate di `app` del 2026-12-26 non ha rotto il passaggio (200 post-recreate, IP invariato); un recreate futuro che cambi l'IP richiede `docker compose restart nginx` (alternativa da studiare: risoluzione runtime con `resolver`).
- Immagini ancorate per digest in forma `tag@sha256` (`postgres:17`, `redis:8-alpine`, `nginx:stable-alpine`), allargamento di scope autorizzato in T-006: chiude la decisione rimandata sulla riproducibilità. Conseguenza accettata: immutabilità, non stabilità; `docker compose pull` non aggiornerà, ogni aggiornamento è un re-pin manuale.
- Evidenza smoke T-006: `curl -i` (status line + header selezionati) e `curl -s http://127.0.0.1:8080/ | grep -c 'laravel'` > 0 (pattern minuscolo, emendato il 2026-12-26: la welcome di Laravel 13 non renderizza `Laravel` maiuscolo — il titolo deriva da `APP_NAME` e il wordmark è un SVG), più verifica browser registrata come descrizione con data, prevalente sui file statici. Tassonomia errori: 502/504 = nginx↔FPM; `SQLSTATE[08...]` = app↔Postgres; `SQLSTATE[42P01]` = migrazione mancante; altro → `laravel.log`.
- Ogni `GET /` scrive una riga nella tabella `sessions` di `app`: rumore accettato, nessuna pulizia.

## Decisioni aperte

- Contratto API di M2, eventuale ulteriore relazione e task di CRUD: da definire con il grill M2.
- Ordine della cache in M4: cache delle liste dopo i filtri M3 oppure anticipo sulla lista semplice.
- Politica di invalidazione M4: tag o versioning, tenendo conto delle chiavi che includono il cursore.

## Prossimo passo

Aprire il grill M2: contratto API di prodotti e categorie (rotte, risposte JSON, validazione, Form Request, API Resource), eventuale seconda relazione oltre a prodotto-categoria (già decisa many-to-many con pivot minima), e struttura dei task CRUD. Prima di iniziare, leggere [AGENTS.md](../../AGENTS.md), questo file e la sezione M2 di [milestones.md](milestones.md).
