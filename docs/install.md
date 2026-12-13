# Install

## Prerequisites

| Requirement | Minimum | Notes |
| --- | --- | --- |
| Docker Engine | 24 | Docker Desktop and OrbStack work; see [troubleshooting.md](troubleshooting.md) for OrbStack |
| Docker Compose plugin | 2.18 | `docker compose version`; older versions fail on nested variable defaults |
| CPU | linux/amd64 or linux/arm64 | Published images are multi-arch (Apple Silicon needs no emulation) |
| Memory | 2 GB free for Docker | MariaDB's buffer pool defaults to 256 MiB. Redis caps its cache at 200 MiB |
| Free ports | 8080 (local) or 80 and 443 (with `compose.tls.yaml`) | `APP_PORT` changes the local port |
| Git LFS | any recent | Run `git lfs install` before cloning; the game-pack images in `assets/` are LFS objects |

## Quick start

```sh
git clone https://github.com/vakesz/OpenTravian.git && cd OpenTravian
sh config/bootstrap-env.sh
COMPOSE_FILE=compose.yaml:compose.build.yaml docker compose up -d --build --wait
docker compose exec -u www-data php php tools/preflight.php
```

To pull the published images instead of building, use plain `docker compose up -d --wait` (see [Deploy](deploy.md#published-images)). The preflight is the first step after `docker compose up`: it checks PHP, the state directory, disk and, once a world is installed, the database, Redis, the engine heartbeat, SMTP and world speed, printing `OK`/`INFO`/`WARN`/`FAIL` and exiting 1 on any `FAIL`.

`bootstrap-env.sh` writes `.env` with freshly generated secrets (`openssl rand -hex 32`) and your user/group ids, never overwriting a value already set, and prints the setup token; then open [http://localhost:8080/setup/](http://localhost:8080/setup/) and finish the wizard. To skip it, set `TRAVIAN_INSTALL_MULTIHUNTER_PASSWORD` in `.env` before `docker compose up` ([headless install](#headless-install)).

## Setup wizard

The wizard has two modes and a review step before it installs.

- **Quick install** asks for the database login, world name, a speed preset (1x, 2x, 3x, 5x or 10x), Natar farm villages to seed (none, 40, 150 or 400), the Multihunter password and an optional starter player. Everything else uses defaults; the default playable tribes are Romans, Teutons, Gauls, Egyptians, Huns, Spartans and Vikings.
- **Advanced install** also takes any farm village count from 0 to 1000 and exposes the world ID and URLs, database names, a free numeric speed from 1x through 1,000,000,000x, starting gold, map size (100, 200 or 400), every playable tribe, speed-profile overrides (see [Local differences](development.md#local-differences)) and game rules (vacation days, starting adventures, refer-a-friend limit, alliance size, automatic registration close, vouchers, Season Pass, World Wonder plans, Palace/Residence Finish now with gold above 1x, automatic raids, one farm list per account, system auctions, starvation). Rule overrides are applied by `game/include/config/config.after.php`; only the whitelist in `game/include/Game/WorldOverrides.php` is accepted.

Form defaults match Compose: database host `db`, admin user `root` (password: `MARIADB_ROOT_PASSWORD` from `.env`), account database `travian_main`, world database `travian_world`, URLs from `TRAVIAN_BASE_URL`. If either selected database already contains tables, the wizard stops and asks whether to clear exactly those two databases; choose **Yes** only when replacing a world you can lose. When it finishes, sign in with the starter player; the staff account is `Multihunter` via the normal login, then `/admin.php` (the starter player is not an administrator).

## Email is optional

Support tickets, email verification, password reset and other mail features need an SMTP server, but you can install without one and add it later: leave the SMTP host empty and mail is queued in `mailServer` with nothing delivered (the Support form refuses tickets instead of pretending they were sent). With SMTP, enter a TLS host, port, encryption (STARTTLS or SMTPS), sender address, credentials if needed, and the support recipient; the password lives only in `smtp.local.php`, never in SQL or the repository. Multihunter can change both in the admin panel at any time, and queued mail is then delivered.

## Headless install

The same installer that backs the wizard runs from the command line (`tools/install.php`). Put settings in `.env` as `TRAVIAN_INSTALL_*` — the install section of [`.env.example`](../.env.example) lists them, with the world-rule and speed-profile variables and their defaults; leave a variable unset or empty to keep the built-in default, and an out-of-range profile value stops the install naming the field. `docker compose up -d --wait` then installs the world before the web service starts; to run it on demand instead:

```sh
docker compose run --rm installer
```

Only `TRAVIAN_INSTALL_MULTIHUNTER_PASSWORD` is required (at least 12 characters). Speed, starter player, tribes, map size, starting gold, farm villages and the SMTP block are optional; leave `TRAVIAN_INSTALL_SMTP_HOST` unset to install without email. The administrative database password comes from `MARIADB_ROOT_PASSWORD`; world/database names, base URL and support recipient come from the usual `TRAVIAN_*` variables ([configuration.md](configuration.md)). The installer exits 0 when a world is already installed, refuses non-empty databases unless you pass `--reset` (`docker compose run --rm installer install --reset`), and only the `installer` service receives the database administrator password.

## Reinstalling

Schema changes are made only in `database/account.sql` and `database/world.sql`, with no migration path, so a world installed from an older schema needs a reinstall. This is the single reinstall procedure; other pages link here. Worlds installed before `activation.newsletter`/`users.newsletter` or `account_oauth_identity` was added need a reinstall, and a fresh installation should be verified after editing either schema.

1. Take a backup if the world matters ([operate.md](operate.md#backups)).
2. `docker compose down -v` permanently deletes both `mariadb_data` and `travian_state`, including the in-volume backups. Keep an off-volume copy first.
3. `docker compose up -d --wait`, then run the wizard or `docker compose run --rm installer` again.

To replace only the world and keep the rest of the stack, rerun the wizard or `docker compose run --rm installer install --reset`; it clears exactly the two configured databases after confirmation.
