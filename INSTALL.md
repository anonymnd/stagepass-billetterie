# Installing StagePass

One command installs and starts the whole application: PHP/Symfony, nginx, MySQL 8, the background worker and the
scheduler. The database schema and realistic demo data are created automatically on the first start.

## 1. Prerequisites

| Tool | Version | Check |
|---|---|---|
| Docker Desktop (Windows, macOS) or Docker Engine (Linux) | 24+ with Compose v2 | `docker compose version` |
| Git | any | `git --version` |
| Free ports | 8080 (web) and 3307 (MySQL) | see [Troubleshooting](#5-troubleshooting) to change them |

Nothing else is needed on the machine: no PHP, no Composer, no MySQL.

## 2. Install and start

```bash
git clone https://github.com/anonymnd/stagepass-billetterie.git
cd stagepass-billetterie
docker compose up -d
```

The first start takes a few minutes (images are built, then about 300 demo orders are generated).
Follow the progress with:

```bash
docker compose logs -f init
```

When `init` prints **`StagePass is ready.`**, open **http://localhost:8080**.

What `docker compose up -d` starts:

| Service | Role |
|---|---|
| `database` | MySQL 8.0, data kept in the `database_data` volume |
| `init` | one-shot: runs the Doctrine migrations, then loads the demo data if the database is empty |
| `app` | PHP 8.3-FPM running Symfony 7.4 (prod mode) |
| `web` | nginx serving the site on port 8080 |
| `worker` | Messenger worker: sends sales to Google Sheets (off by default, see below) |
| `scheduler` | releases expired seat holds every minute |

## 3. Demo accounts

All demo accounts share the password **`stagepass`** (demo data only).

| Role | E-mail | What to try |
|---|---|---|
| Administrator | `admin@stagepass.test` | Dashboard, back office, publish or cancel a performance (`/admin`) |
| Cashier | `guichet1@stagepass.test` | Box office sale and door control (`/guichet`) |
| Customer | `client01@stagepass.test` … `client20@stagepass.test` | Seat map, purchase, PDF tickets, cancellation (`/compte/commandes`) |

You can also create your own customer account with **Créer un compte**.

Suggested 5-minute tour:

1. As a visitor, open a performance from the home page and look at the seat map.
2. Log in as `client01@stagepass.test`, pick two seats, reserve, pay with **Paiement accepté**, download the PDF.
3. Try **Carte refusée** on another order: the seats are released at once.
4. Log in as `guichet1@stagepass.test`, sell a seat at `/guichet`, then scan its code at `/guichet/controle`
   (copy the code printed under the QR code): accepted the first time, refused the second.
5. Log in as `admin@stagepass.test`: dashboard at `/admin`, then cancel a performance and watch every buyer refunded.

## 4. Everyday commands

```bash
docker compose ps                                   # state of the services
docker compose logs -f app worker scheduler         # application logs
docker compose down                                 # stop (data is kept)
docker compose down -v                              # stop and delete the database (demo data reloads next start)
docker compose exec app php bin/console app:holds:release   # release expired holds now
docker compose exec app php bin/console app:sheets:resync   # rewrite the Google sheet from the database
```

Run the automated tests (outside Docker, needs PHP 8.2+, Composer and the database container):

```bash
composer install
docker compose up -d database
composer qa          # coding standard, PHPStan, PHPUnit
```

## 5. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `ports are not available: ... 8080` | Another program uses port 8080. Start on another port: `HTTP_PORT=8088 docker compose up -d` (PowerShell: `$env:HTTP_PORT=8088; docker compose up -d`), then open http://localhost:8088 |
| Port 3307 already in use | `MYSQL_HOST_PORT=3308 docker compose up -d` |
| `docker: ... cannot connect to the Docker daemon` / error 500 on Windows | Docker Desktop's engine is not running. Open Docker Desktop and wait for "Engine running". If it never starts, enable virtualisation for WSL 2 (as administrator): `dism.exe /online /enable-feature /featurename:VirtualMachinePlatform /all /norestart`, `bcdedit /set hypervisorlaunchtype auto`, then reboot |
| The site answers 502 Bad Gateway | The `app` container is still starting or `init` failed: `docker compose logs init app` |
| `init` exits with an error | Usually the database was not ready or was reset during start-up: `docker compose up -d` again (migrations and demo data are idempotent) |
| You want an empty database without demo data | `docker compose down -v` then `LOAD_DEMO_DATA=0 docker compose up -d` |
| Line-ending errors in `docker/php/*.sh` after cloning on Windows | The repository forces LF (`.gitattributes`). If your Git rewrote them: `git config core.autocrlf false`, then `git rm --cached -r . && git reset --hard` |

## 6. Optional: Google Sheets synchronisation (level 4)

Off by default: sales are only logged by the `worker`. To send them to a real spreadsheet, follow
[docs/GOOGLE_SHEETS.md](docs/GOOGLE_SHEETS.md), then mount the key and enable the integration with a
`compose.override.yaml` (never commit the key):

```yaml
services:
    worker:
        environment:
            GOOGLE_SHEETS_ENABLED: "true"
            GOOGLE_SHEETS_SPREADSHEET_ID: "<your spreadsheet id>"
        volumes:
            - ./var/google-service-account.json:/run/secrets/google-service-account.json:ro
```

```bash
docker compose up -d
docker compose exec worker php bin/console app:sheets:resync
```

## 7. Configuration reference

All variables have working defaults; override them in the shell or a `.env` file next to `compose.yaml`
(see `.env.example`).

| Variable | Default | Purpose |
|---|---|---|
| `HTTP_PORT` | `8080` | Port of the website on the host |
| `MYSQL_HOST_PORT` | `3307` | Port of MySQL on the host |
| `APP_SECRET` | demo value | Symfony secret; set your own outside a demo (`openssl rand -hex 16`) |
| `LOAD_DEMO_DATA` | `1` | Load demo data when the database is empty |
| `HOLD_TTL_ONLINE` / `HOLD_TTL_BOX_OFFICE` | `600` / `300` | Seat hold duration in seconds (BR-03) |
| `GOOGLE_SHEETS_ENABLED` | `false` | Turns the spreadsheet synchronisation on |
