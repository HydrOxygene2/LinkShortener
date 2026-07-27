# QA Plan — Issue #55: Admin log viewer

**Branch:** `feat/issue-55-log-viewer` → **Base:** `restore/issue-48-permissions`
**Issue:** https://github.com/HydrOxygene2/claude/issues/55
**PR:** https://github.com/HydrOxygene2/claude/pull/62
**Commits under test:** `04395a7` (feat: add admin log viewer) and `0946811` (fix: address code review findings)
**Depends on:** [PR #59](https://github.com/HydrOxygene2/claude/pull/59) restoring the issue-#48 permissions work (roles/permissions tables, `access admin` permission, `admin.dashboard`). This branch is **not testable or mergeable** until #59 is merged.

_This plan has been **regenerated from the shipped commits** (`04395a7`, `0946811`): every route, prop name, constant, factory state and default value below was read out of the merged code rather than inferred from the issue's acceptance criteria._

## Summary

Adds an admin-only log viewer over the existing `logs` table written by the issue-#45 `database` log channel. A paginated list at `GET /admin/logs` (route `admin.logs.index`, Inertia page `admin/logs/Index`) with 6 filters plus a free-text search, and a full detail **page** at `GET /admin/logs/{log}` (route `admin.logs.show`, `whereNumber('log')`, Inertia page `admin/logs/Show`) showing the complete message, context JSON and a formatted, collapsible stack trace.

Explicitly **out of scope** — do not test, do not report as missing: real-time polling/auto-refresh, a stats dashboard, CSV/JSON export, bulk actions, and retention purge. The deferred nice-to-haves are tracked in **issue #61**; the pre-existing sidebar `href`/`item.url` nav bug is **reported not fixed** in **issue #60**.

---

## Test environment / setup

- [ ] `composer install` → completes clean, `spatie/laravel-permission` present in `vendor/` (pulled in by PR #59).
- [ ] `php artisan migrate` → applies `2026_07_27_000000_add_log_viewer_indexes_to_logs_table` from this branch plus the permission tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`) → **no pending migrations** left.
- [ ] `php artisan db:seed --class=RolesAndPermissionsSeeder` → creates the `admin` role and the `access admin` permission (idempotent: run it **twice**, no duplicate rows).
- [ ] Assign admin to your primary test account: `php artisan role:assign admin@example.com admin` → confirm the `model_has_roles` row exists. (`php artisan role:remove` reverses it.)
- [ ] Create a **second, NON-admin** verified user (`user@example.com`) → confirm it has **no** rows in `model_has_permissions` (registration gives it the baseline `user` role only).
- [ ] `php artisan config:clear` → so the log/permission config and route cache are re-read.
- [ ] `LogEntry::factory()` resolves at all — the model only gained `HasFactory` on this branch, so a missing/misnamed `Database\Factories\LogEntryFactory` shows up here first.
- [ ] Seed log rows path 1: `php artisan tinker` → `Log::channel('database')->error('qa test', ['k'=>'v']);` → **1 new row** in `logs` with `context` = `{"k":"v"}`.
- [ ] Seed log rows path 2: `LogEntry::factory()->count(60)->create();` → note the **bare factory is deliberately uniform**: `level=error`, `level_name=ERROR`, `channel='testing'`, `method='GET'`, `context={"request_id":…}`, `trace=null`, `user_id=null`, `created_at` within the last **7 days**. Spread the data yourself with the real state names: `critical()`, `level('warning')`, `withException()`, `forUser($user)`, `orphanUser()`, `at($when)`, `fromChannel('database')`, `method('POST')`, `atUrl('/api/v1/x')`.
- [ ] `.env` has `LOG_STACK` including `database` (default `daily,database`) and `LOG_DB_LEVEL=error` → confirm with `config('logging.channels.stack.channels')`.
- [ ] `npm run build` → succeeds; `admin/logs/Index` and `admin/logs/Show` appear in the built manifest chunks.
- [ ] Note the split: dev/prod run **MySQL** (`DB_CONNECTION=mysql`, strict mode, `url`/`channel` are `VARCHAR(255)`, `level` is `VARCHAR(20)`) while `phpunit.xml` runs **SQLite in-memory**. Any length/collation-sensitive check must be re-run manually against MySQL.

---

## Access control checks

- [ ] As a **guest**, `GET /admin/logs` → **302** redirect to `/login` (not 403, not 200).
- [ ] As a **guest**, `GET /admin/logs/1` → **302** to `/login`.
- [ ] Logged in as the non-admin `user@example.com`, `GET /admin/logs` → **403** (not a redirect, not 200, no log rows in the response body).
- [ ] Logged in as a user with **no role and no permission at all**, `GET /admin/logs` → **403**.
- [ ] Logged in as the admin, `GET /admin/logs` → **200** and the `admin/logs/Index` component renders.
- [ ] Grant `access admin` **directly** to a roleless user (`$user->givePermissionTo('access admin')`, no role assigned) → `GET /admin/logs` → **200**. Proves the route is **permission-gated, not role-gated** (a `role:admin` middleware would 403 here).
- [ ] Revoke that permission again → same user now gets **403** (no stale cache; if it stays 200, the Spatie permission cache needs clearing — flag it).
- [ ] The **"Logs" nav link** in `AppLayout.vue` is **absent** from the rendered DOM for a guest and for the non-admin user (inspect HTML, not just visual — a CSS-hidden link is a finding). The guard is `auth.can?.accessAdmin === true`, so a payload missing `can` must hide the link, **not** blank the layout.
- [ ] The **"Logs" nav link** is **present** and navigates to `admin.logs.index` for the admin.
- [ ] An **admin with an unverified email** → **302** to `/verify-email`, not 200: the group middleware is `['auth', 'verified', 'permission:access admin']`, identical to `admin.dashboard`.
- [ ] Same authorization matrix for `GET /admin/logs/{id}` with a **valid existing id**: guest → 302, non-admin → **403**, roleless → 403, admin → 200, direct-permission user → 200. (A 404 for the non-admin would mean the id was probed before the gate — flag it.)
- [ ] In browser devtools on **any authenticated page** (`/dashboard`, `/settings/profile`), inspect the Inertia page props → `auth.user` contains **no `roles` and no `permissions`** key. This was a real leak: evaluating `can('access admin')` hydrates both relations on the shared instance, and it is only `User::$hidden` that keeps them out of **every** response app-wide.
- [ ] `auth.can.accessAdmin` is **`true`** for the admin, **`false`** for the ordinary user, and **`false`** for a guest (guest also has `auth.user === null`, so the flag must not call a method on null).
- [ ] `auth.user.avatar` is **still present** on an authenticated page — guards against over-hiding, since `avatar` is an appended accessor backed by the `media` relation that sits in the same `$hidden` list.

---

## Happy-path checks

- [ ] `GET /admin/logs` as admin → rows ordered **newest first** by `created_at`, tie-broken by `id` (so paging never repeats or skips a row inside a same-second burst).
- [ ] Page 1 shows exactly **25 rows** (`LogViewerController::PER_PAGE`) with ≥60 rows seeded; `logs.total`, `logs.from` and `logs.to` all report correctly in "Showing x–y of z entries".
- [ ] Index props are exactly `logs`, `filters`, `levels`, `ranges`, `methods`, `channels`, `hasAnyLogs`. Each **row** carries `id`, `level`, `level_name`, `message`, `channel`, `exception_class`, `method`, `url`, `ip`, `user`, `has_context`, `has_trace`, `created_at` — and **no `context` or `trace` values** (a page of 25 traces would be megabytes of JSON).
- [ ] `has_context` / `has_trace` render as the small `context` / `trace` chips under the message, and are `true` exactly when the raw column is non-null.
- [ ] `message` and `url` are truncated to **200 chars** (`PREVIEW`) in the list, while the detail page shows them **untruncated**.
- [ ] The option lists are the server constants, not hardcoded in Vue: `levels` = the 8 PSR-3 levels **ordered most→least severe** (`emergency` first, `debug` last), `methods` = `GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS`, `channels` = distinct values actually present in the table.
- [ ] Filter 1 — level: `/admin/logs?level=critical` → **only** `level=critical` rows; count matches `LogEntry::where('level','critical')->count()` inside the active window.
- [ ] Filter 2 — date range: the presets are exactly `today`, `7d`, `30d`, `90d`, `all`, `custom`; `/admin/logs?range=7d` → only rows inside that window and the `7d` pill is highlighted.
- [ ] Filter 3 — channel: `/admin/logs?channel=database` → only rows whose `channel` is `database`; a row seeded on another channel is **absent**.
- [ ] Filter 4 — user is **dual-mode**: `?user=<id>` (digits only) matches `user_id` exactly, while `?user=alice` / `?user=@example.com` matches a **name or email substring** via a subquery. `?user=1e3` and `?user=-1` take the **text** path, not the id path.
- [ ] Filter 5 — HTTP method: `/admin/logs?method=POST` → only `POST` rows; `?method=post` works identically (uppercased before the whitelist check).
- [ ] Filter 6 — URL pattern: `/admin/logs?url=/api/v1` → only rows whose `url` **contains** that substring.
- [ ] Search on message: `Log::channel('database')->error('needle-in-message');` then `/admin/logs?search=needle-in-message` → **exactly that row**.
- [ ] Search on context only: `Log::channel('database')->error('plain', ['token'=>'needle-in-context']);` then `/admin/logs?search=needle-in-context` → **exactly that row** (proves the search also covers the JSON `context` column).
- [ ] Combined filters: `/admin/logs?level=error&method=POST&range=7d&search=needle-in-message` → the **intersection** (add a row failing exactly one criterion and confirm it is excluded).
- [ ] "More filters" (Collapsible) shows a **count badge** of set secondary filters (`channel`, `method`, `user`, `url`) and **opens automatically** when a shared URL arrives carrying any of them.
- [ ] Detail page prop is a single `log` object. For a row logged with an exception it shows the full `message`, `context` as a **scalar table + pretty JSON**, plus `exception_class`, `file` and `line` in the "Exception origin" block.
- [ ] On that detail page the **stack trace is collapsed by default** and shows a line count (e.g. "31 lines"); clicking the toggle expands it and clicking again re-collapses it. The **"Copy trace"** button only appears while expanded.
- [ ] **"Copy trace"** → clipboard contains the raw trace text (diff against the DB `trace` value); the button flips to "Copied!" for ~1.5 s. Same for **"Copy JSON"** on the Context card.
- [ ] Pagination preserves filters (`withQueryString()`): apply `?level=error&method=POST` then click **page 2** → the URL still carries both and page 2 is still filtered.
- [ ] Filter values **survive a page refresh** (F5 on a filtered URL → same results, and every control is **pre-populated** from the echoed `filters` prop, never `null`).
- [ ] **Pasting a filtered URL** into a fresh tab reproduces the identical result set and pre-populated controls.
- [ ] Timestamps render as **UTC** on both pages ("All times shown in UTC" on the list, `… UTC` suffix on the detail) — never converted to browser-local time.
- [ ] Both pages are legible in **light mode and dark mode**: level badges, the trace pane and the JSON block all keep readable contrast — no dark-on-dark text.

---

## Edge cases & negative tests

- [ ] `/admin/logs?level[]=error` (array where a scalar is expected) → **200**, the level filter is ignored, and **no** "Array to string conversion" error appears in `storage/logs/`.
- [ ] `/admin/logs?level=bogus` → **200**, filter ignored, full unfiltered result set (not 0 rows, not a 500).
- [ ] `/admin/logs?method=BOGUS` → **200**, filter ignored.
- [ ] `/admin/logs?channel=nosuchchannel` → **200** with **0 rows**, *not* the unfiltered set. `channel` is free text with **no whitelist** (the values are discovered from the table), unlike `level`/`method`/`range`/`sort` which fall back to a default — confirm this asymmetry is intentional before flagging it.
- [ ] `/admin/logs?search=%20%20gateway%20%20` (padded) → same rows as `?search=gateway`; every free-text value is `trim()`ed before use.
- [ ] `/admin/logs?sort=DROP TABLE logs` → **200**, ignored, falls back to `newest` (`created_at desc`); `orderBy` is only ever fed literals from the `SORTS` map. The `logs` table **still exists** afterwards.
- [ ] `/admin/logs?sort=oldest` → order **reverses** (`created_at asc`, id asc).
- [ ] `/admin/logs?search=a%25b` with rows `a%b` and `axb` present → **exactly 1 row** (the literal `a%b`). Proves `%` is escaped under `ESCAPE '!'`.
- [ ] `/admin/logs?search=a_b` with rows `a_b` and `axb` present → **exactly 1 row**. Proves `_` is escaped.
- [ ] `/admin/logs?search=a!b` with a row containing the literal `a!b` → **that row matches**. Guards the `!` escape character itself leaking into the pattern.
- [ ] `search` term of **5000 characters** → **200**, truncated to **200 chars** (`MAX_INPUT`) server-side, no DB/packet error, and the echoed input is the truncated value.
- [ ] `/admin/logs?range=custom&from=garbage&to=also-bad` → **200, not 500**: neither bound parses, so it falls back to the **default 30-day window** (no `InvalidFormatException`, and `rescue(..., report: false)` means the failure is **not** itself logged).
- [ ] **One-sided custom range is unbounded, not floored** (changed in `0946811`): with a row 100 days old, `?range=custom&from=&to=<50 days ago>` → **that row IS returned**. A missing bound leaves that side open; the old behaviour injected a 30-day floor and returned nothing at all.
- [ ] Mirror case: `?range=custom&from=<300 days ago>&to=` → rows from 100 days ago **and just now** are both returned; nothing is cut off at the top.
- [ ] **User-inverted custom range**: `?range=custom&from=<2 days ago>&to=<10 days ago>` (from later than to) → falls back to the **default 30-day window** and shows recent rows, rather than returning an empty page.
- [ ] `/admin/logs?page=99999999999999` → **200**, clamped to `MAX_PAGE` = **10000**, empty result set, no integer-overflow error.
- [ ] `/admin/logs?page=abc`, `?page=-5`, `?page[]=1` → each **200**, treated as page **1**, no error.
- [ ] `/admin/logs?per_page=1000000` → the parameter is **ignored**, still exactly **25 rows** (guards a memory-exhaustion DoS).
- [ ] Default range is **30 days** (`filters.range` defaults to the string `'30d'`): a row **60 days old** is **absent** from `/admin/logs` with no query string, but **present** with `?range=all` (which has no bounds at all).
- [ ] Custom range is **whole-day inclusive** (`startOfDay`/`endOfDay`): a row created **today at 23:50** is included by `?range=custom&from=<today>&to=<today>`.
- [ ] `?range=today` starts at **midnight** and excludes yesterday.
- [ ] **Search must not leak past other filters**: seed `leaktest` into an `error` row only, then `?level=critical&search=leaktest` → **0 rows**. A non-empty result means the `message`/`context` OR-clause was not wrapped in a nested `where(function ($q) {…})`.
- [ ] A log row whose `user_id` points at a **deleted** user (`orphanUser()`) → list and detail render **"Deleted user #N"** and do not 500 on a null relation. Note `logs.user_id` has **no foreign key** by design, so this is normal, not corruption.
- [ ] A log row with `user_id` **NULL** (console/queue entry) → renders as **"System"**, not "Deleted user #" and not a blank cell. The `user` key is `null`, not a stub object.
- [ ] Filtering by a deleted user's **id** still finds their rows (the user filter uses a subquery, not a join, precisely so deleted-user rows survive).
- [ ] **Malformed JSON** in `context`: `DB::table('logs')->insert([... 'context'=>'{not json' ...]);` → the detail page returns **200**, `context` is `null`, `context_raw` carries the raw text, and the page shows **"The stored context is not valid JSON…"** plus the raw string. It must **not** say "No context recorded."
- [ ] A row with a **20 KB** `trace` → the trace pane **scrolls internally** (`max-h-96 overflow-auto overscroll-contain`) with a **sticky line-number gutter**; the **page body must not scroll horizontally** and the layout must not stretch. Re-check at 375 px width.
- [ ] **XSS guard**: a row whose `message` is `<script>alert(1)</script>`, and a row whose `url` contains it (make a real failing request so the payload lands in `logs.url` naturally) → both render as **literal text**; no alert fires. The detail page renders `url` as plain text, **never** a live `<a href>`.
- [ ] `/admin/logs/abc` → **404** from `whereNumber('log')` (before model binding), and it must **not** fall through to the `/{slug}` catch-all.
- [ ] `/admin/logs/999999` (valid numeric, no such row) → **404**.
- [ ] **Empty state A** — truly empty table (`DB::table('logs')->truncate()`): `hasAnyLogs` is `false`, the message reads **"No logs recorded"** and the **entire filter bar is hidden** (no filter would help).
- [ ] **Empty state B** — non-empty table, filters exclude everything (`?level=emergency&search=zzzzz`) → **"No logs match these filters"** plus a **Clear filters** button.
- [ ] The two empty-state messages are **different strings** (a single shared "No logs" message is a finding).
- [ ] **"Clear filters" resets `range` to `30d`, not `''`** (fixed in `0946811`) → after clicking, the **`30d` pill is highlighted** and the rows on screen match that window. A blank range would leave no pill highlighted while a 30-day window was actually in force.
- [ ] The **Clear filters button is hidden** when the page arrives in its default state (`range=30d`, everything else empty) — it must not offer to clear nothing. `sort` is deliberately not counted.
- [ ] **Debounce is cancelled on unmount** (fixed in `0946811`): type in the Search box and **within 300 ms click a log entry** → you land on and **stay on** the detail page. Being bounced back to the list is the regression.
- [ ] `channelOptions()` is **capped at 50** entries (`MAX_CHANNELS`): seed 60 distinct channels → the Channel dropdown offers at most 50 options (plus "All channels"), sorted, with NULL channels skipped.
- [ ] **No self-amplifying logging loop**: record `SELECT COUNT(*) FROM logs`, load `/admin/logs?range=custom&from=garbage&level[]=error&page=abc` **10 times**, re-count → **unchanged**. Viewing or mis-querying the log page must never write rows to `logs`.

---

## Regression checks (referenced code)

- [ ] `app/Logging/DatabaseLogHandler.php` + `config/logging.php` are **untouched** by this branch and still persist rows unchanged: `Log::channel('database')->error('regression');` → same column population as before.
- [ ] All **4 existing files** under `tests/Feature/Logging/` pass: `./vendor/bin/phpunit tests/Feature/Logging` → green (`DatabaseLogChannelTest`, `ExceptionLoggingTest`, `JobFailureLoggingTest`, `QrLogoUploadLoggingTest`). `DatabaseLogChannelTest` **drops the `logs` table mid-test**, so the new index migration and the `HasFactory`/`user()` additions must not break that teardown path.
- [ ] `DatabaseLogChannelTest` also consumes `LogEntry` directly → confirm `$table = 'logs'`, `public $timestamps = false` and the `context`/`created_at` casts are **unchanged**. Note `protected $guarded = []` is **pre-existing and still wide open** for mass assignment — acceptable only because nothing user-facing writes through the model; flag it if a write path is ever added.
- [ ] `routes/web.php`: the catch-all `Route::get('/{slug}')` is still the **LAST** registered route (**line 91**, closing at line 93); the log-viewer group sits at **lines 43–51**, above `api/slugs/...` (75) and `/{slug}/verify` (84). `php artisan route:list` shows `admin/logs` and `admin/logs/{log}` **above** `{slug}`, and an existing short link still **302s** to its target.
- [ ] `User::$hidden` now lists `roles` and `permissions` next to `media` → `AdminController` still shows role badges on `admin/Dashboard.vue`, because it reads `$user->roles->pluck('name')` **explicitly** into its own payload rather than relying on relation serialisation.
- [ ] `RegisteredUserController` still assigns the `user` role on registration → `./vendor/bin/phpunit tests/Feature/Roles` green (`RegistrationAssignsRoleTest`, `RoleCommandTest`, which use `hasRole()` — an explicit call, unaffected by `$hidden`).
- [ ] Every other `auth.user` consumer still renders: `AppHeader.vue` (`auth.user.avatar`, `auth.user.name`), `NavUser.vue`, `UserMenuContent`, `Home.vue`, `Welcome.vue`, `settings/Profile.vue` → avatars, initials and names all intact. `./vendor/bin/phpunit tests/Feature/Settings/AvatarUploadTest.php` passes.
- [ ] `resources/js/types/index.ts`: `Auth` gained a **required** `can: { accessAdmin: boolean }` key (not optional) → `npm run build` compiles with no TS errors in any `auth`-typed consumer.
- [ ] `AppLayout.vue` nav edit → every page still renders as a **guest** (landing/login/register), a **non-admin** (dashboard, settings, analytics) and an **admin** (same plus Logs); no blank page or Vue warning in the console.
- [ ] `AppSidebar.vue` and `NavMain.vue` are **untouched** (they carry the pre-existing `href` vs `item.url` bug, **issue #60**) → `git diff --name-only restore/issue-48-permissions...HEAD` lists **neither**.
- [ ] The migration **adds three named indexes and drops none**: `logs_level_created_at_index`, `logs_channel_index`, `logs_user_id_index`. After `php artisan migrate`, `SHOW INDEX FROM logs;` also still lists the pre-existing single-column `level` and `created_at` indexes.
- [ ] `php artisan migrate:rollback` drops **only those three** by name, leaves `level`/`created_at` and the table intact; `php artisan migrate` re-applies cleanly.
- [ ] `admin.dashboard` still resolves and `./vendor/bin/phpunit tests/Feature/Admin/AdminAccessTest.php` passes **unchanged** (no edits to that file on this branch).
- [ ] `./vendor/bin/phpunit tests/Feature/Performance/NoNPlusOneQueryTest.php` passes; additionally assert the list **eager-loads** `user:id,name,email` — 25 rows with 25 distinct users must not produce 26 queries (`DB::enableQueryLog()` around the index request).

---

## Automated coverage

**Commands executed for sign-off:**
- [ ] `./vendor/bin/phpunit` → **222 tests, 935 assertions, green** (baseline before this feature: **143**), zero failing or skipped.
- [ ] `./vendor/bin/phpunit --filter=LogViewer` → **54 tests** pass.
- [ ] `./vendor/bin/phpunit --filter=LogQueryService` → **19 tests** pass.
- [ ] `./vendor/bin/pint --test` → clean, no style diffs.
- [ ] `npm run build` → succeeds with no TS or Vite errors.
- [ ] `npm run lint` (`eslint . --fix`) → clean, no new errors in `resources/js/pages/admin/logs/*` or `StackTrace.vue`; re-run `git status` afterwards since `--fix` writes files.
- [ ] `npm run format:check` (`prettier --check resources/`) → only the pre-existing `settings/Profile.vue` failure (see trade-offs).

**Test files for this feature — 79 tests across four files:**
- [ ] `tests/Feature/Admin/LogViewerTest.php` (**23**) — authorization matrix on both routes for five actor types; index prop shape; heavy fields hidden with `has_context`/`has_trace` flags; 200-char message truncation; 25/page; newest-first, `oldest`, unknown-sort fallback; pagination keeps filters; `channelOptions`; user payload keys; `hasAnyLogs`; show payload with context + trace; 404 for unknown and non-numeric ids; malformed-context raw fallback; deleted user; null user; a real runtime exception end-to-end.
- [ ] `tests/Feature/Admin/LogViewerFilterTest.php` (**31**) — all six filters (including method case-insensitivity and the dual-mode user filter over id/email/name/deleted user); every range preset; unparseable, **one-sided** and **inverted** custom ranges; search over `message` and `context`; `%`, `_` and `!` escaping; oversized term; search scoped by other filters; combined filters; page clamping and `per_page` rejection; echoed sanitised `filters`.
- [ ] `tests/Unit/Services/LogQueryServiceTest.php` (**19**) — the exact default filter array (`range` = `'30d'`, `sort` = `'newest'`, `page` = 1, all text keys `''`); array-parameter dropping; trim + 200-char cap; method uppercasing; whitelists; page clamp to `[1, 10000]`; every branch of `resolveRange`/`resolveCustom` including open-ended and inverted; `likeTerm` escaping; `channelOptions` distinct/sorted/null-skipping and the **50-entry cap**.
- [ ] `tests/Feature/Admin/SharedAuthPropsTest.php` (**6**) — `roles`/`permissions` absent from `auth.user` on `/dashboard` **and** on the admin page, with an assertion that both relations really were hydrated during the request (so the test fails if `$hidden` is reverted rather than passing vacuously); `accessAdmin` true/false for admin/ordinary user; `avatar` still present; guest gets `auth.user === null` and `accessAdmin === false`.

**Gaps / not covered by automated tests:**
- [ ] There is **no frontend test runner** in `package.json` — no vitest/jest, and no `vue-tsc` typecheck script — so the debounce-on-unmount, the "Clear filters" pill highlight and the 50-entry dropdown cap are **manual-only** on the Vue side (their server halves are covered).
- [ ] Dark-mode legibility and contrast of level badges, the JSON block and the trace pane — visual, manual only.
- [ ] The trace pane's **horizontal-scroll containment** and sticky gutter — requires a real layout engine.
- [ ] **Clipboard** behaviour of "Copy trace" / "Copy JSON" — the Clipboard API is unavailable in the test runner.
- [ ] **MySQL-vs-SQLite VARCHAR truncation**: SQLite does not enforce column lengths, so `url`/`channel` overflow past 255 chars cannot be reproduced in the suite — re-check manually against MySQL in strict mode.
- [ ] Real-browser **keyboard and focus** behaviour: tabbing the filter controls, and focus after the Collapsible toggles.

---

## Known trade-offs

These are **acknowledged, not defects** — confirm each is still an accepted cost rather than testing for a fix.

- [ ] `auth.can.accessAdmin` calls `can('access admin')` on **every authenticated request app-wide**, adding roughly **2 DB queries** per request. Deliberately **not cached**, because the access-control tests assert a revoked permission takes effect **immediately**; caching would trade that guarantee for the queries. Tracked in **issue #61**.
- [ ] The `message`/`context` search uses a **leading-wildcard `LIKE`** that no B-tree index can serve (hence no index on those columns). Its cost is bounded only by the default **30-day** `created_at` window that every unfiltered view carries — a `?range=all&search=…` on a large table is a full scan by design.
- [ ] `resources/js/pages/settings/Profile.vue` already fails `prettier --check` on `main` and was **deliberately left alone**, so `npm run format:check` is not clean on this branch either. Reformatting it here would add unrelated noise to the diff.
- [ ] `sort` is plumbed end-to-end (sanitised, whitelisted, echoed in `filters`, carried through every request so a sorted URL survives filtering) but has **no UI control yet** — only reachable via the query string.

---

## Sign-off

- [ ] All boxes above checked, with each failure filed as its own issue rather than silently fixed in-branch.
- [ ] **No console errors or Vue warnings** in the browser on `/admin/logs` and `/admin/logs/{id}` in light and dark mode.
- [ ] Confirmed the viewer itself writes **no new rows** to `logs` (before/after `COUNT(*)` identical across a full manual pass).
- [ ] Full suite green at **222 tests / 935 assertions**, `pint --test` clean, `npm run build` and `npm run lint` clean, and the test count did not regress.
- [ ] Ready to merge — **merge the prerequisite permissions PR (#59) first**, then rebase and re-run this plan's automated commands before merging [PR #62](https://github.com/HydrOxygene2/claude/pull/62).
