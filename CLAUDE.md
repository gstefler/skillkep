# Skill K.E.P

A corporate learning portal (LMS) for Hungarian companies, with separate views for learners, managers and administrators. It is a rethink of the earlier `gstefler/learning_platform` project.

- Repo: `gstefler/skillkep`, default branch `main`.
- The owner (Gábor) writes in Hungarian. Reply to him in Hungarian. The app UI is Hungarian too.
- Every page requires login. There is no public landing page and **no self-registration**: accounts are provisioned by the organisation/admin.

## Stack

- **Backend:** Laravel 13 (PHP ^8.3; 8.5 locally), Fortify (only login + password reset are enabled), Inertia v3, Wayfinder (typed routes generated into `resources/js/{routes,actions,wayfinder}`, gitignored).
- **Frontend:** Vue 3 + TypeScript, shadcn-vue (reka-ui) in `resources/js/components/ui`, Tailwind CSS v4, `@lucide/vue` icons, vue-sonner toasts.
- **Build:** Vite through vite-plus (`vp`). Fonts are self-hosted by the laravel-vite-plugin `bunny()` fonts helper, configured in `vite.config.ts`.
- **Local dev runs in Laravel Sail** (Docker): PostgreSQL, Redis (sessions, cache, queues), Horizon (queue workers) and the scheduler, Mailpit (mail UI on :8025) and pgweb (web PostgreSQL client on http://localhost:8081, bound to localhost only, auto-connected to the app DB; port via `FORWARD_PGWEB_PORT`). See the Tooling rules: every command runs through Sail. `node_modules` is installed inside Sail (Linux bindings), so run `sail bun install` rather than a host install.
- This started from the Laravel Vue starter kit. Its optional features were stripped with `laravel/chisel`: **registration, email verification, password confirmation, two-factor auth and passkeys are removed** (pages, components, routes, migrations, tests; see ADR-0002). Do not reintroduce them unless asked. The `verified` route middleware is harmless (User does not implement `MustVerifyEmail`).

## Tooling rules

- **Local development always runs in Sail.** Run PHP, Composer, Artisan and bun through `./vendor/bin/sail` (alias `sail`), never on the host: `sail artisan …`, `sail composer …`, `sail bun …`, `sail test`. Start the stack with `sail up -d`. The only exception is git.
- **JS: always `bun`. Never `node`, `npm` or `npx`** (use `sail bunx` if you need it).
- `sail composer setup`: first install (composer, `.env`, key, migrate, `bun install`, build).
- `sail composer dev`: dev servers (`php artisan dev`).
- `sail bun run build`: production assets.
- `sail bun run check` / `sail bun run check:fix`: vp lint and format (oxlint/oxfmt; 4-space indent, single quotes, Tailwind class sorting).
- `sail bun run types:check`: vue-tsc.
- `sail artisan test`: PHPUnit feature tests (tests guarded by a disabled Fortify feature are skipped, which is expected). `sail composer test` also runs Pint and PHPStan.
- `sail composer ci:check`: everything above.
- Seeded accounts after `sail artisan db:seed` (all with password `password`, local only), each at its own login address (ADR-0006; `APP_URL=http://localhost`): `superadmin@example.com` (superadmin) at http://admin.localhost, `distributor@example.com` (distributor admin of Tudásháló Partner Kft.) and `distributor2@example.com` (distributor admin of Alföldi Képzési Partner Kft.) at http://partner.localhost, `admin@example.com` (company admin of Nagy és Társa Kft., a Tudásháló company) and `test@example.com` (learner of the same company) at http://nagy-es-tarsa-kft.localhost. http://localhost itself has no login.
- Superadmins are created with `sail artisan user:create-superadmin` (prompts, or `--name= --email=`); the generated password is printed once and emailed.
- Run `sail bun run check`, `sail bun run types:check` and `sail artisan test` before you commit.

## Layout

```
docs/adr/                Architecture decision records (see "Architecture decisions")
docs/guides/             Setup guides (Hungarian): Microsoft 365 and Google Workspace login
design-system/           Framework-agnostic design system v1 (source of truth for the look)
  css/tokens.css         Primitive scales, semantic --kep-* tokens, dark theme, density, reduced motion
  css/components.css     .kep-* component classes (@layer components)
  css/tailwind-theme.css Tailwind bridge for Blade (NOT used by the Vue app, see below)
  index.html             Live preview: open in a browser
  README.md              Principles, typography, writing style (Hungarian)
resources/css/app.css    Tailwind v4 + design tokens + the shadcn-vue variable bridge
resources/js/
  app.ts                 Inertia bootstrap; picks the layout by page name (auth/* → AuthLayout, settings/* → App+Settings, else AppLayout)
  layouts/               AppLayout → app/AppSidebarLayout (shell); AuthLayout → auth/AuthSimpleLayout; settings/Layout
  components/            App components (AppSidebar, NavMain, PageHeader, StatCard, ProgressBar, EmptyState…)
  components/ui/         shadcn-vue components, already restyled to the design system (see below)
  composables/useRole.ts Role checks for the UI (the server enforces the rules)
  components/course-editor/ Course editor parts (MaterialUploader, QuestionDialog, ReorderButtons)
  pages/                 Inertia pages (Dashboard, auth/*, settings/*, distributors/*, companies/*, admins/*, learners/*, courses/*, manage/courses/*, manage/modules/*, billing/*)
routes/web.php           "/" redirects to /dashboard; the auth middleware sends guests to /login
routes/settings.php      Profile, security, appearance
```

## Design system integration (read this before you touch styles)

- **Tokens are the only source of colour.** `app.css` imports `design-system/css/tokens.css` and `components.css`, then maps the shadcn variables (`--background`, `--primary`, `--muted`, `--sidebar-*`…) to `--kep-*` tokens. Don't write hex, oklch or Tailwind palette colours (`text-red-600`, `neutral-*`). Use the semantic utilities instead.
- **Utilities available:**
    - shadcn names: `bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `bg-muted`, `bg-primary`, `text-primary-foreground`, `bg-secondary`, `border-border`, `border-input`, `ring-ring`, `bg-destructive`.
    - Design-system extras: `bg-surface(-raised|-sunken)`, `bg-bg-subtle`, `border-border-strong`, `text-subtle`, `text-disabled`, `text-link`, `bg-primary-subtle`, `text-primary-subtle-foreground`, `bg-primary-hover`, `text|bg-success(-subtle)`, `warning`, `info`, `destructive-subtle`, `achievement(-subtle|-foreground)`, `bg-track`, `chart-1…6`.
- **Naming clash:** in `design-system/css/tailwind-theme.css`, `muted` is a text colour, while shadcn uses `muted` as a background. That is why the Vue app does not import that file. Keep the shadcn meaning.
- **Type scale (UI baseline 14px):** `text-2xs` 11, `text-xs` 12, `text-sm` 14 (body default), `text-base` 16 (reading text), `text-lg` 18, `text-xl` 22, `text-2xl` 28 (page title), `text-3xl` 36 (KPI). Font: IBM Plex Sans; IBM Plex Mono for IDs and timers. Use `tabular-nums` for figures.
- **Radius:** `rounded-md` (6px) for controls, `rounded-lg` (10px) for cards. `rounded-xl` is aliased to 10px.
- **Density:** control heights use `h-(--kep-control-h|-sm|-lg)` and card padding uses `p-(--kep-card-pad)`, so `data-density="compact"` on `<html>` shrinks them.
- **Dark mode:** `data-theme="light|dark"` on `<html>`. With no attribute, the theme follows the OS. The `dark:` variant uses the same rule (custom variant in `app.css`). The `.dark` class is **not** used. The server renders the attribute from the `appearance` cookie in `resources/views/app.blade.php`, and `useAppearance.ts` updates it on the client.
- **Tenant branding:** override the whole `--kep-brand-50…950` scale on the `<html>` element itself. A deeper wrapper won't work.
- **Restyled shadcn variants:**
    - Button: `default` (primary), `outline` (neutral), `secondary` (tinted subtle), `ghost`, `destructive`, `link`.
    - Badge: `default` (brand), `secondary`, `success`, `warning`, `destructive`, `info`, `achievement`, `outline`.
    - Alert: `default`, `info`, `success`, `warning`, `destructive`.
    - If you add new shadcn components (`bunx shadcn-vue@latest add …`), restyle them the same way: no `dark:bg-input/30`, focus `ring-ring/25` (inputs) or `ring-2 ring-offset-2` (buttons), and density heights.
- **UX rules from the design system:**
    - Deadlines come first.
    - Show status by colour, icon and text together.
    - Gold (`achievement`) marks results only, never actions.
    - Button labels start with a verb ("Képzés indítása").
    - Date format: `2026. 12. 15.`. Percent format: `87,4 %`. Names: family name first.
    - WCAG 2.1 AA, visible focus, 44px touch targets.

## Current state (2026-11)

- Done: the design-system theme, app shell (brand cell, topbar with breadcrumbs, role-dependent sidebar `NavGroup`s in `AppSidebar.vue`), the guest/auth layout, Hungarian auth pages and shell, distributor/company/user management, and courses (below).
- **Organisations and roles** (ADR-0008; `App\Enums\UserRole`, `users.role`): `Distributor` → `Company` (every company has exactly one `distributor_id`) → users.
    - `superadmin`: everything; manages distributors. No UI creates a superadmin.
    - `distributor_admin` (`users.distributor_id`): only the own distributor's companies, their company admins and learners, and fellow distributor admins. Passes catalogue courses on to its companies and enrols learners. Never sees other distributors, and cannot open course content.
    - `company_admin` (`users.company_id`): only the own company's learners (create, view, reset password, delete) and their enrolments. Does not create admins.
    - `learner` (`users.company_id`): sees only their courses (`/courses`; `/dashboard` redirects there).
    - **Login addresses and methods** (ADR-0005, ADR-0006): superadmins sign in at `admin.<domain>`, distributor admins at `partner.<domain>`, a company's users at `<companies.subdomain>.<domain>` (domain = host of `APP_URL`); the bare domain only shows a pointer and hosts the OAuth callback. Routes are not domain-bound: `ResolvePortal` (web group) binds `App\Support\Portal` and enforces who may use the address. A company signs in with email + password, Microsoft 365 or Google (`companies.login_method`, set by the superadmin or its distributor admin); only superadmins and distributor admins always have passwords. Build cross-host URLs (emails, company login links) with `App\Services\Portals`, never `route()`. OAuth goes through `OAuthGateway` (Socialite) → `CompanyLoginService` (tenant/domain check, `oid`/`sub` binding) → `CompanyLoginController` (central callback + one-time hand-off). In tests, `actingAs()` sends requests to the user's address; guests need `onAdminPortal()` / `onCompanyPortal($company)`.
- Access: route middleware `admin` (any admin), `companies.manage` (superadmin or distributor admin), `superadmin`; `CompanyPolicy::manage`, `UserPolicy::manage`, `CoursePolicy`; scopes `Company::manageableBy`, `User::manageableLearnersFor`, `User::visibleAdminsFor`, `Course::manageableBy`, `Course::assignableCompaniesFor`. Always list through these scopes.
- Flow: superadmin creates a distributor and its admin (distributor page); the distributor admin (or the superadmin) creates companies, their admins and learners. A new account gets a generated password: shown once in `GeneratedPasswordBanner` (Inertia flash `generatedPassword`) and emailed by `UserProvisioningService`. Distributors with companies or admins, and companies with users, cannot be deleted.
- Shared UI for these screens: `DataTable`, `PaginationLinks`, `ConfirmAction`, `NativeSelect`, `OrganisationForm` (company and distributor form). Wayfinder must be generated with `--with-form` (`sail artisan wayfinder:generate --with-form`; the Vite plugin does it in dev).
- **Courses** (ported from `learning_platform`): `Course` → `Module` (ordered, optional `prerequisite_module_id`) → `Material` (PDF or video) + one `Test` → `Question` (`true_false`, `write`, `select_one`, `select_multiple`, `pair`) → `QuestionOption`; learners' `Attempt`/`AttemptAnswer`, scored by `GradingService`; locks and progress in `CourseProgress`.
    - Access (ADR-0007, ADR-0008): superadmin puts a course in distributors' catalogues (`course_distributor`); the superadmin or the distributor admin makes it available to that distributor's companies (`company_course`); learners are still enrolled one by one (`course_user`, pivot model `Enrollment`) by an admin who manages them. `CourseAccessService` keeps catalogue ⊇ availability ⊇ enrolment when something is taken away. `CoursePolicy` (`view` / `manage` / `assignCompanies` / `administer`), `Course::manageableBy`, `Course::assignableCompaniesFor`, `Course::enrollableLearnersFor`.
    - Management UI under `/manage/courses` (`Manage\*` controllers, `pages/manage/courses`); learner UI under `/courses/{slug}` (`pages/courses`, `pages/attempts`). The learners' course list shows cards (default) or a list; the choice is kept in `localStorage`.
    - Cover image: `courses.image_path` on the `public` disk (root-relative `/storage` URL, so it loads on every login address), set in the course editor (`Manage\CourseImageController`); `CourseCover.vue` shows it or a tinted placeholder.
    - JSON test import: `Manage\TestImportController` on the module editor, `CoursePolicy::importTests` (superadmin only, even if authoring opens up). `TestJsonImporter` holds the format and is shared with the ZIP import (lenient there, validated as a whole here).
    - Authoring (ADR-0009): a course is created empty (`manage/courses/create`) or imported from a ZIP, then edited in `manage/courses/{course}/edit` (data, module outline) and `manage/modules/{module}/edit` (module data, materials, test, questions). Guarded by `CoursePolicy::create` / `edit` (superadmin only for now; `administer` keeps publish, delete, catalogue). `CourseStructure` renumbers and re-chains prerequisites after every change; `QuestionWriter` keeps option ids; submitted attempts keep their scores. A material is uploaded through the same chunked upload (a `course_uploads` row with `module_id`), attached by `MaterialUploadService` on completion. An empty course cannot be published.
    - Upload: superadmin only, ZIP only, resumable chunked upload (`CourseUpload`, `Manage\CourseUploadController`, client in `composables/useChunkedUpload.ts`: pause/resume, progress, speed, ETA). `ProcessCourseUpload` (queue `imports`) extracts and imports via `CourseImportService`; `course-uploads:prune` runs daily.
    - Video (ADR-0004): `TranscodeVideo` (queue `video`) makes AES-128 HLS with ffmpeg. Key + playlist on the private `local` disk, segments on the `hls` disk (`storage/app/hls`, linked to `public/hls` by `sail artisan storage:link`, URL `HLS_URL`, default `/hls`). `MaterialController` serves the PDF, playlist and key after the access check; `HlsVideo.vue` plays it with hls.js.
    - Jobs are pushed on the default connection's `imports` / `video` lists; the Horizon supervisors of the same names consume them. Locally the `horizon` container (started by `sail up`) runs all three supervisors and the `scheduler` container runs `schedule:work`; after changing job code run `sail artisan horizon:terminate` (Docker restarts it). A plain `sail artisan queue:work` only listens on `default`, so it never picks up imports or videos.
- **Billing** (ADR-0010), under `/billing` ("Pénzügy" in the sidebar): reports by distributor, company, course and item, settlements, prices and discounts. Superadmin manages; a distributor admin only reads and exports the own data (`BillingItem::visibleTo`, `BillingSettlement::visibleTo`).
    - `billing_items` holds one row per learner + course, written only by the model observers through `BillingLedger`. Never enrol or unenrol with query-builder writes to `course_user`: they skip the ledger.
    - `BillingReport` computes every total (screens and exports), `PriceBook` the current price of an open item, `SettlementService` closes (freezes prices) and reopens a period.
    - `companies.is_test` (superadmin only) leaves a company out of reports and closings: `BillingFilters::apply` always adds `BillingItem::withoutTestCompanies`; company lists on billing pages filter on it too.
    - Exports: `Services\Billing\Export` (`BillingExports` builds the tables, `DocumentRenderer` writes xlsx with openspout and PDF with dompdf).
- **Certificates** (ADR-0011): learners download a PDF of a completed course at `/courses/{slug}/certificate` (`Services\Certificates`: `Certificate` reads the attempts, `CertificatePdf` draws `views/exports/certificate` with dompdf and the TTFs in `resources/fonts`). Nothing is stored.
- **Not done yet:**
    - The settings pages (Profile, Security = password change, Appearance) are still in English.
    - Deadlines.
    - Course authoring for admins other than the superadmin (ADR-0009 says how to open it up).
    - Company branding (logo, colours) on the company's login address.
    - Production switch to the subdomains: Traefik DNS-challenge resolver and `APP_URL=https://skillkep.eu` (see `deploy/compose.production.yml`), Entra and Google OAuth client registration.
    - Only `lang/hu/validation.php` and `lang/hu/auth.php` exist; the password/pagination lang files are still missing, so those messages fall back to English.

## Architecture decisions

Decisions are recorded as ADRs in `docs/adr/` (index in `docs/adr/README.md`). Read the relevant ADR before you work in its area, and add a new numbered ADR when you make a decision of the same weight. In short:

- **0001 Stack (accepted):** Laravel + Fortify, Inertia + Vue 3 + TS, shadcn-vue themed to the design system (petrol, IBM Plex, Tailwind v4), PostgreSQL + Redis.
- **0002 No self-registration (accepted):** every page requires login; no registration, email verification, 2FA or passkeys.
- **0003 Deployment (accepted, built):** one image, containers for app (FrankenPHP/Caddy, no Octane, behind Traefik TLS), Horizon, scheduler, PostgreSQL, Redis; Docker restart instead of supervisord.
- **0004 Video (accepted, built; Caddy part waits for ADR-0003):** HLS via queued ffmpeg, AES-128 key per video; Laravel serves playlist + key after the course-assignment check, Caddy serves segments statically.
- **0005 Company login methods (accepted, built):** one method per company (M365, Google Workspace or email + password), chosen by the superadmin or distributor admin; only provisioned users; verify `tid`/`hd` and bind `oid`/`sub`, never trust the email claim alone; no password fallback except for superadmins.
- **0006 Company subdomains (accepted, built):** `admin.`, `partner.` and `<company>.skillkep.eu` login addresses; single DB, host-only sessions, wildcard DNS/TLS, one central OAuth callback on the bare domain with a one-time hand-off.
- **0007 Course access (accepted):** a course is made available to companies, and learners are always enrolled one by one, only for courses their company has.
- **0008 Distributors (accepted):** four roles (superadmin, distributor admin, company admin, learner); every company belongs to one distributor; courses reach companies only through the distributor's catalogue; distributors have no learners and no access to course content.
- **0009 Course authoring (accepted):** courses are created from scratch or imported from a ZIP, then edited in the app (modules, materials, tests, questions); separate `create`/`edit` abilities (superadmin for now); materials use the chunked upload; edits never rescore submitted attempts.
- **0010 Distributor billing (accepted, built):** a ledger item per learner and course, central net prices with distributor discounts, periods closed into settlements that freeze prices; superadmin manages, distributor admins read their own.
- **0011 Certificates (accepted, built):** PDF generated on download for learners who passed every test; nothing stored; the last test is the final exam.

## Production

- https://v2.skillkep.eu (until the switch to the subdomains of ADR-0006), deployed by Dokploy (project `skillkep`). Pushing to `main` builds `ghcr.io/gstefler/skillkep` and triggers the deploy (migrations run first). Details in ADR-0003, compose in `deploy/compose.production.yml`; env vars only in Dokploy.
- Mail is not sent: it lands in Mailpit (https://mailpit.skillkep.eu, basic auth).
- Run artisan in production with `ssh stefler@skillkep.eu docker exec skillkep-app-lovk0r-app-1 php artisan …`.

## Conventions

- Don't push or open PRs without explicit approval from the owner.
- Commit messages are in English.
- Keep `components/ui` restyles minimal and token-based, so future shadcn updates stay easy to diff.
- Laravel Boost (`laravel/boost`, dev dependency) may add its own guideline block to this file. Keep project-specific notes outside that block.
