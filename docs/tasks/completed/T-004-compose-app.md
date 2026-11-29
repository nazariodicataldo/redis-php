# T-004 — Servizio app in Compose

- **Stato:** completato
- **Milestone:** M1 — Ambiente di sviluppo
- **Data di apertura:** 2026-10-31
- **Data di chiusura:** 2026-11-29

## Contesto

T-002 prepara l'immagine PHP-FPM; T-003 avvia Postgres e Redis. Il backend Laravel vive in `backend/`. Questo task integra questi componenti in un servizio Compose utilizzabile durante lo sviluppo. Dipende da T-002 e T-003.

`compose.env` è l'unica sorgente delle variabili d'ambiente. `backend/.env` e `backend/.env.example` vengono rimossi in questo task. `compose.env.example` documenta l'elenco completo delle variabili.

## Obiettivo

Aggiungere il servizio `app`, montare il backend, collegarlo a Postgres e Redis, passargli le variabili necessarie e conservare cache Composer e `vendor` in volumi. Installare le dipendenze nel container ed eseguire le migrazioni sul database `app`, così che l'ambiente sia utilizzabile e ricostruibile da zero.

## Fuori scope

- Configurazione nginx e richieste HTTP da host, che appartengono a T-006.
- Generazione di `APP_KEY`, che appartiene a T-006.
- Configurazione dell'isolamento PHPUnit, che appartiene a T-005.
- Esecuzione e configurazione di Pint e Larastan.
- Modifiche al codice dell'applicazione e a `backend/config/**`.

## File modificabili

- File Compose nella root, assunto `compose.yml`.
- `compose.env.example`: aggiungere le variabili usate da `app` e portare `REDIS_DB` a `0`. È una correzione direttamente necessaria alla connessione dell'app sul file di T-003.
- `compose.env` locale, creato dallo sviluppatore partendo dall'esempio: non è tracciato da Git e non compare nel diff.
- Rimozione di `backend/.env` e `backend/.env.example`.
- Eventuale documentazione operativa dei volumi, solo se necessaria per renderne chiaro l'uso.

## File non modificabili

- Dockerfile già verificato in T-002, salvo bug direttamente collegato emerso nella build Compose e registrato.
- Script di init Postgres e configurazione dei servizi dati di T-003, salvo correzioni direttamente necessarie alla connessione dell'app.
- `backend/app/**`, `backend/config/**`, route e test.
- Configurazione nginx.

## Requisiti

- Aggiungere `app` alla stessa rete Compose di `postgres` e `redis`, usando l'immagine verificata in T-002.
- Eseguire `app` come root, senza la chiave `user`.
- Aggiungere `depends_on` con `condition: service_healthy` verso `postgres` e `redis`, usando gli healthcheck di T-003.
- Montare `backend/` nel container per lo sviluppo.
- Configurare volumi persistenti per la cache Composer e per `vendor`.
- Dichiarare nell'`environment` del servizio le variabili seguenti, con valori presi da `compose.env`:
  - `DB_CONNECTION=pgsql`, `DB_HOST=postgres`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
  - `REDIS_HOST=redis`, `REDIS_PORT`, `REDIS_DB=0`, `REDIS_CACHE_DB=1`.
  - `CACHE_STORE=redis`, così la cache di sviluppo usa la connessione `cache` e non il database.
  - `APP_ENV`, `APP_DEBUG`, `APP_URL` (provvisorio `http://localhost:8000`, aggiornato in T-006).
  - `APP_KEY`, passata al container ma valorizzata in T-006.
- Usare i nomi dei servizi Compose come host. `REDIS_DB` governa la connessione `default` e `REDIS_CACHE_DB` la connessione `cache` di `config/database.php`.
- Eseguire `composer install` dentro il container, così la compatibilità del lock è verificata con PHP 8.5 e le estensioni effettive dell'immagine.
- Eseguire `php artisan migrate` nel container senza override di `DB_DATABASE`, così le migrazioni colpiscono il database `app`. `phpunit.xml` vale solo durante i test e non deve essere usato per indirizzare questo comando.
- Non dichiarare `REDIS_CLIENT`, `LOG_CHANNEL` e `SESSION_DRIVER`: i loro default in `backend/config/**` coincidono con l'immagine e col comportamento atteso. `SESSION_DRIVER` resta `database`, quindi la tabella `sessions` deve esistere prima dello smoke test HTTP di T-006.
- Verificare dal container che Artisan parta e che l'app raggiunga Postgres e Redis con controlli smoke.
- Il controllo Redis deve dimostrare il numero di DB di entrambe le connessioni, perché `ping()` risponde su qualsiasi DB. La connessione `cache` va esercitata con una scrittura e una lettura reali tramite la cache Laravel e poi verificata sul DB `1`; la connessione `default` non è usata da nessun codice, quindi va risolta esplicitamente e verificata sul DB `0`.

## Strategia di test

Controllo di integrazione Compose: avviare `app`, verificare il bind mount, installare le dipendenze usando i volumi, avviare Artisan, eseguire le migrazioni su `app` e verificare le connessioni reali a Postgres e Redis. Le connessioni di test a `app_test` e Redis DB `2` vengono dimostrate separatamente da T-005: quel task esegue `RefreshDatabase` su `app_test` e non sostituisce la verifica dello schema di `app`.

Prove aggiuntive a container avviato:

- **Persistenza.** `down` senza `-v`, poi `up -d`. Esito atteso: `vendor` e cache Composer ancora presenti, `composer install` non reinstalla nulla.
- **Ricostruzione.** `down -v`, poi `up -d` e `composer install`. Esito atteso: i volumi sono vuoti dopo `down -v` e `composer install` ricostruisce `vendor` per intero. Il volume Postgres viene ricreato vuoto: dopo questa prova va rieseguito `php artisan migrate`, altrimenti il task si chiude con lo schema assente. L'ordine delle prove è quindi parte del task e termina con `migrate` e `db:show`.
- **`vendor` non allineato.** Rimuovere un pacchetto dal volume (per esempio `vendor/psr/clock`) e lanciare `composer install`. Esito atteso: il pacchetto viene reinstallato in base al lock.

## Comandi da eseguire

Tutti i comandi `docker compose` usano `--env-file compose.env`.

- `git status --short`
- `git diff --stat`
- `git diff --check`
- `docker compose --env-file compose.env up -d app postgres redis`
- `docker compose --env-file compose.env ps`
- `docker compose --env-file compose.env exec app composer install`
- `docker compose --env-file compose.env exec app php artisan --version`
- `docker compose --env-file compose.env exec app php artisan migrate`
- `docker compose --env-file compose.env exec app php artisan db:show`
- `docker compose --env-file compose.env exec app php artisan tinker --execute='...'` per la scrittura e lettura della cache Laravel e per la lettura del DB delle due connessioni Redis
- `docker compose --env-file compose.env down` e `up -d` (prova di persistenza)
- `docker compose --env-file compose.env down -v`, `up -d`, `exec app composer install` e `exec app php artisan migrate` (prova di ricostruzione)
- `docker compose --env-file compose.env exec app rm -rf vendor/psr/clock`, poi `exec app composer install` (prova del `vendor` non allineato)
- `docker compose --env-file compose.env exec app php artisan db:show` come ultimo comando, dopo la ricostruzione
- `ls -ln backend/composer.lock backend/storage backend/bootstrap/cache` prima e dopo `composer install`

Registrare i comandi effettivi degli smoke test quando scelti durante l'implementazione. L'esito di `ls -ln` è un'osservazione e non un criterio.

## Criteri di accettazione

- [x] Il servizio `app` parte con PHP 8.5 e vede i file montati da `backend/`. Verificato il 2026-11-28 (verifica piattaforma di `composer install` sul lock che dichiara `php ^8.5`; Artisan esegue il codice dal bind mount) e il 2026-11-29 con evidenza diretta: l'header di Psy Shell nel container `app` mostra PHP 8.5.12.
- [x] `app` parte solo dopo che `postgres` e `redis` risultano healthy. Verificato il 2026-11-28 con `depends_on` con `condition: service_healthy` e stati `(healthy)` in `ps`; verificato il 2026-11-29 con evidenza diretta: nell'`up -d` della prova di persistenza, `redis` e `postgres` risultano `Healthy` prima dell'avvio di `app`.
- [x] I volumi Composer e `vendor` persistono dopo `down` senza `-v` e `up -d`. Verificato il 2026-11-29: dopo il ciclo `composer install` stampa «Nothing to install, update or remove», quindi `vendor` è intatto; il volume `composer-cache` è persistito come volume. Il contenuto della cache non è mai stato scritto finora (nessuna installazione ha scaricato nulla), quindi la persistenza del contenuto diventa osservabile dopo la ricostruzione che lo popola.
- [x] Dopo `down -v`, `composer install` ricostruisce `vendor`. Verificato il 2026-11-29: `down -v` rimuove i tre volumi; il `composer install` successivo esegue «Package operations: 135 installs, 0 updates, 0 removals» con download e installazione completi.
- [x] Un pacchetto rimosso dal volume `vendor` viene reinstallato da `composer install`. Verificato il 2026-11-29: rimosso `vendor/psr/clock`, il `composer install` successivo esegue «1 install, 0 updates, 0 removals» e reinstalla `psr/clock (1.0.0)`.
- [x] `composer install` termina nel container senza incompatibilità di piattaforma. Verificato il 2026-11-28: «Verifying lock file contents can be installed on current platform» + «Nothing to install, update or remove».
- [x] `php artisan --version` termina nel container. Verificato il 2026-11-28: Laravel Framework 13.39.0.
- [x] `php artisan migrate` termina nel container e crea lo schema sul database `app`. Verificato il 2026-11-28 (il comando termina, schema presente su `app` per `db:show`) e il 2026-11-29 con la creazione da zero: dopo `down -v`, `migrate` crea la tabella delle migrazioni ed esegue le tre migrazioni predefinite.
- [x] `php artisan db:show` mostra il driver `pgsql`, il database configurato in `compose.env` e le tabelle migrate. Verificato il 2026-11-28: driver `pgsql`, database `app`, 9 tabelle elencate.
- [x] Dopo `down -v` e `up -d`, `php artisan migrate` riporta lo schema e `db:show` elenca le tabelle: l'ambiente è ricostruibile da zero. Verificato il 2026-11-29: dopo `down -v` e `up -d`, `migrate` esegue le tre migrazioni e `db:show` elenca le 9 tabelle su `app`.
- [x] Dal container `app`, Artisan raggiunge Postgres e Redis tramite la rete interna Compose. Verificato il 2026-11-28: Redis con lo smoke test della cache, Postgres con `db:show`.
- [x] La connessione `cache` è esercitata con una scrittura e una lettura reali tramite la cache Laravel e usa il DB `1`. Verificato il 2026-11-28: chiave scritta e riletta tramite la cache Laravel, `info keyspace` mostra la chiave sul DB `1` con expiry, nessuna chiave sul DB `0`.
- [x] La connessione Redis `default`, risolta esplicitamente, usa il DB `0`; il numero di DB si legge con un controllo che lo espone, non con `ping()`. Verificato il 2026-11-29: `CLIENT LIST` nel servizio `redis` mostra la connessione risolta dal facade (`cmd=select`) su `db=0` e la connessione `cache` esercitata dalla scrittura Laravel (`cmd=setex`) su `db=1`.
- [x] `backend/.env` e `backend/.env.example` sono rimossi e tutte le prove passano senza di essi. Rimozione registrata il 2026-11-28; le prove successive (persistenza, ricostruzione, `vendor` non allineato, Artisan, Composer) girano senza i file.
- [x] `compose.env.example` elenca tutte le chiavi che `compose.env` fornisce al servizio, con `REDIS_DB=0`, `REDIS_CACHE_DB=1` e i segnaposto per i segreti; `CACHE_STORE=redis`, `APP_ENV`, `APP_DEBUG` e `APP_URL` sono cablate in `compose.yml` per la ripartizione decisa il 2026-11-25 (valori fissi e secondari). L'esempio non elenca `REDIS_CLIENT`, `LOG_CHANNEL` e `SESSION_DRIVER`, omesse perché il default coincide. Criterio emendato il 2026-11-25 su decisione dello sviluppatore. Verificato il 2026-11-25 sulle sei chiavi; riaperto il 2026-11-29 per una trascrizione incollata per errore e riverificato il 2026-11-29 dopo la pulizia: il file contiene solo le sei chiavi e `git diff --check` è pulito.
- [x] Le connessioni di test non vengono configurate qui. Nessuna modifica del task tocca `phpunit.xml`, `app_test` o il Redis DB `2`: restano di T-005.

## Rischi e assunzioni

- Se il volume `vendor` contiene dipendenze non allineate al lock, `composer install` deve riallinearle; il volume non deve nascondere un'installazione obsoleta. La prova dedicata lo verifica.
- La verifica Composer in container può far emergere incompatibilità non osservabili sul PHP host di T-001. Il lock richiede, tra le altre, `ext-ctype`, `ext-filter`, `ext-hash`, `ext-mbstring`, `ext-openssl`, `ext-session`, `ext-tokenizer`, `ext-xml`, `ext-dom`, `ext-simplexml` e `ext-xmlwriter`. Se l'immagine di T-002 ne manca una, `composer install` si ferma con un errore di piattaforma.
- `app` gira come root su Linux con Docker Engine. I file scritti dal container in `backend/` (`composer.lock` se cambia, `storage/logs`, `bootstrap/cache`) risultano di root sull'host. Conseguenze: `git checkout` o `git pull` falliscono su un file tracciato di root, e l'IDE non può modificarlo. Rimedio: `sudo chown` sul file interessato. Le directory `storage` sono `777`, quindi i worker php-fpm di T-006 possono scrivervi. `bootstrap/cache` è `775` con proprietario `1000` e `www-data` non vi scrive.
- Il volume `vendor` nasconde nel container la directory `backend/vendor` dell'host. Il `vendor` dell'host resta fermo alla versione installata in T-001 e IDE o strumenti lanciati sull'host leggono pacchetti diversi dal lock. Il `vendor` dell'host può essere cancellato per evitarne l'uso accidentale.
- Senza `backend/.env`, ogni variabile mancante in `compose.env` produce un errore o un default di `env()`. `key:generate` senza `--show` fallisce perché cerca di scrivere nel file; T-006 usa `--show` e copia il valore in `compose.env`.
- `DB_CONNECTION` ha default `sqlite` in `config/database.php`. Se la variabile non arriva a `app`, `db:show` interroga SQLite.
- `--env-file` alimenta solo l'interpolazione di `compose.yml`. Una variabile arriva al container solo se il servizio la dichiara in `environment:`.
- `REDIS_CLIENT` è omesso perché il default `phpredis` coincide con l'estensione PECL compilata in T-002, la cui `php -m` elenca `redis`. È una scelta legata all'immagine, non una dimenticanza. Se l'immagine venisse ricostruita senza l'estensione, l'errore non apparirebbe all'avvio ma al primo uso di Redis: gli smoke test sono l'unica guardia. Anche la sintassi del comando che legge il DB dipende dal client scelto.
- `LOG_CHANNEL` e `SESSION_DRIVER` sono omesse da `compose.env` e da `compose.env.example` perché i loro default in `backend/config/**` coincidono col valore del vecchio `.env`. Una variabile documentata ma non passata sarebbe una configurazione fantasma. Conseguenza: `SESSION_DRIVER` resta `database` e la tabella `sessions` serve a T-006.
- `QUEUE_CONNECTION`, `FILESYSTEM_DISK`, `MAIL_MAILER`, `APP_LOCALE` e `SESSION_ENCRYPT` sono omesse e i loro default coincidono col `.env`. `BCRYPT_ROUNDS` non ha un `config/hashing.php` in questo skeleton: il default non si legge dal codice e va verificato con `config:show` nel container o sulla documentazione.
- `APP_URL` è provvisorio (`http://localhost:8000`, residuo di `artisan serve`) e T-006 ha il criterio di aggiornarlo alla porta effettiva di nginx. Finché non viene aggiornato, `url()`, `Storage::url` e i futuri link assoluti delle risposte JSON puntano a una porta dove nginx non ascolta.
- `compose.env` è ignorato da Git e non è recuperabile: i valori del vecchio `backend/.env` vanno copiati prima della rimozione. `compose.env.example` è tracciato e deve contenere segnaposto per `DB_PASSWORD` e `APP_KEY` vuota, mai valori locali.
- Le migrazioni su `app` sono una precondizione di T-006, non un comportamento sotto test. T-005 esegue `RefreshDatabase` su `app_test` e non copre lo schema di `app`. La prova `down -v` cancella il volume Postgres: se non si riesegue `migrate` in coda, il task si chiude con lo schema assente.

## Verifica manuale

Riavviare il servizio `app`, verificare che `vendor` resti disponibile, che lo schema di `app` sia presente e ripetere Artisan e i controlli di connessione senza usare l'host come runtime PHP. Coperta dalle prove di persistenza e ricostruzione del 2026-11-29: riavvio con `vendor` intatto, schema ricreato da zero dopo `down -v`, Artisan e connessioni ripetuti nel container.

## Decisioni emerse

- I volumi per cache Composer e `vendor` appartengono al servizio Compose `app`, non al Dockerfile.
- Composer viene verificato una seconda volta nell'immagine effettiva per rilevare differenze di estensioni rispetto all'host.
- `compose.env` è l'unica sorgente delle variabili. `backend/.env` e `backend/.env.example` vengono rimossi e `compose.env.example` ne è la documentazione.
- Redis è diviso in due DB: `REDIS_DB=0` per la connessione `default` e `REDIS_CACHE_DB=1` per la cache di sviluppo. `config/database.php` legge già queste variabili e non richiede modifiche.
- `app` gira come root. I file di root sull'host sono un costo accettato per un progetto personale.
- Pint e Larastan sono già nel lock e vengono installati da `composer install`. Girano nel container; la loro esecuzione è un task successivo.
- Il `vendor` dell'host resta alla versione di T-001 e non viene usato come runtime.
- `app` dipende da `postgres` e `redis` con `condition: service_healthy`.
- `CACHE_STORE=redis` in sviluppo: la cache usa la connessione `cache` su `REDIS_CACHE_DB=1`, mentre `REDIS_DB=0` resta per la connessione `default`, che nessun codice usa ancora. Le due connessioni si verificano in modo diverso: la cache con una scrittura e lettura reali, la `default` risolvendola esplicitamente e leggendo il numero di DB.
- `APP_URL` resta provvisorio a `http://localhost:8000` e T-006 lo aggiorna alla porta effettiva di nginx.
- `REDIS_CLIENT`, `LOG_CHANNEL` e `SESSION_DRIVER` non vengono dichiarate: i default di `backend/config/**` coincidono con l'immagine e col comportamento atteso. Le altre chiavi del vecchio `.env` sono state confrontate coi default e coincidono.
- `compose.env` è ignorato da Git e lo crea lo sviluppatore partendo da `compose.env.example`; i segreti restano solo in `compose.env`.
- Le migrazioni su `app` si eseguono in questo task e il criterio è la ricostruibilità: dopo `down -v` e `up -d`, `migrate` riporta lo schema. T-005 migra `app_test` e non sostituisce questa verifica.
- `APP_KEY` resta vuota in questo task; la generazione avviene in T-006.
- Ripartizione delle variabili (2026-11-25): in `compose.env` solo i valori che possono cambiare per ambiente e i segreti (`POSTGRES_*`, `REDIS_DB`, `REDIS_CACHE_DB`, `APP_KEY`); i valori fissi e secondari (`CACHE_STORE`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_NAME`, nomi host e porte dei servizi) restano cablati in `compose.yml`. `compose.env.example` documenta solo le chiavi che `compose.env` fornisce al servizio. Il requisito «con valori presi da `compose.env`» resta soddisfatto per le chiavi variabili e i segreti; per i valori fissi vale questa decisione, e il criterio di accettazione è stato emendato in questo senso.
- Cache Composer (2026-11-25): `composer config cache-dir` nel container riporta `/root/.composer/cache`, nel layer scrivibile del container; il volume `composer-cache` su `/tmp/composer-cache` era inerte e la cache si perdeva a ogni ciclo `down`/`up`, non solo dopo `down -v`. Scelto il percorso A: la variabile d'ambiente di Composer che punta la cache al percorso del volume (`COMPOSER_CACHE_DIR`) viene dichiarata nell'`environment` del servizio `app`; il Dockerfile di T-002 non viene toccato. Verifica prevista: `composer config cache-dir` deve riportare `/tmp/composer-cache` dopo la ricreazione del container.
- `APP_NAME=RedisPHP` resta cablata in `compose.yml` (decisione del 2026-11-28): il valore non è cosmetico, perché con `REDIS_PREFIX` e `CACHE_PREFIX` non impostati entrambi i prefissi delle chiavi Redis derivano da `APP_NAME` — `redisphp-database-` per il prefisso di connessione, `redisphp-cache-` per il prefisso dello store di cache. Conseguenza osservabile: le chiavi Redis di sviluppo portano questi prefissi composti, e la decisione copre anche questo effetto.
- Cache Composer, emendamento (2026-11-29, decisione A dello sviluppatore): il volume `composer-cache` è montato direttamente sul default di Composer, `/root/.composer/cache`, invece di dichiarare la variabile d'ambiente verso il percorso del mount come deciso il 2026-11-25. Vantaggio: nessuna variabile da mantenere allineata al mount. Costi accettati e registrati: il mount è accoppiato a un default interno del tool, che un aggiornamento può spostare senza errori visibili, e la verifica `composer config cache-dir` non è discriminatoria da sola; la verifica della cache passa dall'osservazione del contenuto attraverso i cicli `down`/`up`. La decisione del 2026-11-25 è sostituita dalla presente.

## File modificati

Letti da `git diff` il 2026-11-25, implementazione in corso:

- `compose.yml`: servizio `app` (build da `docker/backend/Dockerfile`, `depends_on` con `condition: service_healthy` verso `postgres` e `redis`, `environment` con le variabili del task, bind mount `./backend`, volumi `backend-vendor` e `composer-cache`); dal 2026-11-28 il volume `composer-cache` è montato su `/root/.composer/cache` al posto di `/tmp/composer-cache` (vedi Problemi residui); healthcheck di `postgres` ancora riformattato al 2026-11-28, quarta variante (vedi Problemi residui).
- `compose.env.example`: `REDIS_DB` portata da `1` a `0`; aggiunti il segnaposto `APP_KEY=` (vuota) e `REDIS_CACHE_DB=1` il 2026-11-25. La ripartizione tra chiavi documentate in `compose.env.example` e valori cablati in `compose.yml` resta da definire per `CACHE_STORE`, `APP_ENV`, `APP_DEBUG` e `APP_URL` (vedi Problemi residui).
- `compose.env` (non tracciato): creato dallo sviluppatore con le chiavi `APP_KEY`, `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`.
- `backend/bootstrap/cache/packages.php` e `backend/bootstrap/cache/services.php`: rigenerati da `composer install` nel container, proprietario `root`; non compaiono nel diff perché il contenuto è identico.
- Documentazione: `docs/project/current-state.md`, `docs/project/infrastructure.md`, `docs/project/milestones.md`, `docs/tasks/active/T-004-compose-app.md` (spostato da `proposed/`), `docs/tasks/proposed/T-005-pest-postgres-redis-test.md`, `docs/tasks/proposed/T-006-nginx-smoke-test.md`.

Rimozioni avvenute il 2026-11-28: `backend/.env` (ignorato da Git, non compare nel diff) e `backend/.env.example` (tracciato, `D` nel diff).

## Risultati dei controlli

Registrazione del 2026-11-25, agente in sola lettura. Comandi eseguiti direttamente dall'agente:

- `git status --short` (2026-11-25): modifiche pendenti non commettate a `compose.env.example`, `compose.yml` e sei file di documentazione; `T-004-compose-app.md` risulta spostato da `proposed/` ad `active/`.
- `git diff --stat` (2026-11-25): 8 file modificati, 183 inserzioni, 60 cancellazioni; `compose.yml` +38 righe (servizio `app` e volumi); `compose.env.example` 1 riga (`REDIS_DB` da `1` a `0`).
- `git diff --check` (2026-11-25): pulito, nessun conflitto di spaziatura.
- `git log --oneline -10` (2026-11-25): ultimo commit `7d26f69 feat: add Docker Compose setup for Postgres and Redis with initialization script`.
- `ls -ln backend/composer.lock backend/storage backend/bootstrap/cache` (2026-11-25, dopo un `composer install` già avvenuto): `composer.lock` di `1000:1000`; `bootstrap/cache/packages.php` e `bootstrap/cache/services.php` di `root:root`, modificati alle 21:45 del 2026-11-25, quindi un `composer install` (o `package:discover`) è già stato eseguito nel container. La lettura "prima" del comando non è stata raccolta perché il comando era già stato eseguito.
- Chiavi di `compose.env` (solo i nomi, valori non letti, 2026-11-25): `APP_KEY`, `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`. Tutte le chiavi interpolate da `compose.yml` sono presenti nel file locale.
- `cat compose.env.example` (2026-11-25): contiene solo `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`, `REDIS_DB`; mancano `REDIS_CACHE_DB` e `APP_KEY`.

Comandi non eseguiti direttamente dall'agente, vietati da `AGENTS.md` (`docker`, `composer`, `php artisan`, `vendor/bin/*`). Gli esiti registrati sopra provengono dagli output incollati dallo sviluppatore. Tutti i comandi dell'elenco hanno ora esito registrato. Resta pendente solo il revert dell'healthcheck di `postgres` (problema residuo 4) e la conferma dello sviluppatore per la chiusura.

Registrazioni successive del 2026-11-25, comandi eseguiti dallo sviluppatore:

- `docker compose --env-file compose.env exec app composer config cache-dir`: output `/root/.composer/cache`, incollato in chat e verificato dall'agente. Conferma che Composer non usa `/tmp/composer-cache`: il volume `composer-cache` è inerte e la cache vive nel layer scrivibile del container, che viene distrutto a ogni ciclo `down`/`up`, non solo dopo `down -v`.
- Correzione di `compose.env.example` (verificata dall'agente con `cat`): aggiunti `APP_KEY=` (vuota) e `REDIS_CACHE_DB=1`. Tutte le chiavi interpolate da `compose.yml` sono ora documentate; resta aperta la ripartizione di `CACHE_STORE`, `APP_ENV`, `APP_DEBUG` e `APP_URL` (vedi Problemi residui).
- `git diff compose.yml` (agente, 2026-11-25): il blocco healthcheck di `postgres` risulta ancora riformattato in forma multiriga con spazio dopo la parentesi, non identico a HEAD; il revert dichiarato dallo sviluppatore non è presente. `COMPOSER_CACHE_DIR` non compare ancora nell'`environment` del servizio `app`.
- Lettura di configurazione (agente, 2026-11-25, per la revisione degli smoke test proposti): `backend/config/database.php` riga 152, prefisso Redis globale `env('REDIS_PREFIX', slug di `APP_NAME` + `'-database-'`); `backend/config/cache.php` riga 121, prefisso dello store `env('CACHE_PREFIX', slug di `APP_NAME` + `'-cache-'`). Con `APP_NAME=RedisPHP` nessuna delle due variabili d'ambiente è impostata, quindi entrambi i prefissi derivano da `APP_NAME`. Conseguenza: la chiave scritta con la cache Laravel non si chiamerà come la chiave passata a `Cache::put`.

Registrazioni del 2026-11-28:

- Smoke test cache Redis, eseguito dallo sviluppatore, output incollato. Tinker (riga di invocazione non incollata, da includere nelle prossime prove): `Cache::put('prova','redis',120)` → `true`; `Cache::get('prova')` → `"redis"`; `Cache::forget('prova')` → `true`. `docker compose --env-file compose.env exec redis redis-cli`: `info keyspace` eseguito quattro volte: prima lettura con keyspace vuoto; dopo la scrittura `db1:keys=1,expires=1,avg_ttl=118526`; lettura successiva `db1:keys=1,expires=1,avg_ttl=97643`, TTL in decadimento coerente con i 120 secondi; dopo `forget`, keyspace di nuovo vuoto. L'interleaving tra le due sessioni è inferito dai contenuti, unica sequenza coerente con gli output incollati.
- Esito dello smoke test: la cache Laravel esegue una scrittura e una lettura reali verso Redis e la chiave finisce sul DB `1` con expiry impostato. Conferma la filiera completa di `REDIS_CACHE_DB=1`: `compose.env` → `environment` del servizio → `config/database.php` → connessione `cache`. `db0` non compare mai in `info keyspace`, ma questo non dimostra il criterio della connessione `default`: nessun codice l'ha ancora usata, il criterio resta aperto.
- `git diff compose.yml`, `git status --short`, `ls backend/.env backend/.env.example` (agente, 2026-11-28): `backend/.env` e `backend/.env.example` rimossi; `.env.example` è tracciato e compare come `D` nel diff, `.env` era ignorato da Git. Il volume `composer-cache` risulta ora montato su `/root/.composer/cache`, il default riportato da `composer config cache-dir`, al posto di `/tmp/composer-cache` e senza `COMPOSER_CACHE_DIR` dichiarata: divergenza dalla decisione registrata il 2026-11-25 (vedi Problemi residui). Il blocco healthcheck di `postgres` è ancora riformattato, quarta variante, non identico a HEAD.

Registrazioni del 2026-11-28, seconda tranche (comandi eseguiti dallo sviluppatore con riga di invocazione completa):

- `docker compose --env-file compose.env exec app composer install`: «Verifying lock file contents can be installed on current platform», «Nothing to install, update or remove», autoload rigenerato, `package:discover` completato per 10 pacchetti. Esiti: il lock è compatibile con PHP ed estensioni effettive del container, quindi la decisione aperta in `current-state.md` sulla compatibilità delle dipendenze con PHP 8.5 è verificata; il volume `vendor` è allineato al lock al momento dell'esecuzione. Non dimostra la persistenza tra cicli `down`/`up`, che richiede la prova dedicata; non ha scaricato nulla, quindi il volume della cache non è stato esercitato.
- `docker compose --env-file compose.env exec app php artisan --version`: `Laravel Framework 13.39.0`.
- `docker compose --env-file compose.env exec app php artisan migrate`: `INFO Nothing to migrate`. Il comando termina nel container; le migrazioni erano già state eseguite (sessione del 25/11 non registrata, evidenza indiretta). Lo schema risulta comunque presente per `db:show`; la creazione da zero viene ridimostrata dalla prova di ricostruzione.
- `docker compose --env-file compose.env exec app php artisan db:show`: PostgreSQL 17.11 (Debian), connessione `pgsql`, database `app`, host `postgres`, porta 5432, utente `app`, 9 tabelle (`cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions`, `users`), dimensione totale 216 KB. Driver, database e tabelle come da criterio; dimostra anche il raggiungimento di Postgres dalla rete interna Compose.

Registrazioni del 2026-11-28, terza tranche (comando eseguito dallo sviluppatore):

- `docker compose --env-file compose.env ps`: i tre servizi attivi; `postgres` e `redis` con stato `(healthy)`, `app` attivo e senza healthcheck (non previsto dal task); nessuna porta pubblicata sull'host, solo esposte sulla rete interna (9000 per php-fpm, 5432, 6379) — coerente con nginx e pubblicazione rinviati a T-006. Il container `app` risulta creato due giorni prima e avviato da due ore: il container in esecuzione può quindi precedere la modifica del mount della cache, e `ps` da solo non attesta quale mount sia attivo; lo stabilisce la verifica pendente `composer config cache-dir`.
- `docker compose --env-file compose.env exec app composer config cache-dir`: `/root/.composer/cache`. Esito non discriminatorio: il percorso coincide con il default di Composer, quindi l'output sarebbe identico anche se il volume fosse montato altrove o per niente, in particolare se il container in esecuzione (creato due giorni prima) avesse ancora il vecchio mount su `/tmp/composer-cache`. L'output conferma solo che nessuna variabile d'ambiente di Composer è dichiarata e che il default in vigore è quel percorso. Verifica discriminatoria pendente: ispezione dei mount del container (lato host) oppure persistenza del contenuto di `/root/.composer/cache` dopo `down` senza `-v`; la prova di persistenza pianificata copre già la seconda via.

Registrazioni del 2026-11-29 (prova di persistenza, comandi eseguiti dallo sviluppatore con riga di invocazione completa):

- Prova di persistenza. `docker compose --env-file compose.env down` senza `-v`: rimossi i tre container e la rete. `up -d app postgres redis`: `redis` `Healthy` in 7,1 s, `postgres` `Healthy` in 6,7 s, `app` `Started` in 7,1 s — evidenza diretta che `app` parte dopo che i due servizi dati sono sani, oltre al contratto dichiarativo del `depends_on`. `ps`: tutti i container creati da 24 secondi, quindi ricreati dal `compose.yml` attuale: il mount della cache su `/root/.composer/cache` è attivo per costruzione e la divergenza tra file e runtime, annotata nei problemi residui, è chiusa.
- `composer install` dopo il ciclo: «Nothing to install, update or remove» → il volume `vendor` ha attraversato il ciclo intatto. Il volume `composer-cache` è persistito come volume, ma non è mai stato scritto perché nessuna installazione ha scaricato nulla da quando esiste: la persistenza del suo contenuto non è osservabile in questa prova e diventa visibile dopo la ricostruzione, quando un `composer install` completo lo popola.
- `php artisan --version` → `Laravel Framework 13.39.0`; `php artisan migrate` → `INFO Nothing to migrate`; `php artisan db:show` → PostgreSQL 17.11, `pgsql`, database `app`, 9 tabelle: ri-verificati dopo il riavvio. Lo schema è intatto perché il volume `postgres-data` ha attraversato il ciclo senza `-v`: coerente col fatto che `down` senza `-v` non richiede migrazioni.
- `composer config cache-dir` → `/root/.composer/cache`, ora su container ricreato dal file attuale: il mount dichiarato e il percorso di Composer coincidono; la lettura resta formalmente non discriminatoria, ma la ricreazione la rende superflua come verifica.

Registrazioni del 2026-11-29, seconda tranche (prova di ricostruzione e `vendor` non allineato):

- Prova di ricostruzione. `docker compose --env-file compose.env down -v`: rimossi i tre container, la rete e i tre volumi (`backend-vendor`, `composer-cache`, `postgres-data`). `up -d app postgres redis`: i tre volumi ricreati vuoti; `redis` e `postgres` `Healthy` prima dell'avvio di `app`. `ps`: container appena ricreati dal `compose.yml` attuale.
- `composer install`: «Package operations: 135 installs, 0 updates, 0 removals», download e installazione completi: `vendor` ricostruito per intero dal lock. I download popolano per la prima volta il volume `composer-cache`, montato su `/root/.composer/cache`: il mount è attivo per costruzione perché il container nasce dal file attuale. `php artisan --version`: `Laravel Framework 13.39.0`.
- `php artisan migrate` dopo `down -v`: «Creating migration table» più le tre migrazioni predefinite (`create_users_table`, `create_cache_table`, `create_jobs_table`) eseguite: creazione dello schema da zero dimostrata, niente più «Nothing to migrate». `php artisan db:show`: 9 tabelle su `app`, come prima della distruzione. `composer config cache-dir`: `/root/.composer/cache`.
- Prova del `vendor` non allineato. `rm -rf vendor/psr/clock` nel container (il volume ombreggia la directory dell'host); `composer install` successivo: «Package operations: 1 install, 0 updates, 0 removals», reinstallazione di `psr/clock (1.0.0)`. Dettaglio rilevante: la reinstallazione mostra solo «Extracting archive» senza alcuna riga di download: il pacchetto è stato servito dalla cache popolata pochi minuti prima. Evidenza indiretta che il volume `composer-cache` contiene gli archivi e viene usato davvero.

Registrazioni del 2026-11-29, terza tranche (smoke test della connessione `default`, Pint e Larastan):

- Smoke test connessioni Redis. Tinker nel container `app` (header: Psy Shell v0.12.24, PHP 8.5.12 — evidenza diretta della versione PHP nel servizio): `Redis::connection()` senza namespace produce «Call to undefined method Redis::connection()» — il nome corto collide con la classe `Redis` dell'estensione phpredis, non con il facade Laravel; con il namespace completo, `Illuminate\Support\Facades\Redis::connection()` risolve la connessione `default` e restituisce `Illuminate\Redis\Connections\PhpRedisConnection`. `Illuminate\Support\Facades\Cache::put('prova','redis',10)` → `true`. La collisione di nomi è rilevante per i test di T-005: servirà l'import del facade, il nome corto punta all'estensione.
- `CLIENT LIST` eseguito con `redis-cli` nel servizio `redis`: tre client. La cli stessa (da `127.0.0.1`, `db=0`, `cmd=client|list`); una connessione da `172.18.0.4` (il container `app`, rete interna) su `db=0` con `cmd=select`: la `default` risolta dal facade ha selezionato il DB `0`; una connessione da `172.18.0.4` su `db=1` con `cmd=setex`: la `cache` esercitata dalla scrittura Laravel ha scritto sul DB `1`. Il numero di DB di entrambe le connessioni è esposto da `CLIENT LIST`, non da `ping()`. Criteri della connessione `default` e, nuovamente, della connessione `cache` verificati.
- `docker compose --env-file compose.env exec app vendor/bin/pint --test`: PASS, 27 file, nessuna differenza di stile.
- `docker compose --env-file compose.env exec app vendor/bin/phpstan analyse` senza limite di memoria: il processo parallelo supera il limite di default di 128M del php.ini del container e l'analisi si interrompe («Result is incomplete», 1 errore). Con `--memory-limit=256M`: `[OK] No errors`. Con `--memory-limit=512M`: `[OK] No errors`. Larastan v3.13.2 funziona nel container con Laravel 13 e PHP 8.5: la decisione aperta in `current-state.md` sulla compatibilità è verificata. Il limite esplicito è obbligatorio in questo ambiente, coerente col comando già documentato in `infrastructure.md` con `--memory-limit=1G`.

Registrazioni del 2026-11-29, quarta tranche (osservazioni finali):

- `ls -a /root/.composer/cache` nel container: `.htaccess`, `files`, `repo` — la struttura standard della cache di Composer, popolata dai download della ricostruzione. Il volume cache è pieno e in uso.
- `git diff compose.yml` (agente): nessuna modifica al blocco healthcheck di `postgres`, identico a HEAD: revert completato, problema residuo 4 chiuso. Il diff del file contiene solo il servizio `app` e i volumi.
- Dalla trascrizione incollata per errore in `compose.env.example` (righe 7-17, da rimuovere): `redis-cli -n 1` nel servizio `redis` con `SCAN` ritrova la chiave `redisphp-database-redisphp-cache-prova` sul DB `1`. Il nome composto conferma in campo la composizione dei prefissi documentata nelle decisioni: `redisphp-database-` (prefisso di connessione) + `redisphp-cache-` (prefisso dello store) + chiave, entrambi derivati da `APP_NAME`. Evidenza registrata qui; il file che la contiene va ripulito.
- `git diff --check` (agente): fallisce — `compose.env.example:17: trailing whitespace`, riga della trascrizione incollata per errore. Da ripetere dopo la pulizia del file.

## Problemi residui

1. Risolto il 2026-11-25: `compose.env.example` documenta `APP_KEY=` (vuota), `REDIS_CACHE_DB=1` e tutte le chiavi interpolate da `compose.yml`. La ripartizione è decisa: in `compose.env` i valori che possono cambiare e i segreti, in `compose.yml` i valori fissi e secondari; il criterio di accettazione è stato emendato di conseguenza.
2. Risolto il 2026-11-29 con la decisione A: il volume `composer-cache` resta montato sul default di Composer (`/root/.composer/cache`) e la decisione registrata del 25/11 è stata emendata. Nella prova di persistenza i container sono stati ricreati dal `compose.yml` attuale: il mount è attivo per costruzione e la divergenza tra file e runtime è chiusa. Aggiornamento a fine giornata del 2026-11-29: la ricostruzione ha popolato il volume per la prima volta (135 download) e la reinstallazione di `psr/clock` nella prova del `vendor` non allineato è avvenuta senza alcun download, servita dalla cache. Confermato con `ls -a /root/.composer/cache` nel container: la directory contiene `files` e `repo`, la struttura standard della cache di Composer. Resta non osservata, rafforzativa e non criterio, la persistenza del contenuto attraverso un ciclo `down` senza `-v`.
3. Risolto il 2026-11-28: `backend/.env` e `backend/.env.example` rimossi. `git status` mostra la `D` per `.env.example`, che era tracciato; `backend/.env` era ignorato da Git e non compare nel diff. `compose.env` resta l'unica sorgente delle variabili d'ambiente.
4. Risolto il 2026-11-29: il revert dell'healthcheck di `postgres` è comparso finalmente nel diff verificato dall'agente: `git diff compose.yml` non mostra alcuna modifica al blocco, identico a HEAD, e il diff del file contiene solo il servizio `app` e i volumi. Chiuso dopo quattro varianti di formattazione: la causa era il formattatore dell'editor che riscriveva il YAML a ogni salvataggio.
5. Risolto il 2026-11-28: `APP_NAME=RedisPHP` resta per decisione dello sviluppatore. Il valore alimenta i prefissi Redis di connessione e di store visto che `REDIS_PREFIX` e `CACHE_PREFIX` non sono impostati; la decisione, con le sue conseguenze sui prefissi delle chiavi, è registrata tra le decisioni emerse. Il 2026-11-29 la composizione è confermata in campo: `SCAN` sul DB `1` ritrova la chiave `redisphp-database-redisphp-cache-prova`.
6. Risolto il 2026-11-29: `compose.env.example` ripristinato alle sei chiavi documentate; verificato dall'agente con la lettura del file (solo le sei chiavi) e con `git diff --check` pulito.

## Riepilogo finale

T-004 chiuso il 2026-11-29. Il servizio `app` è integrato in Compose: build dal Dockerfile verificato in T-002, `depends_on` con `condition: service_healthy` verso `postgres` e `redis`, bind mount di `backend/`, volumi `backend-vendor` e `composer-cache`, `environment` alimentata da `compose.env` come unica sorgente delle variabili. `backend/.env` e `backend/.env.example` sono rimossi.

Tutti i criteri di accettazione sono verificati con evidenze datate in «Risultati dei controlli». L'ambiente è ricostruibile da zero: dopo `down -v` e `up -d`, `composer install` ricostruisce `vendor` (135 installazioni), `migrate` ricrea lo schema su `app` e `db:show` elenca le 9 tabelle. Le due connessioni Redis sono dimostrate con controlli che espongono il DB: la `cache` esercitata dalla cache Laravel sul DB `1` (`CLIENT LIST` con `cmd=setex db=1`; chiave `redisphp-database-redisphp-cache-prova` ritrovata con `SCAN` sul DB `1`), la `default` risolta esplicitamente sul DB `0` (`cmd=select db=0`). Pint passa su 27 file; Larastan passa con `--memory-limit` esplicito, verificando la compatibilità con Laravel 13 e PHP 8.5 che era una decisione aperta.

Decisioni registrate: ripartizione delle variabili tra `compose.env` (ciò che varia e segreti) e `compose.yml` (valori fissi e secondari); volume della cache montato sul default di Composer, decisione A che emenda quella originale del 25/11; `APP_NAME=RedisPHP` conservata, che alimenta i prefissi delle chiavi Redis confermati in campo.

Lezioni emerse: il volume della cache era inerte finché montato su un percorso che Composer non usava, e la verifica `cache-dir` non era discriminatoria perché il default coincideva col mount: la verifica vera è l'osservazione del contenuto (download serviti dalla cache); il nome corto `Redis` collide tra l'estensione phpredis e il facade Laravel, rilevante per i test di T-005; il formattatore dell'editor ha riscritto per giorni il blocco healthcheck nel diff, falsando un «fatto» dichiarato.

Residui non bloccanti: la persistenza del contenuto della cache attraverso un ciclo `down` senza `-v` resta non osservata (rafforzativa, il volume è dimostrato popolato e in uso); `APP_KEY` vuota e `APP_URL` provvisorio fino a T-006; il volume `vendor` ombreggia la directory `backend/vendor` dell'host, ferma alla versione di T-001.