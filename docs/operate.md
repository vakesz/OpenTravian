# Operate

## Health and logs

All services report health in `docker compose ps`. nginx waits for PHP-FPM's private ping endpoint before accepting traffic, the engine's health check reads its Redis heartbeat without loading the game, and the public `/healthz` endpoint reports nginx readiness only.

```sh
docker compose ps
docker compose logs -f php engine web
```

Application errors go to `error_log.log` in the state volume and to the container logs, which rotate (size-capped). PHP-FPM defaults to eight game workers (256 MB/60 seconds each), with `admin.php`/`setup.php` on a second one-worker pool (1536 MB, one hour); tune `TRAVIAN_FPM_*` in `.env` only after inspecting the private status endpoint with `cgi-fcgi` against `/fpm-status` on port 9000.

## Backups

Backups run on a schedule: the engine writes a complete gzip snapshot of both databases to `/var/lib/travian/backups/` every day (`TRAVIAN_BACKUP_ENABLED=0` turns the schedule off). Admin backups use the same format, and restoring one restores world and account databases together, after a safety backup, like `tools/backup.php`. Each backup is two files: `backup-<ms>-<random>.sql.gz` (the world) and `backup-<ms>-<random>-account.sql.gz`. Retention keeps the newest `TRAVIAN_BACKUP_KEEP_LAST` backups (default 3) plus the newest one of each of the last `TRAVIAN_BACKUP_KEEP_DAILY` days (default 7); the variables are in [`.env.example`](../.env.example) and [configuration.md](configuration.md).

The state volume is lost by `docker compose down -v`, so also export backups to the host: set `TRAVIAN_BACKUP_EXPORT_DIR=/exports` and bind-mount a host directory there (for example a volume `/srv/travian-backups:/exports` on the `engine` service in a `compose.override.yaml`). Every backup is copied under a temporary name and renamed when complete (world dump last), so the export never holds a partial backup; a failed copy is logged and warned about by the Engine health page and preflight.

Run, list or verify backups by hand:

```sh
docker compose exec -u www-data php php tools/backup.php backup
docker compose exec -u www-data php php tools/backup.php list
docker compose exec -u www-data php php tools/backup.php verify [<backup-name>]
```

`verify` checks that each dump is an intact gzip archive ending with the line `mariadb-dump` writes when it finishes, and exits 1 on any damaged file; without a name it checks every backup. `list` shows each backup's size. Every dump comes from `DB::dumpTo()`: one consistent snapshot, rows in primary-key order, binary columns as hex, renamed into place only when complete.

### Restore

```sh
docker compose stop engine
docker compose exec -u www-data php php tools/backup.php restore <backup-name> --yes [--world-only] [--no-state]
docker compose start engine
```

Restore takes a safety backup first, then replaces the world and account databases (`--world-only` leaves the account database alone). It refuses to run without `--yes` or while the engine is running (a heartbeat no older than 90 seconds; a stopped engine's Redis key lingers but is stale after a minute and a half).

### Encrypted state archive

The databases do not hold everything: SMTP, payment, social sign-in and CAPTCHA credentials and administrator two-factor enrolment live in generated state files (`*.local.*`). Set `TRAVIAN_BACKUP_STATE_PASSPHRASE` (off by default) and every backup also writes `backup-<ms>-<random>-state.enc`: those files sealed with libsodium (Argon2id-derived key, authenticated payload, so a wrong passphrase or any change is rejected). `connection.local.php` is left out because an install recreates it. The passphrase is read from the environment only and never written to disk or a log; keep a copy elsewhere, since without it the archive cannot be opened and the databases still restore with `--no-state`.

The archive is exported, listed (`+state`), verified (`verify` authenticates it when the passphrase is set) and pruned together with its backup. `restore` opens it first and stops early on a passphrase mismatch, restores the databases, then writes the state files back mode 0600; `--no-state` restores the databases only.

### Restore from the export directory

`docker compose down -v` deletes the state volume together with the in-volume backups and the generated configuration the tools read. To recover, reinstall a world with the same settings ([install.md](install.md#reinstalling)), stop the engine, then restore from the host export directory:

```sh
docker compose stop engine
docker compose exec -u www-data php php tools/backup.php list --dir=/exports
docker compose exec -u www-data php php tools/backup.php restore <backup-name> --yes --dir=/exports
docker compose start engine
```

With `TRAVIAN_BACKUP_STATE_PASSPHRASE` set to the value the backup was made with, this also brings back the credentials and two-factor enrolment of the lost state volume.

## Rotating the database password

The game connects as a dedicated database user (`travian`, or `TRAVIAN_APP_DB_USER`), never as `root`; its password is generated at install and stored only in `connection.local.php` and `globalConfig.php`. To rotate it with the database administrator password (which the running services do not hold), then restart the engine:

```sh
set -a; . ./.env; set +a
docker compose exec -u www-data -e TRAVIAN_DB_ADMIN_PASSWORD="$MARIADB_ROOT_PASSWORD" php php tools/rotate-db-password.php --yes
docker compose restart engine
```

A new random password goes into a 0600 journal first, the account is altered on every host, both files are rewritten and the login checked before the journal is removed; if interrupted, run the same command again. Web workers use the new password from their next request.

## Rotating the Redis password

Redis holds only caches, login throttles and the engine heartbeat, so nothing is lost when it restarts. Replace `REDIS_PASSWORD` in `.env` (or delete the line and run `sh config/bootstrap-env.sh`), then recreate the services that use it:

```sh
docker compose up -d --force-recreate redis php engine
```

## Metrics

The stack can expose Prometheus metrics for the engine and the world, off until you create a token, and never on the public port: nginx answers 404 for `/metrics` on port 80 and the endpoint lives on port 9145 of the `web` service, exposed to the Compose network only, behind a bearer token from protected state. Create the token (the tool prints the file it wrote, never the value; `--rotate` replaces it):

```sh
docker compose exec -u www-data php php tools/metrics-token.php
docker compose exec php cat /var/lib/travian/metrics-token.local > travian-metrics-token
```

In `prometheus.yml`, for a Prometheus attached to the stack's frontend Compose network (`<project>_frontend`), scrape `web:9145` at `/metrics` with `authorization: {type: Bearer, credentials_file: /etc/prometheus/travian-metrics-token}`. For a Prometheus on the host, publish `127.0.0.1:9145:9145` on the `web` service in a `compose.override.yaml` and scrape `127.0.0.1:9145` (the token is still required). After updating, recreate `web` (`docker compose up -d web`). Exported metrics are aggregate numbers only (engine up/heartbeat age and start, last round end/duration, overdue queues, quarantined tasks, mail queue, players online/total, last backup age, slow-query count, HTTP requests by status class) with no player, village or alliance names or ids, addresses, or query text.

## Versions and upgrades

Releases are git tags (`vX.Y.Z`) and published image tags (`X.Y.Z`, `X.Y` and `latest`). Patch (`1.0.x`) and minor (`1.x.0`) releases upgrade in place. A major (`x.0.0`) release, and any release changing `database/account.sql` or `database/world.sql`, changes the schema: there are no migrations (schema changes are made only in those two files), so a world from an older schema must be reinstalled; see [install.md](install.md#reinstalling).

To upgrade a published-image deployment (back up first, see Backups):

```sh
sed -i 's/^TRAVIAN_VERSION=.*/TRAVIAN_VERSION=1.1.0/' .env
docker compose pull
docker compose up -d --wait
```

Check `docker compose ps` and sign in before deleting the backup you took. To roll back, set the previous version and run the same two commands; if the release changed the schema, restore the backup you took first.

## Reset

To throw a world away and start over, follow [Reinstalling](install.md#reinstalling). `docker compose down -v` deletes the databases and the state volume, so export a backup first.

## Catching up after engine downtime

The engine writes its heartbeat to Redis and every 15 seconds to `config.engineBeat`. When it starts and the last stored beat is more than `TRAVIAN_CATCHUP_AFTER_SECONDS` (default 300) in the past — stopped, crashed, or restored from a backup — it runs a catch-up pass before any worker starts: overdue construction, demolition, research, merchant trips, troop movements and training rows are completed in due-time order at their original due times, at most `TRAVIAN_CATCHUP_RATE_PER_SECOND` rows a second (default 50) for at most `TRAVIAN_CATCHUP_MAX_SECONDS` (default 600), through the same processors and transactions as the workers. Whatever is still overdue then is left to the normal workers; a world that never ran, or was away less than the threshold, does not run the pass.

## Reset the round

When a round has finished (a World Wonder reached level 100, or the Natars finished it), an administrator starts the next round in the same world, without a reinstall, from **Operations > Round reset** in the control panel (`admin.php?action=roundReset`); nothing changes until a mode is picked, the world title typed and the form submitted.

The procedure takes a backup first (exempt from retention), archives the round (winner, summary, rankings and medals), then wipes and reseeds the world. **Keep accounts** restores every player's id, name, password, email, tribe and settings with a fresh start village (gold, hero, villages and scores start over); **Remove accounts** deletes every player account. Bots are never kept. If a step after the archive fails, the world stays paused in recovery mode: restore the backup taken by the reset (see [Restore](#restore)), which returns it to before the archive, then run the reset again. Every reset writes `round.archive` and `round.reset` to the audit log. Rounds never reset on their own: a finished round stays frozen until an administrator resets it.

## Change the world speed

`tools/set-world-speed.php` changes an installed world's speed atomically across its connection file and `gameServers` row, then reconciles villages and heroes. Dry-run first, then apply:

```sh
docker compose exec -u www-data php php tools/set-world-speed.php --speed=<1..1000000000> --from-speed=<current speed>
docker compose exec -u www-data php php tools/set-world-speed.php --speed=<1..1000000000> --from-speed=<current speed> --apply
```

It refuses a mismatched `--from-speed`, and refuses (dry run included) when the world is already as old as the new speed's round. Add `--reset-start` to move the round start to now in the same change, then restart the engine. See [Local differences](development.md#local-differences) for what speed changes.

## Other tools

Quarantined-task recovery is documented in the [tools guide](../tools/README.md). Schema changes are made in `database/world.sql` and `database/account.sql`; an existing world picks them up on reinstall.

## Gold purchases

Gold purchase setup (Stripe/PayPal configuration, webhooks and credentials), refunds/disputes and test-mode testing are documented in [configuration.md](configuration.md#gold-purchases-stripe-and-paypal). This page covers operating the deployed stack only.
