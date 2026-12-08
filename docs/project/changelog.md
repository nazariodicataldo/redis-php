# Changelog

Il formato segue [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) e il [Semantic Versioning](https://semver.org/lang/it/). Finché l'API non è stabile si usa `0.x.y`; la chiusura di una milestone incrementa la versione minore.

Categorie disponibili: `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, `Security`.

## [Unreleased]

### Added

- Struttura iniziale della documentazione di progetto e dei task.
- Dockerfile PHP 8.5-FPM in `docker/backend/Dockerfile` con Composer 2 e le estensioni `pdo_pgsql`, `intl`, `zip`, `bcmath`, `pcntl` e `redis` (PECL).
- `compose.yml` con i servizi `postgres` (PostgreSQL 17) e `redis` (Redis 8), entrambi con healthcheck.
- Volume `postgres-data` per la persistenza dei dati Postgres. Redis non ha volume.
- Script `docker/postgres/init/01-create-database.sql`, che crea il database `app_test` alla prima inizializzazione del volume.
- `compose.env.example` con le chiavi di Compose: `APP_KEY=`, `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`, `REDIS_DB=0`, `REDIS_CACHE_DB=1`. `compose.env` è ignorato da Git e va passato a Compose con `--env-file`.
- Servizio `app` in `compose.yml`: build dal Dockerfile di `docker/backend/`, bind mount di `backend/`, volumi `backend-vendor` e `composer-cache`, `environment` alimentata da `compose.env`, `depends_on` con `condition: service_healthy` verso `postgres` e `redis`.
- Migrazioni eseguite sul database `app` dal container; ambiente ricostruibile da zero: dopo `down -v` e `up -d`, `composer install` ricostruisce `vendor` e `migrate` ricrea lo schema.
- Ambiente di test Pest su servizi reali (T-005): `phpunit.xml` punta a Postgres `app_test` e cache Redis DB `2` con prefisso `test_` tramite voci `<server>`; test d'integrazione di scrittura/lettura con assert di isolamento da `app` e dai Redis DB `0` e `1`, tramite le connessioni di verifica `pgsql_dev` e `cache_dev` in `config/database.php`.

### Removed

- `backend/.env` e `backend/.env.example`: `compose.env` è l'unica sorgente delle variabili d'ambiente.