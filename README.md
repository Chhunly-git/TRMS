# TRMS — Trust Regulator Management System

Internal management system for the Trust Regulator (និយ័តករបរធនបាលកិច្ច).

**Modules:** inbound/outbound documents with approval workflows and PDF annotation, leave requests,
weekly reports, meeting-room booking, attendance (Hikvision biometrics), work schedules,
officer HR profiles, organization structure, Telegram notifications, and backups.

| Part | Tech |
|---|---|
| Backend API (`laravel-app/`) | Laravel 13, PHP 8.4, Octane (RoadRunner), Sanctum |
| Frontend (`vuejs-app/`) | Vue 3, Vite, Pinia, Vue Router, AdminLTE 3 / Bootstrap 4 |
| Database | MySQL 8.0 |
| File storage | MinIO (S3-compatible) |
| Runtime | Docker Compose |

---

## 1. Requirements

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (includes Docker Compose v2)
- Git

You do **not** need PHP, Composer, Node or MySQL on your machine — they all run inside Docker.

---

## 2. Project structure

```
TRMS/
├── compose.yaml              # Development stack
├── compose.prod.yaml         # Production stack
├── .env.example              # Docker settings (MySQL, MinIO, phpMyAdmin passwords)
├── docker/
│   ├── laravel/              # PHP image, entrypoints, supervisord config
│   └── vuejs/                # Node image, entrypoint, nginx config (production)
├── laravel-app/              # Backend API
├── vuejs-app/                # Frontend SPA
├── DATABASE_SCHEMA.md        # Database documentation (44 tables, 9 modules)
└── CLAUDE.md                 # Guide for Claude Code (AI assistant)
```

---

## 3. Setup (development)

### Step 1 — Clone the project

```bash
git clone <repository-url> TRMS
cd TRMS
```

### Step 2 — Create the environment files

Three `.env` files are needed. Copy each from its example:

```bash
cp .env.example .env
cp laravel-app/.env.example laravel-app/.env
cp vuejs-app/.env.example vuejs-app/.env
```

> On Windows (PowerShell) use `copy` instead of `cp`, with `\` in paths.

**a) Root `.env`** — set passwords for the Docker services:

```env
MYSQL_DATABASE=tr_system
MYSQL_USER=tr_user
MYSQL_PASSWORD=tr_password
MYSQL_ROOT_PASSWORD=root

MINIO_ROOT_USER=minioadmin
MINIO_ROOT_PASSWORD=minioadminpassword

PMA_USER=root
PMA_PASSWORD=root
```

**b) `laravel-app/.env`** — switch the database from SQLite to the MySQL container
(values must match the root `.env`):

```env
DB_CONNECTION=mysql
DB_HOST=mysql-service
DB_PORT=3306
DB_DATABASE=tr_system
DB_USERNAME=tr_user
DB_PASSWORD=tr_password
```

File storage already points to MinIO in the example:

```env
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=minioadmin              # = MINIO_ROOT_USER
AWS_SECRET_ACCESS_KEY=minioadminpassword  # = MINIO_ROOT_PASSWORD
AWS_BUCKET=trms-bucket
AWS_ENDPOINT=http://minio-service:9000
AWS_URL=http://localhost:9000/trms-bucket
AWS_USE_PATH_STYLE_ENDPOINT=true
```

Optional features (add only if you use them):

```env
SEED_ADMIN_PASSWORD=            # admin password for the seeder (default: "password")
GOOGLE_OAUTH_CLIENT_ID=
GOOGLE_OAUTH_CLIENT_SECRET=
GOOGLE_OAUTH_CALLBACK_URL=
TELEGRAM_BOT_TOKEN=
TELEGRAM_DEFAULT_CHAT_ID=
MAIL_MAILER= / MAIL_HOST= / ...  # for password-reset and verification emails
```

**c) `vuejs-app/.env`** — the defaults work for local development:

```env
VITE_APP_URL=http://localhost:5173
VITE_APP_API_URL=http://localhost:8000/api
```

### Step 3 — Build and start

```bash
docker compose up --build -d
```

The first start takes a few minutes. The Laravel container automatically:
1. runs `composer install` and `npm install`
2. generates `APP_KEY` (only if it is empty)
3. runs database migrations
4. creates the storage link
5. starts the API server (Octane), the queue worker and the scheduler

The MinIO buckets `trms-bucket` (private) and `trms-public` are created automatically.

Check that everything is running:

```bash
docker compose ps
docker compose logs -f laravel-service   # wait until Octane is listening on port 8000
```

### Step 4 — Create the first admin user

```bash
docker compose exec laravel-service php artisan db:seed
```

This creates the admin account **admin@gmail.com** with the password from `SEED_ADMIN_PASSWORD`,
or `password` if it isn't set. **Change this password after your first login.**

Optional master data:

```bash
docker compose exec laravel-service php artisan db:seed --class=MasterDataSeeder
docker compose exec laravel-service php artisan db:seed --class=InboundSenderOrganizationSeeder
```

> If you were given a database dump (`*.sql`), import it through phpMyAdmin
> (http://localhost:9090 → Import). Dumps are git-ignored and must never be committed.

### Step 5 — Open the app

| Service | URL |
|---|---|
| **TRMS (frontend)** | http://localhost:5173 |
| API | http://localhost:8000/api |
| MinIO console | http://localhost:9001 (login with `MINIO_ROOT_USER` / `MINIO_ROOT_PASSWORD`) |
| phpMyAdmin | http://localhost:9090 |

---

## 4. Daily development

```bash
docker compose up -d                       # start
docker compose down                        # stop (data is kept)
docker compose logs -f laravel-service     # backend logs
docker compose logs -f vuejs-service       # frontend logs

docker compose exec laravel-service bash   # shell into backend
docker compose exec vuejs-service sh       # shell into frontend
```

Inside the **backend** container:

```bash
php artisan migrate                 # run new migrations
php artisan octane:reload           # reload if a PHP change doesn't show up
php artisan test                    # run tests (uses in-memory SQLite)
./vendor/bin/pint                   # format PHP code
php artisan route:list --path=api   # list API routes
```

Inside the **frontend** container:

```bash
npm run build                       # check the production build works
```

Scheduled jobs run automatically (`php artisan schedule:work`):
database/file backup daily at 02:00, inbound-document deadline alerts daily at 08:00.

---

## 5. Production deployment

The production stack builds the code into images (no source mounts), serves the Vue app with nginx,
and does not expose MySQL or phpMyAdmin.

1. Create the root `.env` with **strong** `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` and `MINIO_ROOT_PASSWORD`.
2. Create `laravel-app/.env.production` with `APP_KEY`, `APP_URL`, `DB_*`, `AWS_*`, mail, Telegram and
   Google settings.
3. Optionally set in the root `.env`: `FRONTEND_PORT` (default 8080), `BACKEND_PORT` (default 8000),
   and the `VITE_APP_*` URLs (they are baked into the frontend at build time).
4. Build and start:

```bash
docker compose -f compose.prod.yaml up -d --build
docker compose -f compose.prod.yaml exec laravel-service php artisan db:seed   # first time only
```

---

## 6. Troubleshooting

| Problem | Fix |
|---|---|
| Laravel container keeps restarting | `docker compose logs laravel-service` — usually wrong `DB_*` values in `laravel-app/.env` |
| `SQLSTATE … Connection refused` | `DB_HOST` must be `mysql-service`, not `127.0.0.1` |
| PHP change has no effect | `docker compose exec laravel-service php artisan octane:reload` |
| Uploaded files / images not loading | Check the `AWS_*` values match the MinIO user/password; check MinIO is running |
| Frontend can't reach API / logs out immediately | Check `VITE_APP_API_URL` in `vuejs-app/.env`, then restart `vuejs-service` |
| Start completely fresh (**deletes all data**) | `docker compose down -v` then `docker compose up --build -d` |
| Line-ending errors in `*.sh` on Windows | Files must be LF (enforced by `.gitattributes`); re-clone or run `git add --renormalize .` |

---

## 7. Contributing

- Branches: `main` (stable), personal dev branches (e.g. `lyhov-dev`, `chhunly-dev`).
- Commit messages: `type(scope): description` — e.g. `feat(inbound): …`, `fix(docker): …`.
- Add a new migration for every schema change and update `DATABASE_SCHEMA.md`.
- Run `php artisan test` and `npm run build` before pushing.
- Never commit `.env` files or `*.sql` dumps.
