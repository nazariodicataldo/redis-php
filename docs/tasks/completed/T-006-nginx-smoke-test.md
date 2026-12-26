# T-006 — nginx e smoke test HTTP

- **Stato:** completato
- **Milestone:** M1 — Ambiente di sviluppo
- **Data di apertura:** 2026-10-31
- **Data di chiusura:** 2026-12-26

## Contesto

T-004 integra `app` con Postgres e Redis; T-005 verifica l'ambiente di test. La rotta `GET /` esiste già in `backend/routes/web.php` e restituisce la pagina Laravel predefinita (welcome, con asset Vite in `public/build`). Non esistono ancora endpoint dell'API prodotti. È il task finale M1 e dipende da T-004 e T-005.

Il grill del 20-25 dicembre 2026 ha chiuso tutte le decisioni operative prima dell'attivazione: porta, trasporto FPM, layout nginx, pinning delle immagini, evidenza e tassonomia degli errori. I punti lasciati in sospeso in fase di proposta sono stati decisi e registrati in «Decisioni emerse».

## Obiettivo

Aggiungere nginx a Compose, inoltrare le richieste a PHP-FPM via FastCGI e verificare da host il collegamento HTTP fino a Laravel con `GET /`, aggiornando `APP_URL` alla porta di nginx e rigenerando `APP_KEY`.

## Fuori scope

- Modifica della rotta `/` o implementazione di endpoint API: verranno aggiunti in M2.
- Test di comportamento dei prodotti: M2.
- Nuovi servizi oltre nginx e l'app già esistente.
- Modifica dell'utente con cui gira `app`: i file root/www-data restano una caratteristica accettata (decisione (a) del grill, vedi `current-state.md`).

## File modificabili

- `compose.yml`: nuovo servizio nginx (immagine `nginx:stable-alpine` ancorata al digest, porta host 8080 pubblicata solo su loopback `127.0.0.1:8080:<porta container>`, mount `./backend` in sola lettura, dipendenze); valore cablato `APP_URL` aggiornato a `http://127.0.0.1:8080`; riga `SESSION_DRIVER=database` nell'ambiente `app`; digest `@sha256` sulle tre righe `image:` (allargamento di scope autorizzato nel grill).
- Nuova configurazione `docker/nginx/nginx.conf` (file completo), coerente con la convenzione `docker/backend` e `docker/postgres`.
- `compose.env`: solo il valore di `APP_KEY`, rigenerato.

## File non modificabili

- `backend/routes/web.php`, `backend/app/**` e `backend/tests/**`.
- Dockerfile del servizio `app`.
- Servizi Postgres/Redis, salvo le righe `image:` per l'ancoraggio dei digest (allargamento di scope autorizzato nel grill).
- `compose.env.example`: non cambia. `APP_URL` resta cablato in `compose.yml` per la ripartizione del 25 novembre 2026 e `APP_KEY` è già documentata come segnaposto vuoto.

## Requisiti

- Aggiungere il servizio nginx (immagine `nginx:stable-alpine` con digest) alla rete Compose, con la porta host 8080 pubblicata solo su loopback: `127.0.0.1:8080:<porta container>`, con la porta container allineata al `listen` del `nginx.conf`.
- Inoltrare le richieste HTTP al servizio `app` via FastCGI su TCP `app:9000` (verificato in grill: `php-fpm -tt` mostra `listen = 9000`, `allowed_clients` non limitato).
- Servire i file statici da nginx con mount di `./backend` in sola lettura e configurazione standard Laravel: la welcome carica asset da `/build`, quindi il percorso statico è parte della prova.
- Verificare `GET /` da host: `curl -i` con esito 2xx e `curl -s http://127.0.0.1:8080/ | grep -c 'laravel'` con esito > 0 (pattern minuscolo: `Laravel` maiuscolo non esiste nell'HTML renderizzato, vedi «Decisioni emerse»); in più verifica browser registrata come descrizione con data, che prevale sui file statici.
- Dichiarare esplicitamente che questo smoke test prova il collegamento nginx → Laravel, non il comportamento dell'API.
- Aggiornare il valore cablato `APP_URL` in `compose.yml` a `http://127.0.0.1:8080`, sostituendo il provvisorio `http://localhost:8000` lasciato da T-004.
- Generare `APP_KEY` con `php artisan key:generate --show` in un container temporaneo e sostituire il valore in `compose.env`, senza scrivere file `.env`. La chiave attuale è il residuo del defunto `backend/.env`, mai usata (nessuna porta HTTP mai pubblicata): nessuna sessione o cookie preesistente, impatto zero.
- Aggiungere `SESSION_DRIVER=database` esplicito all'ambiente `app` in `compose.yml`: lo smoke test dipende da quel driver (tabella `sessions`) e il valore era invisibile nel repo.
- Ancorare le tre immagini ai digest registrati in «Decisioni emerse», in forma `tag@sha256`.

## Strategia di test

Smoke test d'integrazione finale: avviare lo stack completo e inviare richieste HTTP da host. La prova è valida se nginx raggiunge PHP-FPM (FastCGI su TCP 9000) e Laravel risponde sulla rotta `/` esistente; la verifica browser attesta anche i file statici. Non si aggiunge una rotta dedicata al test.

Tassonomia operativa per interpretare i fallimenti:

- 502/504 con pagina nginx: guasto tra nginx e FPM.
- 500 con `SQLSTATE[08...]`: guasto tra app e Postgres.
- 500 con `SQLSTATE[42P01]`: tabella mancante, migrazioni da eseguire.
- 500 con altro messaggio: leggere `laravel.log`.

## Comandi da eseguire

- `git status --short`
- `git diff --stat`
- `git diff --check`
- `docker compose --env-file compose.env up -d`
- `docker compose --env-file compose.env ps`
- `curl -i http://127.0.0.1:8080/` (registrare status line e header selezionati, senza body)
- `curl -s http://127.0.0.1:8080/ | grep -c 'laravel'` con esito atteso > 0 (minuscolo, emendamento del 2026-12-26)
- `grep 'APP_URL' compose.yml` per verificare `http://127.0.0.1:8080` e l'assenza di `:8000`
- `grep '^APP_KEY=' compose.env` per verificare la sostituzione del valore
- Verifica browser su `http://127.0.0.1:8080/`, registrata come descrizione con data

## Criteri di accettazione

- [x] I servizi nginx e app risultano avviati e collegati alla rete Compose.
- [x] nginx inoltra la richiesta HTTP a PHP-FPM su TCP `app:9000`.
- [x] `GET /` da host riceve risposta 2xx: `curl -i` e `grep -c 'laravel'` > 0.
- [x] La verifica browser (descrizione con data) attesta il rendering della welcome con gli asset di `/build`.
- [x] La verifica è descritta come smoke test di rete e non come test di un endpoint API.
- [x] `APP_URL` cablato in `compose.yml` vale `http://127.0.0.1:8080` e non contiene più `:8000`.
- [x] La porta 8080 è pubblicata solo su loopback: binding `127.0.0.1:8080:80`.
- [x] `APP_KEY` è rigenerata in `compose.env` e la rotta `/` risponde senza errori di cifratura.
- [x] Le tre immagini sono ancorate ai digest in forma `tag@sha256`.
- [x] `SESSION_DRIVER=database` è esplicito nell'ambiente `app` in `compose.yml`.

## Rischi e assunzioni

- Assunzione di porta: l'altro progetto che usa la 8080 su questa macchina non gira mai in contemporanea con questo stack; se un giorno coincide, il bind della porta fallisce.
- Presupposto che T-004 abbia eseguito le migrazioni su `app`: con `SESSION_DRIVER=database` la rotta `/` usa la tabella `sessions` e uno schema assente fa fallire lo smoke test con errore SQL (`42P01`), non di rete.
- Lo smoke test è stata la prima richiesta HTTP dello stack: i file scritti dai worker FPM (Blade compilate in `storage/framework/views`) sono arrivati sull'host come proprietà www-data. Caratteristica accettata nel grill (scelta (a)): nessuna azione.
- La rotta `/` restituisce la pagina welcome Laravel e non è un endpoint API; gli endpoint saranno verificati da M2.
- `key:generate` senza `--show` cerca di scrivere un file `.env` che non esiste più; in questo task si usa `--show` e si copia il valore in `compose.env`.
- Ogni `GET /` scrive una riga nella tabella `sessions` di `app`: rumore accettato, nessuna pulizia prevista.

## Verifica manuale

Aprire `http://127.0.0.1:8080/` nel browser e verificare il rendering della welcome con stili e asset: l'esito browser prevale sui file statici. Complementare: `curl` da host come da comandi.

## Decisioni emerse

Grill del 20-25 dicembre 2026:

- `APP_KEY` attuale in `compose.env` era il residuo copiato dal defunto `backend/.env`, mai usata perché nessuna porta HTTP era mai stata pubblicata: T-006 la rigenera con `--show` e la sostituisce. `current-state.md` diceva «resta vuota»: falso dal 28 novembre, registro corretto.
- `APP_URL` resta cablato in `compose.yml`: vince la ripartizione del 25 novembre 2026 (valori fissi e secondari), il testo di questo task è emendato di conseguenza; `compose.env.example` non cambia.
- Porta host: 8080, verificata libera; scelta per evitare collisioni future con `artisan serve` (8000). Assunzione di non-concorrenza con l'altro progetto sulla stessa porta, registrata nei rischi.
- Binding loopback (2026-12-26, proposta dello sviluppatore all'avvio dell'implementazione, post-grill): porta pubblicata solo su `127.0.0.1` (`127.0.0.1:8080:<porta container>`) — nginx resta l'unico servizio con una porta pubblicata e l'intero stack è host-only — e `APP_URL`, curl e verifica browser puntano a `http://127.0.0.1:8080`, che elimina l'ambiguità IPv6 di `localhost` (`::1`) contro un binding solo IPv4.
- Trasporto FPM: TCP `app:9000`, dimostrato con `docker compose --env-file compose.env run --rm app php-fpm -tt` (`listen = 9000`, `allowed_clients` non limitato, pool `www-data`).
- nginx: immagine `nginx:stable-alpine`, configurazione completa in `docker/nginx/nginx.conf`, mount `./backend` in sola lettura e serving statico standard Laravel, giustificato dal fatto che la welcome carica asset da `/build`.
- Pinning delle immagini per digest, forma `tag@sha256`, allargamento di scope autorizzato: chiude la decisione rimandata su `postgres:17` e `redis:8-alpine`. Conseguenza accettata: immutabilità, non stabilità; `docker compose pull` non aggiornerà, ogni aggiornamento è un re-pin manuale.
  - `postgres:17@sha256:1b1eb5b6a5814539681da4115da7c68dba070af277f94e0a771b05d3b2ff4b3a`
  - `redis:8-alpine@sha256:7c001f908c1ff6b7cb87fabf75dce17abea4de0f4a4a1e26d94a43a7c2a4ddb2`
  - `nginx:stable-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce`
- `SESSION_DRIVER=database` esplicito in `compose.yml`, secondo allargamento di scope: si rende esplicito ciò su cui il comportamento osservabile del task dipende, non «tutto ciò che è implicito»; la ripartizione del 25 novembre resta il criterio generale.
- Evidenza smoke: status line + header selezionati, più `curl -s http://127.0.0.1:8080/ | grep -c 'laravel'` > 0 (scartata l'alternativa `GET /up`; pattern minuscolo per emendamento del 2026-12-26, vedi sotto); verifica browser registrata come descrizione con data, prevalente sui file statici.
- Emendamento della prova forte (2026-12-26, su conferma dello sviluppatore): il criterio passa da `grep -c 'Laravel'` a `grep -c 'laravel'`. Diagnosi verificata sul sorgente della welcome: `Laravel` maiuscolo non arriva all'HTML renderizzato — il titolo renderizza `config('app.name')` (`RedisPHP`, cabliata da T-004), il wordmark è un SVG e l'unica altra occorrenza è un commento Blade eliminato in compilazione — mentre gli URL dei link contengono `laravel` minuscolo (tre occorrenze: `laravel.com/docs`, `cloud.laravel.com`, `github.com/laravel/framework`). Il criterio originale ha restituito 0 al primo run: la sonda era costruita su un'assunzione non verificata sul contenuto della pagina.
- Tassonomia degli errori registrata in «Strategia di test».
- Residui M1 decisi nel grill: pinning chiuso qui; warning phpdotenv resta accettato e documentato senza mascherature; tinker riformulato in `current-state.md` (fatto tecnico + regola d'uso, non «inaffidabile»: l'incidente T-005 è stato un errore d'uso); file root/www-data accettati con innesco di riesame.

Durante l'implementazione:

- Correzioni in `docker/nginx/nginx.conf` su review dell'agente: `fastcgi_pass` da `backend:9000` (nome del vecchio progetto) a `app:9000`; aggiunta del `listen 80` esplicito richiesto dall'allineamento col binding.
- `APP_URL`: rimosso lo slash finale comparso nella prima esecuzione; il valore definitivo è `http://127.0.0.1:8080` senza slash.
- Fase finale: aggiunta di `SESSION_DRIVER=database` (riga 52 di `compose.yml`), mancante nella prima esecuzione, con recreate del container `app` che ha portato in runtime anche l'`APP_URL` corretto.

## File modificati

Compilati dall'agente leggendo il diff e i file (2026-12-26):

- `compose.yml`: nuovo servizio nginx (immagine `nginx:stable-alpine` con digest, `depends_on` app `service_started`, binding `127.0.0.1:8080:80`, volumi `docker/nginx/nginx.conf` e `./backend` in sola lettura); `APP_URL` da `http://localhost:8000` provvisorio a `http://127.0.0.1:8080`; `SESSION_DRIVER=database` nell'ambiente `app` (riga 52); digest `@sha256` sulle righe `image:` di postgres e redis.
- `docker/nginx/nginx.conf` (nuovo, non tracciato): file completo — `events {}`, `include mime.types`, `root /var/www/html/public`, `listen 80` esplicito, `try_files $uri /index.php?$query_string`, `location = /index.php` con `fastcgi_pass app:9000` e `SCRIPT_FILENAME $document_root$fastcgi_script_name`, negazione 404 per gli altri `.php`.
- `compose.env` (non tracciato): solo `APP_KEY`, rigenerata.
- Documentazione (non parte dell'implementazione operativa): `docs/project/milestones.md` (correzione link T-005, sviluppatore), `docs/project/current-state.md` (grill, attivazione, emendamenti), spostamento di questo task da `proposed/` ad `active/` e poi a `completed/`.

## Risultati dei controlli

Verifiche preliminari eseguite dallo sviluppatore durante il grill:

- `ss -ltnp | grep ':8000'` (2026-12-20): nessun ascoltatore, porta libera.
- `ss -ltnp | grep ':8080'` (2026-12-20): nessun ascoltatore, porta libera.
- `docker compose --env-file compose.env run --rm app php-fpm -tt` (2026-12-20): configurazione validata; `listen = 9000`, `allowed_clients` non limitato, pool `www-data`.
- Digest delle tre immagini estratti dall'output di `docker pull` (2026-12-20): registrati in «Decisioni emerse».

Esecuzione del task (2026-12-26, comandi dello sviluppatore):

- `docker compose --env-file compose.env run --rm app php artisan key:generate --show` → `base64:SSHCFuhU8XsfhGabrCyPYwZx5fi+Pc+sBNQS3eR34rc=` (container temporaneo).
- `docker compose --env-file compose.env up -d` → 4/4 avviati: postgres e redis healthy, app e nginx started.
- `docker compose --env-file compose.env ps` → app up, `9000/tcp` esposta non pubblicata; nginx up, `127.0.0.1:8080->80/tcp` (loopback-only, unico servizio pubblicato); postgres healthy `postgres:17@sha256:1b1e…`; redis healthy `redis:8-alpine@sha256:7c00…`; nginx `nginx:stable-alpine@sha256:83cc…` risolta a nginx/1.30.9.
- `curl -i http://127.0.0.1:8080/` → `HTTP/1.1 200 OK`; header: `Server: nginx/1.30.9`, `X-Powered-By: PHP/8.5.12`, `Content-Type: text/html; charset=utf-8`, `Set-Cookie: XSRF-TOKEN` e `redisphp-session` cifrati (nessun errore di cifratura con la chiave rigenerata).
- Prova forte: `grep -c 'Laravel'` → 0 (criterio originale, fallito: emendato, diagnosi in «Decisioni emerse»); `grep -c 'laravel'` → 3 (criterio emendato, > 0); `grep -c 'lara'` → 4 (aggiuntiva, include `laracasts.com`).
- `grep 'APP_URL' compose.yml` (sviluppatore) → `APP_URL=http://127.0.0.1:8080/` con slash finale; corretto in seguito — `grep` dell'agente (2026-12-26): riga 40 `APP_URL=http://127.0.0.1:8080`, senza slash e senza `:8000`.
- `grep '^APP_KEY=' compose.env` → `APP_KEY=base64:SSHCFuhU8XsfhGabrCyPYwZx5fi+Pc+sBNQS3eR34rc=`, coincide con l'output di `key:generate --show`.
- `docker compose exec nginx nginx -t` → syntax ok, test successful (aggiuntivo, non richiesto dal task).
- Verifica browser (2026-12-26): network tab — document 200 (44.2 kB), `app-6jSCucsl.css` 200 stylesheet, `app-BvRk9kiK.js` 200 script, font Instrument Sans (woff2/woff) 200, `favicon.ico` 200 x-icon. Asset di `/build` serviti da nginx con MIME corretti: la scelta del serving statico è dimostrata, non solo affermata.

Verifiche di coerenza eseguite dall'agente in sola lettura (2026-12-26):

- Lettura integrale di `compose.yml`: le tre righe `image:` portano i digest registrati; `APP_URL=http://127.0.0.1:8080` senza slash; il servizio nginx ha binding `127.0.0.1:8080:80`, `depends_on` app `service_started`, volumi `nginx.conf:ro` e `./backend:ro`. Nessuna riga `SESSION_DRIVER` in prima esecuzione: aggiunta in fase finale.
- Lettura di `docker/nginx/nginx.conf`: `listen 80` esplicito e `fastcgi_pass app:9000` — entrambe le correzioni della review applicate.
- `git status --short` → `M compose.yml`, `M docs/project/current-state.md`, `M docs/project/milestones.md`, `D docs/tasks/proposed/T-006-nginx-smoke-test.md`, `?? docker/nginx/`, `?? docs/tasks/active/T-006-nginx-smoke-test.md`. `compose.env` assente perché gitignored (per design: l'evidenza della chiave è il grep).
- `git diff --stat` → compose.yml +16 righe; resto documentazione.
- `git diff --check` → nessun errore di whitespace.

Chiusura (2026-12-26):

- `grep 'SESSION_DRIVER|APP_URL' compose.yml` (agente): riga 52 `- SESSION_DRIVER=database`, riga 40 `- APP_URL=http://127.0.0.1:8080` senza slash.
- `docker compose --env-file compose.env up -d` (sviluppatore): `app` ricreato per la riga di env nuova (`Started`), nginx `Running`, postgres e redis `Healthy`.
- Smoke riverificato sullo stato finale post-recreate (sviluppatore): `curl -i http://127.0.0.1:8080/` → `HTTP/1.1 200 OK`, `Server: nginx/1.30.9`, `X-Powered-By: PHP/8.5.12`, cookie cifrati; `curl -s http://127.0.0.1:8080/ | grep -c 'laravel'` → 3. Il passaggio regge dopo il recreate di `app`: l'IP non è cambiato e la risoluzione di nginx è ancora valida.

## Problemi residui

- Risolti alla chiusura: `SESSION_DRIVER=database` aggiunto (riga 52 di `compose.yml`) e runtime allineato dal recreate, che ha portato in esecuzione anche l'`APP_URL` corretto senza slash.
- Caratteristica nota per il futuro: nginx risolve l'upstream statico `app:9000` solo al proprio avvio. Il recreate del 2026-12-26 non ha rotto il passaggio (200 post-recreate, IP invariato), ma un recreate futuro che cambi l'IP di `app` richiede `docker compose restart nginx`; alternativa da studiare in seguito: risoluzione runtime con `resolver`.
- File www-data prodotti dallo smoke (Blade compilate, log) e righe di sessione nella tabella `sessions` di `app`: caratteristiche accettate nel grill, nessuna azione.

## Riepilogo finale

nginx aggiunto a Compose (`nginx:stable-alpine` ancorata al digest, binding loopback `127.0.0.1:8080:80`, FastCGI su `app:9000`, mount `./backend:ro`) con configurazione completa in `docker/nginx/nginx.conf` (`listen 80` esplicito, `try_files` Laravel, negazione degli altri `.php`). `APP_URL` portato a `http://127.0.0.1:8080` in `compose.yml`, `SESSION_DRIVER=database` reso esplicito, `APP_KEY` rigenerata con `key:generate --show` e sostituita in `compose.env`, tre immagini ancorate per digest. Smoke test superato sullo stato finale: 200 con `X-Powered-By: PHP/8.5.12` e cookie cifrati, `grep -c 'laravel'` = 3, browser con asset di `/build` tutti 200. Tutti i dieci criteri verificati; con questo task M1 si chiude a `0.1.0`.
