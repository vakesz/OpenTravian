# Tools

One line per tool; see each file's header or `--help` for usage.

- `backup.php`: backup/list/verify/restore of the world and account databases ([operate.md](../docs/operate.md#backups)).
- `install.php`: headless world install ([install.md](../docs/install.md#headless-install)).
- `preflight.php`: operator preflight checks (see its header).
- `rotate-db-password.php`: rotate the application database user's password (see [operate.md](../docs/operate.md#rotating-the-database-password)).
- `metrics-token.php`: create/rotate the Prometheus bearer token ([operate.md](../docs/operate.md#metrics)).
- `translations.php`: export/import/status of a locale catalogue ([translations.md](../docs/translations.md)).
- `set-world-speed.php`: change an installed world's speed ([operate.md](../docs/operate.md#change-the-world-speed)); `reconcile-world-speed-profile.php` is its internal repair phase — do not re-run it with an old `--from-speed` after a successful change.
- Dev-only helpers live in `dev/`, not here; see [development](../docs/development.md). Test code lives in [`tests/`](../tests/README.md).

## World maintenance

- `regenerate-waters.php` (`--replace`, `--seed`, `--apply --undo=FILE`, `--revert=FILE`) gives an installed world solid seas, rivers and large lakes or re-renders its water, keeping villages, owned oases, the start area and Wonder sites; `flush-map-cache.php` clears the cached map block and mark images. See their headers for options.

## Quarantined engine tasks

Quarantined engine tasks (rows that failed 5 times) are moved out of their queue table into `scheduled_task_failures` with `quarantined_at` set and the full row as JSON in `payload`. List them with `docker compose exec db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" travian_world -e "SELECT task_table, task_id, last_error, quarantined_at FROM scheduled_task_failures WHERE quarantined_at IS NOT NULL"'`. The control panel's Engine health page lists them with the error and time and has a Requeue button (a CSRF-protected, audit-logged POST that calls the same `TransactionalTask::requeue()`).
After fixing the cause, or from the command line, restore a task with the game bootstrap loaded (tables: `building_upgrade`, `demolition`, `movement`, `research`, `send`; replace `movement` and `123` with the table and id from the listing): `docker compose exec -u www-data php php -r 'require "/travian/game/deployment/include/env.php"; require "/travian/game/include/bootstrap.php"; var_dump(\Core\Jobs\TransactionalTask::requeue("movement", 123));'`. `requeue()` re-inserts the row and deletes the ledger entry; it returns `false` if nothing is quarantined under that id and throws if the row id already exists.
