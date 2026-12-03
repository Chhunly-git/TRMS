# CLAUDE.md — TRMS (Trust Regulator Management System)

Internal management system for the Trust Regulator (និយ័តករបរធនបាលកិច្ច), Cambodia.
Modules: inbound/outbound official documents with approval workflows and PDF annotation,
leave requests, weekly reports, meeting-room booking, attendance (Hikvision biometrics),
work schedules, HR officer profiles, users/departments/offices/positions, Telegram alerts, backups.

## Workflow rules (always follow)

1. **Plan first.** For any non-trivial change, write a plan and wait for my approval before editing code.
2. **Review your own plan** before showing it: list risks, missing steps, and files that could break
   (especially workflow/permission logic in Inbound/Outbound documents).
3. **Small steps.** After each step, run the relevant tests. Do not move on if they fail.
4. **Verify before saying "done".** Run the Laravel test suite and `npm run build` for the Vue app,
   and show me the output. Never claim a task is complete without evidence.
5. **Don't touch** `.env*` files, `*.sql` seed dumps, or `docker/*production*` / `compose.prod.yaml`
   unless I ask.
6. Ask before any destructive DB command (`migrate:fresh`, `migrate:rollback`, `db:wipe`, dropping columns).

## Project layout

```
compose.yaml / compose.prod.yaml   Docker dev / production stacks
docker/laravel, docker/vuejs       Dockerfiles, entrypoints, supervisord, nginx
laravel-app/                       Backend API — Laravel 13, PHP 8.4, Octane (RoadRunner), Sanctum
vuejs-app/                         Frontend SPA — Vue 3, Vite, Pinia, Vue Router, AdminLTE 3 / Bootstrap 4
DATABASE_SCHEMA.md                 Full schema docs (44 tables, 9 modules) — read this before DB work
instructions/SESSION-1.md          Docker developer guide (note: still titled "ChatSystem", same setup)
scratch/                           Throwaway — ignore
```

## Running (everything runs in Docker)

```bash
docker compose up --build -d          # start: laravel, vuejs, mysql, minio, phpmyadmin
docker compose exec laravel-service bash
docker compose exec vuejs-service sh
```

| Service | URL |
|---|---|
| API (Laravel Octane) | http://localhost:8000/api |
| Frontend (Vite) | http://localhost:5173 |
| MinIO console | http://localhost:9001 (buckets `trms-bucket` private, `trms-public`) |
| phpMyAdmin | http://localhost:9090 |

The Laravel container entrypoint runs `composer install`, `npm install`, `migrate --force`,
`storage:link`, then supervisord starts **Octane (`--watch`)**, `queue:work`, and `schedule:work`.
Octane keeps code in memory: if a PHP change doesn't show up, run
`docker compose exec laravel-service php artisan octane:reload`.

## Common commands

```bash
# Backend (inside laravel-service)
php artisan test                         # PHPUnit; uses SQLite :memory: (see phpunit.xml)
php artisan test --filter=DocumentNumberingTest
./vendor/bin/pint                        # code style
php artisan migrate
php artisan route:list --path=api

# Frontend (inside vuejs-service)
npm run build                            # must pass before a frontend task is "done"
```

Scheduled jobs (`routes/console.php`): `backup:run` daily 02:00,
`inbound-documents:send-deadline-alerts` daily 08:00. Timezone: Asia/Phnom_Penh.

## Backend architecture (laravel-app)

- **Routes:** all API in `routes/api.php`. Public: signin, password reset, Google OAuth, geo lookups,
  Hikvision webhook, signed `/files`. Everything else is under `auth:sanctum` + `enabled`;
  management routes also use `admin`.
- **Controllers:** `app/Http/Controllers/API/*Controller.php`. They contain most business logic.
  `InboundDocumentController` (~3.9k lines) and `OutboundDocumentController` (~1.9k) are the core —
  read the relevant methods carefully before changing them.
- **Response shape:** `response()->json(['success' => true, 'message' => '…Khmer…', 'data' => …])`.
  Keep this shape; the Vue app depends on `data`.
- **Validation:** mostly inline `$request->validate([...])`; user endpoints use Form Requests in
  `app/Http/Requests/User/`.
- **Services (`app/Services`):** reuse these instead of duplicating logic —
  `StorageService` (MinIO/S3 primary disk with fallback to local `public`), `FileUrlService`
  (temporary signed file URLs), `DocumentNumberService`, `DocumentRenderService`,
  `WorkflowRecipientService`, `HtmlSanitizerService` (sanitize any rich HTML),
  `TelegramService`, `HikvisionService`.
- **Permissions:** `users.level` is `ADMIN` or `USER`. `AdminMiddleware` lets ADMIN through and checks
  per-path permissions for others. Per-user menu permissions must match
  `vuejs-app/src/constants/menuPermissions.js` ↔ `User::DEFAULT_OFFICER_PERMISSIONS` 1:1 —
  change both together. Note: ADMIN must NOT act as approver/DG in document workflows
  (see `tests/Feature/AdminCannotActAsApproverOrDgTest.php`).
- **Middleware:** `BearerTokenFromQuery` (token in query string, for file/PDF links),
  `UnicodeCorrection` (Khmer text normalization), `CheckEnabled` (alias `enabled`).
- **Migrations:** `database/migrations`, named `YYYY_MM_DD_00000N_description.php`.
  Always add a new migration — never edit an already-run one. Update `DATABASE_SCHEMA.md` when schema changes.

## Frontend architecture (vuejs-app)

- `src/components/pages/*.vue` — one large page per module (`InboundDocument.vue` ~7k lines).
- `src/functions/api/<module>.js` — one file per module; functions named `apiXxx` using axios and
  `import.meta.env.VITE_APP_API_URL`. Add new endpoints here, not inline in components.
- `src/stores/user.js` (Pinia, persisted) holds the Sanctum token; `main.js` axios interceptors add the
  Bearer token and redirect to `auth.signin` on 401.
- `src/router/index.js` routes + guard; `src/functions/swal.js` for alerts (SweetAlert2).
- `src/utils/` — `letterComposer.js`, `opinionBoxHelper.js`, `diffHelper.js`, `durationHelper.js`.
- PDF features use `pdfjs-dist` + `pdf-lib` (annotator, signatures, opinion boxes); tables use TanStack Table.
- Path alias `@` → `src/`.

## Conventions

- **UI text and user messages are in Khmer.** Code comments are a mix of Khmer and English — either is fine.
  UI font: Khmer OS Siemreap; Moul for signer names/headings in official documents.
- `.editorconfig`: LF line endings; 4 spaces for PHP; 2 spaces for JS/Vue/JSON/YAML.
- **Git:** branches `main`, `lyhov-dev`, `chhunly-dev`. Conventional commits with a scope, e.g.
  `feat(inbound): …`, `fix(docker): …`, `refactor(telegram): …`, `style(ui): …`.
- Add/extend Feature tests in `laravel-app/tests/Feature` for permission or workflow changes.

## Gotchas

- Files are stored on MinIO; old files may still be on the local `public` disk — always go through
  `StorageService`, and serve private files via signed URLs (`FileUrlService`).
- Document workflows have many states (DRAFT, RETURNED, SUBMITTED_TO_DG, …) and branch-isolated parallel
  flows. Inbound and Outbound are intentionally kept consistent — when changing one, check the other.
- Windows host: bind mounts are slow, so `vendor/` and `node_modules/` live in Docker volumes;
  Vite uses polling for file watching.
