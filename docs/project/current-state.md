# Stato corrente

- **Ultimo aggiornamento:** 2026-11-29
- **Milestone in corso:** M1 — Ambiente di sviluppo (`0.1.0`)
- **Task attivo:** nessuno. [T-004](../tasks/completed/T-004-compose-app.md) è completato.
- **Task proposti:** [T-005](../tasks/proposed/T-005-pest-postgres-redis-test.md), [T-006](../tasks/proposed/T-006-nginx-smoke-test.md)

## Stato delle feature

| Feature | Stato |
| --- | --- |
| Ambiente Docker | Postgres, Redis e servizio `app` in Compose (T-004 completato); nginx da fare (T-006) |
| Pest, Pint e Larastan | Pint e Larastan verificati nel container (T-004); Pest da configurare (T-005) |
| CRUD prodotti e categorie | Da fare |
| Filtri e paginazione a cursore | Da fare |
| Cache Redis | Da fare |
| Autenticazione | Opzionale, da valutare più avanti |

## Decisioni

- `compose.env` è l'unica sorgente delle variabili d'ambiente: valori che possono cambiare e segreti lì dentro (documentati da `compose.env.example`), valori fissi e secondari cablati in `compose.yml`. `backend/.env` e `backend/.env.example` sono rimossi in T-004.
- Redis è diviso: sviluppo usa `REDIS_DB=0` (connessione `default`) e `REDIS_CACHE_DB=1` (cache). In sviluppo `CACHE_STORE=redis`. I test useranno `REDIS_CACHE_DB=2` e `CACHE_PREFIX=test_` (T-005).
- `REDIS_CLIENT`, `LOG_CHANNEL` e `SESSION_DRIVER` non vengono dichiarate: i default di `backend/config/**` coincidono col comportamento atteso. `SESSION_DRIVER=database` richiede la tabella `sessions`, presente dopo le migrazioni di T-004.
- Il volume della cache Composer è montato sul default di Composer (`/root/.composer/cache`), decisione A di T-004: nessuna variabile da mantenere allineata al mount, in cambio la verifica della cache passa dall'osservazione del contenuto. Il volume è popolato e in uso: la reinstallazione di `psr/clock` non ha scaricato nulla.
- `APP_NAME=RedisPHP` resta cablata: con `REDIS_PREFIX` e `CACHE_PREFIX` assenti alimenta i prefissi delle chiavi Redis (`redisphp-database-` per la connessione, `redisphp-cache-` per lo store), confermati in campo da `SCAN` sul DB `1`.
- Larastan gira nel container solo con `--memory-limit` esplicito: il default 128M del php.ini è insufficiente per il processo parallelo (256M basta). Compatibilità con Laravel 13 e PHP 8.5 verificata.
- Le migrazioni del database `app` sono eseguite e l'ambiente è ricostruibile da zero: dopo `down -v` e `up -d`, `composer install` ricostruisce `vendor` e `migrate` ricrea lo schema.
- `APP_KEY` resta vuota e viene generata in T-006 con `key:generate --show`; `APP_URL` resta provvisorio a `http://localhost:8000` fino a T-006.
- Il servizio `app` gira come root: i file scritti dal container in `backend/` risultano di root sull'host.
- Il nome corto `Redis` collide tra la classe dell'estensione phpredis e il facade Laravel: nei test di T-005 servirà l'import del facade.

## Decisioni aperte

- Riproducibilità delle immagini `postgres:17` e `redis:8-alpine`: tag con versione minore o digest, scelta rimandata.
- Contratto API di M2, eventuale ulteriore relazione e task di CRUD: da definire con un grill dopo M1.
- Ordine della cache in M4: cache delle liste dopo i filtri M3 oppure anticipo sulla lista semplice.
- Politica di invalidazione M4: tag o versioning, tenendo conto delle chiavi che includono il cursore.
- Porta pubblicata da nginx e valore definitivo di `APP_URL`: da decidere in T-006, che sostituisce il provvisorio `http://localhost:8000`.

## Prossimo passo

Spostare T-005 da `proposed/` ad `active/` su istruzione dello sviluppatore: Pest con connessioni reali a `app_test`, Redis DB `2` e prefisso `test_`, senza toccare il database `app` né i DB Redis `0` e `1`.
