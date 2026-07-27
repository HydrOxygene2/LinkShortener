# QA Plan — Issue #55: Admin log viewer

**Branch:** `feat/issue-55-log-viewer` → **Base:** `restore/issue-48-permissions`
**Issue:** https://github.com/HydrOxygene2/claude/issues/55
**Depends on:** [PR #59](https://github.com/HydrOxygene2/claude/pull/59) restoring the issue-#48 permissions work (roles/permissions tables, `access admin` permission, `admin.dashboard`). This branch is **not testable or mergeable** until #59 is merged.

_This plan is **spec-derived pre-implementation**: every box below is written from the issue's acceptance criteria, not from shipped code. It will be refreshed against the real commits (file paths, method names, actual prop shapes) once the PR is open._

## Summary

Adds an admin-only log viewer over the existing `logs` table written by the issue-#45 `database` log channel. A paginated list at `GET /admin/logs` (route `admin.logs.index`, Inertia page `admin/logs/Index`) with 6 filters plus a free-text search, and a full detail **page** at `GET /admin/logs/{log}` (route `admin.logs.show`, Inertia page `admin/logs/Show`) showing the complete message, context JSON and a formatted, collapsible stack trace.

Explicitly **out of scope** — do not test, do not report as missing: real-time polling/auto-refresh, a stats dashboard, CSV/JSON export, bulk actions, and retention purge.

---

## Test environment / setup

- [ ] `composer install` → completes clean, `spatie/laravel-permission` present in `vendor/` (pulled in by PR-A).
- [ ] `php artisan migrate` → applies both the **new log-index migration** from this branch and the **permission tables** (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`) from the prerequisite PR → **no pending migrations** left.
- [ ] `php artisan db:seed --class=RolesAndPermissionsSeeder` → creates the `admin` role and the `access admin` permission (idempotent: run it **twice**, no duplicate rows).
- [ ] Assign admin to your primary test account: `php artisan role:assign admin@example.com admin` (the `AssignRole` command) → confirm the `model_has_roles` row exists.
- [ ] Create a **second, NON-admin** verified user (`user@example.com`) for the negative tests → confirm it has **no** rows in `model_has_roles` or `model_has_permissions`.
- [ ] `php artisan config:clear` → so the log/permission config and route cache are re-read.
- [ ] Seed log rows path 1: `php artisan tinker` → `Log::channel('database')->error('qa test', ['k'=>'v']);` → **1 new row** in `logs` with `context` = `{"k":"v"}`.
- [ ] Seed log rows path 2: in tinker, `LogEntry::factory()->count(60)->create();` plus the named states (e.g. `->critical()`, `->withException()`, `->at(now()->subDays(60))`) → **≥60 rows** spread over several levels/channels/dates.
- [ ] `.env` has `LOG_STACK` including `database` (e.g. `LOG_STACK=daily,database`) and `LOG_DB_LEVEL=error` → confirm with `php artisan tinker` → `config('logging.channels.stack.channels')`.
- [ ] `npm run build` → succeeds; `admin/logs/Index` and `admin/logs/Show` appear in the built manifest chunks.
- [ ] Note the split: dev/prod run **MySQL** (`DB_CONNECTION=mysql`, strict mode, enforced VARCHAR lengths) while `phpunit.xml` runs **SQLite in-memory**. Any length/collation-sensitive check must be re-run manually against MySQL.

---

## Access control checks

- [ ] As a **guest**, `GET /admin/logs` → **302** redirect to `/login` (not 403, not 200).
- [ ] As a **guest**, `GET /admin/logs/1` → **302** to `/login`.
- [ ] Logged in as the non-admin `user@example.com`, `GET /admin/logs` → **403** (not a redirect, not 200, no log rows in the response body).
- [ ] Logged in as a user with **no role and no permission at all**, `GET /admin/logs` → **403**.
- [ ] Logged in as the admin, `GET /admin/logs` → **200** and the `admin/logs/Index` component renders.
- [ ] Grant `access admin` **directly** to a roleless user (`$user->givePermissionTo('access admin')`, no role assigned) → `GET /admin/logs` → **200**. Proves the route is **permission-gated, not role-gated** (a `role:admin` middleware would 403 here).
- [ ] Revoke that permission again → same user now gets **403** (no stale cache; if it stays 200, the Spatie permission cache needs clearing — flag it).
- [ ] The **"Logs" nav link** in `AppLayout.vue` is **absent** from the rendered DOM for a guest and for the non-admin user (inspect HTML, not just visual — a CSS-hidden link is a finding).
- [ ] The **"Logs" nav link** is **present** and navigates to `admin.logs.index` for the admin.
- [ ] Same authorization matrix for the detail route `GET /admin/logs/{id}` with a **valid existing id**: guest → 302, non-admin → **403**, roleless → 403, admin → 200, direct-permission user → 200. (A 404 for the non-admin would mean the id was leaked/probed before the gate — flag it.)

---

## Happy-path checks

- [ ] `GET /admin/logs` as admin → rows ordered **newest first** by `created_at` (top row = the most recently seeded entry).
- [ ] Page 1 shows exactly **25 rows** with ≥60 rows seeded; the paginator reports the correct total.
- [ ] Filter 1 — level: `/admin/logs?level=critical` → **only** `level=critical` rows; the count matches `LogEntry::where('level','critical')->count()`.
- [ ] Filter 2 — date range: `/admin/logs?range=7d` (or `range=custom&from=<today-2>&to=<today>`) → **only** rows inside that window.
- [ ] Filter 3 — channel: `/admin/logs?channel=database` → only rows whose `channel` is `database`; a row seeded on another channel is **absent**.
- [ ] Filter 4 — user: `/admin/logs?user=<id>` → only rows whose `user_id` equals that id; rows with other/NULL `user_id` are **absent**.
- [ ] Filter 5 — HTTP method: `/admin/logs?method=POST` → only `method=POST` rows.
- [ ] Filter 6 — URL pattern: `/admin/logs?url=/api/v1` → only rows whose `url` **contains** that substring.
- [ ] Search on message: seed `Log::channel('database')->error('needle-in-message');` then `/admin/logs?search=needle-in-message` → **exactly that row**.
- [ ] Search on context only: seed `Log::channel('database')->error('plain', ['token'=>'needle-in-context']);` then `/admin/logs?search=needle-in-context` → **exactly that row** (proves the search also covers the JSON `context` column, not just `message`).
- [ ] Combined filters: `/admin/logs?level=error&method=POST&range=7&search=needle-in-message` → result set is the **intersection** (add a row failing exactly one criterion and confirm it is excluded).
- [ ] Detail page for a row logged with an exception: `GET /admin/logs/{id}` → shows the **full untruncated** `message`, the `context` as **formatted JSON**, plus `exception_class`, `file` and `line` all populated.
- [ ] On that detail page the **stack trace is collapsed by default** and shows a **line count** (e.g. "42 lines"); clicking the toggle expands it and clicking again re-collapses it.
- [ ] **"Copy trace"** button → clipboard contains the raw trace text (paste into an editor and diff against the DB `trace` value).
- [ ] Pagination preserves filters: apply `?level=error&method=POST` then click **page 2** → the URL still carries `level=error&method=POST` and page 2 is still filtered (not the unfiltered page 2).
- [ ] Filter values **survive a page refresh** (F5 on a filtered URL → same results, and the filter inputs/selects are **pre-populated** from the query string, not reset to defaults).
- [ ] **Pasting a filtered URL** into a fresh tab reproduces the identical result set and pre-populated controls.
- [ ] Both the index and detail pages are legible in **light mode and dark mode** (toggle Appearance): level badges, the trace pane and the JSON block all keep readable contrast — no dark-on-dark text.

---

## Edge cases & negative tests

- [ ] `/admin/logs?level[]=error` (array where a scalar is expected) → **200**, the level filter is ignored, and **no** "Array to string conversion" error appears in `storage/logs/`.
- [ ] `/admin/logs?level=bogus` → **200**, filter ignored, full unfiltered result set (not 0 rows from a `level='bogus'` query, and not a 500).
- [ ] `/admin/logs?method=BOGUS` → **200**, filter ignored, falls back to the default set.
- [ ] `/admin/logs?sort=DROP TABLE logs` → **200**, ignored, default `created_at desc` ordering; the `logs` table **still exists** afterwards.
- [ ] `/admin/logs?search=a%25b` with rows `a%b` and `axb` both present → **exactly 1 row** (the literal `a%b`). Proves the `%` LIKE wildcard is escaped, not interpreted.
- [ ] `/admin/logs?search=a_b` with rows `a_b` and `axb` present → **exactly 1 row** (the literal `a_b`). Proves `_` is escaped.
- [ ] `/admin/logs?search=a!b` with a row containing the literal `a!b` → **that row matches** and no rows are lost. Guards a naive `!` LIKE escape character leaking into the pattern.
- [ ] `search` term of **5000 characters** → **200**, the term is truncated to **200 chars** server-side, no DB/packet error, and the input echoed back is the truncated value.
- [ ] `/admin/logs?range=custom&from=garbage&to=also-bad` → **200, not 500** (the date parse failure falls back to the default range rather than throwing `InvalidFormatException`).
- [ ] `/admin/logs?page=99999999999999` → **200** with an empty result set (or clamped to the last page); no integer-overflow error.
- [ ] `/admin/logs?page=abc`, `/admin/logs?page=-5`, `/admin/logs?page[]=1` → each **200**, treated as page 1 / empty, no error.
- [ ] `/admin/logs?per_page=1000000` → the parameter is **ignored**, still exactly **25 rows** (guards a memory-exhaustion DoS).
- [ ] Default range is **30 days**: seed a row with `created_at` **60 days old** → it is **absent** from `/admin/logs` with no query string, but **present** with `/admin/logs?range=all`.
- [ ] Custom range is **inclusive to end-of-day**: a row created **today at 23:50** is included by `?range=custom&from=<today>&to=<today>` (a naive `<= today 00:00:00` bound would drop it).
- [ ] **Search must not leak past other filters**: seed the term `leaktest` into an `error` row only, then `/admin/logs?level=critical&search=leaktest` → **0 rows**. A non-empty result means the search OR-clause was not wrapped in a nested `where(function ($q) {...})` and escaped the AND grouping.
- [ ] A log row whose `user_id` points at a **deleted** user (create user, log as them, delete the user) → the list and detail render **"Deleted user #N"** and do **not** 500 on a null relation.
- [ ] A log row with `user_id` **NULL** (console/guest entry) → renders as **System/guest**, not "Deleted user #" and not a blank cell.
- [ ] **Malformed JSON** in `context`: `DB::table('logs')->insert(['level'=>'error','level_name'=>'ERROR','message'=>'bad json','context'=>'{not json','created_at'=>now()]);` → the detail page returns **200** and shows the **raw string** `{not json`; it must **not** say "no context" and must **not** 500 on `json_decode` returning null.
- [ ] A row with a **20 KB** `trace` value → the trace pane **scrolls internally** (vertically, and horizontally within its own box); the **page body must not scroll horizontally** and the surrounding layout/sidebar must not stretch or break. Re-check at 375 px width.
- [ ] **XSS guard**: a row whose `message` is `<script>alert(1)</script>`, and a row whose `url` contains it (make a real request to `/<script>alert(1)</script>?x=1` that errors, so the payload lands in `logs.url` naturally) → both render as **literal text** on the list and detail pages; **no alert fires** and no injected DOM node appears in the inspector.
- [ ] `/admin/logs/abc` → **404** (route number constraint on `{log}`), not a 500 from model binding on a non-numeric id.
- [ ] `/admin/logs/999999` (valid numeric, no such row) → **404**.
- [ ] **Empty state A** — truly empty table (`DB::table('logs')->truncate()`), no filters → message reads **"No logs recorded"**.
- [ ] **Empty state B** — non-empty table with filters that exclude everything (e.g. `?level=emergency&search=zzzzz`) → message reads **"No logs match these filters"** plus a **Clear filters** button that resets to the unfiltered `/admin/logs` and shows rows again.
- [ ] The two empty-state messages above are **different strings** (a single shared "No logs" message is a finding).
- [ ] **No self-amplifying logging loop**: record `SELECT COUNT(*) FROM logs`, then load `/admin/logs?from=garbage&level[]=error&page=abc` **10 times**, then re-count → the count is **unchanged**. Viewing or mis-querying the log page must never write rows to `logs`.

---

## Regression checks (referenced code)

- [ ] `app/Logging/DatabaseLogHandler.php` + `config/logging.php` still persist rows unchanged: `Log::channel('database')->error('regression');` → row written with the same column population as before this branch.
- [ ] All **4 existing test files** under `tests/Feature/Logging/` pass: `./vendor/bin/phpunit tests/Feature/Logging` → green, including `DatabaseLogChannelTest::test_insert_failure_is_swallowed`, which **drops the `logs` table mid-test** (the new index migration and any new model booting must not break that teardown path).
- [ ] `app/Models/LogEntry.php` gains `HasFactory` and a `user()` relation → verify `$table = 'logs'`, `public $timestamps = false` and the existing `$casts` are **unchanged**, and that **no `$fillable`** was introduced (mass-assignment surface must stay closed on a read-only model).
- [ ] `routes/web.php`: the catch-all `Route::get('/{slug}')` is still the **LAST** registered route → `php artisan route:list` shows `admin/logs` and `admin/logs/{log}` **above** `{slug}`, and an existing short link still **302s** to its target (not a 404 from being swallowed by the admin group).
- [ ] `HandleInertiaRequests`: the new `auth.can.accessAdmin` flag must not alter `auth.user` → `./vendor/bin/phpunit tests/Feature/Settings/AvatarUploadTest.php` passes and avatars still render in the header.
- [ ] In browser devtools, inspect the Inertia page props on any page → `auth` contains `user` + `can.accessAdmin` only; **no `roles` / `permissions` relations and no role names** are leaked into the shared payload.
- [ ] `resources/js/types/index.ts` change is **additive only** → `npm run build` compiles with no TS errors in `Dashboard.vue`, `Analytics/*` or any other `auth.user` consumer (`git diff` on the file shows added optional keys, no removed/renamed keys).
- [ ] `AppLayout.vue` nav edit → every existing page still renders as a **guest** (login/register/landing), a **non-admin** (dashboard, settings, analytics) and an **admin** (same plus Logs); no blank page or Vue render warning in the console.
- [ ] `AppSidebar.vue` and `NavMain.vue` must be **untouched** by this branch (they carry a pre-existing `href` vs `item.url` bug reported separately) → `git diff --name-only <base>...HEAD` lists **neither** file.
- [ ] The new index migration **adds three indexes and drops none** → after `php artisan migrate`, `SHOW INDEX FROM logs;` (MySQL) lists the three new indexes **plus** the pre-existing `level` and `created_at` indexes.
- [ ] `php artisan migrate:rollback` cleanly reverses the new index migration (drops only the three added indexes, leaves `level`/`created_at` intact and the table present), then `php artisan migrate` re-applies it.
- [ ] The prerequisite PR's `admin.dashboard` route still resolves and `./vendor/bin/phpunit tests/Feature/Admin/AdminAccessTest.php` passes **unchanged** (no edits to that file on this branch).
- [ ] `./vendor/bin/phpunit tests/Feature/Performance/NoNPlusOneQueryTest.php` passes; additionally assert the log list **eager-loads `user`** — 25 rows with 25 distinct users must not produce 26 queries (`DB::enableQueryLog()` around the index request).

---

## Automated coverage

**Commands executed for sign-off:**
- [ ] `./vendor/bin/phpunit` → full suite green. Record the test count **before** the branch and **after**; the after-count must be **strictly higher** with **zero** newly failing or skipped tests (no regression in count).
- [ ] `./vendor/bin/phpunit --filter=LogViewer` → all log-viewer feature tests pass.
- [ ] `./vendor/bin/phpunit --filter=LogQueryService` → all query-service unit tests pass.
- [ ] `./vendor/bin/pint --test` → clean, no style diffs.
- [ ] `npm run build` → succeeds with no TS or Vite errors.
- [ ] `npm run lint` → clean, no new ESLint errors in `resources/js/pages/admin/logs/*`.

**New test files and what each must cover:**
- [ ] `tests/Feature/Admin/LogViewerTest.php` — authorization matrix (guest 302, non-admin 403, roleless 403, admin 200, direct `access admin` permission 200) for **both** `admin.logs.index` and `admin.logs.show`, plus the index/show **Inertia payload shape** (component name, `logs` paginator keys, `filters` echo, detail props including `trace`).
  - [ ] Also asserts `/admin/logs/abc` → 404 and `/admin/logs/999999` → 404.
- [ ] `tests/Feature/Admin/LogViewerFilterTest.php` — each of the **6 filters** individually, combined filters, search over `message` and over `context`, `%`/`_`/`!` **wildcard escaping**, **page clamping** (`page=abc`, `-5`, huge, array), `per_page` rejection, and **filter isolation** (`?level=critical&search=<error-only term>` → 0 rows).
- [ ] `tests/Unit/Services/LogQueryServiceTest.php` — parameter **sanitisation** (array-instead-of-scalar, unknown level/method/sort → defaults), **range resolution** (default 30 days, `all`, `custom` inclusive end-of-day, unparseable dates fall back), search **truncation to 200 chars**, and **LIKE escaping** of `%`, `_` and the escape character itself.

**Gaps / not covered by automated tests:**
- [ ] Dark-mode legibility and colour contrast of level badges, the JSON block and the trace pane — visual, manual only.
- [ ] The trace pane's **horizontal-scroll containment** (20 KB trace must not make the page body scroll sideways) — requires a real layout engine.
- [ ] **Clipboard** behaviour of "Copy trace" — the browser Clipboard API is unavailable in the test runner.
- [ ] **MySQL-vs-SQLite VARCHAR truncation**: SQLite does not enforce column lengths, so long-`url` (>255 char) truncation/overflow cannot be reproduced in the suite — must be re-checked manually against MySQL in strict mode.
- [ ] Real-browser **keyboard and focus** behaviour: tabbing through the filter controls, Enter submitting the search, and focus returning sensibly after the trace collapse toggle.

---

## Sign-off

- [ ] All boxes above checked, with each failure filed as its own issue rather than silently fixed in-branch.
- [ ] **No console errors or Vue warnings** in the browser on `/admin/logs` and `/admin/logs/{id}` in light and dark mode.
- [ ] Confirmed the viewer itself writes **no new rows** to `logs` (before/after `COUNT(*)` identical across a full manual pass).
- [ ] Full suite green, `pint --test` clean, `npm run build` and `npm run lint` clean, and the test count did **not** regress.
- [ ] Ready to merge — **merge the prerequisite permissions PR (PR-A) first**, then rebase/re-run this plan's automated commands before merging this branch.
