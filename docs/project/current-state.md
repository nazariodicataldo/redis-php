# Stato corrente

- **Ultimo aggiornamento:** 2026-12-08
- **Milestone in corso:** M1 — Ambiente di sviluppo (`0.1.0`)
- **Task attivo:** nessuno. [T-005](../tasks/completed/T-005-pest-postgres-redis-test.md) è completato.
- **Task proposti:** [T-006](../tasks/proposed/T-006-nginx-smoke-test.md)

## Stato delle feature

| Feature | Stato |
| --- | --- |
| Ambiente Docker | Postgres, Redis e servizio `app` in Compose (T-004 completato); nginx da fare (T-006) |
| Pest, Pint e Larastan | Pint e Larastan verificati (T-004); Pest configurato su Postgres `app_test` e cache Redis DB `2` con prefisso `test_` (T-005 completato) |
| CRUD prodotti e categorie | Da fare |
| Filtri e paginazione a cursore | Da fare |
| Cache Redis | Da fare |
| Autenticazione | Opzionale, da valutare più avanti |

## Decisioni

- `compose.env` è l'unica sorgente delle variabili d'ambiente: valori che possono cambiare e segreti lì dentro (documentati da `compose.env.example`), valori fissi e secondari cablati in `compose.yml`. `backend/.env` e `backend/.env.example` sono rimossi in T-004.
- `phpunit.xml` segue la regola di precedenza emersa in T-005: le voci `<env>` non vincono contro le variabili già definite nell'ambiente Compose. Le variabili presenti in Compose sono dichiarate `<server>` (`APP_ENV`, `CACHE_STORE`, `DB_CONNECTION`, `DB_DATABASE`, `REDIS_CACHE_DB`, `SESSION_DRIVER`); `CACHE_PREFIX` resta `<env>` perché Compose non la imposta.
- I test usano Postgres `app_test` e cache Redis DB `2` con prefisso `test_`. Sviluppo: Redis DB `0` (connessione `default`) e DB `1` (cache).
- `SESSION_DRIVER=array` nei test: eccezione cosciente alla regola dei servizi reali; in sviluppo resta il default `database` (tabella `sessions` presente dopo le migrazioni).
- Warning accettato: ogni test Feature segnala `file_get_contents(/var/www/html/.env)` da phpdotenv (`Reader.php:73`), benigno per design (`@` e file mancante gestito) e conseguenza della scelta di T-004. "Suite passa" = verde con questi warning attesi.
- `RefreshDatabase` è per-file in `tests/Feature/DatabaseTest.php`: `migrate:fresh` una volta per run, poi ogni test in transazione con rollback → pulizia strutturale dei dati temporanei su Postgres.
- Le connessioni di verifica `pgsql_dev` (database `app`) e `cache_dev` (DB `1`) in `config/database.php` servono solo agli assert di isolamento, in sola lettura, con target cablati come fatti fissi dell'infrastruttura.
- phpredis con `OPT_PREFIX`: il pattern di `keys()` è un nome logico e i risultati tornano raw; un nome completo come pattern produce doppio prefisso e `[]` silenzioso. Composizione della chiave: `redisphp-database-` (connessione, da `APP_NAME`) + `test_` (store, test) o `redisphp-cache-` (store, sviluppo).
- tinker eredita l'ambiente Compose: non è affidabile per simulare i test (in T-005 ha scritto la chiave di test nel DB `1` di sviluppo).
- Il volume della cache Composer è montato sul default di Composer (`/root/.composer/cache`), decisione A di T-004: nessuna variabile da mantenere allineata al mount, in cambio la verifica della cache passa dall'osservazione del contenuto. Il volume è popolato e in uso: la reinstallazione di `psr/clock` non ha scaricato nulla.
- `APP_NAME=RedisPHP` resta cablata: alimenta i prefissi delle chiavi Redis.
- Larastan gira nel container solo con `--memory-limit` esplicito: il default 128M del php.ini è insufficiente per il processo parallelo (256M basta). Compatibilità con Laravel 13 e PHP 8.5 verificata.
- Le migrazioni del database `app` sono eseguite e l'ambiente è ricostruibile da zero: dopo `down -v` e `up -d`, `composer install` ricostruisce `vendor` e `migrate` ricrea lo schema.
- `APP_KEY` resta vuota e viene generata in T-006 con `key:generate --show`; `APP_URL` resta provvisorio a `http://localhost:8000` fino a T-006.
- Il servizio `app` gira come root: i file scritti dal container in `backend/` risultano di root sull'host.
- Il nome corto `Redis` collide tra la classe dell'estensione phpredis e il facade Laravel: nei test serve l'import del facade (applicato in `DatabaseTest.php`).

## Decisioni aperte

- Riproducibilità delle immagini `postgres:17` e `redis:8-alpine`: tag con versione minore o digest, scelta rimandata.
- Contratto API di M2, eventuale ulteriore relazione e task di CRUD: da definire con un grill dopo M1.
- Ordine della cache in M4: cache delle liste dopo i filtri M3 oppure anticipo sulla lista semplice.
- Politica di invalidazione M4: tag o versioning, tenendo conto delle chiavi che includono il cursore.
- Porta pubblicata da nginx e valore definitivo di `APP_URL`: da decidere in T-006, che sostituisce il provvisorio `http://localhost:8000`.

## Prossimo passo

Spostare T-006 da `proposed/` ad `active/` su istruzione dello sviluppatore: nginx con inoltro a PHP-FPM, smoke test HTTP su `GET /`, valorizzazione di `APP_URL` e generazione di `APP_KEY` in `compose.env`. È l'ultimo task di M1: alla sua chiusura la milestone passa a `0.1.0`.
