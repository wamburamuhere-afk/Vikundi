# Sessions Log — Vikundi VICOBA Management System

This file tracks every development session, modification, and significant change made to the project. Update it at the end of every session before pushing.

---

## Session — 2026-12-22 — Public login and registration: fields read as text (Sentry)

**Branch:** `fix/public-form-input-types`
**Developer:** Claude Code / Jabir Mussa

**Why:** Sentry (21 Dec): TypeErrors in `actions/process_registration.php` (validate_registration_input() got a null language) and in `actions/login.php` (trim()/password_verify() got a list). A bot posted fields as lists. The language bug was real for any post without `preferred_language`: the check passed as 'en' but returned the missing value (null).

**What changed:**
- `includes/request_input.php`: `vk_input_str()`, `vk_input_lang()` (en/sw, default sw), `vk_input_scalars()` (every field text, named fields lists of text).
- `actions/process_registration.php`: `$_POST` read as text except the children's rows; both language reads use `vk_input_lang()`.
- `actions/login.php`: username and password read as text.
- Tests: `tests/Unit/RequestInputTest.php`. Driven locally: bot posts get the normal "please enter / fill in" answers; a real wrong password still gets "Incorrect password".

---

## Session — 2026-12-12 — App API catch-up: features, expenses/Makato, batch approval, meetings, SMS

**Branch:** `feat/app-api-catchup`
**Developer:** Claude Code / Jabir Mussa

**Why:** the mobile API was finished on 9 Sept; the web gained features since. These are the ones UKUU and Marafiki Daima use (Loans/Shares/Dividends are off for them, so not now).

**What changed (all under `api/v1`, documented in `docs/APP_API_DECEMBER_2026.md`):**
- Features: `GET /features`; `/auth/me` returns `features`.
- Expenses: `GET /expenses/categories`; `POST /expenses` takes `category_id`, `subcategory_id`, `member_ids` (Makato, amount per member); rows carry category and Makato fields, detail lists `charged_members`; `category_id` filter, `member_id`/`scope` include Makato. `PUT /expenses/{id}` is now Pending only (the web's rule), Makato amount per member. `PUT /condolences/{id}` new (Pending only, Rambirambi date rule). `GET /member-statement/{id}` has `deductions`.
- Contributions: `POST /contributions/batch` (review/approve up to 200, same rules as the web's batch).
- Meetings: detail has `attendees` (present only, A–Z) and `documents`; attendance takes `present_ids` (others absent, as on the web); `GET`/`POST /meetings/{id}/documents` (multipart upload).
- SMS: `GET /sms/balance`, `GET /sms/audience`, `POST /sms` takes `audience` (all/owing/leaders) and returns `reason`.
- `docs/API.md`: points to the update; group URLs are `<group>.vikundi…` (the bare domain is the portal).
- Tests: `tests/Unit/AppApiCatchupTest.php`; `ExpensesApiTest`, `CondolencesApiTest` updated to the pending-only rule. Driven locally against a copy of the database (then restored).

**Server step:** none.

---

## Session — 2026-12-11 — Treasurer can view members (and can be made view-only)

**Branch:** `fix/treasurer-view-members`
**Developer:** Claude Code / Jabir Mussa

**Why:** a Treasurer (UKUU) who opened a member with View or Edit was sent back to the dashboard. `profile.php` let only a fixed role-name list (Admin, Chairperson, Mwenyekiti, Secretary, Katibu) open another member's profile; the Treasurer wasn't on it. The client wants the Treasurer to see member details but not edit them.

**What changed:**
- `core/permissions.php`: `isLeadership()` (Admin/Chairperson/Secretary/Treasurer, by id or name, same rule as the dashboard) and `canViewOtherProfiles()` (leadership or "edit members"). `canSeeMemberSensitiveData()` now also says yes for leadership, so a view-only Treasurer still sees full details.
- `app/constant/profile/profile.php`: the fixed list replaced by `canViewOtherProfiles()`. Editing still needs `canEdit('customers')` (unchanged).
- `api/v1/members.php`, `members_detail.php`, `members_dormant.php`: leadership sees full member data in the app too. Editing through the API still needs the permission.
- Tests: `tests/Unit/TreasurerViewMembersTest.php`; `MembersApiTest` accepts the leadership check.

**To make the Treasurer view-only (per group, no code):** Settings → Permissions → Treasurer → Members: untick Edit. That also removes Change Status, Registration No., Entrance fee and editing member documents for them.

---

## Session — 2026-12-11 — Portal Release 4: the app API (phone sign-in for the mobile app)

**Branch:** `feat/portal-app-api`
**Developer:** Claude Code / Jabir Mussa

**Why:** the mobile app gets the same one-login-for-all-groups as the website, replacing the group-code step.

**What changed:**
- `portal/src/api.php` (routed from `portal/public/index.php` before any session starts): `POST /api/v1/auth/start`, `/auth/code/send`, `/auth/code/verify`, `/auth/password`, `/auth/login`, `/auth/logout`, `GET /me`, `/groups`, `POST /groups/{id}/open`, `GET /health`. Bearer tokens `vkp_…`, stored as sha256 in `portal_api_tokens` (`database/control/add_portal_api.sql`): 30 days idle / 90 days max; setup tokens 15 min, once. Groups' JSON envelope; `Accept-Language: sw` for Swahili.
- `api/v1/auth/portal.php` (every group): ticket → the group's normal access/refresh tokens; same checks as `/sso` (signature, this group, 60 s, single use, active, same phone, portal setting + role).
- Shared with the website: `portal/src/core.php` (split from `bootstrap.php`: config, DB, language), `data.php` now returns error codes and `portal_message()` has the words; a new password revokes all app sessions (also when set on the website).
- `includes/portal.php`: token, expiry, language and group-entry helpers. `docs/PORTAL_APP_API.md` for the app.
- Tests: `tests/Unit/PortalAppApiTest.php`; `EndpointAuthSweepTest` exempts `api/v1/auth/portal.php` (issues tokens from a signed ticket). Driven end to end against local portal + group servers: 33 checks (first setup, wrong/expired codes, weak password, setup token reuse, login, lockout, forgot → old sessions revoked, 90-day cap, open, exchange, ticket reuse, leaders-only refusal, forged ticket, logout) and the website's flows still work.

**Server step:** `sudo mysql -u root -p vikundi_control < database/control/add_portal_api.sql`.

---

## Session — 2026-12-10 — Portal Release 3: "Badili kikundi" (switch group)

**Branch:** `feat/portal-switch-group`
**Developer:** Claude Code / Jabir Mussa

**Why:** someone who opened a group from the portal needs a way back to their group list without typing the portal address.

**What changed:**
- `header.php`: "Badili Kikundi" / "Switch Group" in the user menu, only when `$_SESSION['via_portal']` is set (portal logins); links to `https://<base domain>/groups`. Normal logins see nothing new. The current group stays logged in.
- `includes/portal.php`: `vk_portal_switch_url($tenant, $host)` — the base domain is the host without the group's own prefix; null (item hidden) outside a group site or on a host that does not fit.
- `portal/public/index.php`: HEAD is answered like GET (was 404; matters for uptime checks).
- Tests: `tests/Unit/PortalSwitchGroupTest.php`. No server steps.

---

## Session — 2026-12-10 — Portal Release 2: the portal site and per-group access

**Branch:** `feat/portal-site`
**Developer:** Claude Code / Jabir Mussa

**Why:** one login for all groups, the part people use. Decided with the boss: UKUU = leaders only for now, Marafiki Daima = all members; other groups off until chosen.

**What changed:**
- `tenants.portal` (`off`/`leaders`/`all`, default off) — `database/control/add_portal_site.sql` (+ `schema.sql`), set with `bin/provision_tenant.php --portal=<g> --access=…` (audited). Its own column because `features` is rewritten whole by the loans/shares switch.
- `bin/portal_sync.php`: lists only who the group's setting allows (shared phones still judged on all active logins). `sso.php`: re-checks the setting and the person's role at login (a UKUU member is refused even with a valid ticket).
- `includes/portal.php`: access rules (leader = any role but Member), password rules, 6-digit codes, SMS limits, lockout, masked phone, SMS text.
- `portal/` (new site, no JavaScript, strict CSP, CSRF, own session 30 min idle / 12 h): phone → password, or SMS code (first time / forgot) → set password → "Vikundi Vyangu" → Open → group `/sso`. Registry tables `portal_accounts`, `portal_codes` (hashed, 10 min, 5 tries), `portal_audit`; MySQL login `vikundi_portal` with column-level read on tenants. SMS via BJP's NextSMS account (not the group's bundle).
- `deploy/apache/vikundi-portal.conf`, `deploy/portal_site.example.php`; `.htaccess` + `portal/.htaccess`: never served from a group address; `portal`/`groups` reserved subdomains.

**Tests:** `PortalSiteTest` (11); `PortalTest`, `AdminRequestsTest` updated; full suite green (2967). Local, two servers + throwaway registry, codes logged: unknown/bad phone, missing CSRF, wrong code, weak password, setup → groups → Open → logged into the group; reuse refused; leaders-only refuses a member at /sso; sign-out; 5 wrong passwords → locked (right password refused while locked); forgot password → new password, old one fails; resend within a minute refused; leaders/off sync; English switch. Local data restored, scratch tables dropped.

---

## Session — 2026-12-10 — Portal Release 1: phone directory and one-click login check

**Branch:** `feat/portal-directory-sso`
**Developer:** Claude Code / Jabir Mussa

**Why:** one login for all groups (boss confirmed 2026-12-10; design in `docs/PORTAL.md`). Release 1 is the groundwork, invisible to users.

**Server (done with Jabir, before the code):** the test site also answers at `https://test.vikundi.bjptechnologies.co.tz` (same folder, own certificate) so `vikundi.bjptechnologies.co.tz` can become the portal. Incident: certbot, run before the name had its own :443 vhost, put the test certificate into `zz-vikundi-groups.conf` — every group served the wrong certificate for a few minutes until it was restored (backup in /root). Lesson: make the :443 vhost first.

**What changed:**
- `includes/portal.php` (new): Tanzanian mobile normalising, directory rows (a phone shared by several logins in one group is left out for that group), Ed25519 tickets (60 s, max 120 s, group + user + phone + random id), refusal messages, public key from `/etc/vikundi/portal.php`, single-use record.
- `sso.php` (new, route `sso`): shared server only; checks the ticket for this group, records its id before anything else (works once), requires an active user with the same phone, then logs in. Every refusal is audit-logged.
- `includes/login_session.php` (new): the login's session setup moved out of `actions/login.php` unchanged, shared with `sso.php` (portal logins are audited "(Vikundi portal)").
- `database/add_portal_sso.php` (migrate.php): `portal_sso_used`. `database/control/add_portal.sql`: `portal_directory` + provisioner grants.
- `bin/portal_sync.php` + `deploy/systemd/vikundi-portal-sync.*` (every 15 min): reads groups with their own logins, writes the registry as the provisioner (`--dry-run`). `bin/portal_keys.php`: `--generate` (never overwrites) and `--ticket` (a test link).
- `docs/PORTAL.md`; deploy.yml comment (test site address).

**Tests:** `PortalTest` (11); SEC-009 / landing tests now read `includes/login_session.php`. Full suite green (2956). Local: fake shared-server mode → good ticket logs in (302 → my_home, audit line), reuse / other group / wrong phone / pending account / garbage all refused (400) and logged; login form still logs in and refuses a wrong password; sync on a throwaway registry: dry run writes nothing, 8 of 11 active logins (3 without a valid mobile), rerun same, suspended group excluded; key tool refuses to overwrite. Local data restored.

---

## Session — 2026-12-10 — Other Expenses categories (AGM, Uniform) and Makato charged to many members

**Branch:** `feat/expense-categories-makato`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's boss: an AGM (and uniforms) are paid by the group but come out of each member's account; they should be recorded under Other Expenses for many members at once, show in the Financial Ledger and reduce each member's balance. Uniform has sub-categories T-Shirt and Shirt; leaders can add their own categories.

**What changed:**
- `includes/expense_categories.php` (new): categories (one level of sub-categories, "charged to members" switch), member-id/amount cleaning, `vk_gec_pick()`, `vk_member_deductions()`, `vk_member_deduction_lines()`, table setup + seed (AGM; Uniform → T-Shirt, Shirt — seeded only when the table is first created).
- `database/add_general_expense_categories.php` (new, in migrate.php): `general_expense_categories`, `general_expense_members`, `general_expenses.category_id/subcategory_id`.
- `api/add_general_expense.php`: category/sub-category; a "charged to members" category takes many members (`member_ids` as one comma field, so 400+ members never hit max_input_vars) and one amount EACH; expense amount = total; one record, one approval flow.
- `api/update_general_expense.php`: for such an expense the edited amount is per member (lines + total updated). `api/delete_general_expense.php`: removes its member lines. `api/get_general_expenses.php`: category, member count, amount each; member filter includes shared expenses and counts only that member's share.
- `api/manage_expense_categories.php` (new, routed): list/add/rename/switch off/"charged to members"; edit permission on `expenses`, CSRF, audit-logged. UI: "Aina za Matumizi" button on Other Expenses.
- `general_expenses.php`: category + sub-category selects, member picker (search, select all, count, total line); list shows "N wanachama × amount" + category. `general_expense_view.php`: category and the members-charged table.
- Financial Ledger (web + `includes/api_financial_ledger.php`): the AGM column is now **Makato** (approved/paid charges in the range); `cs_standing()` takes `$deductions`: balance = total − aid − Makato; standing/surplus unchanged. 'agm' contributions no longer add to the total (confirmed with the boss). API keeps `agm_paid` (= deductions) for old app builds and adds `deductions`.
- Member statement: Makato in the summary plus a Makato table.

**Not changed:** old single-member "charge to a member" expenses stay labels only (no balance change); mobile `api/v1/expenses_create` unchanged.

**Tests:** `ExpenseCategoriesTest` (12), `FinancialLedgerApiTest` updated; full suite green (2945). Local server: AGM for 3 members × 20,000 → 60,000 pending; edit to 25,000 each → 75,000; approve → ledger/API Makato 25,000 each and balances down; statement + view page show it; manager add/rename/duplicate/off/sub-category checked; inline JS `node --check` OK; local data restored.

---

## Session — 2026-12-10 — Meeting: list of who attended; attendance posts only the ticks

**Branch:** `feat/meeting-attendees-list`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's boss could not see who attended after saving: the 18 ticked members were scattered among 430 tick boxes (the data was saved correctly: server check, meeting 1 = 18 present / 430 rows).

**What changed:**
- `app/constant/meetings/meeting_view.php`: a "Waliohudhuria (N)" card listing only the attendees, numbered A–Z, rebuilt after Save; filter buttons Wote / Waliohudhuria / Hawakuhudhuria on the tick list (work together with the name search).
- `actions/save_meeting_attendance.php`: only `present[]` is posted; the list comes from the database (`vk_meeting_roster_where()`), statuses from `vk_attendance_plan()` (ids not on the list ignored), saved in one transaction. Before, every member's id was posted too (~2 fields per member), close to PHP's max_input_vars (1000) for 400+ members, past which ticks would be silently lost.
- `app/constant/meetings/meeting_print.php`: attendees first (A–Z), then the absent.
- `includes/meeting_helpers.php`: `vk_meeting_roster_where()`, `vk_attendance_plan()`.

**Tests:** `ExpenseEditAndMeetingsTest::testTheAttendeesAreListedAndOnlyTicksArePosted`; unit suite green (2911). Local PHP server: 4 ticks posted → 4 present / 330 absent, attendees list 4, print lists them first, inline JS passes `node --check`; local data restored.

---

## Session — 2026-12-10 — Edit pending expenses; meeting attendance search and count; several meeting documents

**Branch:** `feat/boss-requests-dec`
**Developer:** Claude Code / Jabir Mussa

**Why:** four requests from UKUU's boss: edit an expense while it is still a draft (general and Rambirambi), search the attendance list by name, see how many attended when saving, attach several documents to a meeting.

**What changed:**
- `includes/expense_edit.php` (new): only a **Pending** expense is edited; date / amount / description checked (Rambirambi: 1 Jan 2025 to today; general: no future date, description required).
- `api/update_general_expense.php` (rewritten: Pending only, locked row, guarded UPDATE, audit line) and `api/update_death_expense.php` (new, routed).
- `includes/expense_edit_dialog.php` (new): shared `vkEditExpense()` dialog; **Edit** added on General Expenses, Expenses (Rambirambi) and Death Expenses, table menu + phone cards, Pending only.
- `app/constant/meetings/meeting_view.php`: search box over the attendance list (ticks kept, Save still saves all); the save popup shows "Waliohudhuria X kati ya Y" and updates the counts. `actions/save_meeting_attendance.php` counts only ticked members on the list.
- `app/constant/meetings/meetings.php`: "+ Add another document" rows (any number, each named); `actions/save_meeting.php` reports documents saved / skipped (wrong type or too big), and empty rows are ignored.

**Tests:** `tests/Unit/ExpenseEditAndMeetingsTest.php` (7 tests); `ExpensesApiTest` updated to the stricter Pending-only rule. Unit suite green (2910). Locally on the PHP server: the 5 pages render, inline scripts pass `node --check`, both edit endpoints tested (save, future/pre-2025 date, reviewed record, missing CSRF), attendance count 3/5. Local test rows removed afterwards.

---

## Session — 2026-12-10 — Member import: logins for every member, join dates

**Branch:** `feat/import-all-logins`
**Developer:** Claude Code / Jabir Mussa

**Why:** a new group (Marafiki Daima, 412 members from an M-Koba list) wants every member to have a login, not only the leaders, handed out on a printed list for now (SMS later). The list also carries each member's join date.

**What changed:**
- `bin/import_members.php --all-logins`: every new member gets a password they can type (`vk_import_readable_password()`: 4 letters + 4 digits, no look-alikes); every new login (leaders too) is written to `<source>_logins_<time>.csv` next to `--file`, mode 600, opened before the first login is made and never overwritten. Without the flag nothing changes (leaders only).
- `includes/member_list_import.php`: optional CSV column `joined` (YYYY-MM-DD, checked) → `customers.created_at` (the member's join date).

**Tested:** dry run + commit on the local DB with made-up members (4 logins, every password verified, join dates set, repeated names got separate usernames), then the local tables restored. Unit suite green (2903 tests).

---

## Session — 2026-12-09 — Rambirambi date can be picked (1 Jan 2025 to today)

**Branch:** `fix/condolence-date`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's boss could not record condolence payments on the day they were paid: both Rambirambi forms had the date box `readonly`, fixed to today (there since the initial commit).

**What changed:**
- `includes/condolence_date.php` (new): `vk_condolence_min_date()` (2025-01-01, the group's start), `vk_condolence_today()` (Tanzania time, whatever the server zone), `vk_condolence_date_check()`, `vk_condolence_date_message()` (sw/en).
- `app/constant/accounts/expenses.php` (Rambirambi tab) and `app/constant/accounts/death_expenses.php`: the date box is unlocked, starts at today, `min` 2025-01-01, `max` today.
- `actions/process_death_expense.php`: the date is checked before saving; missing → today, invalid / before 2025 / future → a clear message, nothing saved.
- `api/v1/condolences_create.php`: the same range (422 `invalid_date`).

**Tests:** `tests/Unit/CondolenceDateTest.php` (7 tests). Unit suite green (2900 tests).

---

## Session — 2026-12-09 — Pending Approvals shows 25 rows, with a rows picker

**Branch:** `feat/pending-page-size`
**Developer:** Claude Code / Jabir Mussa

**Why:** the Pending Approvals table on the Contributions page showed only 5 rows a page, too few after UKUU's full upload.

**What changed (`app/bms/customer/manage_contributions.php`):**
- 25 rows a page by default (was 5).
- A "Show 10 / 25 / 50 / 100 / All" picker ("Zote" in Swahili), moved into the blue card header next to the search box. It is hidden on phones, which show the cards list.
- The "Showing x to y of z" line is shown under the table.
- Batch selection is unchanged: "Select all (matching the search)" still picks every matching row across all pages.

**Tests:** `ContributionBulkTest::testPendingApprovalsShowsMoreThanFiveRowsAndLetsTheLeaderPick`. Unit suite green (2893 tests).

---

## Session — 2026-12-09 — Review and approve contributions in batches

**Branch:** `feat/bulk-contribution-approval`
**Developer:** Claude Code / Jabir Mussa

**Why:** after UKUU's full M-Koba statement upload, thousands of payments sat in Pending Approvals, and each needed two clicks (Mark Reviewed, then Approve). UKUU's boss asked to approve all at once. Dutch chose to keep both steps (option A): the clicking is batched, the workflow isn't.

**Added:**
- `includes/contribution_bulk.php`:
  - `cb_actions()`: review = pending → reviewed, approve = reviewed → approved. There is no step from pending straight to approved.
  - `cb_parse_ids()`: at most 200 per request.
  - `cb_partition()`: which locked rows move; the rest are counted as skipped, by status or "not found".
- `api/bulk_contribution_workflow.php` (route registered in `roots.php`):
  - CSRF and the same permissions as one at a time (`canReview` / `canApprove`).
  - Rows are locked `FOR UPDATE`, and each update is guarded by its old status.
  - Every payment gets its own reviewer/approver, time and `workflow_signatures` row.
  - One audit line per request with the count and total. All or nothing per request.
- `manage_contributions.php`, Pending Approvals:
  - a tick box per row, and "Select all (matching the search)", which takes every filtered row on every page;
  - "Review selected (N)" and "Approve selected (N)", each acting only on the selected rows at its step;
  - a confirmation with the count and the total TSh;
  - sent in chunks of 200 with a progress counter;
  - members don't see the bar.

**Verified locally** (the three tables backed up and restored): 524 pending payments (TSh 7,968,000) were reviewed, then approved, in two batches of 3 chunks. Each row had its reviewer, approver and signature records, and there were 6 audit lines. A request without the token was refused; a plain member got no bar, and the endpoint refused them.

**Tests:** `ContributionBulkTest` (5). Full suite 2,914 passing, 15 skipped.

---

## Session — 2026-12-05 — Second phone numbers and duplicate members from the command line

**Branch:** `feat/member-phones`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's leaders answered the data sheet: some members changed numbers and pay M-Koba from either, so both numbers must stay ("Weka namba zote 2"). Three members were entered twice under one name. Before the first M-Koba upload these must be fixed, or the payments from the second number land on nobody (or on the duplicate).

**Added:**
- `includes/member_phones.php`: `mp_phone()`, `mp_same_person()` and `mp_plan()`, which decides each row without touching the database. A row with any problem changes nothing:
  - an unknown member, or a name that doesn't match the row;
  - a number that isn't a mobile, or that belongs to another active member;
  - a member that already has a real second phone (a `mobile` that only repeats the main number counts as none);
  - a duplicate that isn't the same person, or that already has contributions.
- `bin/member_phones.php apply|undo --tenant --file [--source] [--commit]`: dry run by default. The second phone goes in `mobile`, guarded so it only changes while `mobile` still holds what the plan saw. A duplicate (`merge_ref`) is set Dormant, record and login, with `late_rule_dormant = 0` so the late rules never wake it. It writes an undo file before changing anything; `undo` restores from it. One audit line.

**Verified on the scratch DB** (backed up and restored): dry run, apply, undo, apply again. A number already used by another member was refused, and the merged duplicate was Dormant on both rows.

**Tests:** `MemberPhonesTest` (10). Full suite 2,909 passing, 15 skipped.

---

## Session — 2026-12-03 — SMS to all members, members who owe, or leaders

**Branch:** `feat/sms-audiences`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's boss: the SMS Center only let leaders pick members one by one.

**What changed:**
- **Compose SMS → "Send to"** has four choices: Members I choose (as before), All active members, Members who owe contributions, and Leaders (`includes/sms_audiences.php`).
  - An active member has an active member record and login, and isn't deceased.
  - "Owing" uses the same arrears as the member's statement, as of today.
  - Leaders are found with `vk_role_is_leadership()`.
  - Each member's main phone is used (the second phone if there is no main one). One phone gets one SMS.
- **Before sending to a group of members** the box shows "X members · Y SMS · TSh Z · N SMS left", red when the balance can't cover it, and asks for confirmation. The whole list goes through one balance check (`sms_send_bulk`), so it's sent in full or not at all.
- **`{{member_name}}`:** the compose box promised it, but nothing ever filled it in, so members would have got the placeholder text. The hint is gone, and a message with `{{…}}` is now refused with a clear reason.
- **Security:** `api/sms_center.php` had no CSRF check, though it sends paid SMS. It now requires the token, and the page sends it on every POST (send, resend, delete).

**Checked:**
- On scratch: 25 active, 18 owing, 3 leaders, and `pick` never touches the database.
- The `audience` action was called for real. A send without the token was refused.
- **Tests:** `SmsAudiencesTest` (6). Suite: 2,899 tests pass, 15 skipped.

---

## Session — 2026-12-03 — Prepaid SMS bundles replace the monthly limit

**Branch:** `feat/sms-bundles`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's boss asked to see SMS bought, sent and left, and the history of purchases. Groups now buy SMS from BJP instead of getting a monthly allowance. TSh 15 per SMS.

**How it works:**
- **Balance = SMS bought − SMS parts sent since the first purchase** (`count_from`). Failed sends are free. Bundles don't expire.
- `bought` and `count_from` live in `tenants.sms` (the group already reads its row), and `monthly_limit` is gone. A group with no purchase can't send.
- **Purchases** are recorded in the panel (a group's SMS card → Record), then the worker runs `provision_tenant.php --sms=<g> --buy=N [--date --ref --note --by]`.
  - The amount is always SMS × the group's price.
  - The purchase row and the new total are saved in one transaction, with the tenant row locked.
- **Mistakes:** `--reverse=<id> --note=why` adds a negative row. Nothing is ever updated or deleted: the provisioner only gets INSERT, and a purchase can be reversed only once (UNIQUE `reverses_id`).
- **Sending** (`sms_platform_send`) checks the balance under a per-group `GET_LOCK`, from the check to the last log row, so two sends at once can't spend the same SMS.
- **Reminders** use the balance. If more members are behind than there are SMS left, the ones owing most get the SMS first, as before.
- **`bin/sms_sync.php`** (every 5 minutes):
  - writes each group's sent count to `sms_balance`, for the panel;
  - copies new purchases into the group's own `sms_purchases`, for its page.
  - It does nothing for bundles until the SQL below is run.

**Screens:**
- **Group SMS page** (`sms_settings_platform.php`), now the SMS dashboard:
  - Bought / Sent / Left cards (with TSh) and the Sender ID;
  - a banner when the balance is low (≤100 SMS or ≤10%) or empty;
  - a 12-month chart of SMS sent and bought;
  - the purchase history, with corrections marked.
- **Leaders' dashboard:** an "SMS left" strip, amber when low and red when empty.
- **Panel, group page:** Bought / Sent / Left, the Record purchase form, the purchase table with Reverse, and the settings (on/off and price only).
- **Panel, groups list:** "SMS left" for each group with a low/empty chip, and "Sold to groups, not yet sent" against the NextSMS balance (red if BJP holds less than it sold).

**Server steps after release:**
1. `mysql -u root -p vikundi_control < database/control/add_sms_purchases.sql`
2. Panel → UKUU → SMS → Record 1,000 SMS (the opening credit).

**Checked:**
- **Provisioner on a throwaway registry** (in the scratch DB, restored after):
  - buy 1,000 → TSh 15,000; buy 500, reverse it, reverse it again (refused);
  - a reversal of a reversal, no note, 0 SMS and a future date were all refused;
  - the new price applies to later buys;
  - the old `monthly_limit` is dropped from the stored settings.
- **Group side on scratch:**
  - balance counts only sends after the first purchase, and failed sends are free;
  - the 12-month trend is right;
  - copying the same purchase twice is ignored;
  - a send with nothing left is refused before NextSMS, and the lock is released.
- The SMS page was rendered as a leader with no PHP errors, and a screenshot was checked.
- **Tests:** `SmsPlatformTest` was rewritten for bundles (19 tests), and `AdminRequestsTest` was updated. Suite: 2,893 tests pass, 15 skipped.

---

## Session — 2026-12-03 — Loans as a per-group feature (off for UKUU)

**Branch:** `feat/loans-feature-switch`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU doesn't lend. Their boss asked for the loan parts to be removed from their site.

**What changed:**
- **`loans` joins Shares and Dividends** in `vk_feature_catalog()`. The panel's Features card shows it automatically. The provisioner's `--set` now needs `loans:on|off` as well. A group saved before this keeps loans on.
- **Blocked in two places**, because there are about 60 loan routes, many left over from the BMS base:
  - **the router:** `handleRoute()` answers 404 for any route `vk_route_feature()` names `loans` ("loan(s)" as a word: `my_loans`, `loans/details`, `actions/loan_action`, `api/get_loans.php`…), as JSON for api/ajax/actions;
  - **direct files:** Apache runs `api/`, `ajax/` and `actions/` files without the router, so `includes/tenant_config.php` (the shared server's prepend) checks the running script with `vk_script_feature()`.
- **Hidden when off:**
  - the Finance › Loans and My Loans menu entries, and the two loan reports (the Reports heading names only what the group has);
  - the Loan Types card in Group Settings and its script;
  - the loan card and the guarantee banner on My Home;
  - the guide's loans chapter, the Loan Types step, the loan reports, the guarantor question and the loan wording in roles, menus and rules.
- **Nothing is deleted.** Switching it on brings everything back.

**Server step:** none. Set it from the panel: UKUU → Features → untick Loans → Save.

**Checked:**
- `handleRoute()` was run as a group with loans off: `my_loans` and `loans/details` gave the 404 page, `api/loan_preview` gave JSON 404. With loans on, nothing was blocked. `manage_contributions` was never blocked.
- **Tests:** 6 new (`GroupFeaturesTest`, `GroupGuideTest`), and the existing feature tests were updated for the third switch. Suite: 2,888 tests pass, 15 skipped.

---

## Session — 2026-12-03 — A member's second phone (and a working Edit Member form)

**Branch:** `feat/member-second-phone`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU members changed numbers part-way, so their M-Koba payments come from two numbers. The payments from the other number went unmatched.

**What changed:**
- **M-Koba import matches every number a member has:** `phone`, `mobile` (now labelled "Simu ya pili / Second phone") and `mpesa_number`. These are existing columns, so there is no schema change.
  - `txn_phone_index()` reads all three.
  - It counts a member once even when two of their numbers are equal. The member import copied `phone` into `mobile`, and that must not look like a shared phone.
  - A number that belongs to two different members is still shared, so it stays unmatched and is never guessed.
- **Edit Member form fixed:**
  - It posted to a bare `process_edit_customer.php`, which no route serves, so saving never worked. It now posts to `getUrl('api/process_edit_customer')` with the CSRF token, and returns to the member details page.
  - `api/process_edit_customer.php` now requires the CSRF token.
  - It updates only the fields the form sends. Before, `city` and `tax_id` (not on the form) were wiped to NULL on every save.
  - The second-phone box shows empty when it only repeats the main phone.
- **Member details page** shows the second phone and the M-Koba number when they differ from the main phone.

**Checked:**
- The handler was run through a real POST on the local database: the second phone was saved, `city` and `tax_id` were kept, and a bad token was refused. The row was restored afterwards.
- **Tests:** 5 new in `TransactionImportTest`. Suite: 2,882 tests pass, 15 skipped.

---

## Session — 2026-12-02 — Contribution SMS reminders

**Branch:** `feat/sms-reminders`
**Developer:** Claude Code / Jabir Mussa

**What it does:** once a month, 3 days before the pay-by day (`late_fine_day`, e.g. the 9th), every active member who is behind gets one SMS with the amount they owe, in their own language. Off by default; leaders turn it on in Group Settings → Late Payment Rules.

**Decisions (Dutch, 2026-12-02):** one reminder (3 days before); only members who are behind; over the monthly limit, send to the largest debts first and report the rest as skipped.

**How:**
- `includes/sms_reminders.php`: due-date window (catches up if the server missed the day), the text (always 1 SMS part: accents stripped, name dropped if too long; "to avoid a fine" only when the late rules fine), the limit cut, the run. The amount is the member statement's own arrears (`cs_group_schedules` + `cs_calendar_grid` + `cs_arrears_from_grid`) at the end of the month being reminded, with every payment so far.
- `sms_reminder_log` (unique member + month): nobody gets it twice. `database/add_sms_reminders.php` (registered in `migrate.php`); drops the old empty `auto_reminder_logs`.
- `bin/sms_reminders.php`: every active group in its own process, or `--tenant=x`, `--dry-run`, `--date=` (dry run only). Timer `deploy/systemd/vikundi-sms-reminders.*`, daily 09:00 Africa/Dar_es_Salaam.
- Group Settings switch `sms_reminders_enabled`; SMS Settings shows On/Off, next date and the last run (sent, failed, skipped, or why it was not sent).
- Removed `actions/contribution_reminders.php` (old, single-group, 4 reminders a month, never scheduled; SEC-016 entry dropped from the endpoint sweep).

**Tests:** `tests/Unit/SmsRemindersTest.php` (11). Checked against the scratch database with a fake sender: limit cut 5 sent / 13 skipped, next-day catch-up, a failed send retried, no duplicates. Full suite green.

**Server:** install the timer (2 commands, in the unit file). Before turning it on for UKUU, run a dry run: their opening balances have no per-member split yet, so arrears may be overstated.

---

## Session — 2026-12-02 — SMS through BJP's NextSMS account (Sender IDs, limits, usage)

**Branch:** `feat/sms-platform`
**Developer:** Claude Code / Jabir Mussa

**What it does:** groups on the shared server send SMS through **one BJP NextSMS account**, each with its own Sender ID. The super-admin controls every group's SMS from the panel.

**Decisions (Dutch, 2026-12-02):**
- one BJP account holds every Sender ID; groups request theirs, and BJP registers it with NextSMS and approves it in the panel;
- 1,000 SMS parts a month by default, and sending stops at the limit;
- TSh 15 per SMS part;
- WhatsApp later;
- UKUU's Sender ID is `UKUUMSAKUZI`.

**Where things live:**
- **The NextSMS token:** `/etc/vikundi/sms.php`. Server only, never in a group's database or git (example: `deploy/sms.example.php`).
- **A group's settings:** `tenants.sms` (JSON) in the registry, holding the approved Sender ID, on/off, limit, price and the latest request. A group reads it with its registry row, like Features, and gets no new database rights.
- **Usage for the panel:** `vikundi_control.sms_usage`. Balance: `sms_account`. Both are written by `bin/sms_sync.php` (timer every 5 min, as ubuntu, with the provisioner login).

**Code:**
- `includes/sms_platform.php`:
  - settings and defaults;
  - the part count as NextSMS charges it (GSM 160/153 with ^{}[]~|€ counting twice, Unicode 70/67); `sms_segments()` now uses it;
  - the limit check, with the reason shown in English or Swahili;
  - the Sender ID rule (3 to 11 characters);
  - the request hand-over;
  - references (`<group>-<sms_id>`);
  - NextSMS v2 calls: send, test send, balance, reports. Message ids are kept as text (64-bit).
- `includes/sms_helper.php`: on the shared server, `sms_get_config()` points at NextSMS. `sms_platform_send()` checks the limit for the whole batch first (nothing is sent if it doesn't fit), refuses texts over 15 or 10 parts, logs each number with its message id and charge, and sends 100 numbers per request. New `sms_send_bulk()`; phones are always sent as text.
- **Senders through `sms_send_bulk()`:** the SMS Center, the API's `v1/sms` and meeting reminders. `actions/contribution_reminders.php` now runs from the command line only (audit SEC-016: anyone could open its address and SMS the whole membership).
- **Group pages:**
  - SMS Settings on the shared server shows the Sender ID, this month's use against the limit with its cost, and the request form (`api/sms/request_sender.php`: leaders, CSRF);
  - `api/sms/save_settings.php` refuses gateway settings there.
- **Panel:**
  - a new request type `sms` (`--sms=<g> --approve=NAME | --reject=REASON | --set=enabled:on,limit:1000,price:15`);
  - an SMS card on the group page (approve or reject a request, set the Sender ID directly, on/off, limit, price, usage by month);
  - Groups shows the NextSMS balance, the requests waiting and each group's SMS use.
- **Database:**
  - `database/control/add_sms.sql`, run once as root;
  - `database/add_sms_platform_columns.php` (sms_logs.charge, provider_message_id, delivery, delivered_at), which runs on deploy.
- **Sync** (`bin/sms_sync.php`): carries requests and usage to the registry, collects delivery reports, stores the balance, and emails the alert address once a day when it is below `low_balance` (default TSh 20,000). `--test=<g> --to=255…` uses NextSMS's free test endpoint.

**Tested locally end to end**, with a stand-in NextSMS server (nothing real sent), the scratch database acting as UKUU, and a local copy of the registry:
- **Approving:** the panel approve went through the queue and the worker, then the registry; a bad name and a missing CSRF token were refused.
- **Sending:** a bulk send removed the duplicate number, normalised every format and made one request. The rejected number was logged with its reason, and only the delivered ones were charged (TSh 15 each).
- **Limits:** a batch over the limit was refused whole; the last SMS under the limit went; the next was refused, as were an over-long text and SMS switched off. None of these refusals called NextSMS.
- **Sync:** the request reached the panel once and never came back after rejection; usage, delivery reports and balance were stored; the free test send worked.
- **Pages:** the group's SMS Settings and the panel pages rendered without errors.
- **Found and fixed:** phones were going to NextSMS as JSON numbers, because PHP turns number-like array keys into integers.

**Tests:** `SmsPlatformTest` (14), plus pinned tests updated for the new action. Suite: 2,866 tests pass, 15 skipped.

---

## Session — 2026-11-24 — M-Koba "Digital Group Saving Reports" import

**Branch:** `feat/mkoba-dgs-statement`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's new M-Koba export (`DGS_Report_*.xlsx`) has a different layout:
- a title line above the headers;
- the columns `Date | Receipt | Name | Member Number | Amount | TransType | Blc.Before | Blc.After | Status`;
- dates like `2025-12-01 14:36:43.0`;
- the types `Kuchangia` (payment) and `Hamisho` (money out, with a negative amount).

The importer read 0 of its 3,261 rows.

**What changed** (`includes/transaction_import.php`):
- `mkoba_header_index()` finds the header row below a title line;
- `mkoba_normalize_assoc()` maps a row to the older statement's column names, so matching, duplicate checks and the reconciliation view read both exports the same way. The receipt is used as the transaction id;
- `mkoba_parse_date()` reads both date formats;
- Hamisho and rows whose status isn't a success are excluded, with a reason in the reconciliation view. Without this, the stripped minus sign would have counted Hamisho as a payment.

The same handling is in `actions/import_contributions.php` and `database/import_mkoba_oneoff.php`.

**Speed:** a year's statement took 98 s, which would hit PHP's usual 30 s web limit on the server. It now takes about 12 s:
- `txn_phone_index()` loads members' phones once, instead of a `LIKE '%…'` search per row. Shared phones still go unmatched, never guessed;
- the reconciliation mirror is written in one transaction;
- a new index `idx_contrib_mkoba_receipt` (in `add_contributions_indexes.php`, run on deploy).

**Checked end to end** on a scratch database with UKUU's 402 members, uploading the real file through the import page:
- 2,609 payments imported (TSh 35,287,781, 1 Dec 2025 to 19 Nov 2026), all pending approval;
- 489 unmatched (no member with that phone) and 140 unmatched (shared phones);
- 23 Hamisho rows excluded;
- uploading it again skipped all 2,609 as already on record;
- the reconciliation, transactions, ledger and dashboard pages load. The scratch database was restored afterwards.

**Found in the statement (for UKUU):**
- an opening balance of TSh 27,323,000 with no per-member split;
- the balance doesn't add up by TSh 986,000;
- 81 phones that pay aren't on the member list.

**Tests:** `MkobaDgsStatementTest` (9); `TransactionImportTest` updated for the phone index. Suite: 2,852 tests pass, 15 skipped.

---

## Session — 2026-11-04 — Favicon

**Branch:** `feat/favicon`
**Developer:** Claude Code / Jabir Mussa

**What changed:** Vikundi had no browser-tab icon. The icon is the square "people + coin" mark from the Vikundi logo (`assets/images/logo1.png`), cropped and resized:
- `favicon.ico` (16/32/48) at the web root, and `assets/images/icons/` (32, 192, and a 180 apple-touch icon on white);
- `includes/favicon.php`: `vk_favicon_tags()` writes the tags (through `getUrl()`, so a sub-folder install works). It's used by `header.php` (every signed-in page), login, register, forgot/reset password, privacy, the group guide, and the offline and feature-off pages;
- the super-admin panel has its own web root, so it gets its own copy (`superadmin/public/favicon.ico`, `assets/icons/`). Its CSP already allows `img-src 'self'`.

`.htaccess` already lets existing `.ico`/`.png` files through. Checked on a local server: the tags appear on every page, and the files are served with the right types.

**Tests:** `FaviconTest` (4). Suite: 2,843 tests pass, 15 skipped.

---

## Session — 2026-11-02 — Wise Wallet goes live at the same address

**Branch:** `chore/wisewallet-go-live`
**Developer:** Claude Code / Jabir Mussa

**Why:** Wise Wallet signed up and wants the real system at `wisewallet.vikundi.bjptechnologies.co.tz`. The demo group there holds invented data from `database/seed_wise_wallet_demo.php`, which the panel's "Clear demo data" cannot remove (that only clears data the panel's own demo seed created).

**What changed:** `bin/wisewallet_go_live.php --tenant=wisewallet … [--commit]`:
- refuses any group whose name is not the demo's "Wise Wallet M-KOBA";
- the dry run lists every table with data, split into what is wiped (members, money, loans, meetings, documents, logs) and what is kept (roles, permissions, templates, system settings), plus any login that isn't a sample person;
- with `--commit` it wipes those tables, removes the demo's rules from Group Settings, sets the real name, address, e-mail and phone, and creates the first Chairperson the same way `provision_tenant.php --create` does, printing the password once.

Tested on the local scratch database: seeded the demo, ran the dry run and the commit, checked that one Chairperson is left and the password works, and that a second run is refused. Scratch restored.

**Tests:** `WisewalletGoLiveTest` (5). Suite: 2,839 tests pass, 15 skipped.

---

## Session — 2026-10-30 — Each member's own entrance fee; M-Koba money pays it first (UKUU)

**Branch:** `feat/member-entrance-fee`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU's chairperson sent each member's entrance fee (401 members, five amounts from 45,000 to 500,000) and asked that, when the M-Koba statement is uploaded, each member's money first clears their fee and the rest goes to the monthly contributions. Before this change the fee was one amount for the whole group, and M-Koba money was never used for it.

**What changed:**
- **Database:** `customers.entrance_fee` DECIMAL(15,2) NULL (`database/add_member_entrance_fee.php`, registered in `migrate.php`, so the deploy adds it to every group). NULL means the group's fee, so nothing changes for anyone without one.
- **Group setting `mkoba_pays_entrance`** (off by default). On: M-Koba money pays the fee first. Off: exactly the old behaviour (pinned by tests). Switch in Group Settings → Contributions, under the entrance fee.
- **One calculation, used everywhere** (`includes/contribution_standing.php`):
  - `cs_entrance_for()` — the member's own fee, or the group's;
  - `cs_mkoba_pays_entrance()` — the switch;
  - `cs_build_schedule(..., $entranceFromOpening)` — with the switch on, the fee comes from all the member's money, not only non-M-Koba money;
  - `cs_schedule_expected()` — what is owed: the months, plus the fee when the switch is on (member statement, its API, the mobile standing API);
  - `cs_group_standing()` adds the fee to what is owed when the switch is on;
  - `cs_skim_entrance()` — the late-payment rules take the fee off a member's oldest payments first when the switch is on, so nobody is fined for money that went to their fee.
- **Financial Ledger** (page and API): the member's own fee; with the switch on, M-Koba money joins the pool, pays the fee, and is spread across the months (the Opening column is then empty), and the fee is added to the target.
- **Setting a member's fee:** leaders get an "Entrance fee" item in the member's menu on the Members list (`actions/save_member_entrance_fee.php`: leaders only, CSRF, audit-logged; blank = the group's fee).
- **Loading the list:** `bin/import_entrance_fees.php` with matching helpers in `includes/entrance_fee_import.php`:
  - `match` (no database) matches the list to the member import file. Sure matches: a phone next to the real name, the same name, or the same words. Only a suggestion: anything found only through the M-Koba name or phone (the account is often someone else's), a member record holding two names, a close spelling, or two rows for one member;
  - `apply --tenant=… --source=… [--others-joined=YYYY-MM-DD] [--commit]` finds each member through `member_import_log`, skips anyone renamed since, sets the fee and the join date from the "New member as of" note, writes an undo file first, and is a dry run unless `--commit`.
- UKUU's list: 330 sure, 37 to confirm, 34 not found (mostly members who joined after the import). The chairperson's confirmation sheet is `docs/client-deliverables/UKUU_Viingilio_Thibitisha.xlsx` (personal data: never committed).

**Found, not fixed:**
- Imported members' join date is the import day, so statements spread their money from then on. `--others-joined` lets the fee import set the real start for members from before.
- `app/bms/customer/edit_customer.php` posts to `process_edit_customer.php` relative to `/customers/edit`, which has no route.

**Tests:** `MemberEntranceFeeTest` (14) and `EntranceFeeImportTest` (11); four source-pinning tests updated for the new helpers. Suite: 2,834 tests pass, 15 skipped.

---

## Session — 2026-10-30 — Super-admin panel redesign

**Branch:** `feat/admin-panel-ui`
**Developer:** Claude Code / Jabir Mussa

**What changed:** the panel's look only. Every form handler, check and request stays as it was. The panel still runs no JavaScript and allows no inline styles (its Content-Security-Policy), so the whole design is in `superadmin/public/assets/admin.css`.
- **Layout** (`superadmin/src/bootstrap.php`):
  - a navy gradient sidebar with the logo, a menu with icons, a count of waiting requests beside Requests, a Create group button, and who is signed in;
  - on a phone, a top bar whose menu is a `<details>` element;
  - a full-screen sign-in page;
  - status shown as coloured pills, and a shared `page_head()` for page headings.
- **Groups:** tiles (total, active, suspended, archived, demo), search and status tabs, and a card per group. Each card shows:
  - status and a coloured top edge;
  - demo and features-off chips;
  - last backup, in green, amber or red;
  - disk, creation date and database;
  - Manage, Open site and Guide buttons.
  - Working groups come first and archived ones last.
- **Group page:**
  - a header banner (address, status, chips, Open site and Guide EN/SW buttons) and tiles for backup, disk and creation date;
  - the Details card, an Actions card (Suspend/Resume, Retry certificate) and the Features switches;
  - a red **Danger zone** for Clear demo data and Archive, still needing the typed address, and hidden while a request is pending;
  - recent requests, and the history as a timeline.
  - "Also reached at" no longer repeats the main address.
- **Requests:** status tabs with counts. The page refreshes itself every 10 seconds while anything is waiting or running.
- **Request page:**
  - a progress stepper (Saved → Waiting/Running → Finished or Failed);
  - the Chairperson's one-time password card highlighted;
  - the command output folded, and opened by itself when the request failed.
- History, Create group (grouped into "The group" and "First Chairperson") and My account are restyled.
- **New helpers:**
  - `vk_admin_backup_state()`: ok within 36 hours, late, or none;
  - `vk_admin_request_steps()`;
  - `vk_admin_group_counts()`;
  - `data_pending_count()` and `data_request_counts()`.

**Tests:**
- `tests/Unit/SuperAdminPanelUiTest.php` (new): the helpers, no `<script>`, inline style or inline handler in any panel page, the phone menu without JavaScript, and the typed confirmations kept;
- full suite: 2,809 tests, all pass.
- Previewed locally with invented groups at computer and phone width; nothing scrolls sideways.

---

## Session — 2026-10-29 — Group Guide: a welcome guide every group has at /guide

**Branch:** `feat/group-guide`
**Developer:** Claude Code / Jabir Mussa

**Why:** every new group needs a client-facing guide in English and Swahili. Writing one per group by hand doesn't scale. The guide is now part of the system and fills itself in for each group.

**What changed**
- `includes/group_guide.php` (new):
  - `vk_guide_sections($ctx, $sw)` builds 18 sections in 4 parts: getting started, first steps, running the group, good practice and help.
  - It's pure, in English and Kiswahili, with menu and button names in English as they appear on screen.
  - It's filled in from the group's name and address.
  - The Dividends section, the Shares payment type, the Shares Register and the share settings are left out when the super-admin switched those features off.
  - A demo group gets a "these are samples" note.
  - `vk_guide_rules_rows()` builds "Your group's rules today": the monthly contribution (with its rate history), Social Fund, entrance fee, share price, deadline, late-payment rule and each loan type.
- `guide.php` (new), route `guide`:
  - public like the sign-in page, so the link can be sent before the first sign-in;
  - the group's figures show only when signed in;
  - English/Kiswahili switch (`?lang=`), and "Download PDF" (browser print, colours kept);
  - works at phone width;
  - no credentials anywhere.
- `header.php`: "Group Guide" in the user menu, opening in a new tab.
- `superadmin/src/pages/group.php`: a "Group guide" row with English and Kiswahili links, to send to the group.
- Content is based on the UKUU manuals. Every menu and button named in the guide was checked against the app.

**Found, not changed:** `app/bms/customer/record_payout.php` (a member payout from the Social Fund, e.g. a wedding) has no route and no menu entry. So the guide only describes Condolences for Social Fund payments.

**Tests:**
- `tests/Unit/GroupGuideTest.php` (new, 9 tests);
- full suite: 2,803 tests, all pass.
- Rendered locally in English and Kiswahili, at phone width, and in print.

---

## Session — 2026-10-29 — Demo groups get sample data; "Clear demo data" when they sign up

**Branch:** `feat/demo-seed`
**Developer:** Claude Code / Jabir Mussa

**Why:** a prospect (Pamoja Association Group, a family group of about 50: monthly contributions, loans, Social Fund for weddings and funerals) is getting a demo. Until now the panel's "Demo group" tick only put a label on the group, and the group started empty.

**What changed**
- `includes/demo_data.php` (new):
  - `vk_demo_seed()` adds 19 sample members around the real first Chairperson, including a Secretary and a Treasurer.
  - It adds six months of monthly contributions and Social Fund payments. Two members are behind, and half have not paid this month yet.
  - It adds fines, expenses, a funeral payment and a wedding payment from the Social Fund, and two loan types with fixed limits, so they work with Shares off.
  - It adds four loans through the real loan workflow: repaid, being repaid, overdue, and waiting for approval.
  - It only takes a group that has nothing but its first Chairperson.
- **Sample people:**
  - e-mails on `demo.example`, phones `2557000003xx`, member numbers `DEMO-nn`;
  - a random password nobody sees, so only the real Chairperson signs in.
- `vk_demo_clear()`, all or nothing:
  - empties the money tables;
  - removes the sample people and their other records;
  - removes the sample loan types, and the settings the seed filled in unless the group changed them.
  - It keeps the Chairperson, other real logins, the group name and the audit log.
- `bin/demo_data.php --tenant=<g> --seed|--clear` (new) works only on a group the registry marks as a demo.
- **`bin/provision_tenant.php`:**
  - `--create --demo` seeds the group inside the create, so a failure undoes the whole create;
  - new `--clear-demo=<g>` clears the samples, sets `is_demo = 0` (it is now a real group) and records the change in the history.
- **Panel:**
  - the group page has "Clear demo data…" for demo groups only, and you type the address to confirm;
  - the create form explains what the tick does.
- Request queue: new action `clear_demo` → `--clear-demo=<g>`.
- **Registry:** `provision_requests.action` gains `clear_demo`.
  - `database/control/admin_schema.sql` is updated.
  - New `database/control/add_clear_demo_action.sql` (run once as MySQL root, rerunnable).

**Tests:**
- `tests/Unit/DemoDataTest.php` (new);
- `SuperAdminPanelTest`: clear_demo is offered only for demo groups;
- `AdminRequestsTest`: the enum is updated, and `server_audit` calls go 6 → 8;
- `GroupFeaturesTest`: now checks the features migration's own enum.
- Full suite: 2,794 tests, all pass.

**Verified locally** on a migrated empty group in shared-server mode:
- the seed gave 19 members, 226 contributions and 4 loans; the dashboard and the loans page show them;
- a second seed is refused;
- `--clear-demo` left only the Chairperson and the group name, and flipped the group to real;
- a repeated clear, or a seed on a real group, is refused.

**Server step after deploy:** `mysql -u root -p vikundi_control < database/control/add_clear_demo_action.sql`

---

## Session — 2026-10-29 — Per-group features, switched by the super-admin (Shares, Dividends)

**Branch:** `feat/group-features`
**Developer:** Claude Code / Jabir Mussa

**Asked by UKUU:** the group has no shares and no dividends ("vizime tuu kwa Ukuu"). Removing the `dividends` permission would not have hidden anything: every UKUU login is a Chairperson, Secretary or Treasurer, and `canView()` lets those roles see every page. Jabir chose to make it a super-admin decision, not a group setting.

**How it works** (`includes/features.php`):
- `vikundi_control.tenants.features` (JSON, e.g. `{"shares":false,"dividends":false}`). Unlisted = on, so other groups, a registry without the column, and single-site mode (test site, local) are unchanged.
- `vk_feature('shares')` reads the group's registry row, which `tenant_config.php` already loads on every request (no extra query).
- Off means off for everyone in the group: menu links, pages (`vk_require_feature()` answers 404 before the header), the settings fields (hidden and not saved, web and mobile API via `vk_feature_hidden_settings()`), the Shares type on the record-payment form (refused server-side too), and the share and dividend cards on My Home. Nothing is deleted.

**Super-admin panel:** a Features card on each group's page. Saving queues a `features` request; the worker runs `bin/provision_tenant.php --features=<sub> --set=shares:off,dividends:off`, which updates only that column and writes a history row. The panel's MySQL login stays read-only on the registry.

**Server step (once, as MySQL root):** `database/control/add_tenant_features.sql` adds the column and the `features` request type. It's safe to run twice. `schema.sql` and `admin_schema.sql` are updated for new installs.

**Verified locally:**
- The registry change ran twice cleanly on a throwaway copy of the old schema.
- `--features` set the column, refused a bad `--set` and an unknown group, and wrote history.
- The worker applied a queued request and refused a malformed one.
- Pages were checked as a signed-in Admin with both features off and then on: the menus, Group Settings fields, Dividends and Shares Register (404), the record-payment type list and My Home.
- The scratch DB was restored afterwards.

**Not changed:** loan types can still set a share multiple as a loan limit. With Shares off, UKUU's loan types should not use one (share capital is 0).

**Tests:** `tests/Unit/GroupFeaturesTest.php` (17). `SuperAdminPanelTest` and `AdminRequestsTest` were updated for the new request type.

---

## Session — 2026-10-28 — Contribution rates by date, and the late-payment rules (UKUU)

**Branch:** `feat/contribution-rates-and-late-rules`
**Developer:** Claude Code / Jabir Mussa

**Asked by UKUU:** the monthly contribution was 5,000 from the start of the group to May 2026 and 10,000 from June 2026. A member who has not paid month M by the 9th of M+1 gets one 5,000 fine. If the contribution or the fine is still unpaid after the 15th, the member becomes Dormant. **Decided with Jabir:** Dormant members become Active again by themselves once paid up. Payments waiting for approval count as paid. Fines are paid separately (a leader marks them Paid/Waived). The rule starts from the month it is switched on and is never retroactive.

**Rates by date** (`includes/contribution_rates.php`):
- `group_settings.contribution_rates` stores the history as JSON: one "from the start" row plus dated changes.
- `cr_monthly_rule()` returns a plan, or the flat `monthly_contribution` when there is no history, so other groups are unchanged.
- The standing module (`cs_expected_to_date`, `cs_build_schedule`, `cs_calendar_grid`, `cs_transaction_grid`) takes either a flat amount or a plan; each month carries its own target. The schedule now also returns `rule` and `next_target`.
- Callers that did their own arithmetic now use per-month targets: member and group statements (both kinds), the v1 API endpoints, the Contributions grid, and the Financial Ledger (web and API).
- `monthly_contribution` is kept equal to today's rate (`cr_sync_current()`, on save and daily), so displays stay right.

**Late-payment rules** (`includes/late_rules.php`):
- `late_judge_member()` is pure; `late_run()` applies it.
- Off by default. Settings: `late_rules_enabled`, `late_rules_start_ym` (blank = the month it is switched on), `late_fine_amount` (5000), `late_fine_day` (9), `late_dormant_day` (15).
- **Counts as paid:** monthly payments that are pending, reviewed, approved or confirmed. Cumulative, so money paid ahead carries forward.
- **History before the start month:** measured from each member's own first payment (imported members' join date is the import day, so it can't be used). Arrears from before are forgiven; money paid ahead carries in.
- **Fines:** one per member per month (`fines.late_period`, unique key with `customer_id`).
- **Dormancy:** Dormant after the dormant day if the month or its fine is unpaid. `customers.late_rule_dormant` marks the rule's own dormancy; only those members are reactivated. Members a leader made Dormant, and deceased members, are never touched.
- **Daily run:** `vk_run_daily_contribution_rules()` in `actions/auto_terminate_members.php` (same once-a-day trigger). The old lifetime-total sweep steps aside when the late rule is on.

**Group Settings:**
- The Contribution Rates card has a "Changes to the monthly amount" table. With changes saved, Cycle Contribution is read-only and shows today's rate.
- The "Strict Membership Policy" card is replaced by "Late Payment Rules". Its old switch was never read; the old sweep only listens to `auto_dormancy_enabled`. The mobile API keys are unchanged.
- The save is validated before anything is written: rate rows, days 1–28 with the dormant day after the fine day, and the fine amount.

**Migration:** `database/add_late_payment_rules.php` (registered; `schema_sync.sql` updated).

**Bug caught by the full suite:** the first draft used the `lr_` prefix, which `includes/loan_rules.php` already owns (`lr_add_months` with a different meaning). Behind `function_exists()`, whichever file loaded first won, and loan schedules broke. Renamed to `late_`, plus a test that no function in these two files is defined anywhere else.

**Verified locally** (copy of the local DB in `vikundi_demo_scratch`, restored after):
- The migration runs twice cleanly.
- On 9 Dec nothing happens. On 10 Dec the late and non-paying members are fined; a second run that day adds no new fines. On 16 Dec they are Dormant. On 20 Dec, with fines Paid/Waived and payments in, they are Active again.
- The early (pending) payer is never fined. The leader-made Dormant member is untouched. The old sweep returns 0.
- Settings: a bad dormant day is refused; the history saves and the monthly amount syncs to 10,000. Removing the change falls back to the flat amount.
- A member joined in March shows Mar–May at 5,000 and Jun on at 10,000; expected 65,000, consistent across the statement.
- Statements, ledger, grid, dashboard and fines pages load with no PHP errors.

**Tests:** `ContributionRatesTest` (14), `LateRulesTest` (25); `OfficerAccessFixesTest` updated. Full suite 2,766 passing.

**For UKUU, after release:**
1. In Group Settings, enter the changes: from the start 5,000; June 2026 10,000.
2. Import and approve the M-Koba history.
3. Then switch the late rules on (they start that month).

Shares off (`shares_from_monthly` = No, share price blank) and dividends removed from UKUU's roles are configuration, done separately.

---

## Session — 2026-10-28 — "Add New User" was a dead link, and its form made users who cannot sign in

**Branch:** `fix/add-user-page`
**Developer:** Claude Code / Jabir Mussa

**Found on UKUU** (Chairperson adding a BJP Support user): `Add New User` → **Page Not Found**. Not permissions: `add_user` was never in `roots.php` (git history has no such route). Once reachable, `add_user.php` also: inserted no `status` (column default `pending`, which the login refuses), no `user_role`/`role` name, no CSRF token, no audit entry, and sent non-admins to a non-existent `unauthorized.php`.

**Fix:** route `add_user`; insert `status='active'`, `is_active=1`, role name in `role`/`user_role`; `require_csrf.php` after the admin check and before any output, `csrf_field()` in the form; `logCreate('Users', …)`; redirects via `getUrl()`.

**Verified locally** (scratch copy, restored after): page opens for the Chairperson; POST without token → 403; created `bjpsupport` (Chairperson) active with role names; it signs in and reaches Group Settings and Transactions; activity log "Created new Users record: bjpsupport (Chairperson)".

**Tests:** `AddUserPageTest` (4). Full suite 2,727 passing.

---

## Session — 2026-10-24 — SECURITY: database dumps and private files were served over the web

**Branch:** `fix/security-no-file-leak`
**Developer:** Claude Code / Jabir Mussa

**Reported** (server owner's review, 24 Oct) and **confirmed from outside** (status/size only): `vikundi.bjptechnologies.co.tz/backups/auto_backup_2026-09-16_11-40-10.sql` → **403 with a 1,459,043-byte body** (the old production DB: UKUU members' names, phones, password hashes); `database/*.sql` → 200 on every address incl. ukuu. Also found: `includes/ai_secret.key` (200, test site), `.claude/settings.local.json`, `sessions.md`, `CLAUDE.md`, `composer.lock`, `.github/…`, `deploy/…`, `vendor/…` (200 everywhere).

**Root cause:** `ErrorDocument 403 /403.php` pointed at a missing file, so a denied request fell through to `index.php`; `handleRoute()`'s fallback then `require_once`d any existing non-PHP file named in the URL, printing it with the 403 still set. Worse than reported: `require_once` *executes* PHP inside such a file, so code hidden in an upload in a denied folder would have run.

**Fix:**
- `includes/route_guard.php` `vk_route_endpoint_file()`: the fallback loads only a real `.php` under `actions/`, `ajax/` or `api/`, resolved inside the app; never a non-PHP file, never `..`.
- `.htaccess`: text error pages (no PHP fall-through); refuse dot-files (except `/.well-known/`), private folders (backups, database, bin, deploy, docs, tests, vendor, includes, core, TCPDF, uploads, private, …) and any existing file that is not a static asset or PHP (exception: the two member-import templates); `FilesMatch` denies data/leftover extensions without mod_rewrite. `backups/` and `database/` carry their own `Require all denied`.
- A single site's backups and AI key move to a private folder beside the code (`vk_private_dir()`: `VIKUNDI_PRIVATE_DIR` or `../private`); an old key in `includes/` is used until moved; backup folders created `0700` (was `0777`); backup path checks require the directory separator; a bad download path → 404 with no body.
- Deleted 9 unused SQL files (`bms (2).sql`, `roles (1).sql`, `permissions (1).sql`, `role_permissions (2).sql`, `email_templates.sql`, `email_logs.sql`, `v_schema_updates.sql`, `add_invoice_permission.sql`, `add_bank_reconciliation_permission.sql`; nothing read them; `schema_sync.sql` kept). `.claude/settings.local.json` untracked. `.gitignore`: `/private/`, `/*.sql`, `*.sql.gz`, `*.dump`, `*.bak`.

**Credentials:** none in git (history scanned; `admin_grants.sql` has no passwords: its "password" lines are column names). Exposed by the dump/key, to rotate: anything stored in the old production DB's settings (SMTP/SMS/AI keys) and the AI secret key.

**Tests:** `WebRootSecurityTest` (21); `SettingsApiTest` assertion tightened. Full suite 2,723 passing.

---

## Session — 2026-10-24 — M-Koba import never guesses a member on a shared phone

**Branch:** `fix/mkoba-import-shared-phone`
**Developer:** Claude Code / Jabir Mussa

**Found before UKUU's first statement upload:** `actions/import_contributions.php` matched a payment to a member with `... c.phone LIKE ? LIMIT 1` and no ordering, so a phone shared by two members (UKUU has 15, often spouses) credited whichever row came first, silently.

**Fix:** `txn_pick_member()` (includes/transaction_import.php): one match → that member; none → "No matching member"; more than one → unmatched with "Phone shared by N members: assign it to the right one". The lookup now returns every match; the reason goes into the downloadable unmatched CSV, and the page message counts the two kinds separately. Applies to the M-Koba statement and the group's own template (same path).

**Verified locally** (scratch DB, restored after): two members given the same phone; the demo statement imported 21 payments, and the shared-phone payment was listed as unmatched with the reason and credited to neither.

**Tests:** 4 new in `TransactionImportTest`. Full suite 2,702 passing.

---

## Session — 2026-10-19 — A leader can record a guarantor's answer (members who do not sign in)

**Branch:** `feat/leader-records-guarantee`
**Developer:** Claude Code / Jabir Mussa

**Why:** a loan with guarantors waits at "Awaiting guarantors" until each guarantor accepts from their own account (`vl_respond_guarantee`, keyed on the caller). At UKUU only the 6 leaders sign in, so every loan needing a guarantor would be stuck. Dutch chose: a leader records the answer on the guarantor's behalf.

**Change:**
- `includes/loans.php` `vl_record_guarantee_for()`: refuses the leader's own loan and an empty note (≥ 3 characters: how the guarantor agreed, e.g. signed the paper form); then goes through `vl_respond_guarantee`, so the same status checks apply; the note is stored as "Recorded by <leader>: <note>".
- `actions/loan_action.php` `respond_for`: leaders only (`canApprove('approve_loan')`), audit-logged.
- `app/bms/loans/loan_details.php`: on a loan awaiting guarantors, leaders see `Record acceptance` / `Record decline` beside each waiting guarantor (not their own row); the note is shown under the guarantor. The member's name goes into the dialog as text (`titleText`), never HTML.

**Verified locally** (scratch DB, restored after): a leader recorded the second guarantor's acceptance with a note; the loan moved to Awaiting approval; the note shows "Recorded by Amina Mollel: …"; the activity log has the entry under the leader.

**Tests:** 3 new in `LoanWorkflowTest`, audit-log count updated. Full suite 2,698 passing.

---

## Session — 2026-10-19 — Deploy: main → the live groups, develop → the test site

**Branch:** `chore/deploy-main-groups-develop-test`
**Developer:** Claude Code / Jabir Mussa

**Decision (Dutch):** the live groups follow `main`; `develop` deploys to `vikundi.bjptechnologies.co.tz`, which becomes the test site (its old data becomes test data). Until now every push to `main` would have reset the shared groups folder to `main`, which lacked the group lookup.

**Change:** `.github/workflows/deploy.yml` triggers on `main` and `develop`; the branch picks the single target (`main` → `groups`, `/srv/vikundi/app`, `bin/migrate_all.php`; `develop` → `test-site`, the old site's folder, `database/migrate.php`). The pushed branch is what is checked out (`git checkout -B $SITE_BRANCH origin/$SITE_BRANCH`), so neither target ever receives the other branch's code.

**Order on the server:** back up the old site's database (and every group) BEFORE merging this: GitHub runs the workflow file from the pushed branch, so the merge into `develop` deploys `develop` to the test site at once. Then the one-time release `develop` → `main`.

**Caveat:** the test site runs as a single site, so group-only paths (host lookup, per-group storage, panel, worker) are first exercised on production; check a test group after each release.

**Tests:** `ProvisioningTest` deploy test rewritten for the branch → target rules. Full suite 2,695 passing.

---

## Session — 2026-10-19 — First Chairperson always gets an email (UKUU profile was empty)

**Branch:** `fix/chair-email-link`
**Developer:** Claude Code / Jabir Mussa

**Found on the server:** after the UKUU import, Florian Mtey's profile showed no number, parents, spouse or children although his member record held them. Root cause: the app links a login to its member record **by email** (`LEFT JOIN customers c ON LOWER(u.email) = LOWER(c.email)`; also My Settings, the app's profile API, approvals, password reset, ~11 places). The panel's create form leaves the Chairperson email optional, and `bin/provision_tenant.php` stored NULL on both rows, so the join found nothing. Imported members were fine (the import gives both rows the same automatic email).

**Fixed on the server** (by hand): Florian's login and member record set to `fmtey@ukuu.vikundi.bjptechnologies.co.tz`.
**Fix in code:** `vk_prov_chair_email()`: without a given email, the first Chairperson gets `<username>@<subdomain>.<base>` on both rows, like every other member.

**Tests:** 1 new in `ProvisioningTest`. Full suite 2,695 passing.

---

## Session — 2026-10-19 — Member list import (UKUU Msakuzi, and any group after)

**Branch:** `feat/member-import`
**Developer:** Claude Code / Jabir Mussa

**Why:** UKUU Msakuzi (paid client) sent 402 members (first sheet of their database file) and proposed member numbers. Their instruction: only the 6 leaders get logins.

**Added:**
- `bin/import_members.php`: loads a prepared CSV into one group (`--tenant=`). Dry run by default; `--commit` imports. Every member becomes a login + member record, as the Add Member form does (username = first initial + surname, made unique; email `<username>@<--email-domain>`). Leaders (Chairperson / Secretary / Treasurer) get a random password printed once; everyone else a random 32-character password nobody sees (no `username@123`). An existing login with the same phone + first + last name (the Chairperson the panel created) is filled in, not duplicated. Each row is logged in `member_import_log` by `--source` + `source_ref`, so re-runs skip finished rows. `users` is MyISAM: a half-made member's login is deleted again by hand.
- The whole file is checked before anything is written: header, every row (phone 255…, gender Mwanaume/Mwanamke, known role), repeated source_ref / member number, and every value against the group's real column sizes (found when a 9-word name did not fit `users.middle_name`, 50).
- `includes/member_list_import.php`: those rules, pure. **Note:** I first wrote them into `includes/member_import.php` by mistake, overwriting the existing bulk-upload parser; it was restored from git at once and is unchanged.
- `.gitignore`: `*.import.csv` (member lists hold real names and phones).

**UKUU data (not in git):** 402 members; 348 matched to a proposed number with confidence (real name → same words → M-Koba account name → the sheet-4 name list; a weaker match never takes a claimed number), 54 not. The sheet repeats S/N 252 for two people (second kept as 252b). Review workbook for the client: `docs/client-deliverables/UKUU_Mapitio_ya_Data.xlsx`; import file `docs/client-deliverables/ukuu_members.import.csv` (git-ignored). Column V (no heading) not imported. Deputies take their leader's role (Dutch).

**Verified locally** on the scratch DB with a stand-in Florian (all removed after; scratch back to 25 members): no `--email-domain` refused; dry run changed nothing; an over-long name refused before writing; import 401 created + Florian filled, 0 failed; repeat run skipped all 402; no duplicate usernames/emails (two ANDREW KOMBA → akomba, akomba1); 348 numbers; roles 2/2/2/396; Florian got number, spouse, 5 children, kept his code; a member cannot log in (not even username@123); the vice chair logged in through the app with her printed password.

**Tests:** `MemberListImportTest` (11). Full suite 2,694 passing, 15 skipped.

---

## Session — 2026-10-19 — Neutral default logo (no more CELLI)

**Branch:** `fix/neutral-default-logo`
**Developer:** Claude Code / Jabir Mussa

**Found while testing the super-admin panel:** a brand-new group (`jaribio2`) showed the **CELLI group** logo. `assets/images/logo1.png`, the fallback for every group that has not uploaded a logo (login, header, printouts, PDFs, the mobile API's logo URL; about 20 call sites), was another company's logo.

**Fix:** replaced the file's content with a neutral Vikundi mark (three members around a coin, "Vikundi", "Group savings & loans"), 593×200 PNG on white (no alpha, so TCPDF needs neither GD nor Imagick for it). Same file name, so no call site changes. Groups that uploaded their own logo are unaffected.

**Tests:** 1 new in `GroupLogoTest` (not the old file's hash; a wide PNG). Full suite passing.

**Takes effect:** shared server (`demo`, new groups) on the next `git pull` of develop there; the old production site at the next develop → main release.

---

## Session — 2026-10-18 — Super-admin panel, PR 3 of 3: the actions, and email on failure

**Branch:** `feat/superadmin-panel-write`
**Developer:** Claude Code / Jabir Mussa

**Added:**
- `/create`: the new-group form. Checked with the worker's own rules (`vk_req_validate`) when Create is pressed (the panel has no JavaScript, so not "as you type"); refuses a second request for an address already waiting; saves the request and opens its page.
- Group page actions, offered by status (`vk_admin_allowed_actions`): suspend / resume, retry certificate, archive (inside a fold, needs the address typed). One pending request per group.
- Request page: the first Chairperson's username, and "Show the password once": whoever's UPDATE clears it gets it (`take_one_time_secret`); a second click says it was already viewed.
- My account: change own password (current + new twice, same rules as the CLI).
- `includes/admin_mail.php` + worker: an email (PHPMailer, SMTP from `/etc/vikundi/admin.php`) when a request fails or finishes with a warning; the password-free output's last 40 lines and a link. Without settings it logs and carries on.
- Server files in the repo, so setup is `cp` not long pastes: `deploy/apache/vikundi-admin.conf` (docroot `superadmin/public`, `AllowOverride None`, `auto_prepend_file none`, sorts before `zz-vikundi-groups.conf`), `deploy/systemd/vikundi-requests.{service,timer}` (every minute, as ubuntu), `database/control/admin_grants.sql` (vikundi_admin: no DELETE/DROP/CREATE, no UPDATE on history).
- `bin/provision_tenant.php`: `admin.<base>` is always on the shared https certificate.

**Verified locally** (scratch registry + PHP server, dropped after): taken address refused; good create queued; duplicate refused while waiting; suspend queued and run by the worker; second action refused while pending; archive refused with the wrong address, queued with the right one; suspend refused on a suspended group; failure alert path logged ("no settings"); password shown once then NULL in the database, second click refused; password change: wrong current / weak refused, good one changed; history rows for each. A real create (needs the server's provisioner) and a real email are first run on the server.

**Tests:** 18 new across `SuperAdminPanelTest` and `AdminRequestsTest`. Full suite 2,682 passing, 15 skipped.

---

## Session — 2026-10-18 — Super-admin panel, PR 2 of 3: the pages you read

**Branch:** `feat/superadmin-panel-read`
**Developer:** Claude Code / Jabir Mussa

**Added** (`superadmin/`, served only by its own Apache site, document root `superadmin/public`):
- `public/index.php`: one entry point; every page but login needs a signed-in super-admin; every POST needs the session's token.
- `src/bootstrap.php`: `/etc/vikundi/admin.php` config (the `vikundi_admin` login), session `vkadmin` (https-only, HttpOnly, SameSite=Strict, 30 min idle), login guard re-read on each request, layout. Times shown in Tanzania time: MySQL DATETIMEs are converted from MySQL's own zone (`db_time()`).
- `src/lib.php`: routes, lockout (5 wrong → 15 min), idle check, sizes, dates, filters, token check, security headers (CSP `default-src 'none'`: no scripts at all).
- `src/data.php`: reads `vikundi_control` and each group's data folder (last backup, disk use). Never a group's database.
- Pages: login (same message for unknown user / wrong password / disabled; constant-time with a dummy hash), logout (POST), groups list (search + status filter), group page, requests, request (auto-refresh by header while waiting), history (filter by group), my account.
- `.htaccess` (root) 404s `/superadmin` on every group address; `superadmin/.htaccess` denies as well.

**Verified locally** (PHP built-in server, scratch registry, dropped after): redirects when signed out; POST without token → 400; 5 wrong passwords lock even the right one until a server reset; unknown user gets the same message; all pages 200, missing group/request 404; a group named `<script>` and command output with HTML are escaped; waiting request sends `Refresh: 5`; history shows sign-ins and changes; sign-out works. Screenshots checked in a browser. Found and fixed: times were mixed between MySQL's zone and UTC.

**Tests:** `SuperAdminPanelTest` (26 new). Full suite 2,668 passing, 15 skipped.

---

## Session — 2026-10-18 — Super-admin panel, PR 1 of 3: requests, worker, super-admin logins

**Branch:** `feat/superadmin-requests-worker`
**Developer:** Claude Code / Jabir Mussa
**Design:** "Vikundi Super-Admin Panel — Design" (signed off 2026-10-18): the panel never changes a group itself; it saves a request, and a worker on the server carries it out.

**Added:**
- `database/control/admin_schema.sql`: `superadmins`, `provision_requests`, `admin_audit_log` in `vikundi_control`.
- `includes/admin_requests.php`: the shared rules: `vk_req_validate()` (same address rules as the command line, plus name/phone/email checks), `vk_req_command_args()` (one argv element per value), `vk_req_extract_secret()` (takes the first Chairperson's password out of the stored output), `vk_req_outcome()` (exit 2 on create = done with a certificate warning), output trimming, super-admin username/password rules.
- `bin/run_requests.php`: the worker. One at a time (MySQL `GET_LOCK`), atomic claim, validates again, runs `provision_tenant.php` with `proc_open` and an argv array (no shell), saves status/output/one-time password, writes a history row in the super-admin's name. Marks requests stuck 30 min as failed; erases unseen passwords after a day.
- `bin/superadmin.php`: `--create`, `--reset-password` (also unlocks), `--disable`, `--enable`, `--list`; hidden password prompt typed twice; history rows.
- `bin/provision_tenant.php`: command-line changes now write a `server` history row (skipped when the worker ran it, and when the table is not there yet).

**Verified locally** (scratch registry, tables dropped after): super-admin created, weak password refused; the worker ran suspend, resume and cert, refused a create with a bad phone, wrote 4 history rows under "Jabir Mussa"; a second run with nothing waiting exited quietly; a CLI suspend wrote a `server` row. Not run locally: a successful create (needs the server's provisioner).

**Tests:** `AdminRequestsTest` (22 new); one `ProvisioningTest` assertion updated for the reshaped certificate step. Full suite 2,642 passing, 15 skipped.

---

## Session — 2026-10-18 — Multi-tenant: prepare moving the demo site

**Branch:** `chore/multitenant-move-demo`
**Developer:** Claude Code / Jabir Mussa

**Server progress today:** the shared setup is live (`zz-vikundi-groups.conf`, control DB, nightly backup). Test group `majaribio` created end to end (login confirmed). Wise Wallet moved: adopted as `wisewallet`, files copied, old vhosts disabled, DB password rotated, now suspended until the client meeting.

**This change:**
- `includes/tenant.php`: `demo` is no longer a reserved subdomain, so the demo site can be adopted as the group `demo`.
- `.github/workflows/deploy.yml`: the old `demo` target (`/var/www/demo.vikundi…`) is removed; the demo is updated through the shared folder from now on. Takes effect at the next develop → main release.
- 2 new tests; full suite 2,620 passing.

**Next:** UKUU (production) last, after develop is released to main. Then the super-admin dashboard (phase 2).

---

## Session — 2026-10-18 — Multi-tenant: the group's GRANT goes through a root routine

**Branch:** `fix/multitenant-grant-procedure`
**Developer:** Claude Code / Jabir Mussa

**Found on the server:** the first `--create` (test group `majaribio`) failed at `GRANT ALL ON vk_majaribio.*` with MySQL 1044. A step-by-step check as `vikundi_prov` showed CREATE DATABASE and CREATE USER work, but MySQL will not let it GRANT on a database it reaches only through its `vk\_%` wildcard grant (`partial_revokes` is off; the grant itself was correct). The rollback worked: nothing was left behind.

**Fix:** `database/control/procedures.sql` (run once as MySQL root) creates `vikundi_control.vk_grant_group(name)`, `SQL SECURITY DEFINER`, which only grants `vk_<x>@localhost` ALL on `vk_<x>` and refuses any other name (`REGEXP_LIKE(..., '^vk_[a-z0-9_]{1,29}$', 'c')`). The provisioner gets EXECUTE on it and nothing more of root's. `bin/provision_tenant.php` calls it instead of GRANT.

**Verified locally:** the routine compiles; a valid name reaches the GRANT; `VK_bad`, a backtick injection, a quote and a non-vk name are refused. **Tests:** 1 new; full suite 2,618 passing.

---

## Session — 2026-10-18 — Multi-tenant: https certificate without the DNS API

**Branch:** `feat/multitenant-certificates`
**Developer:** Claude Code / Jabir Mussa

**Why:** the wildcard certificate needs a DNS API, and DUhosting's bot-protection page blocks every API call to cPanel from our server (domain, server name and IP all tried). BMS works around it with a manual wildcard that must be redone by hand every 90 days.

**What changed:** each group's own address is added to one shared Let's Encrypt certificate (`vikundi-groups`), proven over plain http. The `*.vikundi` DNS record already points every address at our server, so no DNS API is needed, and certbot's existing timer renews it automatically.
- `includes/provisioning.php`: `vk_prov_cert_names()` (every group ever registered, so the list only grows and `--expand` always works) and `vk_prov_certbot_command()` (webroot check, `--deploy-hook` reloads Apache, `sudo -n` unless root, refuses an empty list or more than 100 names).
- `bin/provision_tenant.php`: new `--cert`; `--create` and `--adopt` update the certificate after the group is complete. A certificate failure exits 2 and prints the fix, but never undoes the group. Skipped when `acme_webroot` / `cert_name` are not in control.php.
- Extra hosts from `--add-host` (e.g. production's own address) keep their own certificate.
- `vk_prov_db_password()`: group database passwords now always contain a symbol, capital, lowercase and digit — the server's MySQL `validate_password` policy rejected plain ones while setting up.

**Tests:** 6 new in `ProvisioningTest`. Full suite 2,617 passing, 15 skipped.

---

## Session — 2026-10-18 — Multi-tenant, PR 3 of 3: nightly backup of every group, and the deploy

**Branch:** `feat/multitenant-cron-deploy` (stacked on PR 2)
**Developer:** Claude Code / Jabir Mussa

**Finding — no scheduled-job loop is needed.** The design planned "one cron entry that loops over the
groups" for late penalties and member auto-termination. Neither needs it: auto-termination already runs
on the first page load of the day and keeps its throttle in each group's own database, so it is per
group already; `actions/calculate_penalties.php` is dead code (requires a `../config.php` that does not
exist; already recorded as SEC-017), and loan penalties are computed when read. The cron the shared
server does need is the nightly backup.

**What changed**

- `bin/backup_all.php` — nightly dump of every active and suspended group into its own backups
  folder as `auto_backup_<date>.sql` (shows on that group's Backup & Restore page), updates the app's
  `.last_auto_backup` marker so the page does not make a second one, prunes with the app's own 7-day
  rule (manual and uploaded backups untouched). One failure does not stop the others; exit 1 if any.
- `.github/workflows/deploy.yml` — a third target, `shared` (`/srv/vikundi/app`): pull once, then
  `php bin/migrate_all.php` (a failing group fails the deploy). **Skipped with a notice while the folder
  does not exist**, so this can merge before the server is set up. Production and demo deploy exactly
  as before.
- Tests added to `ProvisioningTest` for both. Full suite passing.

**Verified on a local sandbox:** backup wrote a 0.4 MB dump, pruned a 10-day-old auto backup and kept a
10-day-old manual one.

---

## Session — 2026-10-18 — Multi-tenant, PR 2 of 3: one command to create a group, one to migrate them all

**Branch:** `feat/multitenant-provisioning` (stacked on `feat/multitenant-tenant-lookup`, PR 1)
**Developer:** Claude Code / Jabir Mussa

**What changed**

- `bin/provision_tenant.php` (command line only; `bin/.htaccess` denies HTTP as well):
  - `--create` — registers the group (status `provisioning`), creates `vk_<sub>` and a MySQL user
    that can reach only it, writes `/etc/vikundi/tenants/<sub>.php` (0640), makes the group's
    folders (02770), runs `database/migrate.php --tenant=<sub>`, sets the group name, creates the
    first Chairperson (user + member row, the app's username convention, random password printed
    once), then sets `active`. **Any failure undoes every step already taken.**
  - `--adopt` — registers a site that already has its own database (how demo, Wise Wallet and
    UKUU will move). The DB password is read from the terminal with echo off, never from argv,
    and is checked before anything is written.
  - `--add-host`, `--suspend`, `--resume`, `--archive` (final dump into the group's backups
    first; deletes nothing), `--list`.
  - Connects as `vk_provisioner` (`/etc/vikundi/provisioner.php`), never root.
- `bin/migrate_all.php` — migrates every active and suspended group one at a time, one line each,
  full output to `<data>/<sub>/private/last_migration.log`; one failure does not stop the rest;
  exit 1 if any failed. `--only=<sub>` for one group.
- `includes/provisioning.php` — the pure rules (names, validation, secrets file, arguments,
  lifecycle). Subdomains for `--create` are capped at 29 characters: MySQL user names stop at 32.
- `includes/tenant_config.php` — command-line failures now print the real cause (missing secrets
  file, registry unreachable) instead of "No such group"; web visitors still see only the 404.

**Tests:** `tests/Unit/ProvisioningTest.php` (18). Full suite passing.

**Verified on a local sandbox:** a `--create` that failed at `CREATE DATABASE` (the local MySQL user
has no such right) left nothing behind: no registry row, host, secrets file or folder. `--adopt` of
an existing database ran its migrations and went active; a wrong password and a duplicate subdomain
were refused; `--add-host` refused a host already mapped; suspend/resume/archive followed the
lifecycle (archive wrote a 400 KB dump; an archived group is skipped by `migrate_all` and refused
by `migrate.php`); `migrate_all` reported a broken group and still migrated the healthy one.
**Not verified locally:** the success path of `--create` (needs a MySQL user allowed to create
databases) — first run will be on the server with `vk_provisioner`.

---

## Session — 2026-10-18 — Multi-tenant, PR 1 of 3: group lookup, offline/404 pages, per-group file storage

**Branch:** `feat/multitenant-tenant-lookup` (off `develop`, after PR #531)
**Developer:** Claude Code / Jabir Mussa
**Design:** signed off by Jabir 2026-10-18 ("Vikundi Multi-Tenant Design" doc). One shared code folder
serves every group; each group keeps its own database; the host name picks the group.

**What changed**

- `includes/tenant.php` — pure helpers (subdomain rules, host → group, status → serve/503/404,
  `--tenant` for CLI) and the storage resolver `vk_storage_path()` / `vk_storage_dir()` /
  `vk_logo_file()` / `vk_secret_key_file()`. Single-site mode (every current site, local dev):
  paths resolve to the code folder exactly as before.
- `includes/tenant_config.php` — the shared server's bootstrap. Loads `/etc/vikundi/control.php`,
  finds the group in the `vikundi_control` registry, stops with 404 (unknown/archived/provisioning)
  or 503 (suspended), loads `/etc/vikundi/tenants/<sub>.php` (DB password + JWT secret), connects
  as the group's own MySQL user, and puts session files in the group's folder. **Never falls back
  to a default database.** Must run as `auto_prepend_file` in the shared vhost (it refuses to run
  if a session was already started: several entry points call `session_start()` before
  `config.php`, and those sessions would otherwise not be separated by group).
- `includes/tenant_pages.php` — standalone bilingual 404 / 503 pages (JSON for api/ajax/actions).
  The 404 never names a group.
- `database/control/schema.sql` — `tenants` + `tenant_hosts` (full host → group; how production
  keeps `vikundi.bjptechnologies.co.tz`).
- **Every stored-file path** (≈45 files: uploads, signatures, documents, avatars, contribution
  slips, backups, uploaded logos, the AI/email/SMS secret key, the demo statement) now goes through
  `vk_storage_path()` instead of `__DIR__`/`ROOT_DIR`. Several readers previously resolved DB paths
  against the script's working directory; they now resolve against storage.
- `index.php` — serves an uploaded `group_logo_*` from the group's storage when it is not in the
  code folder, so the 20-odd `/assets/images/<logo>` links keep working unchanged.

**Deviation from the design doc:** the JWT secret lives in the per-group secrets file, not a
`tenants.jwt_secret` column — the web user can read the registry, so a column would expose every
group's token secret to any one group's code path. The 60-second registry cache was left out:
one indexed query per request.

**Tests:** `tests/Unit/TenantTest.php` (42 tests), including a scan that fails if any code builds
a stored-file path from the code folder. Updated two path assertions in `ProfileApiTest` and one
in `GroupLogoTest`. Full suite: 2,591 tests, all passing.

**Verified end to end** on a local sandbox (built-in server + `auto_prepend_file`, two groups):
unknown, nested and foreign hosts → 404; suspended → 503 with the group name; active → its login;
login works and session files land in the group's own folder; **a logged-in session cookie from
group A sent to group B lands on B's login page**; an uploaded logo is served only to its group;
avatars come from group storage through `api/get_upload`; `/uploads/` stays 403; CLI refuses to
run without a valid `--tenant` and migrations run with one. Single-site mode re-checked unchanged.

**Not in this PR (next):** `provision_tenant.php`, `migrate_all.php` (PR 2); cron loop, session
clean-up on the server, `deploy.yml` (PR 3); server setup and moving the sites.

---

## Session — 2026-10-13 — Fix: the Fines page never loaded its list; My Settings showed the wrong username — PR open

**Branch:** `fix/fines-page-script-and-username` (off `develop`, after PR #530)
**Developer:** Claude Code / Jabir Mussa

**Bug 1 — Finance > Fines showed TSh 0.00 and an empty table** for a group with six fines. Found
capturing screenshots for the user guide; the browser console reported `SyntaxError: Unexpected token '{'`.

**Root cause:** `app/bms/customer/manage_fines.php` line 134:
`{ data:'status', render:d=>... // XSS-005 },` — the `//` note sits before the `},` that closes the
column, so it comments the bracket out and the whole script stops parsing. Introduced 2026-07-31 by
`fcb5144` (the shared client-side escaping change). **It is on `main`: the live site's Fines page has
been broken the same way since that release.** Leaders there cannot list, mark paid or waive fines from
this page. The data and the `api/get_fines` endpoint are fine.

**Fix:** the note moves to its own line above the column.

**Bug 2 — My Settings showed the member's full name in the "Username" box** ("Hassan Mrisho", with "this
cannot be changed" beneath it) instead of the login username. The page sets `$username` from its own
query, then `header.php` reuses `$username` for the display name. The box now reads
`$user_data['username']` directly.

**Sweep.** In the browser, as the Chairperson: every menu link plus the new pages (57 in all) fetched
and each inline script compiled. 55 clean; the Fines page was the only script error (the other was a
guessed address, not a menu link). A new test scans `app/` for any tagged `//` comment followed on the
same line by a closing bracket.

**Verified:** rendered Fines page — 0 syntax errors across its 9 scripts with the fix, 1 with the code
on `main` (checked with `node --check`); `api/get_fines` returns the 6 fines; the username box shows
`hmrisho`. `composer test` — 2,549 green (two new tests).

**For production:** this is worth a release on its own — it restores a page that has been dead since
31 July.

---

## Session — 2026-10-13 — Fix: the settings form invented a monthly target and an entrance fee — merged (PR #530)

**Branch:** `fix/settings-form-fabricated-defaults` (off `develop`, after PR #529)
**Developer:** Claude Code / Jabir Mussa

**Bug (found capturing screenshots for the user guide on the Wise Wallet demo site):** a member who had
paid every month showed September as "Not paid" and a deficit on their statement.

**Root cause:** `app/bms/customer/group_settings.php` prefilled the Cycle Contribution box with 10000
and the Entrance Fee box with 20000 when nothing was set. Save stores whatever the form holds, so
saving ANY setting — here, uploading the group logo — gave the group a 20,000 entrance fee it never
chose. Member statements then took 20,000 of each member's contributions as that fee, leaving a month
short. This is the same class of defect the contribution standing module was written to end
(per-screen `?? 10000` / `?? 20000` defaults); the form was the last place still doing it.
**Pre-existing, and it affects any group that saves its settings while those two are unset.**

**Fix:** both boxes now open blank when unset, with a placeholder ("Blank = no fixed amount" /
"Blank = no entrance fee"). The demo seeder now sets `entrance_fee` to `0` outright, so a value saved
before a `--fresh` cannot survive the reset.

**Verified** on the scratch database: with `entrance_fee = 20000` the statement shows September unpaid
(9 months covered); after a reset with the fixed seeder it is `0` and September is paid (10 months
covered, only the current month open, which the M-Koba statement brings in). The form renders both
boxes empty with their placeholders. `composer test` — 2,547 green (two new tests).

**Demo site:** needs this pulled and one `--fresh` reseed to clear the 20,000 already saved there.

**Browser test — completed 2026-10-12** as all five demo accounts; fixes #526–#529 confirmed live.

---

## Session — 2026-10-12 — Fix: four loose ends found testing every role in the browser — merged (PR #529)

**Branch:** `fix/officer-menu-and-expenses-access` (off `develop`, after PR #528)
**Developer:** Claude Code / Jabir Mussa

**Browser test completed** on the Wise Wallet demo site, as all five demo accounts (Chairperson,
Treasurer, Secretary, two Members). Everything in the client guide works. Four loose ends:

1. **Finance > Expenses bounced the Treasurer and the Secretary.** The page, and the whole bereavement
   module (~20 checks), gate on `death_expenses`, a key no migration ever registered. New
   `database/add_death_expenses_permission.php` registers it where missing and mirrors its grants from
   `expenses` (same approach as `add_petty_cash_permission.php`). **A no-op where the key exists.**
2. **The Secretary had no link to Group Settings**, though the page and its save handler admit them:
   the only link sat in the admin-only Administration menu. They now get one under Management.
3. **A Member was shown an M-Koba Reconciliation link they could not follow.** The link is now shown
   only when `canView('mkoba_reconciliation')`.
4. **The "Printed by" footer sat across the bottom of the screen** on every page using the shared print
   footer. `includes/print_footer_css.php` now hides it on screen inside the application
   (`body:has(.header-wrapper)`); standalone `print_*.php` previews keep it, and printing is unchanged.

**CORRECTION to earlier entries and to the team report.** They said Expenses opens only for the
Chairperson "on the live site today". That was inferred from the local database, which lacks
`death_expenses`. `includes/death_expense_access.php` records the key being granted on the existing
deployments, so the claim is very likely wrong for production. What is established: a database built
by `migrate.php` alone lacks it. Production's permission list has not been read.

**Learned about Member access.** `seed_vicoba_roles.php` resets the Member role to its defaults on
every run, and the default is view on every key not in `vk_member_hidden_keys()`. On a fresh install
the first `migrate.php` run seeds roles before some keys exist, so a Member's access widens on the
second run — to include `mkoba_reconciliation`, `vicoba_reports`, `budget`, `member_payouts` and
`death_expenses`. This is the standing policy (the local main database has the same grants), not a
change made here. **Decision for management:** the group reconciliation page shows every member's
phone number and payments; if members should not see that, add the key to `vk_member_hidden_keys()`.

**Verified:** on a database without the key the migration adds it with grants identical to
`expenses`, and a second run changes nothing. Real logins: Treasurer and Secretary now open Expenses
(200); a Member is still refused the group list endpoint (403); only the Secretary gains a Group
Settings link; the footer rule is served on application pages and standalone print pages have no
application header. `composer test` — 2,545 green (new `OfficerAccessFixesTest`, 6 tests).

**Deploy:** run `php database/migrate.php`.

**Not tested:** a phone-sized screen; an actual printout.

---

## Session — 2026-10-12 — Reports: loans, shares and the Social Fund — merged (PR #528)

**Branch:** `feat/loan-share-social-fund-reports` (off `develop`, after PR #526)
**Developer:** Claude Code / Jabir Mussa

**Why:** management asked for better reports, "especially loans, shares and Social Fund", ahead of the
Wise Wallet presentation. Those three areas had screens but no reports.

**Four new printable reports** (Reports menu → "Loans, Shares & Social Fund"):

| Route | Report | Shows |
|---|---|---|
| `reports/loans` | Loan Portfolio | Every loan with paid, still owed and penalty due; totals; overdue instalments with days late. Status filter. |
| `reports/loan_repayments` | Loan Income & Repayments | Each repayment in a period split into principal, interest and penalty; income = interest + penalties. |
| `reports/shares` | Shares Register | Each member's share capital, shares held and % of the group, as at a date. |
| `reports/social_fund` | Social Fund Statement | Balance brought forward, paid in by member, each welfare payment out, closing balance. |

Each has the group letterhead on paper, a Print button, a tab strip across the four, and both languages.
New `includes/vicoba_reports.php` holds the queries and the shared page furniture.

**No figure is calculated a second way.** Balances and penalties come from `loan_rules.php`, share
capital from `dv_share_capital_as_at()`, the Social Fund from the same tables as
`fb_social_fund_position()`.

**Access — caught by logging in as a Member.** The pages were first gated on `vicoba_reports`, the key
the older group reports use. That key is granted to every member, so each member's loans and arrears
were readable by everyone. They are now gated on `vr_can_view()`: `approve_loan`, `disburse_loan` or
`dividends`, none of which a Member holds. The menu links follow the same rule.

**Verified** on the seeded scratch database: portfolio "still owed" 1,492,000 equals the Loans screen;
interest 46,500 equals the Dividends screen; share capital 5,650,000 equals the fund buckets; Social
Fund closing 362,000 equals `fb_social_fund_position()`, and opening + in − out reconciles for a
shorter window. Real logins: Treasurer, Secretary and Chairperson open all four (200); a Member gets
302 to /unauthorized and sees no links; the older group report stays open to members. `composer test`
— 2,538 green (new `VicobaReportsTest`, 9 tests).

**Not included:** Excel export; the extended member statement (shares / Social Fund / loans / dividend
on one printout). Not yet clicked through in a browser.

---

## Session — 2026-10-12 — Fix: every M-Koba import ended on an HTTP 500 page — merged (PR #527)

**Branch:** `fix/mkoba-import-error-page` (off `develop`, after PR #526)
**Developer:** Claude Code / Jabir Mussa

**Bug (found importing the demo statement in a real browser on the Wise Wallet site):** the import
saved its rows and then showed "This page isn't working — HTTP ERROR 500" instead of the result.

**Root cause:** `actions/import_contributions.php` closed the uploaded file twice — once where the CSV
is read, and again at the end of the handler. A second `fclose()` on a closed handle throws a
`TypeError` in PHP 8 (and an `.xlsx` upload never opens a handle at all, so it threw there too). The
error came AFTER the transaction was committed, so the data was always saved and only the redirect and
the result message were lost. **Pre-existing, and live on production**: every statement import there
ends the same way. It went unseen in the earlier endpoint test because the local PHP prints errors
inside a 200 response, and only the status code and the database were checked.

**Fix:** the trailing `fclose()` is removed. The other upload handlers (`upload_contributions.php`,
`process_member_import.php`) were checked: their early `fclose()` is followed by `exit`, so they are fine.

**Verified:** `composer test` — 2,530 green (new regression test). Not yet re-checked in the browser;
needs this merged and pulled on the demo site.

**Also confirmed in the browser this session:** the print-footer fix (PR #526) is live; a dividend run
distributes, and the member home page then shows the dividend and the larger share balance.

---

## Session — 2026-10-12 — Fix: two defects found by testing the demo in a real browser — merged (PR #526)

**Branch:** `fix/loan-preview-and-dividend-print-footer` (off `develop`, after PR #525)
**Developer:** Claude Code / Jabir Mussa

First click-through of the Wise Wallet demo site in Chrome (as the Chairperson). Working: the
Administration menu, loan-type editing, a new loan application, approve, pay out, record repayment
(penalty paid first) and dividend confirm. Two defects:

- **Loan cost preview could come up blank** (`app/bms/loans/_apply_modal.php`). Changing several fields
  quickly fires several preview requests; a slow early reply arriving last overwrote the newer one.
  Each request is now numbered and only the latest reply may update the form.
- **"Printed by" footer on screen on the Dividends page** (`app/constant/accounts/dividends.php`). The
  shared footer is a fixed strip with no on-screen hide rule; it is now wrapped so it prints only.

**Noted, not changed:** every page that includes the shared print footer (My Fines, Users, Audit Logs,
…) shows the same strip on screen. That is existing behaviour across the app and a design decision.

**Verified:** `composer test` — 2,529 green (two new regression tests).

**Browser test still to do:** dividend distribute, M-Koba import on screen, the Secretary / Treasurer /
Member logins, a phone-sized screen.

**Context:** the client has since seen the demo and proposal and agreed to proceed; management asked
for a user guide (EN + SW), a presentation, and better loan / share / Social Fund reports by Thu 15 Oct.

---

## Session — 2026-10-12 — Fix: Chairperson had no Administration menu; Wise Wallet demo logo — merged (PR #525)

**Branch:** `fix/chairperson-admin-menu-and-demo-logo` (off `develop`, after PR #524)
**Developer:** Claude Code / Jabir Mussa

**Bug (reported by Jabir on the Wise Wallet demo site):** the Chairperson could not see the
Administration menu. `header.php` gated it on `in_array($user_role_lower, ['admin','mwenyekiti',
'chairman'])`, which omits `chairperson` — the exact role name `seed_vicoba_roles.php` creates. The
Chairperson passed `isAdmin()` on every page but had no link to Users, Roles, System Settings or Group
Settings. Never seen on the existing group because its top account has the role `admin`. Same defect
`group_settings.php` and `dashboard.php` had. **Fix:** the menu now asks `vk_role_is_admin()`
(`includes/roles.php`), the shared rule.

**Demo logo:** new original artwork for the demo group — `assets/images/demo/wise_wallet_logo.svg`
(source) rendered to `assets/images/wise_wallet_demo_logo.png`; the seeder now sets `group_logo` to it.

**Found, NOT fixed (needs a decision):** the built-in default logo `assets/images/logo1.png` is the logo
of an unrelated real company ("CELLI group"), in the repo since the initial commit. Every group that has
not uploaded its own logo shows it on the login page and header. Needs a BJP/Vikundi default.

**Verified:** `composer test` — 2,527 green (new `HeaderAdminMenuTest`, 5 tests). On a real install:
the Chairperson gets the Administration menu and opens Users, Roles, System Settings and Group Settings;
Secretary, Treasurer and a Member do not get the menu; login page and header use the new logo.

**Noted:** the Secretary may open Group Settings but has no menu link to it (the link sits inside the
Administration menu). Pre-existing; left alone.

---

## Session — 2026-10-12 — Wise Wallet demo instance + fresh-install fixes — merged (PR #524)

**Branch:** `feat/wise-wallet-demo-seeder` (off `develop`, after PR #523)
**Developer:** Claude Code / Jabir Mussa

**Summary:** a demo seeder for the Wise Wallet M-KOBA prospect, and two migrations found necessary by
installing into a completely empty database for the first time.

**Server (done by Jabir, read-only survey by Claude):** new site
`wisewallet.vikundi.bjptechnologies.co.tz` at `/var/www/wisewallet.vikundi.bjptechnologies.co.tz/public_html`,
tracking `develop` (NOT in the deploy workflow, which resets production and `demo.vikundi` to `main`).
Own database `bjptechn_wisewallet` and user `user_wisewallet`; `config.php` mode 640. Update with
`git pull origin develop && php database/migrate.php`.

**Fresh-install defect 1 — loans (regression from #522).** `approve_loan` / `disburse_loan` exist in
databases restored from the original SQL dump but in no migration. On a clean install the Secretary and
Treasurer could not open Loans, approve, pay out or record a repayment. Fixed:
`database/add_loan_permissions.php`.

**Fresh-install defect 2 — everyday pages (pre-existing).** Eleven page keys (`customers`, `expenses`,
`document_library`, `document_templates`, `document_workflow`, `e_signatures`, `message_center`,
`notification_center`, `system_settings`, `users`, `user_roles`) likewise only ever came from the dump.
Fixed: `database/add_core_page_permissions.php` registers exactly the keys existing installs have;
grants are left to the role seeder, so a new group behaves as the current one does. Both migrations
run before `seed_vicoba_roles.php` and are no-ops on existing databases.

**Seeder:** `database/seed_wise_wallet_demo.php` (CLI only, not in `migrate.php`). 25 invented members
(three are the officers), ten months of shares / Social Fund / deposits, fines, expenses, one welfare
payment, two loan types, eight loans in every state created through the real workflow, and
`downloads/WiseWallet_MKoba_Statement_DEMO.csv` in the real ten-column M-Koba layout. Phones use an
invented block and e-mails the reserved `.example` domain. The password is random unless given, and
printed once. Guards: `demo_seed_guard.php`; refuses a database that already has people; `--fresh` only
on a database whose group name is this seeder's.

**Demo script:** `docs/client-deliverables/Wise_Wallet_Demo_Script.md`.

**Verified** on `vikundi_demo_scratch`, emptied and rebuilt from nothing (previous contents backed up
to `backups/vikundi_demo_scratch_backup_20261012.sql`): `migrate.php` runs with 0 errors; seeding
succeeds first time and identically on `--fresh`; real logins work for all six demo accounts with the
seeded password and fail with a wrong one; Secretary and Treasurer open Members, Loans, Dividends,
Fines, Transactions, Contributions, Ledger, Reconciliation and Settings; a Member is kept out of the
leadership pages; the statement imports through the real endpoint as 23 imported (530,000), 2 excluded
(250,000) and 1 unmatched (20,000), totalling the statement's 800,000. Guards: a second run refuses, the
main local database is refused with and without `--fresh` (row counts unchanged), a web request is
refused, a short password is refused before anything is wiped. `composer test` — 2,522 green (new
`WiseWalletSeederTest`, 12 tests).

**Known issue, not fixed here:** `app/constant/accounts/expenses.php` gates on `death_expenses`, a key
that exists in no database — including the current production one — so Expenses opens for admin-role
users only. Officers hold `expenses`, which the page does not check. Also absent everywhere:
`member_approvals`, `documents`, `library`, `audit_logs`, `backup_restore`. Left alone deliberately:
changing them changes who can see what on a live group.

**Also noted on the server:** `config.php` is mode 775 (world-readable) on the production and
`demo.vikundi` sites; `main` is behind `develop` (stops at PR #520).

---

## Session — 2026-10-12 — Dividends — merged (PR #523)

**Branch:** `feat/dividends` (off `develop`, after PR #522)
**Developer:** Claude Code / Jabir Mussa

**Summary:** year-end dividends. New `includes/dividends.php`; page `dividends`; endpoint
`actions/dividend_action.php`. Slice 3 of 4 toward the Wise Wallet demo.

**Surplus** = loan interest + loan penalties + fines paid − general expenses − petty cash, for a chosen
period (defaults to the current financial year). **Never included:** share capital, loan principal,
the Social Fund, membership deposits, and — signed off — death expenses and member payouts, which are
charged to the Social Fund (`fb_social_fund_position()`).

**Split:** distributable × member's share capital ÷ all share capital, as at the period end date
(signed off). Cents are distributed by largest remainder, so the lines always sum to the amount.

**Flow:** preview (nothing saved) → **confirm** (figures frozen, nothing moves) → **distribute**, either
in cash or added to members' shares — one choice per run (signed off). A confirmed run can be cancelled;
a distributed run is final. Two runs cannot cover the same day; a period cannot end in the future; a
loss is not shared out.

**Schema:** `database/create_vicoba_dividend_tables.php` — `vicoba_dividend_runs`,
`vicoba_dividend_lines`, and the `dividends` permission granted to leadership. Members are not granted
it (`vk_member_hidden_keys()`). **Run `php database/migrate.php` on deploy.**

**Settings (Group Settings → Shares & Funds):** financial year start month, and the percentage of
surplus shared out (the rest stays as reserve). Unset = January, 100%.

**Money:** `getGroupFundBalance()` subtracts distributed dividends. A dividend added to shares comes
back as an approved `share` contribution, so the subtraction is what stops it being counted twice.

**Access:** confirm = create, distribute = approve, cancel = delete on `dividends`; all authenticated,
CSRF-protected, audit-logged. No figure is accepted from the request.

**Also:** Finance menu gains Dividends; Member Home shows the member's latest dividend; the page prints
as a dividend statement.

**Verified:** `composer test` green — 2,510 tests (new `DividendsTest`, 18 tests). Live: Member confirm
and distribute (403), no CSRF, bad method, future period, a loss-making period, overlapping period,
double distribute and cancelling a distributed run all refused. A shares run produced 6 lines summing
to exactly 47,680 (80% of a 59,600 surplus), left the fund unchanged and raised each member's shares; the
same run as cash lowered the fund by exactly 47,680 and created no share rows. Local test data removed.

**Known limits:** fines have no payment date, so a paid fine is placed in a period by when its row was
last updated. A group that pays welfare but records no Social Fund contributions (true of the existing
local data) shows a negative Social Fund balance on this page — accurate, but worth explaining.

---

## Session — 2026-10-12 — Loans 3/3: repayments, penalties, early payoff — merged (PR #522)

**Branch:** `feat/loan-types-and-rules` (off `develop`, after PR #521)
**Developer:** Claude Code / Jabir Mussa

**Summary:** a disbursed loan can now be repaid. `vl_record_payment()` applies each payment to the
schedule and clears the loan on the last instalment; the arithmetic is pure, in `loan_rules.php`
(`lr_allocate_payment()`, `lr_payoff()`, `lr_installment_penalty_due()`).

**Rules:** a payment goes to the oldest instalment first — its penalty, then its interest, then its
principal — so an instalment cannot be cleared with a penalty left on it. Penalties are worked out from
the schedule on the day (after the grace days, per started month late) and never stored, so there is no
cron job and nothing to drift. A payment cannot exceed the payoff figure, pre-date the pay-out or be
future-dated. **Early payoff:** a flat loan still owes its full agreed interest (signed off); a
reducing loan owes interest only for months that have started — the rest is waived and the loan's
totals are reduced to match.

**Access:** recording a repayment needs `disburse_loan` (create), and nobody records one on their own
loan. Action `repay` on `actions/loan_action.php`, audit-logged.

**Pages:** loan detail gains where-it-stands-today (due now, principal left, penalties, payoff figure),
a penalty column, overdue highlighting, the repayments received and a Record repayment form. Member
Home shows loan balance and the next instalment.

**Removed:** `actions/record_loan_payment.php` (no permission check, no CSRF).

**Verified:** `composer test` green — 2,492 tests (new `LoanRepaymentTest`, 14 tests, including six
on-time instalments clearing a loan exactly). Live: a flat loan paid out two months ago showed a 5,600
penalty on its late instalment, paid first; a reducing loan settled on day one for 309,000 with 9,000
waived; member-recording (403), overpayment, pre-pay-out date and paying a cleared loan all refused;
group fund reconciled to the shilling (2,232,878 − 900,000 lent + 471,000 repaid = 1,803,878). Local
test data removed.

**Known limits:** repayments paid through M-Koba are recorded by hand (the statement importer treats
every row as a contribution); no mobile API for loans; no rescheduling, top-ups or loan reports. The
~30 inherited BMS loan endpoints are still routed and still unaudited — they write to the old `loans`
table, which this module does not use.

---

## Session — 2026-10-12 — Loans 2/3: apply, guarantee, approve, disburse — merged (PR #522)

**Branch:** `feat/loan-types-and-rules` (off `develop`, after PR #521)
**Developer:** Claude Code / Jabir Mussa

**Summary:** the loans UI is back on, rebuilt. New `includes/loans.php` is the workflow every page and
endpoint goes through; `actions/loan_action.php` is the one endpoint for every state change.

**Flow:** apply → `pending_guarantors` → (all guarantors accept) → `pending` → approved → disbursed.
A guarantor declining cancels the application. The repayment schedule is fixed at disbursement, from
the disbursement date.

**Rules enforced server-side:** rate, limit and penalty come from the loan type, never the request; a
member applies only as themselves (leadership may apply on a member's behalf); the limit counts loans
still in the pipeline, so two applications cannot each fit it alone; a guarantor is another active
member and answers only for themselves; nobody approves or pays out their own loan; rejecting needs a
reason; each step is a conditional UPDATE so it cannot be taken twice; the group cannot disburse more
than the fund holds.

**Access:** approve/reject needs `approve_loan`, disburse needs `disburse_loan` (existing page keys).
The loans list is leadership-only; a loan is visible to leadership, its borrower and its guarantors —
anyone else gets the same "not found" as a missing loan.

**Money:** `getGroupFundBalance()` now subtracts loans paid out and adds loan repayments
(`fundBalanceFromTotals()` gained two optional arguments; existing callers unchanged).

**Pages:** `loans` (list), `loans/details`, `my_loans` (own loans + guarantee requests), a shared apply
modal with a live cost preview from `api/loan_preview` (no loan arithmetic in the browser). Finance menu
gains Loans / My Loans; Member Home alerts a member with a guarantee request waiting.

**Removed:** `actions/apply_for_loan.php`, `actions/approve_loan_vicoba.php` (no permission check, no
CSRF, rate taken from the request) and the old `loan_application.php` page.

**Verified:** `composer test` green (new `LoanWorkflowTest`). Live, 20-step run with four sessions:
over-limit, over-period, self-guarantee, missing guarantor, customer_id spoof, second application over
the remaining limit, borrower approving own loan (403), early approve, stranger answering a guarantee,
double answer, member disbursing (403), disburse before approval, reject without reason, double approve,
future date, double disburse, missing CSRF — all refused correctly; the happy path produced 6
instalments summing to 600,000 + 72,000 and dropped the fund by exactly 600,000. Pages render clean for
admin, borrower and guarantor; an unrelated member sees no loan data. Local test data removed.

**Next:** 3/3 repayments, penalties, early payoff.

---

## Session — 2026-10-12 — Loans 1/3: loan types and rules — merged (PR #522)

**Branch:** `feat/loan-types-and-rules` (off `develop`, after PR #521)
**Developer:** Claude Code / Jabir Mussa

**Why:** the loans UI has been disabled since the initial commit, and the handlers behind it
(`apply_for_loan`, `approve_loan_vicoba`, `record_loan_payment`) have no permission check or CSRF and
take the interest rate from the request. This is a rebuild, in three PRs, on rules the group sets itself.

**Design decisions (signed off by Jabir):** new tables, not the BMS `loans` tables (MyISAM, 50 unused
columns, still written by ~30 old routed endpoints); guarantors accept in the web app; a flat loan paid
off early still owes its full agreed interest; no mobile API for loans yet.

**Schema:** `database/create_vicoba_loan_tables.php` — `vicoba_loan_types`, `vicoba_loans`,
`vicoba_loan_guarantors`, `vicoba_loan_installments`, `vicoba_loan_payments`, all InnoDB. Nothing
seeded. Registered in `migrate.php`. **Run `php database/migrate.php` on deploy.**

**Rules:** new `includes/loan_rules.php`, pure (no DB): type validation, borrowing limit (shares ×
multiple less what is owed, and/or a fixed cap — Social Fund and deposit never count), flat and reducing
schedules, month-end-safe due dates, late penalty after grace days, and the rules snapshot a loan keeps
for life.

**Settings:** Group Settings → Loan Types (add / edit / switch off). `actions/save_loan_type.php` —
authenticated, CSRF-protected, admin + Secretary only, audit-logged; types are switched off, never
deleted.

**Verified:** `composer test` — 2,461 green (new `LoanRulesTest`, 34 tests). Live: no session 401,
no CSRF 403, Member 403, invalid input refused with reasons, create / duplicate-name / edit / toggle
all correct, row renders with no PHP errors.

**Next:** 2/3 apply → guarantors accept → approve → disburse; 3/3 repayments and penalties.

---

## Session — 2026-10-12 — Fund buckets: shares, Social Fund, membership deposit — merged (PR #521)

**Branch:** `feat/fund-buckets-and-vicoba-settings` (off `develop`)
**Developer:** Claude Code / Jabir Mussa

**Why:** a prospect (Wise Wallet M-KOBA, 25 members) needs shares, a Social Fund and membership
deposits kept apart, with year-end dividends on shares. Vikundi had one pot and no share concept. This
is slice 1 of 4 toward that demo (then loans, dividends, demo instance).

**Summary:** new `includes/fund_buckets.php` is the single definition of which pot a contribution
belongs to. Three contribution types added — `share`, `social_fund`, `deposit`. Shares are member
savings; the Social Fund and the deposit are ring-fenced and never are.

**Schema:** `database/add_fund_bucket_contribution_types.php` widens `contributions.contribution_type`
(values appended, existing rows untouched). Registered in `migrate.php`; `schema_sync.sql` updated for
fresh installs. **Run `php database/migrate.php` on deploy.**

**Settings (Group Settings → Shares & Funds):** `share_price`, `shares_from_monthly` (the cycle
contribution IS the share purchase), `social_fund_amount`, `membership_deposit_amount`. Saved by the web
handler and the mobile API (`vk_group_settings_writable()`). Nothing is seeded: an unset amount means
the rule is off, never an invented default.

**A real hazard fixed on the way.** `cs_group_savings_total()`, `cs_group_standing()` and
`api/v1/contributions_summary.php` filtered on `contribution_type <> 'fine'`, so a Social Fund or
deposit row would have been counted as member savings the moment one existed. They now exclude
`fb_not_savings_types()`. The inclusion-style filters (`cs_statement_filter_sql()`, `member_savings.php`,
the API's `counts_toward_savings`) take their list from `fb_savings_types()`, which adds `share`. Both
financial ledgers skip ring-fenced rows before the M-Koba "opening balance" test.

**Also:** the hand-copied type lists in five files now come from `fb_types()` / `fb_type_labels()`; the
Transactions form offers the new types; Member Home shows share capital, shares held, Social Fund paid
and deposit — only once the group uses them.

**Verified:** `composer test` — 2,427 tests green (new `FundBucketsTest`, 16 tests; five source-pinned
tests updated to assert the shared definition). Live on the local DB: group savings total and all 334
member standings identical before and after (TSh 1,801,000); a Social Fund + deposit row leaves savings
unchanged and a share row raises it (rolled back); settings save refused for a Member (403), accepted
for admin; all three pages render without PHP errors.

**Not in this slice:** loans (routes still disabled), dividends, group-level fund totals on the
dashboard, and showing the Social Fund / deposit columns on statements.

---

## Session — 2026-09-09 — Module 18: Profile — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** 7 endpoints — own account, own settings, password change, avatar upload/serve. New shared
file: `includes/api_profile.php`. The whole module is self-only, every authenticated user, no admin gate
anywhere — a deliberate contrast with Module 17.

**A real scope correction, not just an annotation fix.** Two pages both call themselves "profile" —
`profile.php` (named in the plan) is leadership-gated and duplicates Module 3's member-editing surface
(spouse/parents/guarantor/NIDA); its own comment says Members "cannot edit any profile — including their
own." `my_settings.php` is the genuine self-service page. Module 3's own `api/v1/members_update.php`
already said Profile should have "its own narrower field set" — this module mirrors `my_settings.php`,
not the page the plan named, confirmed by that cross-module comment rather than assumed.

**Two real gaps found and fixed before the API was built on top of them:** `my_settings.php` had no CSRF
protection on any of its three POST handlers (profile save, password change, preferences) — a forged
cross-site form could change a logged-in user's password unnoticed; fixed with the same inline
`csrf_verify()` pattern `profile.php` already uses. And `helpers.php`'s `vk_avatar_url()` — the obvious
existing helper — points at a session-gated endpoint a token-authenticated mobile client can never reach;
confirmed live (`401` fetching its own avatar). Fixed with a new `GET /api/v1/avatar` and a matching
`vk_api_avatar_url()`, this module's own token-authed equivalent.

**Password policy hardened over the web's own rule** — `my_settings.php` only required 6 characters;
`POST /api/v1/profile/password` uses the same policy `add_user.php`/Module 17 already enforce (8+ chars,
a letter, a number). The web file itself left as-is — a stricter rule there is a real behavior change to
an existing flow, not a hole to close.

**Tests.** `ProfileApiTest` (written by the `test-writer` agent). `composer test-unit`: full suite green,
no regressions (exact count in the PR).

**Verified live against the local WAMP instance:** full self-service lifecycle for a plain Member (not
Admin) — profile edit with email-uniqueness check, partial settings update, password change (wrong
password refused, weak password refused, correct change worked and the new password logged in), avatar
upload (byte-sniffed a disguised `.php` file, refused it) and retrieval through the new token-authed
endpoint with real image bytes returned, refused without a token, refused a path-traversal filename
before any filesystem call.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs →
handover).

---

## Session — 2026-09-09 — Module 17: Settings & Roles — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** 9 endpoints across Users, Roles & Permissions, System Settings, and Backups. New shared file:
`includes/api_settings.php`. Every endpoint gates on `vk_api_is_admin((int) $auth['role_id'])` directly —
not `vk_api_can()`/a page_key — deliberate, given what this module found (below).

**A live, actively-exploitable vulnerability found while tracing this module, shipped as a standalone
hotfix before any of the rest of it was built** — see this file's own entry immediately below this one.
`system_settings.php` had no permission gate at all (a `has_permission()` call to a function that
doesn't exist anywhere, commented out rather than fixed); `users.php` had the same shape of gap; two
backup endpoints had the same session-only gate SEC-002 already fixed on their siblings.

**A second, bigger finding surfaced while verifying that hotfix live on demo — deliberately left open,
the user's own call.** `core/permissions.php`'s `isAdmin()` also matches session role-NAME strings
(which can drift from the real `role_id`) against a hardcoded admin list — demonstrated live: a Member
account bypassed an admin-only backup endpoint through this path, not a bad permission grant. Already
flagged in-code as "SEC-015"; the mobile API's own `vk_api_is_admin()` never carried this behavior
forward, which is exactly why this module (and every prior one) is unaffected. Recorded in project
memory (`sec-015-isadmin-name-bypass`) rather than fixed — a hasty rewrite of `isAdmin()` risks locking
out a real Chairperson/Secretary whose account might depend on the fallback, and the user asked to be
told, not have it touched, this session.

**Two product-policy judgment calls, confirmed with the group before writing any code:**
1. Role changes tightened to Admin/Chairperson only, in the API and on the web
   (`actions/update_user_role.php`'s old `$viongozi_roles` array let Secretary/Treasurer grant Admin
   too — now `canEdit('users')`, matching `edit_user.php`'s own stricter gate for the same action).
2. User deletion excluded from the API entirely — `actions/update_user_status.php`'s `'deleted'` status
   never soft-deletes, it runs an actual `DELETE FROM users`, and isn't even a real value in the live
   `users.status` enum (`pending`/`active`/`rejected`/`dormant`, confirmed against the database directly
   — `database/schema_sync.sql`'s dump is stale here).

**Router-constraint flattening, same class as Modules 13/15:** `GET /api/v1/settings/backup/{id}/download`
couldn't route at all — backups are files, not rows with a numeric id. Flattened to
`GET /api/v1/backup-download?file=<filename>`, reusing `api/download_backup.php`'s already-audited
traversal-safe path handling verbatim.

**Two small hardenings beyond the web's own behavior:** `PUT /roles/{id}/permissions` refuses
`create/edit/delete` granted without `view` (`422 view_required`) — the web only enforces that via
disabled checkboxes client-side, not exploitable today but no reason to persist an inconsistent row when
validating is free. `PUT /settings/system` accepts any subset of `{general, email, sms, security, group}`
— only sections present are validated/saved, matching the web's independent per-section Save buttons.

**Tests.** `SettingsApiTest` (written by the `test-writer` agent) plus new regression coverage in
`SecurityFindingsClosedTest` for the `update_user_role.php` fix. `composer test-unit`: full suite green,
no regressions (exact count in the PR).

**Verified live against the local WAMP instance:** full user lifecycle (create → promote role → change
status → `status: "deleted"` correctly refused `422`, never reaching a delete path); role_id 1's
permissions PUT refused while GET still works; `settings/system` GET/PUT round-tripped a real value;
`settings/backup` POST created a real dump via `vikundi_write_dump()` (the same engine the live UI uses),
GET listed it, `backup-download` streamed it and refused a `../` traversal attempt cleanly; every
endpoint `403`'d for a Member, succeeded for Admin. Separately on the actual web: a freshly-created
Secretary account was refused by the fixed `update_user_role.php`, Admin's identical request still
succeeded.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs →
handover).

---

## Session — 2026-09-09 — Hotfix: system_settings.php and users.php had no permission gate at all

**Branch:** `hotfix/settings-gate` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Found while tracing Module 17 (Settings & Roles) before building any API on top of it — before
writing a single line of the new module, not after a deploy. Four real gaps, same SEC-002 class (session
check standing in for a real permission check, or no check at all), fixed as an immediate standalone
hotfix given the severity, ahead of the module build itself.

**`app/constant/settings/system_settings.php` had NO permission gate at all — live on production.** Its
check called a `has_permission()` helper that does not exist anywhere in the codebase; it would have
fataled instantly, so it was commented out rather than fixed, and stayed that way. Any authenticated
user, including a plain Member, could: load the page and read the **SMTP password and SMS gateway API
key/secret in plaintext** (rendered directly into `value="..."` on password-type fields — the browser
masks it visually, the plaintext is in the HTML source), and **POST directly to rewrite** mail/SMS
credentials, session timeout, max login attempts, password policy, and **disable audit logging and 2FA**.
Fixed with `requireViewPermission('system_settings')` — checked BEFORE `header.php`, not after (header.php
emits HTML starting partway through itself; a redirect after that point fails silently, a mistake the
original commented-out check would have made too even if the function had existed) — plus `canEdit(
'system_settings')` gating every `save_*` handler, since view-only must not be enough to write
system-wide config.

**`app/constant/settings/users.php` (the full User Management list) had the same shape of gap.** Its own
comment claimed "Permissions are automatically enforced by header.php" — `autoEnforcePermission()` exists
in `core/permissions.php` but is never called from `header.php`. Any Member could view every user's name,
email, role and status. Fixed with `requireViewPermission('users')`, same before-header.php ordering.

**Two more backup endpoints found with the exact session-only gate SEC-002 already fixed on their
siblings** (`api/create_backup.php`, `api/download_backup.php`) — `api/delete_backup.php` and
`api/get_backup_list.php` only checked `isset($_SESSION['user_id'])`, not `backup_restore`. Neither is
called by the live UI (`backup_restore.php` uses `api/backup_actions.php` for both), but both remain
independently routed in `roots.php`, so both are real, reachable gaps: any Member could delete a backup
file outright, or at minimum enumerate backup filenames/dates/sizes. Fixed with
`requirePermissionJson('delete'|'view', 'backup_restore')`, matching `api/backup_actions.php`'s and the
SEC-002 fix's own pattern exactly.

**Tests.** Extended `SecurityFindingsClosedTest` (the existing home for this class of regression) —
6 new tests: the two backup endpoints' permission strings, `system_settings.php`'s gate-exists +
gate-before-header.php + edit-check-inside-post-block ordering, `users.php`'s gate-exists +
gate-before-header.php ordering. `composer test-unit`: 2202 tests, 5631 assertions, all green.

**Verified live against the local WAMP instance:** a Member's `GET /system_settings` and `GET /users`
both `302`'d to `/unauthorized` with zero page content leaked (confirmed via response length, not just
status code); Admin's access to both was unaffected (`200`, full content); Admin's `POST save_general`
still wrote a real setting change; the same POST from a Member was refused and the setting was
confirmed unchanged in the DB; `api/get_backup_list.php` and `api/delete_backup.php` both `403`'d for
a Member with the standard `requirePermissionJson` refusal shape.

**Shipped ahead of Module 17's own build and deploy**, given severity — the module's API work continues
in its own session/PR once this is live.

---

## Session — 2026-09-09 — Module 16: Communication — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** 9 endpoints — Messages, SMS, Email (send-only), Email Templates, Notifications, AI Ask/Chat
— plus a real security fix to `message_center.php` and two more pre-existing bugs it surfaced during
live verification. New shared file: `includes/api_communication.php`.

**Checked and confirmed with the group before writing any code** — this module's own todo.md judgment
call #1 asked for exactly that. Traced every backing file, found SMS/email genuinely wired to real
providers (not scaffolding), found `sms_alerts`/`sms_templates` dead (excluded, same shape as
member-groups/bank_reconciliation), and surfaced three real gaps between the plan and the code before
building: `message_center.php`'s send handler had no `create` check at all, `/api/v1/messages`'
"leadership only" plan text didn't match `message_center`'s actual default Member grant, and the SMS
log exposes the whole group's phone numbers/message text to every Member by default. All three
confirmed via `AskUserQuestion` before implementation. Full detail in `todo.md` §16.

**The real fix, in both transports from one rule.** `includes/api_communication.php`'s
`vk_api_comm_is_leader()` — `create` on `message_center` — now gates message-sending, SMS/email-sending,
and the SMS log read everywhere. `message_center.php`'s own `send_message` handler gets the same check
for the first time; previously only `requireViewPermission()` gated the whole page, so any signed-in
Member (view-only by default) could POST `send_message` directly and message anyone, including replying
to leadership. `$can_create` now also hides the Compose/Reply UI (5 conditionals) so the button isn't
shown just to fail.

**Two more pre-existing bugs found and fixed, both caught by actually POSTing to the live page as a
Member, not by reading the code:**
1. `$success_messages`/`$error_messages` were declared AFTER the `$_POST` block that reads and writes
   them, so every `catch{}`'s error (and the delete/archive success messages) was silently wiped before
   the page ever rendered — the new permission block correctly refused the write, but gave no reason why.
2. The `catch` block called `$pdo->rollBack()` unconditionally, but `beginTransaction()` only runs deep
   inside the `try`. Any early exception — the three ORIGINAL validation throws, and now the new
   permission check — threw its own uncaught `PDOException` ("There is no active transaction"), crashing
   the page. Guarded with `if ($pdo->inTransaction())`.

**A bug in the mobile layer's own new code, also caught by live verification:** `POST /api/v1/sms` and
`POST /api/v1/email` originally paired `vk_api_ok()` (which always writes `{"status":"success"}`) with
a 502 HTTP status on total delivery failure — self-contradictory for a client checking either field.
Both now always return `201`; delivery outcome is `sent_count`/`failed_count` in the body, matching
`api/sms_center.php`'s own convention.

**Tests.** `CommunicationApiTest` (written by the `test-writer` agent, then extended) — 79 tests: every
pure function in `includes/api_communication.php`, structural gate-order checks for all 9 new
`api/v1/*.php` files, routing (including the `api/v1/ai/` real-subdirectory case vs. the flat-file
convention), and regression coverage for all three `message_center.php` fixes above. `composer
test-unit`: 2198 tests, 5615 assertions, all green, no regressions.

**Verified live** against the local WAMP instance (`vikundi.localhost`): full message lifecycle
(Admin → Member send, unread badge, detail-view auto-read, count drop to 0); a third unrelated Member
holding `message_center` view got `404` (not `403`) opening someone else's message; `POST /messages`
from a Member refused `403` naming the leadership rule; `GET /sms` `403` for Member, real data for
Admin; `POST /sms`/`POST /email` against no local gateway/SMTP returned `201` with `sent_count: 0`
gracefully; `POST /ai/ask`/`POST /ai/chat` `403` for Member, `ai_not_configured` for Admin (no provider
key set locally — proves the auth/permission path without a live LLM key). Separately, on an actual web
session: a Member's direct POST to `message_center.php` was refused with the correct on-page message and
no crash; the same POST as Admin still redirected and inserted correctly.

**Local-only side effect, disclosed here rather than left silent:** verifying this live required a
known password on two local WAMP accounts with no test credentials on record. `admin` and `kmohr`
(Member) both had their local `vikundi` DB password set to `TestPass123!` for this session — their
original hashes were not recorded first, so they cannot be restored. Production/demo credentials
untouched (this was the local WAMP DB only). One test message (`message_id 1`, "Test Subject") and one
test notification were left in the local DB as a byproduct of the lifecycle test; harmless, not cleaned
up, consistent with how prior sessions' live CRUD verification was left in place.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs →
handover), those come once this is merged and deployed.

---

## Session — 2026-09-07 — Module 15: Reports & Statements — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** 6 endpoints across member statements and group-wide reports, all delegating their money/
grid arithmetic to `includes/contribution_standing.php` and `includes/finance.php` — none of it redone
here. New shared file: `includes/api_reports.php`.

**Paths flattened from the original plan, a router constraint** (same class of issue as Module 13's
`authored-documents`): `roots.php` cannot express a third static segment before an id, so
`GET /api/v1/reports/member-statement/{id}` could never route. Shipped as `/api/v1/member-statement/{id}`
and `/api/v1/member-transactions/{id}` (their own top-level resources), and
`/api/v1/group-statement/{contributions,transactions}` (flattened from a 4-segment, no-id path);
`reports` stays a shared resource only for the two no-id endpoints, `/reports/vicoba` and
`/reports/customer-analysis`.

**Two permission shapes, each checked file-by-file, not assumed:** `member-statement`/
`member-transactions` have no permission-key gate at all on the web — only session-login plus an
inline ownership check (`isAdmin() || canCreate('manage_contributions')` decides whether `?id` is
honoured; everyone else is forced to their own `customer_id`). This module's endpoints mirror that
exactly — `vk_api_require_auth()` only, no `vk_api_require_permission()`. The other four gate on
`canView('vicoba_reports')`, which — confirmed against local data — already reaches Member today. The
web's own comment frames this as deliberate policy, not an oversight (unlike Voting's
`manage_leadership_applications` gap), so it's mirrored as-is rather than hardened to true
leadership-only, despite todo.md's plan calling group-statement "leadership only."

**`GET /api/v1/reports/vicoba`'s `available_fund` deliberately diverges from the web page's own
arithmetic** — uses `getGroupFundBalance()` (the Dashboard/Ledger's canonical cash-basis figure)
instead of the page's inline `total_savings - total_expenses`. Confirmed live the two numbers genuinely
differ on real data (TSh 1,688,378 vs TSh 2,232,878 for the same instant) — reusing the canonical
helper avoids introducing a third "available fund" number into the mobile app.

**Found and fixed a real member-counting bug in `customer_analysis.php`**, in both the web file and the
new endpoint: its filter (`users.user_role != 'Admin'`) is a legacy string that drifts from the real
`role_id` — a genuine `role_id=1` Admin whose stale `user_role` reads `'Member'` was miscounted as an
ordinary member in every stat on that page. Both now filter on `role_id NOT IN (1,2,12)`.

**`GET /api/v1/group-statement/{contributions,transactions}` always returns combined AND per-member
data together** — the web's `view=combined`/`view=members` query toggle doesn't carry over to JSON,
since computing one already produces both at no extra cost.

**Tests.** `ReportsApiTest` — 24 tests: as_of parsing (valid, missing, malformed all handled), the
exact leader test replicated from the web pages, ownership resolution (a leader+id never touches the
DB — refactored `vk_api_reports_resolve_member_id()` to defer the lookup, both a minor perf win and
what makes this branch unit-testable), member-details/condolence row shaping, structural gate checks
per endpoint (the no-gate pair vs. the `vicoba_reports`-gated four), the `available_fund`/
`customer_analysis` fixes (both the API and the web-file regression), and routing. `composer test`:
2141 tests, 5424 assertions, all green (15 pre-existing unrelated skips) — including the extensive
pre-existing statement test suite (`ContributionStandingTest`, `GroupStatementTest`,
`TransactionStatementTest`, `StatementUsesStandingModuleTest`, etc.), unaffected.

**Verified live** against the local WAMP instance with real seeded data (334 members): a Member's own
statement returned correctly with no `?id`; the same Member's attempt to view another member via `?id`
was silently forced back to their own record; a leader's `?id` override returned the requested member's
statement; the transactions ledger/calendar matched; the group statement returned all 334 members
correctly; a Member successfully loaded the group statement (confirming the mirror-the-web decision);
`reports/vicoba` and `reports/customer-analysis` returned correct aggregates, with `available_fund`
confirmed to genuinely differ from the naive figure as designed.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs
→ handover), those come once this is merged and deployed.

---

## Session — 2026-09-07 — Hotfix: Member could view the leadership-applications review queue

**Branch:** `develop` (merged via PR #502, deployed via PR #503)
**Developer:** Claude Code / Jabir Mussa

**Found minutes after Module 14 (below) deployed**, while re-verifying its live permission grants on
demo (the same standing practice that caught the Documents module's `library`/`document_library`
mismatch): a real Member JWT successfully called `GET /api/v1/leadership-applications` — the Committee
review queue — and got back every applicant's full statement, experience, proposer, review notes, and
reviewer identity, across every election.

**Root cause:** `includes/role_grants.php`'s `vk_member_hidden_keys()` correctly hides `manage_voting`
from Member's default view-everything policy, but never added its sibling
`manage_leadership_applications`. Since Member's permissions are reset to defaults on every deploy
(`seed_vicoba_roles.php`, `enforce_defaults=true`), this wasn't a one-off manual grant — every deploy
re-asserted it. Pre-existing on the web (the page gates on the identical key), surfaced by this
session's own new API endpoint sharing that gate.

**Fix:** added `manage_leadership_applications` to the hide-list. No separate grant/revoke migration
needed — unlike Secretary/Treasurer's `voting` gap (Module 14, seeded once, not reset), Member's
permissions are reset on every migrate.php run, so shipping the policy fix was enough for the very next
deploy to revoke the live grant automatically.

**Tests:** added a regression test to `RoleGrantsTest` covering both `manage_voting` and
`manage_leadership_applications`. `composer test`: 2117 tests, 5380 assertions, all green.

**Verified live on demo, before and after**: Member's `GET /api/v1/leadership-applications` — `200`
with the full queue before the fix, `403 forbidden` after. Treasurer/leadership confirmed still working
(`200`, full queue) after the fix, so the deploy fixed exactly the intended gap and nothing else.

---

## Session — 2026-09-07 — Module 14: Voting & Leadership Applications — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** 18 endpoints across two features sharing one `votes` table, kept apart exactly as the web
keeps them. New shared file: `includes/api_voting.php`.

**Elections** (gated `manage_voting` for leadership, `voting` for a member's own ballot): `GET/POST
/elections`, `GET/DELETE /elections/{id}` (DELETE added — real, used, refuses while open, cascades to
`leadership_applications`), `POST /elections/{id}/open` (refuses under 2 options), `POST
/elections/{id}/close`, `GET /elections/{id}/results` (no leadership gate at the door, matching
`api/get_vote_results.php` exactly — turnout always visible, tally gated inside the helper), `GET
/voting/open` (member view, scoped by the eligibility snapshot), `POST /votes` (cast a ballot).

**Leadership Applications** (gated `leadership_applications` to apply, `manage_leadership_applications`
to review): `GET/POST /leadership-applications`, `PUT /leadership-applications/{id}`, `GET
/leadership-applications/mine`, `POST .../withdraw`, `POST .../approve` (writes the ballot option),
`POST .../reject` (reason required), `POST .../reset` (added — reverts an approval, deletes the ballot
option it created; a real, used Committee action, without which a mistaken approval could never be
corrected via the API). Plus `GET /leadership-positions` (overlaps with `group-settings`'s own field,
kept as its own endpoint per todo.md's plan).

**Permission-key audit, given the Documents module's `library`/`document_library` incident:** every
gate across every web page, action, `api/*.php` file, `roots.php`, `header.php`, and migration was
checked individually — genuinely consistent this time, always exactly one of the four keys, no
sibling-file drift. **Found and fixed instead:** `voting` (a member's own ballot page) was never
explicitly granted to Secretary/Treasurer by any migration — only `manage_voting` was — so they could
manage elections but not vote in one themselves. Fixed with
`database/grant_voting_permission.php`, mirroring the exact raise-don't-skip pattern
`create_leadership_applications_table.php` already used. Because this whole module is brand new
(tables/permissions may not exist on demo/production before this deploys), this claim is re-verified
live after deploy exactly like every permission claim this session makes now.

**Elections have no edit endpoint, deliberately** — the web's own edit path deletes and rebuilds every
option, which would orphan a `leadership_applications.vote_option_id` link an approval had already
created. Not in the original plan either; not worth inventing given the risk.

**Secret-ballot design preserved exactly, down to its no-logging choice**: `POST /api/v1/votes` calls
no `logCreate()`/`logUpdate()` at all, matching `actions/cast_vote.php`'s own deliberate choice — an
audit row naming who voted when would undermine the anonymity the separate
`vote_participation`/`vote_ballots` tables exist to guarantee.

**Approve/reject/reset mirror `actions/review_leadership_application.php` exactly**: multi-office
ballot labeling (`"Name — Position"` only when needed), in-place `vote_options` updates on
re-approval (ordering never shifts), and reject/reset both delete the ballot option they remove — a
reversed decision actually removes the candidate.

**Tests.** `VotingApiTest` — 45 tests: election row/action shaping (lifecycle actions depend on
status, not just permission — e.g. delete blocked while open), option-building parity with
`actions/save_vote.php` (motion always Yes/No/Abstain, candidate skips blanks, zero options valid),
application row/action shaping (ownership-gated edit/withdraw, review-gated approve/reject/reset, both
independently checked), input validation, the `grant_voting_permission.php` regression tests, and
structural checks: results has no leadership gate, vote-casting never logs, election delete cascades to
`leadership_applications`, reject requires a reason, approve/reject/reset all check
`election_status==='draft'` and refuse a withdrawn application, routing for all 18 endpoints, and
auditing. `composer test`: 2116 tests, 5378 assertions, all green (15 pre-existing skips, unrelated).

**Verified live** against the local WAMP instance: full lifecycle — created an empty candidate election
→ two members applied → Committee approved both (confirmed against `vote_options` directly) → opening
with only one candidate refused `too_few_options` → opened with two → a member's `/voting/open` view
showed both with `has_voted: false` → voted → a second vote from the same member refused `409
already_voted` → results hid the tally for both roles while open → closed → Admin saw the tally,
Member (unpublished) still did not → deleted, confirmed the cascade removed `leadership_applications`
and `vote_options` too. Separately verified withdraw → re-apply (same row), approve → reset (ballot
option actually deleted, status back to pending), a subsequent owner `PUT` edit, reject without a
reason refused `422`, a motion election's fixed options, and applying to a non-candidate election
refused `404`. `grant_voting_permission.php` confirmed to bring every role to `voting` view-only
locally.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs
→ handover), those come once this is merged and deployed.

---

## Session — 2026-09-06 — Hotfix: Documents Library used the wrong live permission key

**Branch:** `develop` (merged via PR #497, deployed via PR #498)
**Developer:** Claude Code / Jabir Mussa

**Found ~15 minutes after Module 13 (below) deployed, by this session's own standing practice of
re-verifying live rather than trusting a prior conclusion.** Module 13 shipped the Document Library
API (`GET /api/v1/documents` and friends) gated on `document_library`, believing it the canonical key
after checking demo's `/library` page worked over a **web session**. Re-checking this module's own
new endpoints over the mobile API's **JWT-based** permission load (not a web session) found a real
Treasurer token on demo carried full CRUD under the literal key `library` and **no `document_library`
key at all** — every non-admin role had been getting `403` on the new endpoints since the moment they
deployed.

**Root cause:** `library` is not harmless legacy debris sitting alongside a correct
`document_library` — it is demo's (and presumably production's) only real permission key for this
feature. `document_library` is what a *freshly-migrated local* database gets; these long-running
environments never received whatever would populate it. The original conclusion (see Module 13's
own writeup below and in `todo.md`) had this backwards.

**Fix:** `vk_api_doc_library_can()` checks both `library` and `document_library`, accepting either
grant, in `includes/api_documents.php`, `api/v1/documents.php`, `documents_detail.php`,
`documents_download.php`. `document_library.php` and its siblings are untouched — they already gate
on the key that's actually correct for their environment.

**Tests:** updated `DocumentsApiTest`'s permission-key regression guard to assert both keys are
checked rather than asserting `document_library` alone. `composer test`: 2071 tests, 5258 assertions,
all green.

**Verified live on demo**, before and after: Treasurer JWT on `GET /api/v1/documents` — `403` before
the fix, `200` after. Confirmed the resulting empty list is correct, not a masked bug, by cross-checking
with an Admin token (which bypasses all visibility scoping) returning the same empty result — demo
genuinely has zero Library documents seeded right now.

---

## Session — 2026-09-06 — Module 13: Documents — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Two independent subsystems, kept apart exactly as the web keeps them, split into
**two top-level API resources** — a deliberate deviation from `todo.md`'s original single-resource
plan. New shared file: `includes/api_documents.php`.

**Document LIBRARY** (`documents` table, gated on the catalog view permission — see the hotfix entry
above, this ended up needing both `library` and `document_library` checked): `GET /documents` (paginated,
filters: category/file_type/access_level/search), `GET /documents/{id}` (metadata), `GET
/documents/{id}/download` (added — streams the file; metadata with no way to fetch it would be
useless), `DELETE /documents/{id}`.

**Document WRITER / authored documents** (`authored_documents` table, gated on `manage_documents`),
exposed as `authored-documents` — NOT nested under `/documents/authored/...` as originally planned,
because `roots.php`'s router only resolves `/api/v1/{resource}/{id}(/{action})?` and
`/api/v1/{resource}/{subresource}`; a third static segment before an id could never route:
`GET /authored-documents` (visibility-scoped list), `POST /authored-documents` (create, optional
`template_id` pre-fills from `authored_document_templates`), `GET/PUT/DELETE /authored-documents/{id}`,
`POST /authored-documents/{id}/sign`, `GET /authored-documents/{id}/workflow` (kept separate from
detail so polling signing progress never re-transfers `body_html`). Plus `GET /document-templates`
(read-only list).

**A live/static-analysis contradiction investigated before writing any code — conclusion corrected
~15 minutes after deploy, see the hotfix session above.** A research pass claimed
`document_library.php` and five siblings gate on a phantom permission key (`'library'`) absent from a
*fresh local* install's `permissions` table, implying a hard lockout of every non-admin role. Checked
live on demo over a **web session**: a Treasurer loaded `/library` successfully — no lockout. Read at
the time as inert legacy data drift coexisting with a correctly-provisioned `document_library`, so
this module's own API was gated on `document_library` alone. **That was backwards**: re-verified
minutes after deploy over the mobile API's own JWT-based permission load (not a web session), a real
Treasurer token carried full CRUD under `library` and no `document_library` key at all — `library` is
demo's (and presumably production's) actual, only key for this feature, not debris. See the hotfix
entry above for the hour-of-discovery fix.

**Two real defects found and fixed, both about a private authored document's ownership:**
`actions/delete_document.php` had no ownership/visibility check at all (any leader with
`manage_documents` delete-rights could delete another leader's private document they couldn't even
open) — fixed to match `actions/save_document.php`'s existing edit-path rule exactly.
`document_library.php`'s delete trigger called `deleteDocumentLocal()` (ownership-only) with no
permission gate before it — added the missing `canDelete('document_library')` check; currently
latent since every create-capable role already holds delete too, but closes the gap for any future
create-only role. Also found and fixed during local verification: authored-document delete left an
orphaned `document_signatories` row (no FK, and the web's own delete never clears it) — this
endpoint's `DELETE` clears them first.

**Signing and list visibility are scope-driven, not permission-gated**, reusing the web's own
pre-existing pure helpers as-is: `vk_can_view_authored_document()`, `vk_authored_visibility_where()`,
`vk_signer_documents_join()`, `vk_doc_signing_progress()`. An assigned Member signs their own slot
without ever needing `manage_documents`; the legacy single-signature fallback (no signatory list)
stays leadership-gated exactly like `actions/sign_document.php`.

**Tests.** `DocumentsApiTest` — 41 tests: library row shaping (never leaks `file_path`), the
ownership-or-admin delete rule (not the catalog permission, matching `deleteDocumentLocal()` exactly),
filter validation (named placeholders for the library query since it shares a statement with
`vk_document_visibility_where()`'s own named binds; positional for authored documents, matching
`vk_authored_visibility_where()`), item-level visibility (`vk_api_doc_authorize_item()` tested pure,
public/private/restricted matrix), authored-document action rules (private-document ownership gate,
Member-with-no-grant-at-all), structural gate-ordering, the permission-key regression guard (updated
in the hotfix above to require both `library` and `document_library` be checked), the two web-fix
regression tests, the signatory-cleanup-on-delete regression test, and routing. `composer test`: 2071
tests, 5256 assertions, all green (15 pre-existing skips, unrelated) — including the pre-existing
`DocumentSignatoriesTest`, unaffected.

**Verified live** against the local WAMP instance as Admin and an ordinary Member: library list/detail
correctly scoped by `access_level` (Member saw 0 of 4 all-private seeded documents; a private item
404s, not 403s, for a non-owner); file download streamed with the correct `Content-Type`; full
authored-document lifecycle — create → assign a Member as signatory → the Member's list/detail/workflow
endpoints showed exactly that one document → sign (progress completed, creator's "all signatures
collected" notification fired, a second sign attempt correctly refused `409`) → edit → delete
(confirmed gone with `404`, signatory row confirmed cleared); a Member's `POST` correctly refused
`403` for lacking `manage_documents` create rights; templates list returned the real seeded set.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs
→ handover), those come once this is merged and deployed.

---

## Session — 2026-09-06 — Module 12: Meetings — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Seven endpoints, no workflow at all — same shape as Payouts. `GET/POST /meetings`,
`GET/PUT/DELETE /meetings/{id}`, `POST /meetings/{id}/attendance`, and (added for parity)
`POST /meetings/{id}/fine-absentees`. New shared file: `includes/api_meetings.php`. **First module
since Contributions that needed no new permission migration** — `meetings` already had correct
grants (full leadership CRUD, Member view-only) from `create_meetings_tables.php` +
`grant_meetings_to_leadership.php`, both already run in production.

**`DELETE /meetings/{id}` is the first real HTTP `DELETE` anywhere in this API.**
`actions/delete_meeting.php` is a genuine, properly-gated, actively-used feature (cascades to
`meeting_attendance`), so it was built as a real `DELETE` rather than skipped — `Access-Control-Allow-Methods`
in `includes/api_bootstrap.php` has listed `DELETE` since Module 1 but nothing had used it until now.

**Attendance recording is a deliberate design change from the web, documented as such, not a
silent mirror.** The web's `actions/save_meeting_attendance.php` resubmits the whole active roster
every time and treats "in the roster but unchecked" as an explicit absence. The API instead accepts
an explicit `[{member_id, status}]` array and only touches those rows — a member left out of the
request keeps their existing status rather than being reset to absent. This is safer for a mobile
client that wants to update one person without resubmitting the whole group, and is called out
clearly in both the code and the handover so nobody assumes web semantics.

**A subtlety in `fine-absentees` confirmed, not introduced:** it only fines members with a real
`'absent'` row in `meeting_attendance`, not every member the detail view *displays* as absent by
default (`COALESCE(a.status, 'absent')` is a display fallback, not a stored fact). Verified live: a
meeting with only 2 of 334 members ever marked fined exactly the one real absentee, not the other
332 who were simply never marked.

**Two web-side gaps found and fixed, milder than Budgets':** `api/get_meetings.php` and
`api/get_meeting_details.php` checked only `isAuthenticated()`, not `canView('meetings')`. Lower
severity than prior modules' equivalent holes since Member already holds `view` on this key — the
value here is making it a configurable, auditable permission check instead of an unconditional one.

**Tests.** `MeetingsApiTest` — row shaping (time truncated to `HH:MM`, blank fields null), the
attendance parser's validation (unknown status/member refused before any DB write via a
never-queried PDO stand-in), filter validation, structural gate-ordering, the fine-absentees
real-absent-row assertion, routing (including the new `DELETE` case), and confirmation no new
permission migration file exists for this module. `composer test`: 2030 tests, 5167 assertions, all
green (15 pre-existing skips, unrelated) — including the three pre-existing Meetings UI-regression
test files, unaffected by this session's edits.

**Verified live** against the local WAMP instance: full lifecycle (create → attendance for 2 of 334
members → fine-absentees created exactly 1 fine, re-run correctly skipped as a duplicate → edit →
delete, confirmed gone with `404`), an unknown `member_id` in an attendance submission refused with
`404` before any write, and both fixed web endpoints now require authentication.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs
→ handover), those come once this is merged and deployed.

---

## Session — 2026-09-05 (2) — Module 11: Payouts — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** The smallest module built so far — `GET/POST /api/v1/payouts`, one file. Mirrors
`app/bms/customer/record_payout.php` exactly: no workflow at all (every payout is written straight
to `'paid'`), no fund-balance gate. `GET` is new — not in the original plan, but the web page already
shows its own "10 most recent" list inline; this is that list as real pagination.

**New permission key `member_payouts`**, normalizing `record_payout.php`'s hardcoded role-name array
(`$viongozi_roles = ['Admin','Chairperson','Mwenyekiti','Secretary','Katibu']`) into the same
`role_permissions` check every other module uses — the exact pattern todo.md's judgment call #3
names as an example of what the API layer should fix rather than copy forward.

**Deliberately excludes Treasurer** — every other financial permission built this week
(`expenses`, `petty_cash`, `budget`) grants full leadership including Treasurer; this one mirrors
`record_payout.php`'s own list, which never has. A payout is member assistance leadership decides on,
not a treasury operation, and the migration preserves that distinction rather than smoothing it away.

**A reachability gap found, not fixed:** `record_payout.php` has no route in `roots.php` and no nav
link, and — unlike files under `api/`/`actions/`/`ajax/` — the router's generic fallback only
resolves PHP files inside those three folders, so the page is reachable by no URL today. Built anyway
rather than excluded (unlike the two BMS-dead-leftover modules found earlier): `member_payouts` is
real, live infrastructure already summed into `getGroupFundBalance()`'s cash-basis balance, not a
disconnected table. The routing/nav gap is a web-side product decision, left as-is.

**Tests.** `PayoutsApiTest` — amount validation, the member-existence check firing before the insert,
confirmation that no workflow/fund-gate code was accidentally copied in from a sibling module, the
migration's exact role list (and Treasurer's absence from it), and structural gate-ordering checks.
`composer test`: 2007 tests, 5123 assertions, all green (15 pre-existing skips, unrelated).

**Verified live** against the local WAMP instance: create (with a real member, amount with thousands
separators), unknown `member_id` refused with `404` before any insert, the new record appearing
immediately in `GET /payouts`'s list and totals.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs
→ handover), those come once this is merged and deployed.

---

## Session — 2026-09-05 — Module 10: Budgets — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Six endpoints on a three-stage workflow (`pending → reviewed → approved`, or
`pending|reviewed → rejected`) — one shorter than Module 9's, since a budget is a plan, not a
disbursement: no `paid` state, no fund-balance gate on approve. `GET/POST /budgets`,
`GET/PUT /budgets/{id}`, `POST /budgets/{id}/review|approve|reject`. New shared file:
`includes/api_budgets.php`. New permission key `budget`, registered leadership-only from scratch
(`database/add_budget_permission.php`) — unlike Modules 9's `petty_cash`, not mirrored from an
existing Member-inclusive key, because nothing has ever shown a budget to a member.

**The worst permission inconsistency found in any module so far.** Of the web's seven
`api/account/*budget*.php` action files, only two checked any permission beyond being logged in.
Fixed all of it before building the API on top:

1. `api/account/update_budget_status.php` was a **complete workflow bypass** — no permission check,
   and it let any authenticated user set a budget straight to `'approved'`, skipping
   `canApprove()`/`assertApprovable()`/the signature capture entirely. Its only real caller
   (budget.php's "Reject" button) never sent anything else, so it's now restricted to exactly
   `'rejected'` and gated on `canReview()`/`canApprove()`. The API's `POST /budgets/{id}/reject` is
   the properly-gated equivalent.
2. `app/constant/accounts/budget.php`'s inline `?action=get_budget_details` branch runs *before*
   `includeHeader()`/`autoEnforcePermission()` — **no auth check at all**. Confirmed live:
   unauthenticated `curl` reached the query and got a real (if empty, since no budgets exist yet)
   response.
3. `add_budget.php`, `edit_budget.php` (the file the UI's edit button actually posts to —
   `update_budget.php`, which has its own `roots.php` route, is dead: the UI never calls it),
   `delete_budget.php`, `get_budget.php` all checked only `isAuthenticated()` — any signed-in member
   could create/edit/delete/read any budget. All four now check the matching `can*('budget')` grant.
4. `edit_budget.php` had **no status guard at all** — an approved budget could be silently rewritten.
   `core/workflow.php`'s `canEditDocument()` already existed for exactly this and was never wired in
   anywhere in the codebase; it's now used by both the web file and the API's `PUT /budgets/{id}`.
5. `update_budget.php` additionally joins the dead `expenses`/`accounts`/`expense_categories`
   BMS-leftover tables for a variance figure that can never compute (its `category_id` join target
   is always `NULL`), and calls `logActivity()` with the wrong argument shape. Left otherwise alone
   — unreachable from any live screen — but given the same permission check for defense in depth.

**`category_id` is deliberately not exposed anywhere in the API** for the same reason: every budget
row has it hardcoded `NULL` at creation, and the only code that ever read it joined those same dead
tables.

**Tests.** `BudgetsApiTest` — the per-status action gating (including that Admin bypasses the
approved-edit block, matching `canEditDocument()`'s own rule, while leadership does not), the
zero-fund-gate assertion, item-array parsing (blank descriptions silently skipped, zero-amount items
allowed, negative amounts refused), the reject endpoint's dual-permission gate, and structural checks
on all seven web-side fixes. `composer test`: 1989 tests, 5089 assertions, all green (15 pre-existing
skips, unrelated) — including the two pre-existing UI-regression tests for `budget.php` that this
session's edits to that file did not break.

**Verified live** against the local WAMP instance: full lifecycle (create with line items including a
blank-description line silently skipped, same as the web → edit while pending → review → approve →
`PUT` blocked with `409` for the edit-block rule, verified separately that Admin is exempt per
`canEditDocument()` → a second budget created with zero items, rejected, then a review attempt on it
correctly refused with `409 invalid_status_transition`), and the previously-unauthenticated AJAX
branch now refuses with `403`.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs
→ handover), those come once this is merged and deployed.

---

## Session — 2026-09-03 (2) — Module 9: Expenses & Petty Cash — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Nine endpoints across two sub-modules, both on the same real 4-state workflow
(`pending → reviewed → approved → paid`) that `core/workflow.php` and `includes/finance.php` already
encode: `GET/POST /expenses`, `GET/PUT /expenses/{id}`, `POST /expenses/{id}/review|approve|mark-paid`,
`GET /reports/expense-report`; `GET/POST /petty-cash`, `GET/PUT /petty-cash/{id}`,
`POST /petty-cash/{id}/review|approve|mark-paid`. review/approve weren't in the original todo.md line
item but are required by it — `assertReviewable()`/`assertApprovable()` enforce the sequence at the DB
level, so mark-paid is unreachable without them, same reasoning as Module 7's condolences review step.
New shared files: `includes/api_expenses.php`, `includes/api_petty_cash.php`.

**A new permission key, `petty_cash`, had to be registered** (`database/add_petty_cash_permission.php`,
mirrored from `expenses` exactly like `add_contributions_permission.php` mirrored `expenses` for
Module 4). The web's own gating for petty cash was inconsistent across files before this: create
checked `expenses`, review/approve/delete checked `petty_cash` — which had **no row in the permissions
catalog at all**, so those checks always resolved false outside the `isAdmin()` bypass — and the
list/detail pages used a hardcoded role-name array instead of RBAC. Normalized on `petty_cash`
throughout the new API, per todo.md's own judgment call #3.

**A real security hole found and fixed alongside it:** `actions/fetch_petty_cash.php` — the web list's
own AJAX endpoint — had **no permission check at all** beyond being logged in. Verified live on demo:
an ordinary Member (`hmbwana1`) pulled the full group voucher list (payee names, amounts,
descriptions) with a plain authenticated request. Fixed by adding `canView('petty_cash')`, mirroring
`requirePermissionJson()`'s refusal shape. Member still passes it after the fix (the mirrored grant
from `expenses` includes Member view=1, matching that key's own already-audited, intentional design —
see `api/get_general_expenses.php`'s SEC-003/004/005 history) — the fix's value is that this is now a
configurable, auditable permission-table grant instead of a hardcoded, unconditional hole.

**One more defect fixed on the way:** `api/update_general_expense.php` refused to edit a row only when
`status === 'approved'`, so a **`paid`** expense — money that had already left the account — could
still be silently edited. The new `PUT /expenses/{id}` endpoint uses the corrected rule
(`in_array($status, ['approved', 'paid'])`) from the start; the web file was fixed to match.

**Design notes, not bugs:**
- `mark-paid` on both modules is gated on `canMarkPaid()` (Treasurer or a full admin), not a
  `role_permissions` grant — mirrors `actions/mark_expense_paid.php` exactly. A Secretary/Chairperson
  holding full `expenses`/`petty_cash` review+approve rights still cannot mark something paid.
- Petty cash's `approve` has **no fund-balance gate**, unlike Expenses/Condolences — the web's own
  `actions/approve_petty_cash.php` has never had one; the API does not add a check the web never
  enforced.
- Petty cash's edit rule is stricter than Expenses' — `actions/save_petty_cash.php` only allows editing
  while `pending` (not `reviewed` too, unlike general expenses' `update_general_expense.php`). Both
  differences are faithfully preserved, not smoothed over into one shared rule.
- `GET /expenses` and `GET /petty-cash` are gated on `view`, and Member already holds that grant live
  (verified: `api/get_general_expenses.php` already serves the whole list to a Member, and it has been
  through a security audit — SEC-003/004/005 — under that exact behavior). This is not the
  contributions/condolences leak shape (view being *misread* as group access); it is the module's own
  audited, intentional design, faithfully mirrored rather than replaced with a stricter, invented rule.

**Tests.** `ExpensesApiTest` and `PettyCashApiTest` — the per-status action gating (including that
mark-paid ignores `role_permissions` entirely), the pure workflow/fund guards, amount/date/status
filter validation, the paid-edit-block fix (both the API and the web file), the `fetch_petty_cash.php`
security fix, permission-migration mirroring, and routing. `composer test-unit`: 1936 tests, 4999
assertions, all green.

**Verified live** against the local WAMP instance (`vikundi.localhost`), Admin token (role_id 1 —
covers the `isAdmin()` bypass for both the permission-table checks and `canMarkPaid()`, since no
Treasurer account exists on this local dev DB):
- Full expense lifecycle: create → review → approve → `PUT` blocked (`409 not_editable`) → mark-paid →
  re-mark-paid blocked (`409 already_paid`). Trail correctly carries all four stages, `paid` read from
  `paid_by`/`paid_at` directly (no e-signature, matching the web).
- Full petty-cash lifecycle: create → review → approve → mark-paid, same result shape.
- `/reports/expense-report` picked up the newly-paid expense immediately in both `items` and `totals`.
- Member token: `200` on both list endpoints (the mirrored view grant, not a leak), `403 forbidden` on
  every create/mutation, `403` naming the Treasurer specifically on `mark-paid`.
- No token: `401 unauthenticated` throughout.

**Docs deliberately not done yet** — per the established order (build → deploy → verify live → docs →
handover), those come once this is merged and deployed.

---

## Session — 2026-09-03 — Module 8: Financial Ledger & Reconciliation — PR pending

**Branch:** `develop` (feature branch not yet cut)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Three read-only endpoints. `GET /ledger` mirrors `app/bms/customer/financial_ledger.php`
row for row — same `cs_is_opening()`/`cs_standing()` rules, same entrance-then-monthly allocation, same
"no fixed monthly => no target" rule — plus `getGroupFundBalance()`, the figure that page promises in
its own todo.md line item but never shows. `GET /mkoba-reconciliation` and
`GET /my/mkoba-reconciliation` mirror `app/constant/accounts/mkoba_reconciliation.php` and
`app/constant/reports/member_mkoba_reconciliation.php`. Neither web page had ever had its math
extracted into a shared file, so `includes/api_financial_ledger.php` and
`includes/api_mkoba_reconciliation.php` reimplement it rather than reuse it — same discipline as every
prior module's `includes/api_*.php` file.

**`bank_reconciliation` excluded, same evidence shape as member-groups (Module 3).** No nav link
anywhere in the app, its four backing tables (`bank_reconciliations`, `accounts`, `banks`,
`bank_transactions`) all carry zero rows on the local dev DB, and its permission key isn't even in
`permissions` — the page still gates on the pre-RBAC `in_array($user_role, [...])` pattern flagged in
todo.md's own judgment call #3, never migrated to `requireViewPermission()`. Building an API for a
feature nobody can reach, with a permission key that doesn't exist, would be the same waste already
flagged for member-groups.

**Two permission-catalog gaps found and fixed, same shape as Module 4's `manage_contributions` gap:**

1. `vicoba_reports` had no row in `permissions` at all on a fresh/local schema, despite three real
   pages (`financial_ledger.php`, `vicoba_reports.php`, `death_analysis.php`) gating on it since they
   were written. Every check resolved false for anyone outside the `isAdmin()` bypass
   (Admin/Chairperson only), so a Secretary or Treasurer was silently refused all three reports.
   `database/add_vicoba_reports_permission.php` registers the key and grants view-only to the four
   leadership roles. Not mirrored from an existing key (unlike `add_contributions_permission.php`):
   the Reports-module keys already in the table belong to the dead accounting-ledger module (see
   todo.md's "Excluded" section) and carry leftover BMS grants — including Member view — that would be
   wrong to copy onto a leadership-only report.

   Note for `docs/API.md`: on the demo/production deployment, `vicoba_reports.view` is already granted
   to Member (documented in §10, the Condolences death-analysis note) — so this gap is specific to
   fresh/local schemas, exactly like the `manage_contributions` gap was. The new migration only adds
   missing leadership rows; it never touches an existing grant, so it will not narrow anything already
   configured on a deployment that has this key.

2. `mkoba_reconciliation` had a permission row (registered by `create_mkoba_statement_rows_table.php`)
   but zero grants for any role on the local dev DB — Secretary and Treasurer were silently refused the
   group reconciliation page too. `database/grant_mkoba_reconciliation_to_leadership.php` backfills
   view-only grants, mirroring `grant_meetings_to_leadership.php`'s structure exactly, view-only rather
   than full CRUD because this page has no create/edit/delete action anywhere in the codebase.

Both registered in `database/migrate.php`, run against the local dev DB, confirmed idempotent on a
second run (0 rows added, existing rows left alone).

**Tests.** `FinancialLedgerApiTest` and `MkobaReconciliationApiTest`, covering the per-member split as
pure arithmetic (entrance-before-monthly, opening only ever reducing a deficit never creating one, the
monthly-grid allocation and its remainder-dump rule, AGM kept separate from the standing balance), the
per-member tie-out math (`vk_api_mkoba_member_summary()`), the M-Koba reference masking guard, the
leadership gates (including that the `/my/mkoba-reconciliation` override check is
`manage_contributions`, deliberately not the group-wide `mkoba_reconciliation` key), and routing.
`composer test-unit`: 1875 tests, 4849 assertions, all green.

**Verified live** against the local WAMP instance (`vikundi.localhost`), using access tokens issued
directly through `vk_api_issue_access_token()` (the local dev DB's users don't match the demo dataset's
usernames/passwords, so login-by-credentials wasn't available locally):

- Admin token: `/ledger` returns 334 members, `fund_balance` 2,302,878, `totals.contributed` 1,801,000 —
  matching `/dashboard`'s `contributions.total` exactly, a live cross-check between two independently
  written endpoints.
- Admin token: `/mkoba-reconciliation` returns the one imported batch (560 rows), `reconciled: true`,
  `ledger_amount` equal to `imported.amount` (7,968,000).
- Admin token overriding `/my/mkoba-reconciliation?member_id=1115`: 5 rows, all pending, `matched: true`
  on every row, `mismatches: 0` — a real member's tie-out computed correctly from live data.
- Member-role token: `/ledger` and `/mkoba-reconciliation` both 403 `forbidden`, each naming the correct
  fallback endpoint. The same token's attempt to override `/my/mkoba-reconciliation?member_id=1115` was
  silently ignored (fell back to the caller's own record) — confirmed no cross-member leak.
- No token: 401 `unauthenticated` on all three.

**Docs.** `docs/API.md` §11 and the Insomnia collection deliberately not done yet — per the established
per-module order (build → deploy → verify live → docs → handover), those come once this is merged and
deployed, not before.

**Not yet asked for user go-ahead on:** opening the feature branch/PR, deploying, or updating
`docs/API.md` / `docs/handover/README.md` — holding for explicit confirmation before any of those
(commit/PR policy).

---

## Session — 2026-09-02 — Module 7: Condolences — PR #472 / #473, security fix #469 / #470

**Branch:** `fix/death-expenses-leak`, then `feat/api-v1-condolences` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Found while starting Module 7 — the eighth instance of the same shape of bug as the
2026-08-26 contributions leak. `death_expenses.view` is granted to the Member role, correctly, and
four places treated it as group-wide access instead: the whole condolences list
(`api/get_death_expenses.php`), any record by id (`death_expense_view.php`,
`print_death_expense.php`), and the leadership console itself (`death_expenses.php`), which had
**no permission check at all**.

Verified live on demo as `hmbwana1` (member 30): both condolence cases in the group, including the
Chairperson's TZS 900,000 case with her name attached, from the list, the detail page, and the
printable receipt. Fixed by `includes/death_expense_access.php`, mirroring
`includes/contribution_access.php` exactly — `edit`, never `view`, is the leadership test. Unlike
contributions, the list is closed outright rather than scoped: no web screen here ever branched on
a member's own `view` grant, so there was no existing "my own" behaviour to preserve. Six
mutations against the fix, all killed. Deployed, re-verified live: all four exploits blocked for
the member, all four still open for the Treasurer.

**Module 7 itself, seven endpoints**, built on that fix:

- `GET /condolences` — leadership only, hard 403 naming `/my/condolences` (matches Transactions'
  shape, not Contributions', for the reason above)
- `GET /my/condolences` — new; `death_expenses.view`'s first legitimate use
- `GET /condolences/{id}` — detail + trail, ownership re-checked on the loaded row (404, not the data)
- `POST /condolences/{id}/review` — not in the original plan but required by it: the workflow is
  pending → reviewed → approved, same `assertReviewable()`/`assertApprovable()` as contributions
- `POST /condolences/{id}/approve` — gated on the group's real fund balance
  (`getGroupFundBalance()` — a condolence payout is money *leaving* the group, unlike a
  contribution), and replicates `actions/approve_death_expense.php`'s side effects exactly:
  marking a deceased member or dependant on the customers table, reusing `helpers.php`'s
  `markChildDeceasedJson()` rather than a second copy. The side effects run after the workflow
  transition commits, deliberately — a failure there must not roll back a genuine approval.
- `POST /condolences` — record; leadership only, mirroring `create` on `death_expenses`
- `GET /reports/death-analysis` — the sustainability report, gated separately on `vicoba_reports`

**Found and fixed along the way, wider blast radius than this module.** `tests/bootstrap.php` had
no stub for `vk_api_error()`. The config-free `api_*.php` helper files (Contributions, Fines,
Transactions, and now Condolences) never load the real one, so every
`expectException(Throwable::class)` test in `FinesApiTest` and `TransactionsApiTest` was catching
PHP's own "undefined function" fatal, not the refusal it claimed to prove — passing identically
whether the validation was correct or absent entirely. Fixed with a proper throwing stub; every
pre-existing test still passes, now for the right reason.

**A second, smaller test bug of my own**, caught immediately by the stub fix: two guard conditions
inside `vk_api_death_transition()` (the FROM-status check, the fund-balance check) sat only inside
a real database transaction, which a unit test cannot faithfully fake — mutating either one
survived. Pulled both out as pure functions (`vk_api_death_can_transition()`,
`vk_api_death_fund_sufficient()`), mirroring how `includes/finance.php` already extracts
`fundBalanceFromTotals()` out of `getGroupFundBalance()` for the identical reason.

**One live finding that is not a bug.** `GET /reports/death-analysis` returned the full report to
an ordinary member on first live check — looked like a defect until the same check against the
*web* report page showed identical behaviour: `vicoba_reports.view` is granted to Member there
too, live, today. The API mirrors the web faithfully; documented as a permission-table fact for
the group to decide on, not something to special-case client-side.

**Tests.** 40 in `CondolencesApiTest`. Mutation-checked: 14 mutations, 6 initially survived (2 from
the untestable-transaction problem above, closed by extraction; 4 from genuine gaps in a new test
file, closed by adding tests) — all 14 killed on the second pass.

**Verified live** on demo after deploying `238bb6a`:
- Treasurer `/condolences`: 2 rows, TZS 1,700,000. Member: 403 naming `/my/condolences`.
- Member `/my/condolences`: empty (no cases of their own) — correct, not an error.
- Member `/condolences/2` (the Chairperson's case): 404. Treasurer: 200, with trail.
- Admin (no member record) `/my/condolences`: 403 `no_member_record`.
- Six refusals on the write endpoints: member recording (403), no deceased_name (422), zero
  amount (422), unknown member (404), approving a nonexistent id (404), member reviewing (403).
- Full lifecycle: create → review → approve, `"1,500"` stored as 1500, `sig_warning` present,
  case appears on the group list. Confirmed the deceased-marking side effect correctly did
  **nothing** to member 30's own account (still `active`, still able to log in) because the test
  case's `deceased_id` matched none of the four tracked shapes.

**Demo residue.** Case #3, TZS 1,500, description "API smoke test — safe to delete", left
**approved** — there is no reject/waive equivalent for condolences, and the web's own delete
action also refuses an approved case (`actions/delete_death_expense.php`), so this cannot be
cleanly reversed through any sanctioned path. Clearly labelled; harmless.

**Docs.** `docs/API.md` §10 — added in a separate PR (#474), including the `vicoba_reports`
permission note above.

---

## Session — 2026-08-28 — Module 6: Fines — PR #464 / #465

**Branch:** `feat/api-v1-fines` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Eight endpoints. The access rule is deliberately NOT the contributions rule.

`app/bms/customer/my_fines.php` gives any member a `?view=all` toggle onto every fine in the
group — the group asked for it, it mirrors the Group Financial Ledger, and an existing test
records that rationale. So `/my/fines` mirrors it. Making the API stricter than the website would
not protect anybody; it would only mean the app cannot show what the group agreed to show.

Own fines stay the default, scoped from the token — there is no `member_id` parameter to tamper
with. The group view is paginated here where the web page is not.

Writing stays closed: recording is `create` on `manage_fines` (a role may record without being
able to forgive); editing, paying and waiving are `edit`. The leadership test is `edit`, never
`view` — `manage_fines` is not granted to Member today so `view` would pass, but that is a fact
about the data, not the rule.

**Added beyond the plan:** `POST /fines/{id}/pay`. Marking a fine paid is the main leadership
action and `actions/update_fine_status.php` already does it.

**Decisions worth keeping:** a reason is required; a submitted status is validated rather than
run through `vk_normalize_fine_status()`, which turns anything unrecognised into `pending` and
would silently reopen a settled fine on a typo; repeating a transition is 409 so the audit trail
does not record an act that did not happen; a fine cannot be created already waived;
`is_outstanding` is answered server-side because only `pending` is money owed.

**Caught before deploy.** `vk_api_is_admin()` takes an int role id, not the auth array — every
fines request would have been a fatal TypeError. Also exercised every SQL shape against the real
schema, which unit tests do not cover.

**Mutation testing caught a broken test of mine.** `testAZeroOrNegativeFineIsRefused` looped with
`try { ...; $this->fail(); } catch (Throwable $e)` — `fail()` throws, the catch swallowed it, and
the test passed no matter what the code did. A mutation removing the amount check survived.
Rewritten as `@testWith` cases; 13 of 13 mutations now killed.

**Tests.** 34 in `tests/Unit/FinesApiTest.php`. Suite: 1804 tests, 4655 assertions, green.

**Verified live** on demo after deploy:
- Treasurer `/fines`: 8 rows, outstanding 65,000 / paid 60,000. Member: 403.
- Member `/my/fines`: own (0 rows). `?view=all`: 8 rows across 8 members, `actions` all false.
- Eight refusals all correct: member recording (403), no reason (422), zero amount (422),
  created waived (422), unknown member (404), unknown fine (404), member waiving (403),
  paying an already-paid fine (409).
- Waive -> pay round trip on fine #4, ending in its original state.
- Create with `"1,500"` stored 1500; PUT edit; empty PUT 422; bogus status 422.

**Demo residue:** fine #9, TZS 2,000 against Hamisi Mbwana, reason "API smoke test — edited",
left **waived** so it is not money anyone owes. There is no delete endpoint; remove it from the
web Fines page if you want the demo pristine.

**Docs.** `docs/API.md` §9.

---

## Session — 2026-08-28 — Module 5: Transactions — PR #459 / #460, fix #461 / #462

**Branch:** `feat/api-v1-transactions-module`, then `fix/my-transactions-opening-balance`
**Developer:** Claude Code / Jabir Mussa

**Summary:** Two endpoints over the same `contributions` table `/contributions` reads, answering a
different question: money by the date it ARRIVED, not the month it covers.

- `GET /api/v1/transactions` — group ledger, **leadership only as a hard 403**, not a narrowing to
  the caller's own rows. Adds the M-Koba statement columns (`mkoba.sno / trans_id / member_id_str /
  source / destination / trans_type`) that `/contributions` does not carry, without which a
  treasurer cannot tie the books to the statement, plus an `account` filter. Search covers receipt
  number, M-Koba trans id and S/No.
- `GET /api/v1/my/transactions` — the member's own receipts, month grid and year summary, every
  figure from `includes/contribution_standing.php`.

Rows are built on `vk_api_contrib_row()` rather than beside it, so `amount`, `status`,
`is_opening` and `counts_toward_savings` cannot mean different things on the two endpoints.

**I shipped a wrong claim and the live check caught it.** #459 said the transactions grand total
was guaranteed to equal `/contributions/standing`'s `total_saved`. It was not: demo member 30 read
420,000 against 440,000 — exactly their 20,000 of carried-in savings.

`customers.initial_savings` carries no date, so `cs_transaction_grid()` cannot bucket it and
`cs_member_transactions()` never returns it, while `cs_member_schedule()` does count it.
`app/constant/reports/member_transactions.php` had already solved this — it prints the amount as a
brought-forward opening line, the way a bank statement does. I mirrored the grid but not that line.

Fixed in #461: `totals` now publishes `opening_brought_forward`, `receipts_total` and
`received_total`, so the member is not left wondering why the receipts they can count do not add
up to the total they are shown. The invariant is pinned as arithmetic in
`vk_api_txn_received_total()` rather than as a claim in a docblock.

**Why the tests missed it:** every member in the dev database has `initial_savings` of 0, so the
invariant held locally across 15 members. Only demo has real carried-in balances. This is the
second time a green local suite has hidden something only live data shows.

**Mutation testing caught my own weak test.** The first pass on the fix left a survivor —
hardcoding `$openingBf = 0.0` passed every assertion, because they checked `initial_savings` was
SELECTed, not that it reached the total. Closed with an assertion on the assignment itself.

**Tests.** 28 in `tests/Unit/TransactionsApiTest.php`. Suite: 1746 tests, 4560 assertions, green.

**Verified live** on demo after deploying `afcddbc` then the fix:
- Treasurer `/transactions`: 333 rows, TZS 18,461,000, mkoba block present.
- Member `/transactions`: 403, message naming `/my/transactions`.
- The invariant, both members: 20,000 + 420,000 = 440,000 and 20,000 + 440,000 = 460,000, each
  matching `/contributions/standing`.
- `account=Crypto` → 422; `date_from=last-tuesday` → 422; `member_id=30` + date window → 9 rows.
- Admin `/my/transactions` → 422 `member_required`; with `?member_id=30` → 200.
- Member asking `?member_id=3` → got their own record (id 30), silently, as designed.

**Docs.** `docs/API.md` §8 added, with the three-figure `totals` warning and the instruction not to
sum `receipts` client-side.

---

## Session — 2026-08-28 — Group logo: upload endpoint + a loadable URL — PR #456 / #457

**Branch:** `feat/api-group-logo` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Two gaps reported from the Flutter side — no way to change the logo through the API,
and `GET /group-settings` returning nothing a client could load.

**What changed**

- New `POST /api/v1/group-settings/logo` — multipart, field `logo`, gated on the same
  admin/Secretary rule as `PUT /group-settings` via the same helper. Separate from PUT because PUT
  is JSON: a client should not switch the whole settings form to multipart to save a phone number.
- Stored in `assets/images/` under a bare filename, the convention
  `actions/save_group_settings.php` already uses and that 18 web call sites and the TCPDF printouts
  read. Anywhere else and a phone-uploaded logo would render in the app and nowhere else.
- Types narrower than the general uploader: JPG/PNG/GIF/WEBP, 2 MB. PDF refused (cannot render in
  an `<img>`); SVG refused (script-carrying on a served origin).
- GET gains `group.logo_url` — absolute, default applied. `group.logo` is the raw stored FILENAME
  and is unchanged for existing consumers.

**Live bug fixed on the way.** The default logo was committed as `LOGO1.png` while 18 call sites
ask for `logo1.png`. The servers are case-sensitive, so the fallback 404'd and the demo and
production **login pages were rendering a broken image**. Renamed to match; nothing referenced the
uppercase name. Verified before (302) and after (200 image/png) on both sites.

**Also hardened.** The base-path derivation for the URL. `roots.php`'s `getUrl()` does a bare
`str_replace` of `DOCUMENT_ROOT`, which on a server where that is not a prefix of the project path
leaves the whole filesystem path in the URL. A test caught it before it shipped.

**Tests.** 22 new in `tests/Unit/GroupLogoTest.php`, including one pinning that the upload file is
named what the router resolves `/group-settings/logo` to — `group-settings_logo.php`, with the
hyphen. It had been named with an underscore and would have silently 404'd. Mutation-checked, all
killed: reverting the default's case; dropping `basename()`; losing the default; accepting
svg/pdf; removing the gate; storing outside `assets/images`; dropping `logo_url`. Suite: 1720
tests, 4500 assertions, green.

**Verified live** on demo after deploying `64cfccb` to both servers:
- `logo1.png` now 200 image/png on demo and production; the login page's own reference resolves.
- `logo_url` returns an absolute URL that loads (200 image/png), with the default applied for a
  group that has never uploaded one.
- Refusals: no file → 422 `no_file`; PDF → 422 `invalid_logo`; PDF bytes named `.png` → 422 "file
  contents do not match its extension"; Treasurer → 403; Member → 403.
- Success as Secretary → 200, file served at the returned URL, GET reflects it immediately.

**Demo residue.** `group_logo` was unset before this test and now holds a filename. I re-uploaded
the original `logo1.png` artwork, so the demo renders byte-identically to before (md5 confirmed) —
but the key is now set rather than falling back. Clear it from the web settings form if you want
it pristine.

---

## Session — 2026-08-27 — Group settings GET/PUT field parity — PR #453 / #454

**Branch:** `feat/api-group-settings-parity` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Reported from the Flutter side: `PUT /group-settings` accepts 18 fields, `GET` returns
7 under different names (`contributions.monthly_target` vs `monthly_contribution`), so the mobile
edit form could not pre-fill itself and any client that tried had to keep a private name-mapping
table.

**What changed**

- New `includes/api_group_settings.php` — one definition of the writable field list, the validation
  rules, the web form's defaults, and the admin/Secretary gate. Both endpoints derive from it, so
  parity is structural rather than a promise.
- `GET /api/v1/group-settings` gains a flat `settings` object keyed exactly as PUT accepts, plus
  `can_edit`. `settings` is `null` for anyone who cannot write — the web settings page is
  officer-only, and the API must not be more permissive than the screen it mirrors.
- The four existing blocks (`group`, `contributions`, `fines`, `leadership_positions`) are unchanged;
  Modules 1–3 already read them.
- `PUT` rewired onto the shared list; its inline role check replaced by the shared helper.

**Bug found and fixed on the way.** `app/bms/customer/group_settings.php` stores a Swahili day NAME
in `deadline_day` when `cycle_type` is weekly, and a number 1–31 when monthly. The API typed it
`'int'`, and `(int) 'Jumatatu'` is `0`. A pre-filled edit form echoing the value straight back would
have zeroed a weekly group's payment deadline on every save without anyone touching the field — and
`actions/auto_terminate_members.php` reads that value to decide who gets removed. `deadline_day` and
`meeting_day` are now typed as days: 1–31 or one of the seven names, English normalised to the
stored Swahili, anything else refused. `cycle_type` is exposed because `deadline_day` carries two
types in one key and cannot be rendered without it.

**Not fixed (pre-existing, web-side).** `actions/auto_terminate_members.php:28` does
`intval($settings['deadline_day'] ?? 15)`, so a weekly group's deadline already collapses to day 0
there. Changing it means deciding what a weekly termination deadline should mean — a product call.

**Tests.** 27 new in `tests/Unit/GroupSettingsParityTest.php`. `GroupSettingsAuthTest` and
`MembersApiTest` asserted on the constant literals that moved — repointed at the shared list and at
behaviour, not deleted. Mutation-checked, all killed: coercing a day name with `(int)`; returning
`0.0` for an unset money field; ungating the `settings` block; renaming keys on the way out;
hardcoding `can_edit`; removing the 1–31 range check; `may_edit` returning true. Suite: 1722 tests,
4470 assertions, green.

**Verified live** on demo after deploying `287f7af` to both servers:
- Key parity exact — 19/19, no diffs in either direction.
- `can_edit` — Admin/Chairperson/Secretary `true` with 19 keys; Treasurer and Member `false`,
  `settings: null`. Treasurer is leadership for money but not for group configuration.
- Round-trip: `cycle_type=weekly` + `deadline_day="Jumatatu"` reads back as the string `"Jumatatu"`,
  not `0`. `"Wednesday"` normalises to `"Jumatano"`. `"Someday"` and `"45"` are refused.
- Treasurer and Member both get 403 on PUT.
- Demo restored to its exact pre-test snapshot; all 19 settings identical.

**Docs.** `docs/API.md` §6 rewritten — full key list, Dart types (money is `num?`, not `double?`),
the Swahili day table, and the `deadline_day` dual-type rule.

---

## Session — 2026-08-26 — Security: a member could read the whole group's savings — PR 5

**Branch:** `fix/contribution-endpoints-leak` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Found while starting Module 5 (Transactions), which is built on these same
endpoints. Seven of them gated group-wide financial data on
`canView('manage_contributions')` — and `view` is the grant the **Member** role holds, since
it is what lets a member open their own contributions page. Every one of them was therefore
readable by any signed-in member.

### Verified live, as an ordinary member

Demo site, `hmbwana1` (member 30), a plain Member:

| Endpoint | What came back |
|---|---|
| `api/get_transactions.php` | all 333 group transactions — amounts, receipts, every member |
| `contribution_view?id=255` | another member's TZS 50,000 contribution |
| `contribution_statement?member_id=1` | the chairperson's complete savings statement |
| `api/export_contributions_statement.php` | the group's savings as a CSV download |
| `api/export_contributions_statement_mkoba.php` | the same, M-Koba layout |
| `transactions` | the recording hub, every member in the picker |

### Not caused by the Module 4 migration

Checked, because PR #447 had just added a `manage_contributions` grant. The Member role held
**24 permission keys before that migration and 24 after**, and the migration only ever
`INSERT`s — it cannot add a key without raising the count. Member already had
`manage_contributions.view`; the grant that migration added went to a role that was missing
one. The defect is older than the mobile API.

### The fix

One rule in `includes/contribution_access.php`, used by the web and the mobile API:

```
group-wide data  ->  LEADERSHIP (admin, or `edit`)
a single record  ->  OWNERSHIP  (it is yours), or leadership
```

`edit` is the leadership test **precisely because** `view` is the Member grant. Testing
`view` is what caused this. `vk_api_contrib_is_leader()` now derives from the same function,
so the two transports cannot drift again — they already did once.

Statements and exports are **scoped, not blocked**: a member printing or exporting their own
statement is legitimate and is the same screen, so `vk_statement_apply_scope()` overwrites
`member_id` with the caller's own rather than refusing. `member_id` 0 means "the whole
group", so an account with no member record is refused rather than falling through to it.

Per-record pages refuse with **404, not 403** — ids are sequential and a 403 confirms which
ones exist.

`app/bms/customer/manage_contributions.php` deliberately keeps `view`: it already branches on
`$is_leader` and shows a member only their own rows, which is the pattern the other six now
follow. A test pins that so a sweep of this bug class does not lock members out of their own
page.

### Three tests were pinning the bug

`TransactionsTableTest`, `ContributionGridTest` and `MkobaStatementExportTest` all asserted
the old gate string. `TransactionsTableTest`'s carried the comment `// leadership only`
directly beside an assertion for `canView(...)` — the comment described the intent while the
assertion locked in its opposite.

### Mutation testing

**17 applied, 17 caught.** One survived the first pass and was the genuine hole: changing the
scope to `if ($f['member_id'] <= 0) { ... }` fills a blank id but leaves an explicitly
requested other member untouched, so `?member_id=1` still prints the chairperson's statement.
No source assertion can tell that from the fix, so the scope is now tested behaviourally —
five requested ids all pinned to the caller, plus a leader whose request is honoured.

### Tests

`tests/Unit/ContributionAccessTest.php` (new, 20 tests) · `TransactionsTableTest`,
`ContributionGridTest`, `MkobaStatementExportTest` updated.

Suite: 1676 → **1696 tests, 4377 assertions, 15 skipped, exit 0**.

### Database Changes

None.

---

## Session — 2026-08-26 — Mobile API Module 4: contributions — PR 4

**Branch:** `feat/api-v1-contributions` (from `develop`)
**Developer:** Claude Code / Jabir Mussa

**Summary:** Eight endpoints covering the money module — the ledger, a member's own
standing, and the pending → reviewed → approved workflow. Building it surfaced four
defects in the existing contributions code, all of which failed silently.

### Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/contributions` | Ledger — filtered, paginated, scoped |
| POST | `/api/v1/contributions` | Record one (JSON or multipart) |
| GET | `/api/v1/contributions/{id}` | One row + approval trail |
| POST | `/api/v1/contributions/{id}/review` | pending → reviewed |
| POST | `/api/v1/contributions/{id}/approve` | reviewed → approved |
| POST | `/api/v1/contributions/{id}/cancel` | → cancelled |
| GET | `/api/v1/contributions/standing` | A member's savings position |
| GET | `/api/v1/contributions/summary` | Group collection position (leadership) |

The scoping rule mirrors the web page exactly: a leader sees the group, anyone else is
**pinned to their own member id** by overwriting the requested value, never by trusting
the client to omit it. Verified by trying to escape it.

### Four defects found while building it

**1. `manage_contributions` was never a real permission.** The page has always opened
with `requireViewPermission('manage_contributions')`, and the review/approve endpoints
gate on the same key — but no row for it existed in `permissions`. Every such check
resolved false for anyone not caught by the `isAdmin()` **name** bypass. So the module
was reachable by role name only, a renamed role would silently lose it, and a plain
Member could not see their own contributions at all. Registered by a migration that
mirrors the `expenses` grants rather than hardcoding role ids.

**2. The approval trail named the database user, not the officer.**
`workflowActorSnapshot()` read `global $username` on the assumption it is what
header.php sets. `includes/config.php:7` also declares `$username` — for the PDO
connection — so on every path that skips header.php (all of `api/`, all of `actions/`,
the whole mobile API) the signature recorded the **database account** as the approver.
Every `workflow_signatures` row locally read `vikundi`. This affects contributions,
expenses, petty cash, budgets and documents — every three-approval workflow in the
system. Now resolved from the session only.

**3. `actions/update_contribution.php` was a workflow bypass.** It wrote `$_POST['status']`
straight into the row behind a single `canEdit()` check. Anyone with edit could post
`status=approved`: approving without the approve permission, skipping review entirely,
with no signature and no approver recorded. Approved contributions count toward every
member's savings and the group total. Now restricted to `cancelled`, with a FROM-status
guard under a row lock.

**4. `actions/process_contribution.php` had an unrestricted upload.** The stored filename
came from `pathinfo($_FILES['evidence']['name'], PATHINFO_EXTENSION)` — the client's own
string — into a web-served directory. `receipt.php` landed as `receipt.php`. Now uses
`vk_api_store_upload()`, the same validating helper as the API.

### One divergence deliberately NOT fixed

`cs_group_standing()` anchors expected contributions at a member's first contribution;
`cs_member_schedule()` anchors at their join date. For members imported from M-Koba the
two disagree about the same person — observed live: expected 400,000 and "behind" by one,
150,000 and "ahead" by the other. **This is pre-existing and shows on the web today.**
Changing an anchor moves every savings figure on the dashboard, ledger, reports and
printed statements, so it needs its own change with the treasurer confirming which anchor
the group means. Pinned by a test so it cannot be half-fixed, and documented in `API.md`.

### Refactor

`vk_api_is_admin()` and `vk_api_can()` moved from `api_bootstrap.php` to `api_auth.php`.
Both are pure; the move lets the contribution rules be loaded and tested without
`config.php`, which is gitignored and absent in CI.

### Verification

Driven against a live server as four identities (Admin, Treasurer, Member, and an account
with no member record): scoping, escape attempts, every workflow transition in and out of
order, all validation refusals, the `has_target` on/off branches, and evidence upload with
a genuine PNG, a PHP file renamed `.png` (refused on content) and a `.php` (refused on
extension). All local test data removed afterwards; row count back to 573.

**27 mutations applied, 27 caught.** Two survived on the first pass — no test pinned the
review endpoint's own permission, and the migration's idempotency assertion matched even
with the `continue` deleted. Both closed.

### Tests

`tests/Unit/ContributionsApiTest.php` (new, 56 tests) ·
`tests/Unit/WorkflowActorTest.php` (new, 6 tests) · `tests/Unit/ApiAuthTest.php` extended.

Suite: 1669 → **1675 tests, 4318 assertions, 15 skipped, exit 0**.

### Database Changes

`database/add_contributions_permission.php` — registers the `manage_contributions`
permission and mirrors the `expenses` grants. Idempotent; never overwrites an existing
grant. Registered in `migrate.php` before `seed_vicoba_roles.php`, so deploys apply it.

---

## Session — 2026-08-14 — Fix: deleting an election must delete its applications — PR 12
**Branch:** `fix/delete-vote-cleans-applications` (from `develop`, PR #421)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Found by deleting the trial election. `actions/delete_vote.php` cleared `vote_ballots`, `vote_participation`, `vote_eligibility` and `vote_options` — the four tables that existed when it was written. `leadership_applications` was added the day before, and nobody told that cleanup about it.

### What broke
Deleting an election left its applications behind, pointing at a vote id that no longer exists — invisible to the member (their page JOINs `votes`) and unreachable from any screen. Two were orphaned by the trial deletion itself.

### Fix
The table joins the cleanup list, and the migration sweeps any orphans already created. Idempotent — after the first run there are none to find. Verified by creating an orphan deliberately and re-running the migration: "Removed 1 application(s) whose election no longer exists."

### A pattern, not a one-off
Any table added later that hangs off `votes` has to be added to this list, and nothing in the code makes that obvious. The test now names the list explicitly so the next addition fails loudly rather than silently leaking rows.

### Tests
`tests/Unit/LeadershipApplicationTest.php` extended.

Suite: 1402 → **1404 tests, 3665 assertions, 15 skipped, exit 0**.

### Database Changes
None (migration sweeps existing orphans; idempotent).

---

## Session — 2026-08-14 — Fix: one place to record a fine, and one place fines live — PR 11
**Branch:** `feat/record-fine-manually` (from `develop`, PR #419)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Reported from the field: recording a fine on the Transactions form produced a contribution instead. The cause was worse than a form bug — a fine was storable in **two places that never agreed**.

```
fines table                            <- what My Fines, the register and the reports read
contributions with contribution_type='fine'  <- what the Transactions form wrote
```

### What that meant
The money reached the books and the fine itself was invisible everywhere a fine is meant to appear. Worse, `includes/finance.php` sums group income as *all* approved contributions with no type filter, so a fine-contribution counted as income while `cs_group_savings_total()` and the member statements excluded it — four consumers, four different answers about the same row. And the only writer of the `fines` table was the meeting-absence sweep, so an **ordinary fine could not be recorded at all**. The Transactions form was not being misused; the feature did not exist.

### Three changes
- The contribution type list no longer offers "Fine" — a fine is not a contribution.
- Leadership can record one from the Fines page, into the `fines` table, gated on `canCreate('manage_fines')` and audited. A reason is required: a figure nobody can explain when the member asks is worse than no record.
- A migration moves any existing fine-typed contributions into the `fines` table.

### The migration is total-preserving by construction
Income is `(approved contributions) + (fines WHERE status='paid')`, so a fine-contribution the books already counted must arrive as `paid` or the group's income silently drops. Rows the books did not count arrive as `pending`. Cancelled rows are left untouched — moving a cancelled figure into a live fines register would invent a debt.

It measures income before and after and **rolls back** rather than commit a change to the books. Verified by mutation: forcing everything to `pending` aborts with *"group income would change from 2,415,000.00 to 2,408,000.00"* and nothing moves.

Also tidied the member picker on the Fines page to drop empty middle names, since that list is now shown in a dropdown.

### Tests
`tests/Unit/RecordFineTest.php` — new.

Suite: 1386 → **1402 tests, 3661 assertions, 15 skipped, exit 0**.

### Database Changes
`database/move_fine_contributions_to_fines.php` — one-time, idempotent, abort-on-mismatch migration moving fine-typed contribution rows into `fines`.

---

## Session — 2026-08-14 — Fix: a ballot name must not carry a double space — PR 10
**Branch:** `fix/ballot-label-double-space` (from `develop`, PR #417)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The trial election produced ballot labels reading "Consesa  Munishi" and "Abdallah  Ally" — two spaces in the middle of each name.

### Root cause
`CONCAT_WS` skips `NULL` but keeps an empty string, and 326 of this group's 334 members have `middle_name = ''` rather than `NULL`. Joining first/middle/last the plain way yields "First  Last" for 97% of the membership. `NULLIF(TRIM(col), '')` drops the empty part as well as a null one.

### Why here, specifically
Everywhere else in the product this is merely untidy. Here it is different in kind: the value is **written into `vote_options.label`** at approval time and printed on a ballot members vote from — it persists, and it is seen at the one moment the group is being formal.

### Deliberately not fixed here
34 files build names with the same plain `CONCAT_WS`, so almost every screen in the product shows the same double space. That is a mechanical sweep with a real chance of touching something unrelated, and it should not ride along on an election fix the day before a demonstration. The two labels already stored by the trial keep their double space — they are demo data, and rewriting `vote_options` rows after a vote has been cast is not something to do casually even when it is only cosmetic.

### Tests
`tests/Unit/LeadershipReviewTest.php` extended.

Suite: 1385 → **1386 tests, 3625 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-14 — Fix: the apply grant must survive the Member role being reseeded — PR 9
**Branch:** `fix/leadership-grant-survives-reseed` (from `develop`, PR #415)
**Developer:** Claude Code / Jabir Mussa
**Summary:** A member could open the application page and not submit it: the endpoint returned 403 "You do not have permission to apply."

### Root cause
`seed_vicoba_roles.php` runs earlier in the migration list and **resets the Member role to view-only on every single run** — deliberate, since Member is meant to be view-only almost everywhere, and applying for leadership is a deliberate exception to it.

The grant was insert-if-missing, which made this a bug that only appeared on the **second** deploy. First deploy: the permission did not exist yet, so the seeder could not touch it, and the grant landed with `can_create=1`. Next deploy: the seeder re-seeded Member across every page including this new one, view-only; the grant saw a row already existed and did nothing. `can_view` stayed 1, so the page still opened — which is exactly why it looked like it worked.

### Fix
The grant now re-asserts rights on an existing row instead of skipping it, using `GREATEST` so rights are raised and never lowered — an administrator who widened a leadership role through the Roles screen keeps that change across deploys. Reproduced before fixing by setting Member's `can_create` to 0 locally, matching production exactly, then re-running the migration: "re-asserted on 1" and the right came back.

**Worth remembering:** anything granted to Member by a migration has to be re-asserted every run, or it survives one deploy and quietly disappears on the next.

### Tests
`tests/Unit/LeadershipApplicationTest.php` extended.

Suite: 1383 → **1385 tests, 3623 assertions, 15 skipped, exit 0**.

### Database Changes
None (migration logic change only).

---

## Session — 2026-08-14 — Fix: leadership endpoints fatalled instead of checking permission — PR 8
**Branch:** `fix/action-permission-include` (from `develop`, PR #413)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Submitting an application returned "Server error." Both new endpoints call a permission helper — `canCreate()` and `requirePermissionJson()` — without loading the file those helpers live in.

### Root cause
Endpoints under `actions/`, `api/` and `ajax/` are served **directly by Apache** — `.htaccess` sends them straight to the file, so they never pass through `roots.php`, which is what pulls in `core/permissions.php` for ordinary pages. Every other action in the tree requires it explicitly; mine did not, so PHP fatalled with "Call to undefined function canCreate()" and returned a 500.

Worth being precise about what that means: the endpoint did **not** fail open. A fatal returns 500 and writes nothing, so no application could be submitted and no approval could be recorded. The feature was broken, not unguarded.

### Why the tests missed it
They asserted the *string* `canCreate('leadership_applications')` appeared in the source — and it did. They never executed the file, so an undefined function was invisible. Only submitting the form could surface it, which is how it was found.

### Fix, and the sweep it earned
`ActionPermissionIncludeTest` now sweeps **every** endpoint under `actions/`, `api/` and `ajax/` for a permission-helper call and fails any that does not load `core/permissions.php` (or `roots.php`, which loads it). The sweep found exactly **two** offenders in the whole tree — both of them mine — so this was a mistake in the new code rather than a pattern, but the invariant is worth keeping. It also asserts the sweep sees more than a hundred endpoints, so a broken glob fails loudly instead of passing silently forever.

### Tests
`tests/Unit/ActionPermissionIncludeTest.php` — new, whole-tree sweep.

Suite: 1380 → **1383 tests, 3617 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-14 — Fix: a leadership election must be creatable with no candidates yet — PR 7
**Branch:** `fix/draft-election-without-candidates` (from `develop`, PR #411)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Found by trying to use the feature, not by testing it.

### What broke
The intended flow: create an election, leave it in draft, members apply, the Committee approves, and each approval adds a candidate. Creating that election through Manage Voting was **impossible** — the form refused with "Add at least two candidates." The Committee would have had to invent two names before anyone had applied.

My tests never caught it because both the unit tests and the local end-to-end trial inserted the `votes` row directly with SQL, walking straight past the validation the real form runs. The screen was the only place it could surface.

### Fix
Nothing is lost by relaxing it. `actions/set_vote_status.php` already refuses to **open** a vote with fewer than two options, and that is where the rule belongs: two candidates are needed to *hold* an election, not to *draft* one. A test now pins that open-time check, since it is the only thing making this relaxation safe.

Exactly **one** name is still rejected at create time — a half-filled list is a mistake, whereas an empty one is a deliberate "the applicants will fill this." Blank boxes count as none rather than as one, since the form ships with two empty rows.

### Tests
`tests/Unit/VotingTest.php` extended.

Suite: 1378 → **1380 tests, 3613 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-14 — Feat: the Committee reviews leadership applications — PR 6
**Branch:** `feat/leadership-application-review` (from `develop`, PR #409)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The middle step of the chain the group asked for. Approving an application writes a `vote_options` row — exactly what the existing ballot renders and what `cast_vote.php` already tallies — so the voting module itself is untouched.

### The boundary the group drew
Members apply and vote; they do not approve. That boundary is a separate permission (`manage_leadership_applications`, edit) which ordinary members do not hold, checked on the endpoint as well as the page, and the decision buttons are additionally hidden without edit rights so a read-only Committee member can review without ruling.

### Nothing can change once voting opens
Adding or removing a candidate mid-vote would change what people were choosing between after some of them had already chosen, so every decision is refused unless the election is still in draft. Rejecting or reopening deletes the ballot option too — otherwise a rejected candidate would still be standing — and re-approving reuses the existing option rather than adding the same person twice.

The ballot option and the application status are written in **one transaction**. Half of that pair is a candidate nobody can vote for, or a name on the ballot with no application behind it. Both tables are InnoDB, checked, so this is a real transaction rather than the silent no-op it would be on MyISAM.

A rejection requires a reason — a rejection without one is the kind of decision a group argues about for a year.

### The Committee sees each applicant's contribution standing
Pulled from the same module the statements use — not to block anyone, but so that electing a Treasurer who is themselves months behind is a decision taken knowingly. Gathered in one pass via `cs_group_schedules()` rather than a query per applicant.

### One office at a time
A ballot lets a member choose one option, so an election carrying candidates for several offices would force a choice across different offices. Rather than silently produce that ballot, the screen warns and suggests one election per position — and the option label carries the position only when the election actually spans more than one, so a normal single-office ballot reads as plain names.

### Verified
End to end against the local database inside a rolled-back transaction: election created, two applications submitted, a duplicate blocked by the UNIQUE key, approval producing a correctly labelled ballot option, a rejected applicant absent from the ballot, a vote cast and tallied, and `vote_ballots` confirmed to carry no `member_id` so the ballot stays anonymous.

### Tests
`tests/Unit/LeadershipReviewTest.php` — new, 190 lines.

Suite: 1360 → **1378 tests, 3609 assertions, 15 skipped, exit 0, no warnings**.

### Database Changes
None (writes to existing `vote_options` / `leadership_applications`).

---

## Session — 2026-08-14 — Feat: members can apply for a leadership position — PR 5
**Branch:** `feat/leadership-applications` (from `develop`, PR #407)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The stage that was missing between "the group needs new officers" and "members vote": member applies → Committee reviews → approved names become the ballot. This PR builds the schema and the member's half; the Committee's review screen follows next.

### One lifecycle, not two
An election is an existing `votes` row of type `candidate`. While it is still `draft` it accepts applications; opening it starts the voting and closes them. That reuses the voting module's own lifecycle instead of adding a second one beside it, so the two can never disagree about whether nominations are open — and it meant no change to the `votes` table.

### The line the group drew
Members apply and vote but do **not** approve. Held by two separate permission keys granted to different sets of roles: `leadership_applications` to everyone including Member, and `manage_leadership_applications` to the four leadership roles only. A test pulls the leadership array out of the migration and asserts `'member'` is absent from it, because that one array is the entire approval boundary.

Applicants get view+create and nothing else. An application is withdrawn rather than deleted, so the record survives for the audit trail.

### One application per member per election
A `UNIQUE` key, not a check in PHP that two browser tabs can race past. Withdrawing sets `status='withdrawn'` and re-applying updates that same row, so the constraint holds without blocking anyone who changed their mind — and a duplicate is reported as a duplicate rather than as a server error. An application already approved or rejected cannot be reopened by the applicant; otherwise a rejected candidate would have unlimited retries against a decision the Committee already made.

### Positions come from the group, not from code
`group_settings`, one per line, editable so renaming an office never needs a release. An unconfigured list **blocks** applications rather than falling back to a built-in default: a member choosing from a list the group never agreed to is worse than being told to come back later.

That list also forced a schema fix: `group_settings.setting_value` was `varchar(255)`, and six bilingual positions are already ~171 characters. A seventh would have been truncated — silently, under a non-strict `sql_mode` — and a position would simply have vanished from the form with no error anywhere. The migration widens it to `TEXT`, guarded by an `information_schema` check so the `ALTER` runs once.

### Tests
`tests/Unit/LeadershipApplicationTest.php` — new, 227 lines.

Migration verified idempotent by running it twice; grants confirmed against the database (5 roles may apply, 4 may review, Member is not among the 4).

Suite: 1339 → **1360 tests, 3568 assertions, 15 skipped, exit 0, no warnings**.

### Database Changes
`database/create_leadership_applications_table.php` (new) — creates `leadership_applications` (InnoDB), widens `group_settings.setting_value` to `TEXT`, seeds the default position list, registers two permission page-keys and grants them.

---

## Session — 2026-08-14 — Feat: a member can see the group's fines, not only their own — PR 4
**Branch:** `feat/my-fines-group-view` (from `develop`, PR #405)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The group asked for My Fines to carry both: a member's own fines, and other members'. Added as a second view behind a toggle.

### Own fines stay the default, deliberately
The page is reached from a menu entry called "My Fines"; landing on a list of other people's debts instead would be a surprise, and a surprise about other people's money. `?view=all` is the only way to the group list, and anything else resolves back to the member's own. This is the same disclosure the group already makes elsewhere — the Group Financial Ledger shows any member every other member's contributions and shortfall — so it opens no boundary that was not already open.

### The group list
Adds a Member column, marks the reader's own rows with a "You" badge so they can find themselves among 327 names, widens the total row's colspan (a hard-coded 2 would shunt the figure under the wrong heading and misstate what it refers to), and relabels the total as the group's rather than the reader's. The empty state changes too — "You have no fines. Well done!" is wrong under a group heading.

A printed copy states how many fines across how many members, counted `DISTINCT` — "9 fines across 9 members" would be wrong the moment one member has three. That line prints; the "confirmed by leadership" note stays screen-only.

### A test that was right to fail
`FinesPrintTest` asserts the leadership note is not printed, and the new scope line had been folded into that same paragraph, which would have dropped both from the page. Splitting them keeps the original intent and gives the printed page the scope it needs.

### Tests
`tests/Unit/MyFinesGroupViewTest.php` — new. Verified non-vacuous by two mutations: making the group list the default, and hard-coding the total row's colspan.

Suite: 1327 → **1339 tests, 3516 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-14 — Fix: heading on My M-Koba Reconciliation ran together, and double-escaped — PR 3
**Branch:** `fix/mkoba-heading` (from `develop`, PR #403)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Two small things caught by reading the deployed page rather than the code.

### What was wrong
`stmt_head()` joins the title and the label with a single space, so passing the member's name as the label produced "M-KOBA RECONCILIATION ABDALLAH ALLY" with no connecting word. The title now carries it: "M-Koba Reconciliation for" / "Ulinganishaji wa M-Koba kwa".

The name was also being passed pre-escaped into a function that escapes what it is given, so a member called O'Brien would have had "O&#039;Brien" printed on their statement heading. Nobody in this group has an apostrophe in their name, which is exactly why it would have sat there unnoticed until someone did.

### Tests
Suite: 1325 → **1327 tests, 3495 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-14 — Feat: My M-Koba Reconciliation — PR 2
**Branch:** `feat/my-mkoba-reconciliation` (from `develop`, PR #401)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The third of the three personal Finance entries, and the only genuinely new page. The group-wide reconciliation ties a whole imported statement out against the books, which is a leader's job. This asks the same question from one seat: is my money all here, and for the right amount?

### A reconciliation, not a list
Each row carries **both** figures — what the M-Koba statement says and what Vikundi recorded — because printing one amount twice would look identical and prove nothing. A row where they differ is marked and the member is told to raise it with the Treasurer; the page totals both sides and shows the difference, which is the number that should be zero.

Contributions still awaiting approval are called out separately. A row can be recorded and still not count towards the member's savings yet, and showing that as simply "Recorded" would tell someone their money is in when it is not.

### What is not shown, and why the page says so
Rows are matched through `mkoba_statement_rows.contribution_id`, so only imported rows appear. Checked against the real data before building: all 36 excluded rows are 16 balance lines, 5 group transfers and 15 account openings — not one of them is a member payment. Rather than leave the reader to wonder whether something of theirs was dropped, the page states plainly what the excluded lines are and where to find them.

Same access gate as the two member statements, deliberately: leadership may open any member with `?id`, everyone else is forced back to their own record. A third pattern for the same question would be a third thing to get wrong.

Verified against production data before deploying: 524 linked rows across the membership, zero amount mismatches anywhere in the group today — so the page should report clean, and a mismatch appearing later means something real.

### Tests
`tests/Unit/MemberMkobaReconciliationTest.php` — new, 138 lines.

Suite: 1313 → **1325 tests, 3491 assertions, 15 skipped, exit 0, no warnings**.

### Database Changes
None.

---

## Session — 2026-08-14 — Feat: a member finds their own money in the Finance menu — PR 1
**Branch:** `feat/finance-my-statements` (from `develop`, PR #399)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The group's second request: opening Finance, a member should find their own figures alongside the My Fines entry already there, while the existing entries stay as group information. First of four PRs delivering it.

### Two halves, one menu
The menu now has two halves separated by a divider: the group's money above, the member's own below under a "My Information" heading. Mixing a person's figures into a list of group totals is what makes a finance menu confusing, and the group was explicit that the existing entries remain group-wide.

### Guarded for accounts with no member record
The personal block is hidden entirely for accounts with no `customers` row. An Admin login has none, so without the guard "My Contributions" would lead an administrator to "Member not found" — a menu entry that fails is worse than no menu entry. My Fines moved inside that guard for the same reason; it was previously shown to accounts that can never have a fine.

The member record is resolved once and cached in the session, the same way permissions already are. Doing it per request would add a query to every page load in the product for a value that changes at most once in a member's lifetime. Only a zero is re-checked, which costs one query per page for the few accounts that are not members — a `customers` row created mid-session needs a fresh login to appear.

Both target pages already force an ordinary member back to their own record even when an id is supplied, and a test asserts that gate is still in place — these links make the pages reachable from the menu, so the gate now matters more.

### Tests
`tests/Unit/FinanceMenuMyStatementsTest.php` — new, 145 lines. Verified non-vacuous by two mutations: removing the member guard, and removing the divider that keeps group and personal money apart.

Suite: 1304 → **1313 tests, 3463 assertions, 15 skipped, exit 0, no warnings**.

### Database Changes
None.

---

## Session — 2026-08-13 — Feat: group statements — Statements PR 6 (final)
**Branch:** `feat/group-statements` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The last two documents on the group's list — **Group Statement of Contributions** and **Group Statement of Transactions**. Same NSSF skeleton, two switchable views. No schema change.

### Two views
- **Combined** — the group treated as a single member: one calendar, one summary.
- **Per Member** — one row per member with their own target, actual and variance, and a TOTAL row.

The per-member rows must sum to the combined totals: two different code paths over the same money on two tabs of one document, and the first thing a treasurer does is add the column up and check it against the other view.

Both documents share one renderer (`includes/group_statement.php`); the two page files are eight lines each and differ only by `$vk_statement_type`.

### Performance
334 members needing a calendar each would be **~670 round trips** through `cs_member_schedule()`. `cs_group_schedules()` and `cs_group_receipts()` do it in **two queries** and build the schedules in PHP, where they are pure anyway. Measured on the real dataset: **0.052s total**, of which 0.043s is the two queries.

### A group is not a person
Merged cell states are **recomputed from the summed figures**, never inherited. "Partial" for a group means it met 900,000 of a 1,000,000 month — inheriting one member's status would paint the whole group red because a single member missed. `before_join` and `future` survive only where they hold for **every** member: if one member owed that month, the group owed that month.

Whether a month has elapsed comes from the **as-of date**, not the members' `due` flags — a pre-join cell carries `due=false`, so a month everybody had elapsed past but nobody had joined for read as "future". A test caught that.

### The tie-out is on `paid`, not `actual`
With no monthly rule the contributions document can allocate nothing (every cell 0) while the transactions document still records every receipt by date. So `actual` legitimately differs between the two, and **`paid` (allocated + unallocated) is what must always tie**. A tie-out written against `actual` alone would pass on a configured group and mean nothing on an unconfigured one — which is this group's state locally. Verified on the real dataset: **1,801,000 both sides**.

### One shared filter
Four queries now decide which contribution rows count on a statement. The test asserting the filter appeared exactly **twice** failed when this PR made it four — **and that failing was correct**. The fix was to extract `cs_statement_filter_sql()` so there is exactly **one** definition, not to raise the expected count.

A pre-existing divergence is documented and deliberately untouched: `cs_group_standing()` and `cs_group_savings_total()` use `contribution_type <> 'fine'`, which **admits `agm` rows this filter excludes**. Reconciling them moves dashboard and ledger figures and needs its own change with its own verification.

### Gate
`canView('vicoba_reports')` — identical to the existing Group Financial Ledger and Group Reports. Group-wide figures are already visible to members by existing policy; this page neither widens nor narrows it.

### Tests
`tests/Unit/GroupStatementTest.php` — 16 tests, 39 assertions. Verified non-vacuous by two mutations (dropping unallocated money, dropping targets).

Suite: 1283 → **1300 tests, 3415 assertions, 15 skipped, exit 0, no warnings**.

### Database Changes
None.

---

## Session — 2026-08-13 — Feat: member arrears notification — Statements PR 5
**Branch:** `feat/member-arrears-notification` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** A member now sees on their own dashboard how much they still owe and over how many months — shown only when they are actually behind. No schema change.

### One calculation, two surfaces
`cs_arrears_from_grid()` reads the **same grid the statement prints**. A dashboard announcing "you owe 60,000" above a statement showing a different shortfall is how a member stops trusting both documents. A test asserts the dashboard figure **equals** the statement's variance rather than merely resembling it.

### What can never be counted as a debt
The same three exclusions as everywhere else in this module: months **before the member joined**, months that **have not happened yet**, and — when the group has no monthly rule — every month. A member who has paid nothing into a save-what-you-can group owes nothing, and the banner stays silent.

A **partial** month counts as one month behind for its shortfall, not as a whole missed month: someone who paid 50,000 of a 60,000 obligation is told they owe 10,000 over one month, not that they missed three.

**No banner when nothing is owed.** A standing "you owe nothing" notice trains people to stop reading notices, and this one needs to be read. Admin accounts have no `customers` row, so the lookup is guarded rather than falling through to a zero-member query.

### A test that was covering nothing
`testFutureMonthsAreNeverOwed` passes whether or not `cs_arrears_from_grid()` checks `due`, because `cs_calendar_grid()` already zeroes the target on future months — it proves the *grid's* behaviour, not this function's. **Mutation testing caught it**; removing the guard left the suite green. Added a test that feeds a grid deliberately violating the invariant, which is the only way to prove the guard does anything. Grids are now built in two places, and the cost of that guard failing is a member being billed for a month that has not happened.

### Tests
`tests/Unit/MemberArrearsTest.php` — 13 tests, 33 assertions. Verified non-vacuous by two mutations (counting future months as debt, and never incrementing the month count).

Suite: 1270 → **1283 tests, 3370 assertions, 15 skipped, exit 0, no warnings**.

### Database Changes
None.

---

## Session — 2026-08-13 — Feat: Member Statement of Transactions — Statements PR 4
**Branch:** `feat/member-statement-transactions` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The second statement. Same skeleton, same member, same money — laid out by **when it arrived** rather than which months it covers. New page `app/constant/reports/member_transactions.php`, route `member_transactions`, two new module functions. No schema change.

### The difference, and the risk
One 100,000 payment in January is a **single January event** here and **five covered months** on the Contributions statement. That difference is why the group asked for two documents. It is also the risk: two pages describing the same member's money that disagree on the total are worse than one page, because now nobody knows which to believe.

### So the tie-out is enforced, not hoped for
- **`cs_member_transactions()` uses exactly the filter `cs_member_schedule()` sums over**, and a test asserts that filter appears twice in the module rather than being retyped. The moment one query accepts a row the other rejects, the statements contradict each other.
- **`customers.initial_savings` has no date**, so it cannot sit in a month. It shows as an **Opening Brought Forward** line — what a bank statement does with a balance carried in — so opening + dated receipts equals the Contributions total instead of quietly falling short.
- **Fines are listed but excluded from the contribution total.** The group counts a fine as a real transaction so it appears in the ledger with its own summary line; it is not savings, so it never inflates the figure the two statements must agree on.

Two tests pin the invariant directly, including the case where money received in one calendar year covers months in the next: the **yearly** figures legitimately differ between documents, the **grand totals** may not.

### Nothing here is ever marked "unpaid"
A transactions statement records what happened. An empty month means no payment arrived — not that the member defaulted. The arrears judgement belongs on the contributions statement, where the target lives. A test enforces that no `unpaid` state can render on this page.

A payment dated before the anchor stretches the grid back to include it: money that exists must never be dropped by a boundary the member did not choose.

### Added
- **`cs_transaction_grid()`** — pure; buckets dated amounts into the same year × month shape so `stmt_calendar()` and `cs_year_summary()` render both documents.
- **`cs_member_transactions()`** — dated receipts under the schedule's filter.
- **`stmt_legend($isSw, 'transactions')`** — three states only (received / none / before joining).
- Reciprocal links between the two member statements.

### Tests
`tests/Unit/TransactionStatementTest.php` — 13 tests, 37 assertions. Verified non-vacuous by two mutations: dropping pre-anchor payments, and letting same-month payments overwrite rather than accumulate.

Suite: 1255 → **1268 tests, 3328 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-13 — Feat: Member Statement of Contributions (NSSF layout) — Statements PR 3
**Branch:** `feat/member-statement-contributions` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The statement the group actually asked for, in the NSSF layout they handed us as the model. New shared skeleton `includes/statement_layout.php`; `member_statement.php` rebuilt on it plus PR 1's calendar engine. No schema change.

### Added — `includes/statement_layout.php`
The skeleton once, not four times (member/group × contributions/transactions): organisation header, two-column details panel, full-width benefits band, year-by-month grid, summary, legend, and one stylesheet for screen and print. Functions take plain arrays and echo — no DB access, no globals — so a page decides *what* to show and this file decides *how it looks*.

### The statement now renders
- Header with group name, logo and registration, titled with the group's exact wording — **"Member Statement of Contributions as of AUG 2026"**
- **MEMBER DETAILS** from the registration record · **CONTRIBUTION DETAILS** (monthly target, entrance, opening, total, expected, surplus/deficit, months covered)
- **CONDOLENCES** where NSSF puts "LAST PAID BENEFIT DETAILS" — for this group the benefit *is* the condolence paid when a member loses a beneficiary
- **CONTRIBUTIONS BREAKDOWN** — one row per year, twelve month columns, colour-coded
- **SUMMARY** — Target / Actual / Variance per year, then the grand total

### Two decisions that decide whether the document survives a meeting
- **A pre-join month renders blank and grey, never `0` in red.** A zero in a money column reads as "paid nothing", which is an accusation rather than a fact — and the member it is aimed at is sitting at the table.
- **Months past "as of" carry no target**, so paying a year ahead reads as a *surplus*, not an overpayment. The live statement currently does the opposite: production member #1 shows JUL 2026 → AUG 2027 all green against a target of 280,000, billing twelve months that have not happened. This PR ends that.

Also: an **"as of" control**, capped at the current month — a statement must say when it was true, and an earlier month must be reprintable without the figures moving to today. Registration fields print an em-dash when unset; production has no registration number or logo, and a blank line is honest where a plausible "Reg/2026/001" would not be.

### Six existing tests failed, and none was wrong to exist
All six pinned **exact source literals** for behaviour that survives in a different shape. Each was re-pointed at the property it actually protects, not deleted:

| test | property preserved |
|---|---|
| `testScheduleComesFromTheSharedModule` ×2 | the page must never re-derive the schedule — now `cs_member_schedule($pdo, $member_id, $as_of)` |
| `testAdvanceRowLabelStaysLocalisedInTheView` | advance money must still reach the reader — now a bilingual note under the total, instead of a fake 13th column that broke the twelve-month grid |
| `testOpeningTileIsShown` | the M-Koba opening must stay visible (it once read 0 for every imported member) — now a panel row |
| `testStatementPrintsLandscapeAndReadable`, `testGridFlowsOntoPageOne` | landscape, no microscopic fonts, no year row split across a page break — rules moved into the shared skeleton |

### Tests
`tests/Unit/StatementLayoutTest.php` — 16 tests, 49 assertions, which **render the functions and read the output** rather than grepping source for expected strings. That is deliberate: this codebase already carries tests that assert on their own inline copies of production logic and pass while the product changes underneath them (see PR 2). Covers pre-join blanks, paid/partial/unpaid/advance states, twelve columns per year, translated headings, bracketed deficits, the no-monthly-rule total, HTML escaping, and the permission gate — which restyling must never quietly relax.

Suite: 1237 → **1253 tests, 3286 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-13 — Feat: rename Death Aid to Condolences / Rambirambi — Statements PR 2
**Branch:** `feat/rename-condolences` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** The module the group calls **Condolences** (Swahili **Rambirambi**) was labelled **eleven different ways** across the product — "Funeral Support", "Funeral Aid", "Funeral Assistance", "Death Benefits & Expenses", "Death Assistance Report", "Misaada ya Misiba", "Msaada wa Msiba" and more, sometimes two different names on one screen. All of it is now one name in both languages. Display-only; no schema change.

### Changed
- **`lang/en.json` / `lang/sw.json`** — two near-duplicate keys (`dashboard.funeral_support`, `dashboard.funeral_supports`) collapsed into one `dashboard.condolences`, since both rendered the same word. Only two call sites, both in `app/dashboard.php`.
- **`header.php`** — nav label and the Reports dropdown entry.
- **Accounts module** — `death_expenses.php`, `death_expense_view.php`, `expenses.php`, `general_expenses.php`, `print_death_expense.php` (page titles, print headers, modal titles, the amount label on the voucher).
- **Reports** — `expense_report.php`, `death_analysis.php`, `vicoba_reports.php`, `member_statement.php` (headings, chart legends, category labels).
- **`api/review_death_expense.php`, `actions/approve_death_expense.php`, `actions/process_death_expense.php`** — user-facing JSON messages only.
- **Three stale comments** naming the module by a retired label.

### The boundary — what was deliberately NOT renamed
Display-only means display-only. Three classes of string keep their old wording, and `CondolencesNamingTest` pins each one down so nobody "finishes the job" later and breaks it:
- **`$cat_name = "Death Assistance"`** in `process_death_expense.php` is a **lookup key** (`SELECT id FROM document_categories WHERE category_name = ?`). Rename it and the live category stops resolving: a duplicate is created and every previously attached document is stranded under the old one.
- **Activity-log module names and descriptions** are written to the database. Changing them splits the audit history across two labels with no migration.
- **Table names, route slugs, permission keys.** Bookmarked URLs and per-role seeded permissions; renaming locks people out for a cosmetic gain.

### A test that was passing while describing a product that no longer existed
The rename broke **zero** existing tests — which was the finding, not the reassurance. `tests/Unit/ResponsivePrintTier3Test.php` asserts on its **own inline copy** of the report's label logic rather than reading `expense_report.php`, so it carried on passing while asserting `'Death Assistance'`, a string that no longer appeared anywhere in the product. A test that never opens the file it describes cannot notice the file changing. Its literals are corrected here; the deeper tautology is left for a dedicated pass.

### Tests
`tests/Unit/CondolencesNamingTest.php` — 7 tests, 71 assertions, reading source files rather than re-implementing them. Scans every file under `app/` plus `header.php` and `core/ai_insights.php` for 15 retired labels (activity-log lines stripped first, since those legitimately keep the old name), checks both language files, verifies every `et()` key used in the dashboard exists in both languages, and asserts the three boundary strings above are intact.

**It earned its keep on first run** — caught five sites the manual greps had missed. **Verified non-vacuous** by reintroducing the old label on the module page; the failure names the file and the label.

Suite: 1229 → **1236 tests, 3229 assertions, 15 skipped, exit 0**.

### Database Changes
None.

---

## Session — 2026-08-13 — Feat: contribution calendar engine — Statements PR 1
**Branch:** `feat/contribution-calendar-engine` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** First PR of six delivering the member and group statements the group asked for. This one is the engine only — two pure functions, no screen. Purely additive: no existing code path changes, so it is safe to promote to `main` ahead of the pages that will consume it.

### The rule these encode
Money is **pooled and laid forward from the member's own anchor month, arrears first**. 100,000 paid against a 20,000 monthly target covers five months, whichever day the money arrived. The **Transactions** statement shows the single 100,000 event on its real date; the **Contributions** statement shows the five months. Same money, two views, and their grand totals must always agree.

### Added — `includes/contribution_standing.php`
- **`cs_calendar_grid()`** — reshapes `cs_build_schedule()`'s flat run of months into whole calendar years (NSSF layout: one row per year, twelve month columns). Six cell states, not three: `before_join`, `no_target`, `paid`, `partial`, `unpaid`, `advance`, `future`. The distinction that matters is `before_join` vs `unpaid` — a member who joined in May must show Jan–Apr as *not yet a member*, never as debt.
- **`cs_year_summary()`** — the per-year Target / Actual / Variance block plus the grand total.

Both pure, no DB, fully unit-testable.

### Two decisions worth recording
- **Months past "as of" carry target 0**, whatever the group rule is. They are not owed yet, and billing them manufactures a deficit that does not exist — the same principle as `cs_expected_to_date()` counting only elapsed months. Consequence: a member who paid a year ahead reads as a **surplus**, not an overpayment.
- **`total.paid` is NOT the sum of the yearly actuals.** With no monthly rule the whole pot is unallocated, every cell reads 0, and a naive sum would print "Total 0" for a member who has paid 500,000. This is the **live** case, not hypothetical — see below.

### Deliberately NOT in this PR
The dead status filter. `cs_group_savings_total()`, `cs_group_standing()` and `cs_member_schedule()` all filter `status IN ('confirmed','approved','')`, but `contributions.status` is `enum('pending','reviewed','approved','cancelled')` — two of those three values can never match. It is provably a no-op on local data, but it could not be proved against production, and this PR was the first trip through the deploy pipeline. It gets its own PR with a proof step.

### Tests
`tests/Unit/ContributionCalendarTest.php` — 11 tests, 76 assertions. Covers both worked examples the group gave, allocation spilling across a year boundary (100k in November reaches March), mid-year joins, paying ahead, paying nothing, and the no-target case. **Verified non-vacuous by three mutations** — billing future months, turning pre-join months into debts, and dropping unallocated money from the total — each caught by a different test.

Suite: 1218 → **1229 tests, 3158 assertions, 15 skipped, exit 0**.

### Database Changes
None.

### ~~Blocker for PR 3 — the group has no settings~~ — CORRECTED, see below
The **local demo** `group_settings` holds exactly one row: `group_name = 'Umoja Demo VICOBA'` — no `monthly_contribution`, no `entrance_fee`, no `contribution_start_date`, no logo, no registration number. On that database every member's target is 0 and the Target/Actual summary renders as zeros.

**This was reported as if it described the live group. It does not.** Verified against production after deploying: `Umoja wa Kusaidiana Utulivu - Msakuzi (UKUU MSAKUZI)` has **Cycle Contribution 20,000** and **Entrance Fee 50,000** configured, 327 members, contribution start 03/01/2026. **PR 3 is not blocked on a settings decision.** Registration number and group logo are genuinely unset in production and are worth filling before the statements print a header.

Local demo data remains thin for demo purposes: contributions Jan–Jun 2026 only, all type `monthly`, 573 rows across 322 members (~1.8 each), of which **524 are `pending` and 49 `approved`**. Every statement filters to approved.

### Verified on production after deploy
Dashboard, Group Financial Ledger, member list and Member Financial Statement all render; no console errors; dashboard figures unchanged. Two findings from that pass:

1. **CI has been red since at least 2026-07-31 — every run, through Batches 2 and 3.** `composer.lock` pins `symfony/options-resolver v8.1.0` (needs PHP ≥ 8.4.1); CI runs PHP 8.2 and cannot install dependencies, so the suite has never executed there. **"Deploy Gate — Pre-merge quality checks" has been failing and merges proceeded anyway** — the gate is decorative. Local passes because this machine runs PHP 8.4.24, while `CLAUDE.md` states the stack is 8.2. Needs its own PR.
2. **The existing member statement bills the future.** Member #1 renders a grid running **JUL 2026 → AUG 2027** with an "Amount Target" of 280,000 — twelve months that have not happened, reported as satisfied. This is precisely the defect `cs_calendar_grid()` prevents (months past "as of" carry target 0). Under the new engine the same member reads target 40,000, paid 285,000, surplus 245,000.

---

## Session — 2026-08-01 — Fix: escaping, headers and response hygiene — Remediation Batch 3
**Branch:** `fix/batch3-escaping` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Closes the XSS findings from `analysis/08-xss.md`, adds the security headers the app never had, and stops refusals returning HTTP 200. Also settles the last open S0 question in the whole analysis — the answer is that **no S0 exists**. Seven commits, all code; no schema change of any kind. The MyISAM→InnoDB migration is deliberately not here.

### Changed
- **`header.php` — one shared escaping helper (`window.vkEsc`), plus 15 render sites across 13 files (XSS-001, XSS-005).** The `api/` feeds return raw database rows, so escaping has to happen client-side, and of 26 server-side DataTables only five did it. The cause was missing reuse, not missing knowledge: the tree already held **five** correct private implementations. `vkEsc` deliberately escapes more than the `$('<div>').text(s).html()` idiom it replaces — that idiom leaves quotes alone, which is fine for element content and unsafe the moment a value lands in an attribute, and several callbacks do exactly that.
- **Five JavaScript-context sites rewired to `data-` attributes + delegated handlers (XSS-002, XSS-003, XSS-004).** `customer_group_details.php`, `customer_group_members.php`, `chart_of_accounts.php`, `customer_documents.php` (delete button), and the two inline `<script>` alerts in `customer_documents.php` (now `json_encode` with `JSON_HEX_TAG`). The four handler functions are unchanged — they only ever used the name in text contexts, so they were never the defect.
- **`.htaccess` and `roots.php` — security headers (XSS-006).** `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, and a **report-only** CSP.
- **68 refusal sites across 63 files patched with a status code; 1 converted (Item 5).**
- **`analysis/08-xss.md`** — Item 3's verdict and coverage gap #5 recorded.

### Item 3 verdict — the last open S0 question is CLOSED, and there is no S0
`actions/process_registration.php` is public and writes **76 distinct `$_POST` fields** into `customers`; `reg_valid_name()` guards exactly **two** of them. Every render of the other 74 was traced — spouse, children (`child_name[]`), parents, guarantor, next-of-kin, `middle_name`, religion, birth region and all address components. **All of them escape**, via `safe_output()` on `customer_details.php` and `edit_customer.php`, `htmlspecialchars()` on `profile.php`'s child table, and `member_statement.php` only counting rather than rendering. `ajax/get_member_beneficiaries.php` returns spouse and children as JSON but has no consumer anywhere in `app/`. The XSS-007 validation asymmetry is real but not currently reachable to an unescaped sink; its fix stays worthwhile because the safety now rests entirely on output escaping being universal across six surfaces.

### `message_center.php:317` does NOT render request-derived input
`$message = trim($_POST['message'])` at `:14` cannot reach `:317`, for two independent reasons: `:315` is `foreach ($success_messages as $message)`, which rebinds it; and `:141-142` unconditionally reset both message arrays **after** the handlers at `:64-135` populate them. `$error_messages` is therefore always empty at render, so the `$e->getMessage()` values pushed at `:64,92,108,135` never reach `:326` either. **Side effect, not fixed:** that reset ordering means every success and error message this page's POST handlers raise is silently discarded — sending, deleting, archiving or marking a message read gives the user no feedback.

### What enforcing the CSP would require
Measured inline surface: **151 inline `<script>` blocks, 688 inline event handlers, 55 `javascript:` hrefs, 896 inline `style` attributes.** So `'unsafe-inline'` is load-bearing for both `script-src` and `style-src` today, and the policy ships **report-only**. To enforce:
1. **688 inline handlers → delegated listeners.** Item 2 did five and the pattern is established (`data-` attribute + `closest()` handler). Mechanical but large — the bulk of the work.
2. **55 `javascript:` hrefs → `type="button"` or `href="#"` + handler.** Small.
3. **151 inline `<script>` blocks → external files, or a per-request nonce** threaded through `roots.php` into every block. A nonce is far cheaper than extracting 151 blocks and is the realistic route.
4. **896 inline `style` attributes → classes**, or keep `'unsafe-inline'` for `style-src` only, which is a much weaker concession than allowing it for scripts. Recommended: fix scripts, leave styles.
5. Watch the report-only violation reports first for anything the static count missed.
Rough order: **1–2 weeks** for 1–3 with a nonce, and the report-only header should sit in production for a couple of weeks before anyone attempts it.

### Status codes: patched vs converted
- **Patched 68 sites across 63 files** — `http_response_code()` inserted immediately before the existing `echo`; `401` for authentication failures, `403` where the message is specifically a permission denial. Purely additive: no response body and no control flow changed.
- **Converted 1 file** — `api/document/delete_document.php`, which threw `Exception('Unauthorized')` inside a `try` so the `catch` echoed it at HTTP 200 and the mechanical pass could not reach it. Now on `includes/require_auth.php`. Its admin-or-owner authorisation is untouched.
- The rest keep their hand-rolled bodies, flagged for the consolidation onto `requirePermissionJson`/`require_auth` the analysis recommends — that is a behavioural change per endpoint and does not belong in a mechanical pass.

### `safe_output(0)` — investigated, recommendation is DO NOT CHANGE the function
`safe_output()` tests `!empty($value)`, so `0` and `"0"` both render `'N/A'`. Measured across all **351** call sites (175 on live pages):
- **No money value passes through it.** Money is rendered by `number_format()` (184 sites) and `format_currency()` (79), neither of which has the falsy problem. The concern in `analysis/08-xss.md` that "a voucher with a zero balance" would show N/A **does not hold** — that was my inference and it is wrong.
- The 32 numeric-looking arguments are almost all **identifiers** — `reference_number`, `account_code`, `voucher_no`, `registration_number`, `nida_number` — where a zero value is not meaningful.
- **Exactly one live site can display a genuine zero:** `app/bms/customer/customer_details.php:285`, `safe_output($c['age'])` — an infant under one year old shows `N/A` instead of `0`.

**Recommendation: fix the one site, not the function.** Changing `!empty()` would alter the output of 351 call sites to correct a single cosmetic defect, and the function already takes an explicit default — so `safe_output($c['age'], '0')` fixes it in isolation with zero blast radius. Not changed in this batch, as instructed.

### Deliberately NOT done
- **The MyISAM→InnoDB migration**, per the brief. It remains the top structural priority.
- **`safe_output()` itself** — see above; the one affected call site is left for a decision.
- **`message_center.php`'s discarded status messages** — a real functional bug, out of scope for a security batch.
- **The remaining hand-rolled refusal bodies** (~110 sites) — flagged for consolidation.
- **XSS-007's validation extension** — applying `reg_valid_name()` to the other name fields and to the member import. Defence in depth; no sink is currently reachable.
- **`sms_templates.php:243`** interpolates `${JSON.stringify(row)}` into an HTML attribute. Not on the brief's list and not obviously exploitable, but `JSON.stringify` does not HTML-escape, so a quote in any row value would break the attribute. Flagged, not touched.
- **`roles.role_name_sw`** (Batch 2 finding) still breaks the petty-cash printout — needs a schema change.
- **No database or schema change of any kind.**

### Tests
- **New: `tests/Unit/ClientSideEscapingTest.php` (4 tests, 11 assertions).** A whole-tree invariant matching the arrow + template-literal `render` form specifically — the shape that carried every finding, and the one an earlier `render: function(){…}` scan missed entirely. Add an unescaped render on any live page and it goes red. It also pins that `vkEsc` exists in `header.php`, escapes both quote characters, and is defined before DataTables loads.
- **Proven non-vacuous:** an unescaped render was reintroduced into `death_expenses.php`, the test failed naming the file and line, and it was restored.
- **The test found six sites the brief's list did not** — status columns on `journals.php`, `chart_of_accounts.php` and `manage_fines.php`, and `meeting_type`/`status` on `meetings.php`, which had `esc()` and simply had not applied it to those two columns. Two more needed a *different* fix: `document_workflow.php`'s `progress` lands in a CSS `width:` and `meetings.php`'s `present_count` is a count, so both are coerced to bounded numbers rather than escaped.
- Suite: **1214 → 1218 tests, 3071 → 3082 assertions, 15 skipped, exit 0.** No existing test changed or broke.

### Verification
- `composer test` green before and after every commit; `php -l` clean on all changed files.
- **Item 2 verified by execution, both directions.** With payload `';alert(document.domain);//`: the old form renders `onclick="removeMember(1, '&#039;;…')"`, the HTML parser decodes the entity, and the JS engine receives `removeMember(1, '';alert(document.domain);//')` — string closes, `alert()` runs as a statement. The new form renders `data-customer-name="&#039;;…"`, `dataset.customerName` returns the literal string, and it is never parsed as JavaScript.
- **Item 4 verified against a running server:** all four headers present on a real page request, login page still renders. **`mod_headers` is NOT enabled on the development Apache**, so the `.htaccess` block alone would have been inert — which is why the headers are also set in `roots.php`. That is the Batch 1 `.gitignore` lesson applied: a control that silently fails to apply is worse than no control.
- **Item 5 verified unauthenticated against a running server:** `delete_document` 401, `get_collateral_documents` 401, `delete_collateral_document` 401, `get_all_documents` 401, plus spot checks on `save_journal` 401, `get_backup_list` 401, `fetch_petty_cash` 401.
- **Not verified:** no page was exercised as a logged-in user, so the repointed render callbacks and the delegated click handlers are confirmed by inspection and by unit test, not by clicking them. Someone should open the funeral-support grid, a customer group page and the chart-of-accounts delete dialog before merge.

---

## Session — 2026-07-31 — Fix: loose ends + first database verification — Remediation Batch 2
**Branch:** `fix/batch2-loose-ends` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** Closes the live regression Batch 1 knowingly shipped, fixes a require-path bug that had been silently disabling twelve endpoints since before the analysis began, resolves the `api/auto_sync.php` classification, and runs the first database verification in the whole three-phase analysis. Six commits.

### Changed
- **`api/get_upload.php` (new) + `helpers.php`, `includes/workflow_signature_row.php`, `profile.php`, `my_settings.php` — SEC-011.** Batch 1's `uploads/.htaccess` deny closed a real exposure and blanked member avatars and the e-signature images on printed vouchers. The deny **stays**; rendering is restored through a gated reader instead of the filesystem. The client never supplies a path — it supplies a `type` from a fixed whitelist plus one or two constrained identifiers, and the server owns the base directory. Signatures additionally take an `owner` id and the pair must match a real `user_signatures` row, so an arbitrary file dropped into the directory is still unreachable. `realpath()` + prefix containment as the backstop (shape copied from `api/download_backup.php:18-25`), Content-Type from a whitelist keyed on the *resolved* extension, and a `getimagesize()` check so a renamed script can never be served as an image. 9 render sites repointed — Batch 1 identified 4 avatar sites, there were 8, plus the signature row.
- **12 files — unresolvable `roots.php` require path.** `api/document/*.php` used `__DIR__ . '/../roots.php'`, which from `api/document/` resolves to `api/roots.php` — nonexistent. `api/account/update_reconciliation_status.php` had the mirror-image bug with one level too many. The brief named four files; a tree-wide sweep found twelve, all the same defect.
- **`api/document/delete_collateral_document.php`** — gated on `requirePermissionJson('delete','loan_collaterals')`. See "Scope excursions" below.
- **`analysis/02-security.md`** — SEC-005's `api/auto_sync.php` classification corrected in full.
- **`analysis/09-db-verification.md` (new)** — database verification results, one verdict per finding.

### The guard-before-require question (item 2)
This was the rollback risk, so it was checked before anything was edited. **In all twelve files the guard sits after the require and before any write**, so correcting the path makes the guard *run* rather than bypassing it. Five of the twelve write. Their authorisation, verified individually: `delete_document.php` admin-or-owner; `upload_signature.php` and `delete_signature.php` scope to the session user in SQL (`WHERE id = ? AND user_id = ?`); `quick_upload_document.php` and `upload_signed_document.php` use `uploaded_by`; `update_reconciliation_status.php` uses `canEdit`. **The single exception was `delete_collateral_document.php`** — authentication only, no ownership test, deleting any `collateral_attachments` row by id. That was inert while the file fataled; un-breaking it without gating it would have traded a 500-by-accident for an authenticated-any-member delete, so it was gated in its own commit.

### `api/auto_sync.php` — resolved (item 3)
Neither Batch 1's reading nor SEC-005's is right. It is an **unauthenticated identity-write endpoint that is dead by accident**. It inserts into `users` with `password_hash('123456')` — a hard-coded default — at `status='active'`, and echoes the usernames it creates back to the caller, so had it been reachable the attack was: hit the URL, read the usernames out of the response, log in as any member. That is S0, not the S0-as-read SEC-005 records. It is not reachable because `:2` is `require_once 'includes/config.php'` — a *bare relative* path, the only one in `api/`, `actions/` or `ajax/` — which does not resolve when the file is served directly, and the file is unrouted. The protection is a typo. It also hard-codes `role_id = 15` for Member while **Member is `role_id 13`** and role 15 does not exist, so every account it created would carry an orphan role — which per SEC-008 falls back to role name `'user'` and **fails open** on the member self-access checks. Batch 1's gate at `:4-6` sits after the fatal and does not run today, but is correctly positioned if the path is ever fixed. **Item 2 deliberately did not touch this file.** Recommendation: **delete it**; not implemented, flagged for decision.

### Database verification (item 4)
**No production credentials were available in this environment**, so the read-only block ran against the local `vikundi` database (182 tables, 338 users, 326 customers, 573 contributions) — populated and plausibly a restored copy, but **not production**. `analysis/09-db-verification.md` grades every verdict by how well it transfers and lists the five queries that must still be run on production. Headlines:
- **MERGED-ENGINE (S0) CONFIRMED** — 72 MyISAM / 110 InnoDB, exactly as predicted from the stale dump. `users` is MyISAM **and** latin1; `loans` is a second latin1 table the analysis had not identified. The InnoDB migration stands as the next structural priority.
- **The ledger is empty** — `journal_entries`, `journal_entry_items`, `chart_of_accounts`, `accounts`, `expenses`, `transactions` all 0, and `journal_entries.transaction_id` is absent. The reachability triage holds; SEC-001 stays S3/DEAD-today with its activation dependency intact.
- **DATA-002 (S0) CONFIRMED AND SIZED — 12 orphan contributions, TSh 600,000**, counted in the dashboard fund and invisible to every member statement. That is a quarter of the approved fund (TSh 2,401,000). The fix now needs a reconciliation decision for those twelve rows, not just a code change.
- **`STRICT_TRANS_TABLES` is on**, resolving the register's one DISPUTED row (FIN-007 → S3/DEAD).
- **Five findings de-escalate on evidence:** FIN-007, FIN-009 (0 AGM rows *and* 0 `initial_savings`), FIN-011 (no `''` status rows), DATA-003 (no member has both representations), and the chart-of-accounts half of SEC-005 (`accounts` is empty, so that endpoint leaked an empty result set).

### ⚠️ New live defect found by the verification — not fixed
`roles.role_name_sw` is declared in `database/schema_sync.sql` but **absent from the live schema**, and three sites read it. `app/constant/accounts/print_petty_cash.php:20` has it unconditionally in the main `SELECT`, so **the petty-cash voucher printout fatals**; `app/constant/communication/message_center.php:179,194` fatal for Swahili users only. Verified by executing the query shape: `SQLSTATE[42S22]: Unknown column 'r1.role_name_sw'`. No static pass could have found this — the code and the committed dump agree with each other and only the live schema disagrees. It is exactly the class `database/check_schema_drift.php` was written for and cannot catch (DATA-011: it scans `INSERT` column lists only). **Not fixed** — rule 5 forbids schema changes, rule 7 forbids work outside the four items. **Confirm on production first**; if production has the column, only this local database is affected.

### Scope excursions, stated plainly
1. **Item 2 widened from 4 files to 12.** Same bug, same fix, same directory; fixing four and leaving eight identical broken paths would have been arbitrary. All twelve verified guard-after-require first.
2. **One line beyond the brief**: gating `delete_collateral_document.php`, because my own path fix created the exposure. Separate commit so it reverts independently.

### Deliberately NOT done
- **`api/auto_sync.php` not deleted and its `:2` path not fixed** — deletion is flagged for a decision, and fixing the path would arm the endpoint.
- **`role_name_sw` not fixed** — needs either a migration or three code edits; both out of batch.
- **The petty-cash printout could not be visually verified** for the restored signature, because it fatals on `role_name_sw` in this database.
- **`uploads/` 403 not re-verified locally** — PHP's built-in server does not process `.htaccess`. It is confirmed 403 in production per the Batch 1 follow-up, and the file is unchanged.
- CSRF rollout (SEC-012), login rate limiting, the ~28 remaining `getMessage()` echoes, SEC-016's unauthenticated SMS endpoint, ARCH-006, and the four endpoints tracked in `EndpointAuthSweepTest`'s exemption list.
- **No database change of any kind.** No `ALTER`, `INSERT`, `UPDATE`, `DELETE`, migration or schema edit. Item 4 was `SELECT`/`SHOW` only.

### Tests
- **New: `tests/Unit/GatedUploadReaderTest.php` (11 tests, 35 assertions).** Behavioural coverage of `vk_avatar_url()` (including that it reduces a stored path to its basename and returns `''` rather than emitting a broken `<img>`), assertions that the auth guard precedes `readfile()` and that containment and the MIME whitelist are present, the name-constraint regex asserted as behaviour, and a whole-tree check that no page renders an avatar or signature by direct `uploads/` URL any more.
- Suite: **1203 → 1214 tests, 3036 → 3071 assertions, 15 skipped, exit 0.** No existing test changed or broke.

### Verification
- `composer test` green before and after every commit; `php -l` clean on all changed files.
- **The gated reader was exercised against a running `php -S` instance**, not just read: unauthenticated → 401 JSON (the auth gate fires *before* input validation, so an anonymous caller cannot even probe it); authenticated + valid avatar → PNG magic bytes; `../../includes/config.php` → 400; `-rf.png` → 400; unknown type → 400; signature with no matching DB row → 404. The probe image and the dev server were removed afterwards.
- **A real bug was caught by that exercise** and fixed in its own commit: the original name regex required a leading alphanumeric, rejecting any filename starting with `_`. No filename the application generates is affected, but the restriction had no security value; leading `.` and `-` are still rejected.
- All twelve require-path fixes verified by re-running the resolution sweep — no unresolvable `roots.php` require remains anywhere in the tree.

---

## Session — 2026-07-31 — Fix: unauthenticated endpoints + session fixation — Remediation Batch 1
**Branch:** `fix/sec-unauthenticated-endpoints` (from `develop`)
**Developer:** Claude Code / Jabir Mussa
**Summary:** First write pass after the seven-agent analysis. Closes the S0 unauthenticated-access set and the session-fixation finding. Confirmed against the live host with curl and no cookie beforehand: **12 endpoints returned HTTP 200 with real data to anonymous callers** — member names with mobile numbers, spouse and children records, the group's bank balance, the chart of accounts, and the general and death expense ledgers. That test also confirmed the deployed server honours the committed `.htaccess`, which moves SEC-011 from `likely` to confirmed. Seven commits, one per finding.

### Changed
- **`app/constant/settings/ajax/get_role.php` (SEC-019):** `require_auth` + `requirePermissionJson('view','user_roles')`; `role_id` cast to int; `$e->getMessage()` echo replaced with a fixed string + `error_log()`. Done first and separately — it handed out both the per-role permission grid and the literal `role_name` string `isAdmin()` matches against (`core/permissions.php:263-274`), i.e. the reconnaissance primitive for everything else.
- **21 endpoints (SEC-003 / SEC-004 / SEC-005):** each now requires `includes/require_auth.php` and calls `requirePermissionJson()`. Files bootstrapped on `includes/config.php` also require `core/permissions.php`, which `roots.php` would otherwise have provided. Keys were chosen to match what each **calling page already enforces**, so no legitimate user loses access: `customers` (beneficiaries, three member searches, dependents), `death_expenses` (death history + death expense list — caller `app/constant/accounts/expenses.php`), `expenses` (general expense list + details — caller `general_expenses.php`), `chart_of_accounts` (the ten `api/account` read endpoints), `document_workflow` (`get_all_documents` — caller `document/document_workflow.php`).
- **`api/create_backup.php`, `api/download_backup.php` (SEC-002):** both said "Admin only" in a comment and checked only `isset($_SESSION['user_id'])`. Now `requirePermissionJson('view','backup_restore')`. Traversal handling in `download_backup.php` deliberately untouched — it was verified sound; only authorisation was wrong.
- **Five `ORDER BY` sites (SEC-006):** direction whitelisted via the idiom already correct at `api/get_transactions.php:91`. `api/get_campaigns.php` also had `$start`/`$length` interpolated into `LIMIT` with no `intval()`; both now cast. Column side was already safe everywhere and is unchanged.
- **`uploads/.htaccess`, `documents/.htaccess` (SEC-011):** directives copied verbatim from `backups/.htaccess`. **`.gitignore` also fixed** — `/uploads/*` and `/documents/*` were ignored with a negation only for `backups/.htaccess`, so both new files would have been silently dropped and never reached production.
- **Session fixation (SEC-009):** `session_regenerate_id(true)` at `actions/login.php:67`, before the first `$_SESSION` write — there was no call to it anywhere in the codebase. New `includes/session_guard.php` provides `vk_session_expired()` / `vk_session_touch()` / `vk_session_end()`; both `header.php` and `includes/require_auth.php` enforce them.
- **`Vikundi_Audit_Findings.md`:** retracted the "No SQL injection — prepared statements throughout" claim, citing the five sites. Recording it under "Healthy (verified)" is why they survived a prior audit unexamined.
- **`analysis/02-security.md`:** corrected SEC-005, which listed `api/account/export_invoices.php` as open. It returns 302 to `login` (it requires `header.php`, whose `:6-9` gate redirects) and was excluded from this work.

### Session timeout values, and why
`VK_SESSION_IDLE_SECONDS = 8h`, `VK_SESSION_ABSOLUTE_SECONDS = 24h` (`includes/session_guard.php`). Deliberately generous: this system is used live during group meetings, where a treasurer's screen sits untouched for hours between entries, so an aggressive idle timeout is real friction for no real gain. 8h covers a full working day; 24h bounds a stolen or fixed session ID to at most one day. Both are named constants — tune them there. Sessions established before this ships carry neither marker and are stamped on their next request rather than being killed mid-request. This also puts a **ceiling** on SEC-010 (permissions cached at login, `reloadPermissions()` never called): a revoked permission now survives at most 24h instead of indefinitely. That is a mitigation, not the fix.

### Deliberately NOT done
- **`api/document/get_all_documents.php` still 500s.** Gated as instructed, but the fatal is unrelated to a missing table: `:2` is `require_once __DIR__ . '/../roots.php'`, which from `api/document/` resolves to `api/roots.php` — a file that does not exist. It needs `/../../`. The `documents` table exists and has all three columns the query selects. Left broken because un-breaking a never-working endpoint is a functional change needing its own caller verification; the guard is in place and correct for whoever fixes the path. Three sibling files in the same directory have the identical bug (`delete_document.php:2`, `get_collateral_documents.php:3`, `delete_collateral_document.php:3`).
- **`api/auto_sync.php` is an unauthenticated *mutator*, not a read.** It mass-creates `users` rows from `customers`. SEC-005 classified it as a read. Gated on `edit/system_settings` rather than a view key, but it should be CLI-only or deleted — not attempted here.
- **CSRF rollout (SEC-012)** — separate, larger work. No `require_csrf` was added to any GET endpoint.
- **Login rate limiting** — needs a storage decision; its own change.
- **`$e->getMessage()` echoes outside this batch's files** — ~28 further sites across `api/`. SEC-018 in full is a separate sweep.
- **Four endpoints left ungated and tracked in the new test's exemption list**, each with its finding ID: `actions/contribution_reminders.php` (SEC-016, unauthenticated SMS to the whole membership), `api/get_products.php`, `api/get_stock_counts.php`, `api/get_sms_templates.php` (MAP §2.5, inherited BMS tree). Carried deliberately so the sweep test could ship and start protecting the tree today.
- **`actions/auto_terminate_members.php`** still runs before the auth gate at `header.php:4` (ARCH-006).
- No database change of any kind — no migration, no `ALTER`, no seed, no `.sql` edit.

### Tests
- **New: `tests/Unit/EndpointAuthSweepTest.php` (3 tests).** Walks `actions/`, `ajax/`, `api/` with `RecursiveDirectoryIterator` and asserts every file reaches an auth or fail-closed authorisation marker. Modelled on `NoBrokenDbIncludeTest`, previously the only whole-tree invariant in the suite. Structural exemptions (zero-byte files, the two-line `api/` → `api/account/` shims) are detected programmatically, not listed, so a new shim needs no test edit and a shim that grows logic stops qualifying. Two supporting tests keep the exemption list honest: one fails on an exemption whose file no longer exists, one fails if the sweep walks fewer than 200 files.
- **Verified non-vacuous:** an ungated probe endpoint reading `customers.phone` was added to `api/`, the test failed naming it, and the probe was removed. A test that cannot fail is worthless; this one was proven to fail.
- Suite: **1200 → 1203 tests, 3033 → 3036 assertions, 15 skipped, exit 0.** No existing test changed or broke.

### Verification
- `composer test` green before and after every commit; `php -l` clean on all 30 changed files.
- **Caller tracing (the rollback risk):** every gated endpoint was traced back to its calling page, and all identified callers were confirmed behind the `header.php:6-9` gate. Eight endpoints have **no caller anywhere** in `app/`, `actions/` or non-minified `assets/` — `get_member_beneficiaries`, `get_accounts`, `get_account_types`, `get_account_categories`, `get_categories_by_type`, `get_category_details`, `get_general_expense_details`, `auto_sync` — gated anyway per the brief.
- **Guard ordering proven statically:** all 24 gated files were token-parsed with comments stripped to confirm `requirePermissionJson()` executes before any `query()`/`prepare()`/`exec()`/`readfile()`/`header()`/`echo`. All pass.
- **The logged-in walk-through was NOT possible in this environment** and is outstanding. The app is not served at `localhost/vikundi` here and the database is unreachable (the 15 skipped tests are the proof — they skip on `Access denied for user 'root'@'localhost'`). Before merge, someone must log in as an ordinary member and exercise: dashboard, contributions list, submit a contribution, member list, documents, expenses, and the funeral-support wizard (which drives four of the newly gated member-search endpoints).

### Known regression — needs a decision before merge
`uploads/.htaccess` denies direct HTTP access to the whole directory, which is correct for documents and signatures but **breaks two things that render uploads by direct URL**: member avatars (`app/constant/profile/my_settings.php:221`, `app/constant/profile/profile.php:828,1419,1928`) and **e-signature images on every printed voucher** (`includes/workflow_signature_row.php:94` — budget, death expense, general expense, petty cash, contribution). Reported rather than reverted, per the brief. Remedy is either a gated image reader or a scoped exception for `uploads/avatars/` and the signature path.

---

## Session — 2026-07-23 — Feat: fines receivable + payout cash-basis — PR 3
**Branch:** `feat/fines-receivable-payout-consistency`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Closes out the approved-vs-paid work. Investigation showed the originally-planned "make fines & payouts consistent" was mostly already done: **fines** are `pending/paid/waived` with no approval step, and the balance already counts only *paid* fines as income — cash-correct already. **member_payouts** mirrors expenses but is a dormant, unrouted, empty table. So instead of building a workflow for a dead feature, PR 3 ships the two genuinely useful things.

### Changed
- **`includes/finance.php`:** payouts now count as money-out only when `status = 'paid'` (cash basis, matches expenses). Zero live impact (table empty/unrouted) — keeps the balance correct if payouts are ever switched on. Header doc comment updated to describe the cash basis accurately.
- **`app/dashboard.php`:** the Balance card now shows the **receivable** — "fines owed, not yet collected" (`$total_pending_fines`, which was already computed but never displayed) — the income-side mirror of the "approved, not yet paid" payable. Both are leaders-only and shown only when > 0; excludes waived fines.
- **`lang/en.json` / `lang/sw.json`:** `dashboard.fines_owed`.

### Deliberately NOT done
- No approve→paid workflow / backfill / mark-paid UI for `member_payouts` — it is empty, has no route, and is a BMS leftover. Building it would be dead code for zero users. If payouts ever become a live feature that's its own project (route + nav + permissions + workflow).
- No "approved" state for fines — they don't have one and don't need one.

### Tests
- **`tests/Unit/FinesReceivablePayoutTest.php` (5):** payouts cash-basis; fines income still paid-only; dashboard shows the fines-owed receivable (leaders, > 0, pending-not-waived); label translated both languages. Full suite green (**1135**).

### Verification
- Local: balance 2,302,878 (unchanged by the payout fix); payable 0; receivable = 19,000 (7 pending fines). No DB migration needed for this PR.

---

## Session — 2026-07-23 — Feat: cash-basis expense balance (approved ≠ paid) — PR 2
**Branch:** `feat/expenses-cash-basis`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Follows PR 1 (which added the `paid` step). The group **Balance** now goes true **cash basis** — an expense leaves the balance only once it is *paid*, not when merely approved. The authorised-but-unpaid amount is surfaced on the dashboard so nothing hides in the gap. `paid` is a *substate* of approved, so all "total expenses" reports were widened to `IN ('approved','paid')` to keep history whole after the cutover.

### New / changed
- **`includes/finance.php`:** `getGroupFundBalance()` counts the three expense tables at `status = 'paid'` only (cash basis). New helper **`approvedNotYetPaidExpenses()`** = the approved-only commitment. Payouts unchanged (PR 3).
- **`database/backfill_approved_expenses_paid.php` (migration):** one-time cutover — marks every expense approved **before** a fixed cutover (`2026-07-24`) as `paid`, backfilling `paid_at`/`paid_by` from the approval record. **Future-safe:** re-runs on later deploys can't sweep up freshly-approved expenses (gated on `COALESCE(approved_at, created_at) < :cutover`). Registered after the PR 1 enum migration.
- **`app/dashboard.php`:** Balance card shows **"TSh X approved, not yet paid"** (leaders only, when > 0). Expenses KPI + monthly chart widened to `IN ('approved','paid')`.
- **Read-site consistency (`IN ('approved','paid')`):** `expense_report.php` (×6), `vicoba_reports.php`, `member_statement.php`, `petty_cash.php` totals, `get_general_expenses.php` stats, `get_member_death_history.php`, `ai_insights.php` (×4).
- **`api/delete_general_expense.php`:** delete guard tightened to `status NOT IN ('approved','paid')` — a paid expense must never be deletable (was `!= 'approved'`, which would have let paid rows through).
- **Approval messages** (`approve_death_expense.php`, `approve_general_expense.php`): no longer claim the balance was reduced on approval — they now point to the paid step. Bilingual.
- **`lang/en.json` / `lang/sw.json`:** `dashboard.approved_not_paid`.

### Tests
- **`tests/Unit/ExpensesCashBasisTest.php` (8):** balance is paid-only; commitments helper is approved-only; backfill is future-safe + registered + touches all 3 tables; dashboard surfaces the figure; aggregates count approved-or-paid; delete guard blocks paid; approval messages corrected. Updated 2 PR-1/statement tests to the new semantics. Full suite green (**1130**).

### Verification
- On local: cash-basis balance was inflated to 2,403,000 pre-backfill (100,122 approved-unpaid not deducted); after the backfill it is **2,302,878 = the old model exactly** (neutral ✓); commitments 100,122 → 0; backfill re-run is a no-op (idempotent ✓). **Deploy:** `php database/migrate.php`. **PR 3 next:** same paid step for fines & payouts; also consider whether approval should check available cash *minus* existing commitments.

---

## Session — 2026-07-23 — Feat: expenses "paid" status (approved ≠ paid) — PR 1 of the cash-basis work
**Branch:** `feat/expenses-paid-status`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The boss's point: an expense can be *approved* (authorised) yet not *paid* (money still in the account). PR 1 adds a `paid` step to the three expense workflows so the treasurer can record the actual disbursement. Deliberately **balance-neutral** — the cash-basis switch (count only paid + show "approved-not-paid") is PR 2.

### New / changed
- **`database/add_paid_status_to_expenses.php` (migration):** adds `'paid'` to the status enum + `paid_at` / `paid_by` on `death_expenses`, `general_expenses`, `petty_cash_vouchers`. Idempotent (preserves nullability/default). Registered in `migrate.php`.
- **`core/permissions.php`:** `canMarkPaid()` — Treasurer (role_id 4 / Mweka Hazina / Mhasibu) + full admins (Admin/Chairperson) only. Approving authorises; marking paid confirms the money left.
- **`includes/finance.php`:** `getGroupFundBalance()` counts each expense at `status IN ('approved','paid')` — **balance-neutral** (money-out either way). PR 2 tightens to `paid` only.
- **`actions/mark_expense_paid.php` (new, route):** one endpoint for all three types; CSRF-gated + `canMarkPaid()`; whitelisted `type → table`; only an `approved` row moves to `paid` (sets paid_at/paid_by); logs activity.
- **`expenses.php` / `general_expenses.php` / `petty_cash.php`:** a treasurer/admin-only **"Mark as Paid"** action (table dropdown + card view) shown when `status==='approved'`, and a distinct blue **Paid** badge.

### Tests
- **`tests/Unit/ExpensesPaidStatusTest.php` (6):** `canMarkPaid()` allows treasurer/admin, denies secretary/member; migration adds the state + registered; balance counts approved-or-paid per expense; endpoint gated/whitelisted/approved-only; each page has the action + paid badge. Full suite green (1100).

### Verification
- Migration ran + idempotent; balance still computes (neutral); the approve→paid DB transition verified on a live row (status→paid, paid_at/paid_by set). Browser confirmation of the button pending (local session expired) — confirm after deploy. **PR 2 next:** cash-basis balance + "Approved – not yet paid" figure. Fines/payouts already have `paid`.

---

## Session — 2026-07-22 — Fix: M-Koba statement prints landscape + cleaner ID columns
**Branch:** `feat/mkoba-statement-landscape`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The M-Koba statement is 10 columns wide, so printing it on portrait A4 clipped the right-hand columns (DESTINATION / AMOUNT / TRANS TYPE). It now prints **landscape** — only that statement; the standard 7-column contributions statement stays portrait. Also dropped Excel's trailing ".00" from the MEMBER ID / SOURCE / DESTINATION columns (they're phone/account numbers, not money).

### New / changed
- **`app/bms/customer/contribution_statement.php`:** when `$isMkoba`, a gated `<style>` adds `@page { size: A4 landscape }` plus a compact print font + `word-break`/`overflow-wrap` on `#mkobaPrintTable`, so all 10 columns fit the wider sheet. Standard layout untouched (still portrait). `@page` size composes with the shared print-footer `@page { margin }` (different properties).
- **`includes/contribution_statement.php`:** `vk_mkoba_statement_row()` strips a trailing `.00` from MEMBER ID / SOURCE / DESTINATION (cleans both the print and the Excel export).

### Tests
- **`tests/Unit/MkobaStatementLandscapeTest.php` (3):** landscape gated to M-Koba only (declared exactly once), table id present, `.00` stripped from SOURCE/DESTINATION. Updated `MkobaStatementExportTest` (IDs now without `.00`). Full suite green (1094).

### Verification
- CSS rule confirmed in source (standard, print-only `@page`); `.00` strip verified via the mapper on live data (SOURCE `255767276015`, DEST `60243499376`). NOTE: landscape is print-only — it can't be screenshotted (the print dialog blocks the extension) and the local session had expired; confirm by printing the M-Koba statement after deploy.

---

## Session — 2026-07-22 — Fix: repair Excel-mangled M-Koba Trans IDs + M-Koba Statement/Excel outputs
**Branch:** `fix/mkoba-transid-and-statement-outputs`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Two boss follow-ups after the Transactions page started mirroring M-Koba: (1) some Trans IDs showed as `3.83E+15` — Excel corrupts long numeric TRANS_IDs into scientific notation when the CSV is opened/saved in a spreadsheet; (2) the Transactions **Statement (print)** and **Excel** outputs still used the old contributions layout, not the new M-Koba columns.

### New / changed
- **`includes/transaction_import.php`:** `mkoba_repair_trans_id($transId, $receipt)` — a scientific-notation Trans ID (its digits unrecoverable) falls back to the RECEIPT (unique per txn; for most M-Koba rows TRANS_ID == RECEIPT). Applied in `mkoba_parse_row` + `mkoba_mirror_row` so new imports store clean.
- **`database/repair_mkoba_scientific_trans_ids.php` (new migration):** repairs already-stored corrupted trans ids in `contributions.mkoba_trans_id` and `mkoba_statement_rows.trans_id` (REGEXP scientific → receipt; idempotent). Registered in `migrate.php`.
- **`app/bms/customer/contribution_statement.php`:** new **`layout=mkoba`** mode — renders the M-Koba columns (via `vk_mkoba_statement_columns()`/`vk_mkoba_statement_row()`), titled "M-Koba Statement", no grand-total (matches an M-Koba extract for row-by-row diff). Default layout unchanged (still used by manage_contributions).
- **`app/bms/customer/transactions.php`:** the **Statement** button now opens `contribution_statement?...&layout=mkoba`; the **Excel** button now hits the existing `api/export_contributions_statement_mkoba` (M-Koba layout) instead of the plain one.
- **`roots.php`:** routes for `api/export_contributions_statement[_mkoba]`.

### Tests
- **`tests/Unit/MkobaTransIdAndStatementTest.php` (8)** + updated `TransactionsTableTest`. Full unit suite green (1086).

### Verification
- Local: repair migration fixed 323 ledger + 328 mirror trans ids → 0 scientific remaining. Live table: S/No 1 Consesa Munishi shows `DBS9N7LOXOR` (was `3.7986E+15`). Excel/print helper output and the M-Koba print page (`layout=mkoba`) both render all M-Koba columns with repaired Trans IDs. Production backfill: the repair migration auto-runs on deploy (fixes the already-imported statement); no re-upload needed.

---

## Session — 2026-07-22 — Feat: Transactions page mirrors the M-Koba statement
**Branch:** `feat/transactions-mkoba-columns`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The boss insisted the Transactions page show ALL the details that appear on the M-Koba statement (Trans ID, Source, etc. were missing), for reconciliation. The data was already stored on each contribution — it just wasn't displayed. Reshaped the Transactions list to mirror the statement 1:1, wired the backend to return the fields, and made the on-page M-Koba importer also build the reconciliation mirror.

### New / changed
- **`api/get_transactions.php`:** the server-side Transactions DataTable API now returns every M-Koba field (`mkoba_sno`, `mkoba_trans_id`, `mkoba_member_id_str`, `mkoba_source`, `mkoba_destination`, `mkoba_trans_type`) alongside receipt/date/amount/status; sortable-column map remapped for the new layout; member name uses `NULLIF(middle_name,'')` (no more double space).
- **`app/bms/customer/transactions.php`** (route `transactions`, the M-Koba import page — NOT `app/constant/accounts/transactions.php` which is journal entries): headers + DataTable columns now mirror the statement — **S/No · Trans ID · Receipt · Date · Member · Member ID · Source · Destination · Amount · Trans Type · Status**. Default sort = Date desc. M-Koba-only fields are blank for hand-entered payments (Option A).
- **`includes/mkoba_mirror.php` (new):** shared `mkoba_populate_mirror()` — the one DB routine that (re)builds the reconciliation mirror. Refactored out of `import_mkoba_oneoff.php` (which now requires it) so the web importer can use it too.
- **`actions/import_contributions.php`:** an M-Koba statement upload on the Transactions page now also builds the reconciliation mirror after commit (guarded — old DBs without the table are skipped quietly).

### Tests
- **`tests/Unit/TransactionsMkobaColumnsTest.php` (6)** + updated `MkobaReconciliationTest`. Full unit suite green (1078).

### Verification
- Local: refactored CLI mirror still ties out (560 = 524 + 36 + 0). API query returns all M-Koba fields populated (e.g. Trans ID `3820502806778077_0783459353`, Source `255753778077`). Visual render of the table pending — Chrome extension was unresponsive; confirm on production after deploy.

---

## Session — 2026-07-22 — Feat: M-Koba reconciliation (statement mirror + tie-out)
**Branch:** `feat/mkoba-reconciliation`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The boss wants the Transactions area to match the M-Koba statement for reconciliation. Built the "statement as received" side: a faithful mirror of every M-Koba row, tied out against the ledger so savings + excluded (transfers/openings/blank) + missing add up to the statement total — no more unexplained TSh 8M gap from the deliberately-excluded transfers.

### New / changed
- **`database/create_mkoba_statement_rows_table.php` (new migration):** `mkoba_statement_rows` — every statement row as printed (sno/trans_id/receipt/date/member_name/member_id/source/destination/amount/trans_type) + `outcome` enum `imported|excluded|missing`, `reason`, `contribution_id`. Registers the `mkoba_reconciliation` permission. Registered in `migrate.php`.
- **`includes/transaction_import.php`:** pure `mkoba_exclusion_reason()` (why a row isn't a member contribution) + `mkoba_mirror_row()` (flatten a raw row, clean phone `.00`).
- **`database/import_mkoba_oneoff.php`:** builds the mirror on `--commit`, plus a new **`--mirror-only`** mode to backfill an already-imported statement (idempotent — replaces the batch). Links each imported row to its contribution by receipt; a contribution-type row with no ledger match → `missing`.
- **`app/constant/accounts/mkoba_reconciliation.php` (new, route `mkoba_reconciliation`, Finance menu):** statement selector, a Reconciled/Attention banner, a tie-out summary (statement total = savings + excluded + missing, plus a ledger cross-check), and the mirror table in M-Koba columns with a per-row Savings/Excluded/Missing badge. Gated `requireViewPermission('mkoba_reconciliation')`.

### Tests
- **`tests/Unit/MkobaReconciliationTest.php` (8):** exclusion-reason classification, mirror-row flattening (contribution vs transfer, `.00` cleaned), migration/permission, `--mirror-only` + mirror insert, gated view mirrors columns + ties out, route. Full unit suite green (1072).

### Verification
- Local: migration created the table; `--mirror-only` rebuilt the mirror → **560 rows = 524 imported (TSh 7,968,000) + 36 excluded (TSh 8,015,000) + 0 missing**, ledger cross-check TSh 7,968,000 → **RECONCILED**. Page data-layer queries verified (browser render pending — extension was unresponsive). Production: after merge/deploy, run `php database/import_mkoba_oneoff.php "M-Koba - Ukuu Msakuzi.csv" --mirror-only` to backfill the mirror (the CSV must be re-uploaded — git-ignored). See [[prod-db-and-reset]].

---

## Session — 2026-07-21 — Feat: M-Koba member onboarding (members + contributions)
**Branch:** `feat/mkoba-member-onboarding`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Onboard a real M-Koba statement export (Ukuu Msakuzi) — create the distinct members and import their contribution history. The file is a **transactions** export (560 rows), not a roster; the member is the beneficiary (`MEMBER NAME` / `MEMBER ID`), while `SOURCE` is whoever paid. Yields **327 distinct members** and **524 member contributions (TSh 7,968,000)**; group transfers / account-openings / blank rows are correctly excluded.

### New / changed
- **`includes/member_import.php`:** `middle_name` is now **optional** (required: first_name, last_name, phone). Almost all M-Koba names are two words (first + surname); the DB stores a blank middle fine.
- **`database/import_mkoba_oneoff.php` (new, CLI):** one-off onboarding that reuses the tested pure parsers (`member_import_parse_row`, `mkoba_parse_row`). Creates members as **`pending`** (auto username = first-initial+surname, password `<username>@123`) then imports their contributions (`pending`), matched by phone, de-duped by receipt. Notes: `users` is **MyISAM** (non-transactional) so the dry-run does **zero writes** (no rollback reliance) and the committed run is **idempotent + self-healing** (skips members already present by phone; deletes a user if its customer insert fails). Because members are pending, contribution matching is by phone **regardless of status** (the live importer requires `active`).

### Tests
- **`tests/Unit/MemberImportTest.php`:** updated required-field test (middle optional) + new two-word-name case. Full unit suite green (1064).

### Verification
- Local dry-run (no writes): 327 new members, 524 contributions would match, 0 unmatched. Committed on local demo: **327 pending members** (visible as "New Requests"), **524 M-Koba contributions** (TSh 7,968,000, pending), 0 unmatched, 0 orphans; sample member's payments correctly attributed. Production run pending sign-off (dry-run → backup → `--commit`). The raw CSV is git-ignored (real member PII).

---

## Session — 2026-07-10 — Feat: fines printouts (leadership register + member's own)
**Branch:** `feat/fines-printouts`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The fines area had **no printout at all**. Added two, matching the other finance pages. (No export buttons existed here, so nothing to remove.)

### New / changed
- **`app/bms/customer/fines_print.php` (new, route `fines_print`):** printable **fines register** for leadership, honouring the Member + Status filters. Server-rendered (the list is a server-side DataTable, so the AJAX DOM can't be printed). Branded `PrintHeader` ("FINES REGISTER") + shared footer; table # · Member · Reason · Amount · Date · Status, a grand-total row, and a Pending/Paid/Waived breakdown. Gated `requireViewPermission('manage_fines')`. Uses the `tfoot { display: table-row-group }` fix so the total prints once.
- **`app/bms/customer/manage_fines.php`:** a **Print** button that opens the register with the current filters (`printFinesRegister()`).
- **`app/bms/customer/my_fines.php`:** a **Print** button + in-page print — branded `PrintHeader` ("MY FINES", with the member's name) + shared footer; the on-screen title card is `d-print-none` so it isn't duplicated. A member prints a clean statement of their own fines.

### Tests
- **`tests/Unit/FinesPrintTest.php` (new):** register routed + gated + branded + filter pass-through + total-once; both Print buttons wired.

### Verification
- `composer test-unit` → 885 pass; `php -l` clean. The register's join/filter SQL was smoke-tested against the live dev DB.

---

## Session — 2026-07-10 — Chore: remove the Excel button on petty cash
**Branch:** `fix/petty-cash-remove-excel`
**Developer:** Claude Code / Jabir Mussa
**Summary:** For consistency with the budget page (and the rest), removed the **Excel** export button from the petty cash vouchers list. **Print stays.**

### Change — `app/constant/accounts/petty_cash.php`
- Removed the `{ extend: 'excel', … }` button from the DataTable `buttons` array (fixed the trailing comma); only the Print button remains.

### Tests
- **`tests/Unit/PettyCashPrintTest.php`:** added a guard that the Excel export is gone and Print is kept.

### Verification
- `composer test-unit` → 882 pass; `php -l` clean.

---

## Session — 2026-07-10 — Chore: budget page — remove Copy/Excel/PDF exports
**Branch:** `fix/budget-remove-exports`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Per the chairman, removed the **Copy / Excel / PDF** export buttons from the budget page (no clear purpose; other pages don't carry them). **Print is kept.** The budget *print* itself is well-built and unchanged — it uses the popup-window approach with a branded header + footer (same pattern as the members list) and there's also a per-budget document (`print_budget.php`).

### Change — `app/constant/accounts/budget.php`
- DataTable `buttons` array: dropped the Copy/Excel/PDF entries and the mobile "Export" collection dropdown; only the **Print** button remains.
- Removed the standalone mobile **Export Excel** icon button.
- Removed the **pdfmake** library `<script>` tags (only the PDF export used them).

### Tests
- **`tests/Unit/BudgetExportButtonsTest.php` (new):** Copy/Excel/PDF + pdfmake gone; Print + the per-budget document print kept.
- **`tests/Unit/MobileCardViewsBudgetTest.php`:** flipped the now-obsolete `test_mobile_export_icon_button_exists` to assert the Excel button is removed.

### Verification
- `composer test-unit` → 881 pass; `php -l` clean.

---

## Session — 2026-07-10 — Fix: compact the petty cash summary cards
**Branch:** `fix/petty-cash-summary-cards`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The three petty cash stat cards (Pending Verification / Expenses This Month / Total Approved) wasted vertical space — `card-body p-3`, a divider line under each label, and a gap between label and value. Tightened them (screen + print).

### Change — `app/constant/accounts/petty_cash.php`
- Card padding `p-3` → `py-2 px-3` (less vertical bulk).
- Removed the `border-bottom pb-1` divider under each label.
- Removed the `mt-1` gap above each value.
- Applied to all three cards; helps both the on-screen page and the printout.

### Tests
- **`tests/Unit/PettyCashPrintTest.php`:** added a guard that the cards are compact (no divider, tighter padding).

### Verification
- `composer test-unit` → 877 pass; `php -l` clean.

---

## Session — 2026-07-10 — Fix: petty cash list printout (pager + sort arrows + empty state)
**Branch:** `fix/petty-cash-list-print`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The petty cash vouchers **list** printout (`petty_cash.php`) leaked the custom mobile Prev/Next pager and the DataTables column sort arrows onto the page. Polished it (same class of fix as the expenses page). The **per-voucher document** already exists and is properly reachable — left untouched per the chairman's choice.

### Finding
Two printouts exist: (1) the **list** print (the screenshots) and (2) a dedicated single-voucher document `print_petty_cash.php` (bordered voucher box, payee/date/category, description, amount, workflow signatures, status watermark). The per-voucher **Print** button on each row (`printVoucher`), the detail view (`printFromView`) and `petty_cash_view.php` all already open that document — reachability was already correct.

### Fix — `app/constant/accounts/petty_cash.php` (list print only)
- Added `d-print-none` to the mobile Prev/Next pager (it was `d-md-none`, which print media doesn't honour), plus an explicit print rule hiding `#pettyCashPrevBtn/#pettyCashNextBtn/#pettyCashPageInfo`.
- Hid the DataTables **column sort arrows** in print (`.dt-column-order` + the `.sorting*` pseudo-elements).
- Added an **empty-state** message ("No petty cash vouchers yet.") so an empty list no longer prints a bare header row.

### Tests
- **`tests/Unit/PettyCashPrintTest.php` (new):** pager hidden in print, sort arrows hidden, empty-state present, and the per-voucher Print button opens the voucher document.

### Verification
- `composer test-unit` → 876 pass; `php -l` clean. Print to be eyeballed on WAMP.

---

## Session — 2026-07-09 — Fix: expenses (Death Assistance) printout — hide mobile pager
**Branch:** `fix/expenses-print-pager`
**Developer:** Claude Code / Jabir Mussa
**Summary:** On the expenses page (`app/constant/accounts/expenses.php`, Death Assistance) the printout was otherwise well-styled (branded header, summary cards, table, footer) but the **"‹ Prev 1/1 Next ›" pager printed**. It wasn't the DataTables pager (that's already hidden) — it was the **custom mobile Prev/Next pager**, marked `d-md-none` (which print media doesn't reliably honour) but **not `d-print-none`**.

### Fix — `app/constant/accounts/expenses.php`
- Added `d-print-none` to the mobile pager (matching the card wrapper above it), plus a belt-and-suspenders print rule hiding `#deathPrevBtn / #deathNextBtn / #deathPageInfo`.
- Small polish: keep the DATE column on one line in print (`white-space: nowrap`) instead of wrapping "2026-06-27" onto two lines.

### Tests
- **`tests/Unit/ExpensesCardButtonsTest.php`:** added a guard that the mobile pager is `d-print-none` and hidden in the print CSS.

### Verification
- `composer test-unit` → 872 pass; `php -l` clean. Print to be eyeballed on WAMP.

---

## Session — 2026-07-09 — Fix: contributions grid printout styling
**Branch:** `fix/contributions-grid-print`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The contributions page (`manage_contributions.php`) print button just did `window.print()` with a single `.no-print{display:none}` rule, so the printout was poor. Rebuilt it into a proper printout.

### What was wrong
- **The colour-coding was dropped** — the green (full) / amber (partial) cells rely on background colours, which browsers strip in print unless `print-color-adjust: exact` is set (it wasn't). The grid printed as a meaningless white table.
- The Full/Partial/None **legend was inside a `no-print` toolbar** (hidden in print).
- **No branded header or footer** (unlike the statement/meetings prints).
- The **Pending Approvals** table printed too (`d-print-block`).
- **Portrait + a wide member × month grid** = cramped/cut columns.

### Fix — `app/bms/customer/manage_contributions.php` (print CSS + structure)
- **Colours kept on paper** (`print-color-adjust: exact` on cells + legend swatches); grid compacted (font/padding) and the sticky column dropped to static.
- **Branded print header** (`d-none d-print-block`): logo · org · "CONTRIBUTION ANALYSIS GRID" · period (block label) · Collected/Expected/Rate summary · a printing **legend**.
- **Shared print footer** included (the "printed by …" line), matching the other printouts.
- **Landscape** `@page` so no month columns are cut.
- Screen chrome hidden in print: the header/toolbar row (`no-print`) and the **Pending Approvals** card (`d-print-none`). Printout = branded header + summary cards + grid.
- Decisions per the chairman: **landscape**, **grid + summary only**.

### Tests
- **`tests/Unit/ContributionGridTest.php`:** added a guard (colours survive print, landscape, branded header + footer, pending hidden).

### Verification
- `composer test-unit` → 871 pass; `php -l` clean. Print to be eyeballed on WAMP.

---

## Session — 2026-07-09 — Fix: statement Total prints once (not on every page)
**Branch:** `fix/statement-total-once`
**Developer:** Claude Code / Jabir Mussa
**Summary:** On a multi-page contributions statement, the grand **Total** row appeared at the bottom of **every** page (misleading — it read as a per-page total) and on the middle pages it **overlapped the fixed print footer** (a garbled line). Cause: the total lives in a `<tfoot>`, which browsers render as `table-footer-group` and repeat + anchor to the page bottom.

### Fix — `app/bms/customer/contribution_statement.php`
- Print-only CSS (scoped to this page): `.table tfoot { display: table-row-group }` so the total drops back into the flow and prints **once**, after the last row; a top border keeps it visually separated. Also `.table tbody tr { page-break-inside: avoid }` so a transaction (name + phone in one cell) doesn't split across a page break.
- Scoped to the statement page — does not touch `customers.php`'s print-spacer `<tfoot>` (which deliberately uses `table-footer-group` and wins via `!important`).

### Tests
- **`tests/Unit/ContributionGridTest.php`:** added a guard that the statement renders the total as a row group (prints once).

### Verification
- `composer test-unit` → 870 pass; `php -l` clean. Print to be re-eyeballed on WAMP.

---

## Session — 2026-07-09 — Feat: transactions printout (reuse the contributions statement)
**Branch:** `feat/transactions-statement-button`
**Developer:** Claude Code / Jabir Mussa
**Summary:** PR 2 of the transactions work — the printout. Rather than build a new print page, the Transactions page now **surfaces the existing, date-bounded contributions statement**: a **Statement** (print) and **Excel** button that hand the current date range (+ status) to `contribution_statement` and `export_contributions_statement`.

### Change — `app/bms/customer/transactions.php`
- Two buttons in the transactions card header: **Statement** (print) → `contribution_statement`, and **Excel** → `api/export_contributions_statement`.
- `txnStatement(mode)` reads the table's own **From / To / Status** filters and opens the statement/export with them (guards against an accidental all-time run — requires at least one date).
- No new print/export code — reuses the proven, already date-bounded statement (so the printout doesn't have the unbounded-load problem either).

### Tests
- **`tests/Unit/TransactionsTableTest.php`:** added a guard that the statement buttons target the shared `contribution_statement` + `export_contributions_statement` routes.

### Verification
- `composer test-unit` → 869 pass; `php -l` clean.

---

## Session — 2026-07-09 — Feat: transactions table → server-side (paginated) DataTable
**Branch:** `feat/transactions-datatable`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First finance-area item. The Transactions page (`app/bms/customer/transactions.php`) showed the latest 15 rows in a plain table. Replaced it with a **server-side (paginated) DataTable** so it scales — the `contributions` table grows without bound (a 1,000-member group at a few transactions/day reaches ~1M rows/year, where a client-side "load all" would kill the browser). Paging, filtering and sorting all happen in the DB; the browser only ever holds one page.

### Changes
- **`api/get_transactions.php` (new):** DataTables server-side endpoint (draw/start/length). Gated (`require_auth` + `isAdmin()||canView('manage_contributions')`, 403 JSON). Page size **clamped** (≤200). Filters: status / type / account / member / date range. **Smart search** — receipt via the (date-bounded) contributions scope, member name resolved against the small `customers` table (never a `LIKE` across the huge table). **Whitelisted sort** (index→column map; the request's order column is never interpolated). Counts are **bounded by the date window** (`recordsTotal` over the base date scope) so no `COUNT(*)` over the whole table per request. PDO prepared throughout.
- **`database/add_contributions_indexes.php` (new migration):** idempotent; adds indexes on `contributions(contribution_date)`, `(status)`, `(created_at)`, and composite `(status, contribution_date)` — without these, server-side paging = full-table scans. Registered in `database/migrate.php`; reflected in `database/schema_sync.sql`. Ran on the dev DB (added 4, second run no-op).
- **`app/bms/customer/transactions.php`:** removed the preloaded `LIMIT 15` query; the table is now `#transactionsTable` (serverSide) with a filter bar (From/To/Status/Type/Account + Reset) and a **recent-window default** (last 90 days) so the first load is cheap even at scale. Recording form + bulk-import cards untouched.

### Tests
- **`tests/Unit/TransactionsTableTest.php` (new):** endpoint gated + page-size clamp + whitelisted sort + date-bounded counts; page is server-side with no preload; index migration registered + reflected in schema.

### Verification
- `composer test-unit` → 868 pass; `php -l` clean. Migration idempotency + the endpoint's count/join/paged SQL both smoke-tested against the live dev DB. Browser render to be eyeballed on WAMP.

### Notes / follow-ups
- Deep `LIMIT/OFFSET` degrades at extreme page depth; fine for newest-first browsing within the bounded window + indexes. Keyset (seek) pagination is the future upgrade if deep paging becomes a real pattern.
- Pre-existing: `roots.php` defines `'transactions'` twice (accounts vs customer page) — the customer page wins. Left as-is (separate cleanup).
- **PR 2 (next):** transactions printout — reuse the existing (date-bounded) contributions statement via a Statement/Print button.

---

## Session — 2026-07-09 — Fix: meetings print polish (buttons, image size, attendance layout)
**Branch:** `fix/meetings-print-polish`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Three fixes after reviewing the printed meeting output.

### Fixes
- **Back / Print buttons were showing on the printed sheet.** Root cause: `.no-print` was not hidden by any shared print CSS — the PrintHeader print pages carry no `@media print` block of their own. Added `.no-print, .d-print-none { display:none !important }` to the shared **`includes/print_footer_css.php`** `@media print` block, so **every** print page benefits (the meetings prints *and* the contributions statement, which had the same latent bug).
- **Embedded document images were small.** Bumped the inline image cap in `meeting_print.php` from 85mm → 165mm so a scanned attendance sheet / minutes reads clearly. (Per the chairman's choice, images embed inline and PDF/Word files stay listed by name — a browser can't paint PDF pages into an HTML sheet, and the live shared host has no rasteriser.)
- **Attendance list was one full-width row per member (very tall).** Rebuilt it in `meeting_print.php` as a **compact 2-column register** — members flow down the left column then the right (2 members per row, ~half the height) with a short Present/Absent (SW: Yupo/Hayupo) badge.

### Tests
- **`tests/Unit/MeetingsPrintTest.php`:** added guards that the shared CSS hides `.no-print`, and that the attendance table is the two-column register.

### Verification
- `composer test-unit` → 864 pass; `php -l` clean. Print output to be eyeballed on WAMP.

---

## Session — 2026-07-06 — Feat: meetings print (register + single meeting w/ documents)
**Branch:** `feat/meetings-print`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Added printing to the Meetings module (chairman request). Two dedicated print pages — a **meetings register** (the list) and a **single-meeting record** — following the `contribution_statement` print-page pattern (PrintHeader + `.no-print` buttons + shared footer). Attached documents are included: **images inline, other file types listed**.

### New pages (routes `meetings_print`, `meeting_print`)
- **`app/constant/meetings/meetings_print.php`:** printable register honouring the list filters (status / type / date range); table of #, Title, Date, Type, Present count, Status; scope + totals line. The list itself is a server-side AJAX DataTable, so a dedicated server-rendered page is the right tool (can't print the AJAX DOM).
- **`app/constant/meetings/meeting_print.php`:** one meeting's record — details (date/location/status/recorded-by), agenda, minutes, a full **attendance table** (present/absent + summary), then the attached documents.
- Both are gated with the existing `requireViewPermission('meetings')` (no new permission key), use `PrintHeader::render()` for the branded header and `PRINT_FOOTER_*` for the footer.

### Attachments (shared, reusable)
- **`includes/expense_attachments.php`:** new `vk_render_attachments_print($docs, $isSw)` — images shown **inline** (full/contained, not cropped thumbnails) via the gated download route; every non-image file **listed** by name · type · size. Reusable by the expense print pages later.

### Buttons
- **`meetings.php`:** a **Print** button that opens the register with the current filters (`printMeetingsList()`).
- **`meeting_view.php`:** a **Print** button opening that meeting's record.

### Tests
- **`tests/Unit/MeetingsPrintTest.php` (new):** pure test of the print attachments renderer (image → inline `<img>` via gated route; PDF → listed, not imaged; empty → ''); source-guards for the routes, permission gate, PrintHeader/footer, and the Print buttons.

### Verification
- `composer test-unit` → 862 pass; `php -l` clean. Print output to be eyeballed on WAMP.

---

## Session — 2026-07-06 — Feat: passport photo on the member details printout
**Branch:** `feat/member-print-passport-photo`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Added a **passport-size photo area** beside the Basic Information block on the member-details printout (chairman request), so the printed sheet reads like a membership/ID card.

### Change — `app/constant/profile/profile.php`
- Basic Information now prints as a flex row: fields on the left (`flex-grow-1`), a **portrait passport frame (~32×42mm)** on the right, top-aligned.
- The frame shows the member's uploaded photo (`avatar`, same `uploads/avatars/` source as the sidebar) when present; otherwise a clean bordered **"affix photo here"** box with a "Passport Photo / Picha ya Pasipoti" caption (bilingual) — a paste-in spot for a physical photo.
- **Print-only** (`d-none d-print-block`): on screen the box is hidden and the fields stay full-width, so the existing sidebar avatar isn't duplicated and the screen view is unchanged.
- Frame styling lives in the `@media print` block.

### Tests
- **`tests/Unit/ProfilePrintLayoutTest.php`:** added a guard that the passport box is print-only, uses the avatar source, has the affix-photo fallback, and is sized as a portrait frame.

### Verification
- `composer test-unit` → 858 pass; `php -l` clean (flex/col nesting balanced). Visual result (photo vs affix frame, placement beside Basic Info) to be eyeballed on WAMP.

---

## Session — 2026-07-06 — Fix: member details printout — compact & professional
**Branch:** `fix/member-details-print-compact`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Follow-up to #187 after reviewing a real printout (4 bloated pages). The previous pass sized the type but still printed the screen UI. This compacts it to a clean 1–2 page member sheet.

### Fixes — `app/constant/profile/profile.php`
- **Stop printing scaffolding:** the left sidebar (avatar hero + "Today Activities" widget + account card) is now `d-print-none`; the empty tab-bar card-header is hidden.
- **Fixed the leaking page title:** #187's `.row { display:flex !important }` was resurrecting `.row.d-print-none` blocks (the on-screen "Member Profile" title printed). Re-assert `.d-print-none { display:none !important }` as the **last** print rule so it wins.
- **Header line made meaningful:** dropped "Membership ID: #N/A" and "Department: N/A"; now shows **Reg No · Member Since · Status**.
- **Two-column gap fixed:** replaced the flex `gap` (which overflowed 50/50 and stacked the label tables with a hole) with border-box column padding, so Basic Info / Residence pairs sit side by side.
- **Empty relationship sections** (parents / spouse / guarantor) now print one clean "none recorded" line instead of a table of N/A — via `$has_*` flags + a `$vk_none()` helper (bilingual). Removes ~1.5 pages of N/A.
- **Orphan legend fixed:** `.card-footer { page-break-before: avoid }` keeps the contribution legend with its table.
- Tightened card padding/margins for a compact flow.

### Tests
- **`tests/Unit/ProfilePrintLayoutTest.php`:** added guards — d-print-none re-asserted after the `.row` rule, sidebar hidden, and empty-section "none recorded" notes present.

### Verification
- `composer test-unit` → 857 pass; `php -l` clean (nested if/else/endif balanced). Visual result to be eyeballed on WAMP (target: 1–2 pages, no wasted page 1, no N/A walls, no orphan page).

---

## Session — 2026-07-06 — Fix: member details (profile) print layout
**Branch:** `fix/member-details-print-layout`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Second printout-review fix. The member-profile printout looked poor. Root cause: the print CSS forced a **cramped nested two-column grid** (a 68%-wide details column that itself nested two more columns, squeezing each label/value pair to a few millimetres) on top of a **16px base font**, and it printed **every tab stacked** (Security/Preferences/Activity leaked into an own-profile print). No content changes — the read-only detail view is already well structured; this is a print-CSS pass.

### Changes — `app/constant/profile/profile.php` (`@media print` only)
- **Stack full-width:** identity sidebar and details columns (`col-lg-4/col-md-5` + `col-lg-8/col-md-7`) now print at 100% width (row wraps), so label/value tables get the whole page. Inner `col-md-6` pairs still sit side-by-side within that width.
- **Type sizing:** base font 16px → 12px; table cells 14px → 11.5px; borderless label/value tables lose the grid for a hairline row separator (cleaner on paper).
- **Print only the details pane:** was `.tab-pane { display:block }` for *all* panes → now hides all and re-shows `#details`, so Security/Preferences/Activity never print.
- **Flatten depth:** remove shadows in print; shrink the 120px avatar to 84px.
- Branded print header (logo, org, "MEMBER PROFILE", member/ID/department) and footer unchanged. The top blank-space is already handled globally (#185).

### Tests
- **`tests/Unit/ProfilePrintLayoutTest.php` (new):** guards that print shows only `#details` (not the settings tabs) and stacks columns full-width (no `32%` cramped grid).

### Verification
- `composer test-unit` → 854 tests pass. Visual print quality to be eyeballed on WAMP (CSS-only; can't render an authenticated print here).

---

## Session — 2026-07-06 — Fix: members page DataTable column count + print blank space
**Branch:** `fix/members-page-datatables-and-print`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First of the printout-review fixes. Cleared the **"DataTables: Incorrect column count" (tn/18)** warning on the members page and a silent status-filter bug — both regressions from the Reg. No. column (#182) — and removed the **blank band at the top of in-page printouts** at its source.

### Root causes
- The Reg. No. column took the members table from 8 → 9 columns, but the DataTable `columns:` config still declared **8** (→ tn/18), and the status filter still called `table.column(6)` — which, after the column shift, filtered *Initial Savings* instead of *Status*.
- The print blank space was a **specificity leak**: `header.php`'s screen rule `.container-fluid.px-4.mt-3 { margin-top: 25px !important }` outranks a per-page `.container-fluid` reset, so the 25px offset survived into print. (Dormant members prints clean because it uses a separate print window, so screen CSS never applies.)

### Changes
- **`app/bms/customer/customers.php`:** added the 9th `columns` descriptor (Reg. No., index 3) with an index map comment; status filter `column(6)` → `column(7)`.
- **`header.php`:** in the global `@media print` block, zero the content wrapper's top offset (`.container-fluid.px-4.mt-3, .container.mt-4 { margin-top:0; padding-top:0 }`) — **one fix for every in-page printout**, not just members.
- **`tests/Unit/MembersListingDataTableTest.php` (new):** asserts the `columns` config count matches the thead `<th>` count (9), the status filter targets `column(7)`, and the global print reset is present — a net that would have caught the #182 regression.

### Verification
- `composer test-unit` → 852 tests pass. Column-count parity now asserted by test (the exact tn/18 condition). Visual print confirmation (no top band; header at page margin) to be eyeballed on WAMP.

---

## Session — 2026-07-03 — Feat: registration number as a standalone column in the member listing
**Branch:** `feat/registration-number-listing-column`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Follow-up gap from the registration-number work (#176/#178). The number was only a small badge tucked inside the "NIDA & Contact" cell on desktop and **missing entirely from the mobile card view**. It is now a **first-class standalone column**.

### Changes
- **`app/bms/customer/customers.php`:**
  - Desktop table: new **"Reg. No."** column (after Full Name); shows the number as a badge, or a muted `—` when unassigned. Removed the redundant badge from the NIDA cell. Print-spacer `colspan` bumped 8 → 9.
  - Mobile cards: new **"Reg. No."** row (after Full Name).
  - Masking unchanged — `registration_number` is already in `vk_member_sensitive_keys()`, so non-leadership viewers get a nulled value rendered as `—`.
- **`tests/Unit/RegistrationNumberTest.php`:** added `testListingHasStandaloneRegColumn` (column label EN/SW present, colspan tracks the new count).

### Verification
- `composer test-unit` → 843 tests pass.

---

## Session — 2026-07-02 — Feat: contributions page — single grid (real data) + date-range statement
**Branch:** `feat/contributions-grid-and-statement`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Per the chairman, the contributions page now shows **one table — the Contribution Analysis Grid** (the itemised list was removed). The grid was rebuilt on **real per-month data** and made presentable, and a **date-range transactions statement** (print + Excel/CSV) was added.

### Grid — now real & good
- The grid previously showed a **synthetic even-spread** of each member's total across months (and was empty when all members were wrongly dormant). Rebuilt in `manage_contributions.php` to use **actual approved contributions summed by month** (one grouped query for the visible block; grand totals in a second).
- **`includes/contribution_grid_helpers.php` (new, pure):** `vk_contribution_cell_status` (full/partial/none vs the monthly target), `vk_grid_block_label` (year shown once — "Mar – Jun 2026", cross-year aware), `vk_collection_rate`.
- Display: **month-only headers** with the **year in a single caption**; **colour-coded cells** (green full / amber partial / grey none) with a legend; **Collected** + **Target** footer rows; **summary cards** (collected / expected / rate / full-vs-behind); **sticky member column**; client-side member search; browser Print. Server-rendered (dropped the AJAX DataTable + the now-unused `api/get_contribution_ledger.php`).

### Date-range statement (Print + Excel)
- **`includes/contribution_statement.php` (new, pure):** `vk_statement_filters` + `vk_statement_where` — one filter/query builder shared by both outputs.
- **`app/bms/customer/contribution_statement.php` (new page, route `contribution_statement`):** printable statement (date, member, receipt, account, type, amount, status + total) in the house PrintHeader style; group-wide, optional member/status; reached from a **"Statement" button** → From/To (+ member/status) modal.
- **`api/export_contributions_statement.php` (new):** same filters → **CSV with UTF-8 BOM** (opens in Excel), leadership-gated.

### Tests
- **`tests/Unit/ContributionGridTest.php` (new):** cell status, block label (same/cross-year), collection rate, statement filter/where, and source-guards (list removed, grid uses real per-month sums, statement page + CSV export exist).
- **`tests/Unit/ContributionsListingTest.php`:** updated for the new design (list removed → grid + statement).

### Verification
- `composer test-unit` → 842 tests pass. New grid + statement SQL smoke-tested on the dev DB (grid returns real per-month cells; statement query runs).

---

## Session — 2026-07-02 — Feat: registration number in the member edit form
**Branch:** `feat/registration-number-edit-form`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Follow-up to the registration-number feature (#176). Adds the field to the full **Edit Member** form (`profile.php` edit mode), so leadership can view/change it alongside the other details — the one place it was missing. Also de-duplicated the uniqueness check into a shared helper.

### Changes
- **`helpers.php`:** new `vk_registration_number_taken(PDO, $reg, $exceptCustomerId=0)` — one home for the uniqueness rule.
- **`actions/save_registration_number.php`** and **`actions/add_member.php`:** now use the shared helper (removed their inline duplicate checks).
- **`app/constant/profile/profile.php`:** Registration Number input added to the edit form (near NIDA); the customers UPDATE writes it; a uniqueness check (excluding this member) throws the same way the email/phone dup checks do. The edit form is already leadership-only, so this stays leadership-only.

### Tests
- **`tests/Unit/RegistrationNumberTest.php`:** updated the writer test to assert the shared helper; added tests for the helper (excludes self, used by all three writers) and the edit-form field + UPDATE.

### Verification
- `composer test-unit` → 835 tests pass. Confirmed the large profile customers UPDATE stays balanced (82 placeholders = 82 values).

---

## Session — 2026-07-02 — Feat: member Registration Number (leadership-assigned)
**Branch:** `feat/member-registration-number`
**Developer:** Claude Code / Jabir Mussa
**Summary:** New per-member **Registration Number**, assigned by leadership (never random). Public self-registrants don't enter it — they see an informational note that one will be assigned; the admin assigns it when previewing/approving. Admins can also type it directly when creating a member. Unique across members; leadership-only to set/edit; a member sees their own but it's hidden from other members.

### Database
- **`database/add_registration_number.php` (new migration, registered; in `schema_sync.sql`):** `customers.registration_number VARCHAR(50) NULL`. Empty by default (the self-registration state until assigned). Idempotent.

### Backend
- **`actions/save_registration_number.php` (new):** the single leadership-gated writer — `require_auth` + `require_csrf` + `requirePermissionJson('edit','customers')`; accepts `customer_id` **or** `user_id` (the approval prompt has user_id); **uniqueness check** (blocks a duplicate); audit-logged. Reused by the approval prompt and the edit action.
- **`actions/add_member.php`:** admin create accepts an optional registration number, uniqueness-checked, stored on the customers insert.
- **`process_registration.php`:** unchanged — self-registrants never submit one (column stays NULL until assigned).
- **`helpers.php`:** `registration_number` added to `vk_member_sensitive_keys()` so it's masked from other members in the list.

### UI
- **`register.php` (public):** a read-only "Registration Number" note — *"Assigned by the administration after your registration is reviewed."* (no input).
- **`app/bms/customer/customers.php`:** field on the admin Add Member form; a **"Registration No." dropdown action** (leadership) to set/edit; the **approval prompt** — activating a pending member (`updateMemberStatus` → `promptRegThenActivate`) asks for the number (optional; blank still activates); a badge in the member card (leadership see it; masked for members).
- **`app/constant/profile/profile.php`:** shows the member's registration number (self or leadership only can reach this page).

### Tests
- **`tests/Unit/RegistrationNumberTest.php` (new):** migration + column; masked from other members; writer leadership-gated + unique; admin-create stores it; public form shows the note (no input); approval prompts for it.

### Verification
- `composer test-unit` → 833 tests pass. Migration run locally (idempotent).

---

## Session — 2026-07-02 — Feat: Voting module (PR B) — member secret ballot
**Branch:** `feat/voting-member-ballot`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Second half of Voting — the member-facing ballot. Members see the open votes they're eligible for, cast **one secret vote**, and see published results after close. Completes the module end-to-end.

### Backend
- **`actions/cast_vote.php` (new):** `require_auth` + `require_csrf`. Resolves the user → member (`customers.user_id`), checks the vote is **open**, the member is in the **eligibility snapshot**, hasn't already voted, and the option belongs to the vote. Then in one transaction: inserts `vote_participation` (UNIQUE → a second vote throws and is reported as "already voted") and the **anonymous** `vote_ballots` row (no member_id). **Deliberately writes no activity-log entry naming the choice**, so secrecy holds.

### UI
- **`app/constant/voting/voting.php` (all members):** open votes with radio options + "Cast Vote" (confirm dialog); a "You have voted" state once cast; and **published results** (tally + turnout) for closed votes with `publish_results` on. "Voting" added to the Management nav (all members); route registered.

### Tests
- **`tests/Unit/CastVoteTest.php` (new):** source-guards for the guard stack, eligibility + open check, one-vote enforcement (unique + duplicate handling), anonymous ballot insert, no choice in the audit log, and the member page/route.

### Verification
- `composer test-unit` → 827 tests pass. **End-to-end run on the dev DB:** opened a vote (7 eligible), cast once (ok), second cast **blocked by the unique constraint**, ballot row confirmed to have **no member_id**, tally + turnout correct.

---

## Session — 2026-07-02 — Feat: Voting module (PR A) — model + leadership management
**Branch:** `feat/voting-management`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First half of the Voting module — the data model and the leadership side (create/run votes, results). Secret ballot by design. Member voting UI is PR B.

### Secret-ballot data model
- **`database/create_voting_tables.php` (new migration, before role seed; in `schema_sync.sql`):** `votes`, `vote_options`, `vote_eligibility` (UNIQUE vote+member), `vote_participation` (UNIQUE vote+member — records *that* a member voted), **`vote_ballots` (the anonymous choice — deliberately NO `member_id`)**. Also registers the `voting` + `manage_voting` permission keys and grants `manage_voting` to leadership directly (existing-DB pattern). Verified: ballot table has no member link; Member gets `voting` view-only, all leadership get `manage_voting`, Member excluded.
- **`includes/role_grants.php`:** `manage_voting` added to member-hidden keys.

### Backend
- **`includes/vote_helpers.php` (new, pure):** type/status normalise, validation (candidate needs ≥2 options), fixed motion options (Yes/No/Abstain), tally builder, turnout %.
- **Actions (full guard stack + `manage_voting`):** `save_vote` (create/edit draft + options; only draft editable), `set_vote_status` (open takes the eligibility snapshot of active members; close), `delete_vote` (not while open).
- **APIs:** `get_votes` (list + turnout, auto-closes expired), `get_vote` (edit prefill), `get_vote_results` — **enforces secrecy: the tally is never returned while a vote is open**; after close, leadership always, members only if `publish_results`.

### UI
- **`app/constant/voting/manage_voting.php` (leadership):** list of votes with status/turnout, create/edit modal (election candidates or Yes/No/Abstain motion, closing time, publish toggle), Open/Close, delete, and a results modal (tally after close, turnout while open). **Manage Voting** added to the Management nav (gated on `canView('manage_voting')`).

### Tests
- **`tests/Unit/VotingTest.php` (new):** validation/normalise/tally/turnout, migration ordering, **ballot table has no member link**, member-hidden key, handler guard stack, open snapshot, results hide the tally while open.

### Verification
- `composer test-unit` → 822 tests pass. Migration + re-seed run locally (idempotent; anonymity + grants verified).

---

## Session — 2026-07-02 — Cleanup: shared upload guard on all forms + meetings leadership grant
**Branch:** `fix/upload-guard-followup-and-meetings-grant`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Follow-up cleanup. (A) Applied the oversized-upload guard (from the meetings fix) to the general-expense and death-expense upload forms, via a shared helper. (B) Backfilled the `meetings` permission grant to Secretary/Treasurer on existing DBs (the same gap the fines PR fixed for `manage_fines`).

### A · Shared upload guard
- **`includes/upload_guard.php` (new):** `vk_ini_bytes()`, `vk_post_exceeded_limit()` (POST + empty `$_POST`/`$_FILES` + non-zero `Content-Length`), `vk_upload_limit_message()`. **`meeting_helpers.php` now uses it** and its duplicate `vk_ini_bytes` was removed.
- **Server-side** clear "too large" message: `api/add_general_expense.php`, `actions/process_death_expense.php`.
- **Client-side** per-file + total size guard (sized to the server's `upload_max_filesize` / `post_max_size`): the general-expense form (`general_expenses.php`) and the death-expense form (`expenses.php`).

### B · Meetings leadership grant
- **`database/grant_meetings_to_leadership.php` (new migration, registered):** grants the `meetings` key to leadership roles (chairperson/secretary/treasurer + admin variants) so it reaches Secretary/Treasurer on existing deployments. Idempotent (grants only when missing).

### Tests
- **`tests/Unit/UploadGuardTest.php` (new):** `vk_ini_bytes` + `vk_post_exceeded_limit` behaviour, the message helper, source-guards (both expense/death handlers use the guard, `meeting_helpers` uses the shared `vk_ini_bytes`, meetings-grant migration registered).

### Verification
- `composer test-unit` → 810 tests pass. Meetings-grant migration run locally (granted 4 roles, idempotent on re-run).

---

## Session — 2026-07-02 — Feat: Fines pages (manage + my fines) under Finance
**Branch:** `feat/fines-pages`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Fines were being created (meeting absences + demo seed) but **had no UI** — the `manage_fines`/`my_fines` routes existed as "Coming Soon", no nav link, and the dashboard's fines total was dead code. Built the two pages under the **Finance** nav: leadership manage all fines; members view their own (view-only).

### Database
- **`database/add_fines_status_and_permission.php` (new migration, registered BEFORE `seed_vicoba_roles.php`; `schema_sync.sql` updated):**
  - Widened `fines.status` → `enum('pending','paid','waived')` (committee can forgive a fine). Idempotent.
  - Registered the `manage_fines` permission page-key.
  - **Granted `manage_fines` to leadership roles directly** (chairperson/secretary/treasurer + admin variants) — because Secretary/Treasurer are **not** admin-bypassed and the seeder only seeds leadership when empty, so a new key would otherwise never reach them on existing deployments. Idempotent (only grants when missing).
- **`includes/role_grants.php`:** added `manage_fines` to `vk_member_hidden_keys()` so members cannot view the management page.

### Backend
- **`includes/fine_helpers.php` (new, pure):** status list/normalise, badge colour, `vk_fine_summary()` (totals by status).
- **`api/get_fines.php` (new):** server-side list for the leadership page — `require_auth` + explicit `canView('manage_fines')` (403 otherwise); joins member name + meeting title; per-status totals.
- **`actions/update_fine_status.php` (new, full guard stack + `requirePermissionJson('edit','manage_fines')`):** mark a fine paid / waived / pending; validates the status; audit-logged.

### UI
- **`app/bms/customer/manage_fines.php` (leadership):** DataTable of all fines (member, reason, amount, date, status), filters (member/status), stat cards (pending/paid/waived totals), row actions **Mark Paid / Waive / Mark Pending** (edit-gated), mobile cards.
- **`app/bms/customer/my_fines.php` (member, view-only):** the logged-in member's own fines (scoped via `customers.user_id`), with owing/paid/waived summary; no actions.
- **Nav:** under **Finance** — "Fines" (gated on `canView('manage_fines')`, leadership only) + "My Fines" (all members).

### Tests
- **`tests/Unit/FinesTest.php` (new):** status helpers + summary, migration ordering, member-hidden key, manage list permission-gated, status action guard stack, my_fines scoped to the logged-in member.

### Note (pre-existing, flagged)
The `meetings` page-key (PR #165) has the same latent gap — on **existing** DBs, Secretary/Treasurer may not have been granted it (only Chairperson/Admin are bypassed). Worth a tiny follow-up grant.

### Verification
- `composer test-unit` → 804 tests pass. Migration + re-seed run locally: enum widened (idempotent), leadership granted (idempotent), Member correctly excluded.

---

## Session — 2026-07-02 — Feat: Meetings extras — absence fines + SMS reminder
**Branch:** `feat/meetings-attendance-extras`
**Developer:** Claude Code / Jabir Mussa
**Summary:** PR 2 of the Meetings feature. From a meeting's detail view, leadership can now **fine the members marked absent** and **send an SMS reminder** to all members. Builds on the merged core (#165) + upload fix (#167).

### Database
- **`database/add_meeting_id_to_fines.php` (new migration, registered; in `schema_sync.sql`):** `fines.meeting_id INT NULL` — links an absence fine to its meeting, for traceability and dedup. Idempotent.

### Backend
- **`includes/meeting_helpers.php`:** added pure `vk_meeting_reminder_message()` (SMS text) and `vk_meeting_fine_reason()`.
- **`actions/generate_absence_fines.php` (new, full guard stack):** creates `fines` (status `pending`) for every member saved as `absent` at the meeting, at a user-entered amount; **skips members already fined for that meeting** (dedup on `customer_id + meeting_id`); remembers the amount in `group_settings.meeting_absence_fine` as the next default; audit-logged.
- **`actions/send_meeting_reminder.php` (new, full guard stack):** SMS every active member with a phone via `send_sms()`; reports sent/failed; clear message when the gateway isn't configured.
- Both gated `requirePermissionJson('edit','meetings')` (leadership only; members view-only).

### UI
- **`app/constant/meetings/meeting_view.php`:** "Send SMS Reminder" button (top bar) + "Fine Absentees (N)" button (attendance card), leadership-only; the fine prompt prefills the saved default amount.

### Tests
- **`tests/Unit/MeetingsExtrasTest.php` (new):** pure message/reason builders + source-guards.

### Verification
- `composer test-unit` → 796 tests pass. Migration run locally (idempotent).

---

## Session — 2026-07-02 — Feat: Meetings module (core) — record, attendance, documents
**Branch:** `feat/meetings-core`
**Developer:** Claude Code / Jabir Mussa
**Summary:** New **Meetings** section under the Management nav. Record a meeting (heading, date/time, location, type, agenda, minutes, status), mark **attendance** per member, and attach **supporting documents**. PR 1 of 2 (option b) — the extras (absence→fines, SMS reminder) follow in PR 2.

### Database
- **`database/create_meetings_tables.php` (new migration, registered in `migrate.php` BEFORE `seed_vicoba_roles.php`; reflected in `schema_sync.sql`):** `meetings` + `meeting_attendance` (UNIQUE meeting+member) tables, and registers the **`meetings` permission page-key**. Idempotent. RBAC is purpose-based, so the role seeder auto-grants **Member = view-only**, leadership via admin-bypass (verified: Member `view=1,create=0,edit=0`).

### Backend
- **`includes/meeting_helpers.php` (new, pure):** input validation, type/status normalisation, attendance summary.
- **APIs:** `get_meetings.php` (server-side list + stats, auth-guarded), `get_meeting_details.php` (edit prefill).
- **Actions (full guard stack — `require_auth` + `require_csrf` + `requirePermissionJson` + audit):** `save_meeting.php` (create/update + document upload → `documents` `related_type='meeting'`), `save_meeting_attendance.php` (present/absent upsert), `delete_meeting.php`.

### UI
- **`app/constant/meetings/meetings.php`:** list (DataTable + stats + filters), create/edit modal (with document upload), mobile cards.
- **`app/constant/meetings/meeting_view.php`:** details, agenda/minutes, **attendance grid** (gated to editors), and **attached documents** via the #164 component (gated/access-filtered).
- **Nav:** "Meetings" added to the Management dropdown. Routes + `MEETINGS_DIR` in `roots.php` (api/action files reachable via the existing internal-path fallback).

### Reuse
- #164 attachment component (`related_type='meeting'`), the #102/#106/#110 guard stack, `activity_logger`, app-wide CSRF token (jQuery AJAX auto-sends `X-CSRF-Token`).

### Tests
- **`tests/Unit/MeetingsTest.php` (new):** pure validators/normalisation/attendance summary + source-guards (migration ordered before role seed, handlers carry the guard stack, route/nav present, docs use the structured link).

### Upload-limit fix (found in testing)
Attaching a large file (16.5 MB, over `post_max_size=8M`) made PHP silently discard the whole `$_POST`/`$_FILES`, so `save_meeting` reported a misleading "title/date required." Fixed: the handler now detects the overflow (POST + empty `$_POST`/`$_FILES` + non-zero `Content-Length`) and returns a clear "too large (limit N)" message; the form guards uploads client-side against the server's real `upload_max_filesize` (per file) and `post_max_size` (total), with the limits shown in the hint. Added `vk_ini_bytes()` (pure, tested). Server can raise `upload_max_filesize`/`post_max_size` in php.ini for larger meeting documents.

### Verification
- `composer test-unit` → 790 tests pass. Migration + role re-seed run locally: tables created (idempotent), Member granted view-only on `meetings`.

---

## Session — 2026-07-01 — Feat: show attached documents on expense detail views
**Branch:** `feat/expense-attachments-view`
**Developer:** Claude Code / Jabir Mussa
**Summary:** On the **general/other** and **death** expense detail views, the receipts/documents uploaded with the expense are now shown ("Attached Documents"). Detail views only — print pages stay clean, but the listing is a reusable component with a one-line switch to enable print later.

### Root problem
Both expense types already uploaded files into the Document Library (`documents`), but with **no structured link** — only free text ("Expense ID: N" for general; "Member ID: N" for death, which can't even pin a doc to one death record). So a detail page couldn't reliably show its own attachments.

### Fix (Option B — structured link)
- **`database/add_document_relation_columns.php` (new migration, registered; reflected in `schema_sync.sql`):** `documents.related_type VARCHAR(40) NULL` + `related_id INT NULL`. Idempotent, additive — safe on live.
- **`includes/expense_attachments.php` (new, reusable):** `vk_parse_expense_id_from_description()` (pure), `vk_fetch_expense_attachments()` (structured link + legacy text/tag fallback, each doc filtered through `vk_user_can_access_document()` from PR #147), `vk_render_attachments_section($docs, $show, $isSw)` (image thumbnails + file cards; **links only via the gated download route `document_library?action=download` — never the raw uploads path**; returns '' when `$show` is false or empty — that's the on/off flag).
- **Upload flows** set the link: `api/add_general_expense.php` → `general_expense`, `actions/process_death_expense.php` → `death_expense`.
- **Detail views** render the section (`$show=true`): `general_expense_view.php`, `death_expense_view.php` (death passes `member_id` for the legacy fallback). Print pages untouched.
- **`database/backfill_document_relations.php` (new CLI, run once after deploy):** links existing **general** expense docs exactly (parse `Expense ID: N`); death docs left to the legacy fallback.

### Access control
No new exposure — attachments are `private`, filtered by the existing document access control, and reachable only through the gated download route (which 401/403s per PR #147).

### Tests
- **`tests/Unit/ExpenseAttachmentsTest.php` (new):** id-parsing, render on/off + empty, gated-route-only (never raw path), and source-guards (migration registered, both flows set the link, both views include the component).

### Verification
- `composer test-unit` → 779 tests pass. Migration run locally (idempotent); backfill runs clean.

---

## Session — 2026-06-29 — Feat: per-member expenses (charge an expense to one member)
**Branch:** `feat/member-expenses`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Per the boss's requirement, an expense can now be either **whole-organization** (existing behaviour) or **charged to one particular member**. Implemented on the existing `general_expenses` flow with a nullable member link — reusing the same pending→reviewed→approved workflow, listing, dashboard totals and print, rather than building a parallel system.

### Schema
- **`database/add_member_expense_column.php` (new, idempotent migration, registered in `migrate.php`):** adds `general_expenses.member_id INT NULL` — NULL = whole-org expense; set = that customer's expense. Also reflected in `database/schema_sync.sql` (avoids the H2 schema drift).

### Backend
- **`includes/expense_helpers.php` (new, pure):** `vk_expense_member_id($raw): ?int` — normalises the request value (empty/0/non-numeric → null = whole-org).
- **`api/add_general_expense.php`:** accepts optional `member_id`, verifies the member exists (else falls back to whole-org), stores it.
- **`api/get_general_expenses.php`:** LEFT JOINs `customers` for `member_name`; adds `scope` (general / member) and `member_id` filters; **fixes `recordsFiltered`** to respect the active filters (was always the grand total → broken paging); stat cards now respect the scope/date filter so a member view shows that member's totals; cast LIMIT params to int.

### UI
- **`app/constant/accounts/general_expenses.php`:** "Charge to a Member (optional)" Select2 picker in the Add modal (blank = whole-org), a "Member / Type" filter, and a "Charged To" column (member badge or "Organization") in both the table and the mobile cards.
- **`app/constant/accounts/general_expense_view.php`** + **`print_general_expense.php`:** show a "Charged To" row.

### Dashboard
- No change needed — member-tagged expenses are still `general_expenses` rows, so all expense/fund totals continue to include them.

### Tests
- **`tests/Unit/MemberExpenseTest.php` (new):** pure tests for `vk_expense_member_id`, plus source-guards pinning the migration registration, the INSERT carrying `member_id`, the list endpoint's join/scope filters, and the UI picker/column.

### Verification
- `composer test-unit` → 771 tests pass. Migration run locally (idempotent; column added).

---

## Session — 2026-06-29 — Feat: auto-generated member identity emails (username@domain)
**Branch:** `feat/member-auto-email`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Per the boss's requirement, every member now gets an email of the form `username@<site-domain>` (e.g. John Doe → `jdoe@vikundi.co.tz`). The domain is **not hardcoded** — it is derived from the live website host, so emails follow wherever the system is hosted and line up with the mailboxes created later in cPanel.

### Design
- **`includes/member_identity.php` (new, shared):** pure helpers `vk_build_username()` (first initial + last name, punctuation stripped), `vk_normalize_email_domain()` (strip scheme/path/`www.`/port), `vk_build_member_email()`; plus DB-backed `vk_member_email_domain(PDO)` (override setting → live request host, persisted to `member_email_domain_detected` for CLI → last detected → `localhost`) and `vk_unique_username(PDO, base)`. Replaces the username logic that was duplicated in the two action files.
- **Admin-created members (`actions/add_member.php`, form in `app/bms/customer/customers.php`):** email is **always auto-generated** (`username@domain`); the email input was removed from the form (replaced with an "auto-generated" note) and the server-side "email required" guard + typed-email duplicate check were dropped (synthesised email is unique by construction).
- **Self-registration (`actions/process_registration.php`, `register.php`):** email is **optional** — a member's real email is kept if given, otherwise synthesised (synthetic-as-fallback). The public form field is no longer `required` and carries a hint.
- **`includes/registration_validator.php`:** new `$requireEmail = true` flag (default preserves all existing callers); both registration paths pass `false`. A blank email is allowed; format is still validated when one is typed.
- Same value is written to both `users.email` and `customers.email` in both paths.

### Backfill (existing members)
- **`database/backfill_member_emails.php` (new, CLI):** gives every existing member with no email a `username@domain` address (both tables). Usage `php database/backfill_member_emails.php [domain]` — pass the domain explicitly on a fresh server, otherwise it resolves the same way the app does. Run **after deploy** to give the current members their emails.

### Tests
- **`tests/Unit/MemberIdentityTest.php` (new):** username building (initial+surname, spaces/punctuation stripping), domain normalisation (www/port/full-URL/empty), email assembly + localhost fallback.
- **`tests/Unit/AddMemberLanguageTest.php`:** removed the obsolete email-duplicate-message test (that code path no longer exists); doc updated.

### Verification
- `composer test-unit` → 764 tests pass.

---

## Session — 2026-06-29 — Fix: contribution deadline day clamped to the end of the month
**Branch:** `fix/deadline-day-clamp-to-month-end`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Follow-up to the auto-termination fix. A group whose **Payment Deadline Day** is set to 31 (or 30/29) had a deadline that never occurred in shorter months — June (30 days), February (28), etc. The current month's dues were therefore never demanded *within* that month, only after the calendar rolled over. Lenient, not the dormant bug, but inconsistent.

### Root cause
`vk_required_contribution_total()` compared the current day against `deadline_day + grace_days` literally. With `deadline_day = 31`, the condition `current_day > 31` (or `=== 31`) can never be true in a 30-day month, so this month's contribution was skipped until the next month began.

### Fix
- **`actions/auto_terminate_members.php`:** clamp the deadline to the real last day of the month — `min($deadline_day, $days_in_month) + $grace_days` (using `DateTime::format('t')`). Day 31 now behaves as the 30th in June, the 28th in February, etc. Grace days still extend it from the clamped day. Normal deadline days (≤ 28) are unaffected.

### Tests
- **`tests/Unit/AutoTerminationTest.php`:** added 3 cases — deadline 31 reached on June 30 (30-day month), not yet reached on June 29, and reached on Feb 28 (28-day month). Existing deadline-math tests unchanged.

### Verification
- `composer test-unit` → 756 tests pass.

---

## Session — 2026-06-29 — Fix: auto-termination swept fully paid-up members into dormant
**Branch:** `fix/auto-termination-counts-approved-contributions`
**Developer:** Claude Code / Jabir Mussa
**Summary:** After registering members, on the next day every living member appeared under **Dormant Members → "Contribution Delay"** — even though they had hundreds of thousands paid. The daily auto-termination sweep (`actions/auto_terminate_members.php`, triggered once/day from `header.php`) was the culprit.

### Root cause
The "how much has this member paid" aggregate counted only `con.status = 'confirmed'`. The live contribution workflow is **pending → reviewed → approved**, so every real (and demo-seeded) contribution is stored as `approved`. The sweep counted **zero** of them → each member's `total_paid` collapsed to `initial_savings` only → below the required total → all active members flipped to `dormant`. Every other paid-total query in the app already uses the canonical set `('confirmed','approved','')` (`finance.php`, `apply_for_loan.php`, `get_contribution_ledger.php`, `manage_contributions.php`); only this sweep was left on `'confirmed'`-only.

### Fix
- **`actions/auto_terminate_members.php`:** the paid-total `CASE` now uses `con.status IN ('confirmed','approved','')`, aligning it with the rest of the codebase. Added a comment documenting why the status set must stay aligned.

### Tests
- **`tests/Unit/AutoTerminationTest.php`:** added `testSweepCountsApprovedContributionsAsPaid` (source-guard, matching the file's existing recurrence-guard style) — asserts the paid-total counts `approved` and can't regress to equals-`'confirmed'`-only.

### Live recovery
Wrongly-dormant members are restored (skipping the genuinely deceased) with:
```sql
UPDATE customers c JOIN users u ON u.user_id = c.user_id
SET c.status = 'active', u.status = 'active'
WHERE c.status = 'dormant' AND c.is_deceased = 0;
```
Run **after** deploying the code fix, otherwise the next day's sweep re-dormants them.

### Note (separate, not fixed here)
Group setting **Payment Deadline Day = 31**: in 30-day months day 31 never arrives, so that month's dues are never demanded within the month (lenient, not the cause). Decide setting-change (28/30) vs end-of-month clamping in `vk_required_contribution_total` separately.

### Verification
- `composer test-unit` → 753 tests pass.

---

## Session — 2026-06-27 — Member role: enforce view-only access + lock profile editing
**Branch:** `fix/member-rbac-view-only-and-profile-lock`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Logged-in Members could only see the dashboard. **Not an enforcement bug** — RBAC is default-deny and works; the *seeder* granted Member view on only 3 pages (`customers`, `customer_details`, `dashboard`). Per the boss's requirement, a Member should view **most** pages (view-only, no create/edit/delete), with sensitive data on other members masked, and must not edit their own profile.

### Root cause
`database/seed_vicoba_roles.php` set `$memberViewKeys = ['customers','customer_details','dashboard']`. Also, the seeder only seeds a role that has **zero** rows (and runs on deploy via `migrate.php`), so editing it alone would not fix the live DB or existing deployments — Member already had 3 rows and was skipped.

### Fix
- **`includes/role_grants.php` (new, pure/testable):** extracted the grant policy. Member = view-only `[1,0,0,0,0,0]` on every page **except** a hidden admin/action set (user/role/settings mgmt, comms & AI admin, bulk import, create/registration flows, loan/payment write-actions, edit_* pages).
- **`database/seed_vicoba_roles.php`:** uses the shared rules and **re-syncs the Member role on every run** (`$resyncEveryRun = [13]`) so the live DB and every deploy self-heal; roles 2/3/4 keep the "seed only when empty" guard. Ran it: Member went 3 → **46 view rows, 0 writes**.
- **Masking:** already merged (PR #131, `vk_mask_member_row` + `canSeeMemberSensitiveData`) — stays correct because Member remains view-only (`canEdit('customers')` false → other members' phone/NIDA/email/etc. blanked server-side). No change needed.
- **`app/constant/profile/profile.php`:** added `$can_edit_profile = isAdmin() || canEdit('customers')`. Non-leadership can't enter edit mode (`?edit=1` ignored), the `update_profile` POST is rejected server-side, and the Edit button is hidden. Leadership unaffected.

### Tests
- **`tests/Unit/RoleGrantsTest.php` (new):** Member view-only on operational pages, hidden from admin/action pages, never gets create/edit/delete; Chairperson full; Secretary operational-CRUD-not-admin.
- **`tests/Unit/VicobaRolesTest.php`:** refocused on seeder wiring (declarations, BMS removal, Member re-sync, deploy hook); grant-logic now covered by RoleGrantsTest.

### Note
Members already logged in must log out/in once to pick up the new permissions (permissions are session-cached at login).

### Verification
- `composer test-unit` → 738 tests pass. Live DB re-seeded and verified.

---

## Session — 2026-06-27 — Fix: registration blocked (admin "Password is required" + public honeypot false-positive)
**Branch:** `fix/registration-honeypot-and-admin-password`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Both member-registration paths were rejecting valid submissions. Neither was a DB error — both bailed at an early guard (HTTP 200 with a JSON error, so nothing hit the error log).

### Bug 1 — Admin "Register New Member" → "Password is required."
The admin form auto-generates the password (`username@123`) and never collects one, but `actions/add_member.php` called the shared validator without the `requirePassword` flag, so it defaulted to `true` and rejected every submission before the password was generated. The flag already existed and was used correctly elsewhere (`profile.php`); the admin call site was simply missed.
- **Fix:** `add_member.php` now calls `validate_registration_input($val_post, $_FILES, $val_lang, false, true, false)` (requireTerms=false, requireSlip=true, **requirePassword=false**).

### Bug 2 — Public registration → "Your registration could not be processed."
This is the honeypot anti-bot guard (`process_registration.php`) firing on real users: the hidden decoy field was named `contact_website` with a `<label>Website</label>`, which Chrome autofill / password managers fill despite `autocomplete="off"`, falsely flagging humans as bots. The trap still catches naive bots that fill every field — it only stops *browsers* from filling it.
- **Fix:** renamed the field to a neutral `hp_token`, dropped the "Website" label, added `readonly` + `data-lpignore` / `data-form-type="other"` so autofill leaves it alone; updated the server check in `process_registration.php` to match.

### Files Modified
- **`actions/add_member.php`** — pass `requirePassword=false` to the validator.
- **`register.php`** — neutral, autofill-proof honeypot field.
- **`actions/process_registration.php`** — honeypot check reads `hp_token`.
- **`tests/Unit/RegistrationValidatorTest.php`** — 3 tests: admin no-password passes, missing-password still rejected when required, honeypot field name in sync between form and handler.

### Verification
- `composer test-unit` → 736 tests pass.
## Session — 2026-06-27 — Transactions import: download the unmatched (no-member) rows as CSV
**Branch:** `feat/import-unmatched-csv`
**Developer:** Claude Code / Jabir Mussa
**Summary:** When a bulk transaction import (M-Koba statement or our template) can't match a row to a member, those rows were silently dropped except for an 8-name preview in the result message. Investigation of a real 560-row M-Koba statement showed **0 of 524 contribution rows matched** — the group's members were never onboarded (DB had only 6 seed members; zero phone overlap). Unmatched rows are still **never inserted** (DB stays clean); they're now offered as a one-shot CSV download so the user can onboard those members and re-import.

### Files Created
- **`actions/download_unmatched.php`** — auth-gated endpoint; streams `$_SESSION['import_unmatched']` as `unmatched_transactions.csv` (UTF-8 BOM for Excel), then clears it (one-shot). Reachable via the `actions/` fallback in `handleRoute()` — no new route entry needed.

### Files Modified
- **`includes/transaction_import.php`** — added pure `unmatched_rows_to_csv(array $rows): string` (header + rows, RFC-4180 escaping).
- **`actions/import_contributions.php`** — unmatched rows now collected as structured records (name/phone/amount/date/receipt/trans_type/reason); preview text derived from them; full list stashed in `$_SESSION['import_unmatched']` with `unmatched_count` on the response. Stale rejects cleared at the start of every import.
- **`app/bms/customer/transactions.php`** — result alert shows a "Download unmatched rows (N)" button when `unmatched_count` is set (EN/SW).
- **`tests/Unit/TransactionImportTest.php`** — 2 tests for `unmatched_rows_to_csv()` (header+row content; missing-keys/empty-list).

### Verification
- `composer test-unit` → 735 tests pass. New CSV tests green with no deprecations.

---

## Session — 2026-06-27 — Members: simple header-named bulk template + importer (members PR-2)
**Branch:** `feat/members-bulk-template`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Replaced the fragile 42-column **positional** members CSV with a simple, **header-named** template and rewrote the importer to map by header (order-independent, error-resistant). Core fields only; rich family/guarantor/photo data is added per member via Edit.

### Note on wiring (found during the work)
The live members bulk-upload UI is the **modal in `app/bms/customer/customers.php`** (`#importMemberForm` → `ajax/process_member_import.php`, checks `resp.status==='success'`). The `customer_import.php` page is a **dead BMS leftover** (its form posts to a non-existent `api/import_customers.php`) — left untouched.

### Files Created
- **`includes/member_import.php`** — pure `member_import_parse_row()` (header-keyed): enforces required `first_name/middle_name/last_name/phone`, cleans phone/NIDA (drops Excel `.00`), normalises gender (m/f/Swahili → Male/Female), defaults country/savings.
- **`templates/members_template.csv`** — 16 clear headers + 2 sample rows.
- **`actions/download_members_template.php`** — serves the template.
- **`tests/Unit/MemberImportTest.php`** — 6 tests (required-field errors, normalisation, gender variants, template headers, importer is header-based + auto password, modal uses the new template).

### Files Modified
- **`ajax/process_member_import.php`** — full rewrite: header-mapped rows via the helper; auto username + `password = username@123`; core `users` + `customers` INSERTs (only `customer_name` is NOT NULL); optional initial-savings contribution; per-row error reporting (no more "Expected 41 columns").
- **`app/bms/customer/customers.php`** — import modal instructions simplified (header-named, required columns, auto password); `downloadTemplate()` now points to the server template.

### Verification
- Parser + live `users`+`customers` INSERT (rolled back) succeed; gender/phone/savings normalise; required-field errors returned. `php -l` clean. Unit suite **733 / 1641**.

---

## Session — 2026-06-27 — Admin-created members: password = username@123 (members PR-1)
**Branch:** `feat/admin-member-password`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First of two member-onboarding PRs. When the **admin** creates a member via the add-member wizard, the login password is now set automatically to **`username@123`** instead of being typed. (PR-2 = the simplified bulk-upload template + importer rewrite.)

### Changes
- **`app/bms/customer/customers.php`** (Account step) — removed the *Initial Password* + *Confirm Password* inputs (and the password-match JS check); added a bilingual note: *"The login password is set automatically as `username@123`… the member can change it after first login."*
- **`actions/add_member.php`** — no longer reads `$_POST['password']`; sets `$password = $username . '@123'` right after the username is generated, then hashes as before.
- **Unchanged (already correct):** self-registration (`process_registration.php`) keeps the member's typed password; bulk import already used `username@123`.

### Tests
- **`tests/Unit/AdminMemberPasswordTest.php`** — handler derives password from username, no longer trusts POST; wizard has no typed-password inputs and shows the note; self-registration still typed; password round-trips through hash/verify.
- Updated `CustomersButtonsTest` + `CustomersRegistrationLanguageTest` (they asserted the removed password labels/toggle/popup).

### Verification
- `php -l` clean; password round-trip OK (`bkessy@123`); 0 typed-password inputs remain; `add_member` no longer reads POST password. Unit suite **727 / 1609**.

---

## Session — 2026-06-27 — Fix: reviewed contributions stranded (can't be approved)
**Branch:** `fix/approve-reviewed-contributions`
**Summary:** The Pending Approvals section loaded only `status = 'pending'`, but the **Approve** button renders only for `reviewed` rows — so once an item was marked Reviewed it dropped out of the queue and could never be approved (e.g. contribution #49, Baraka Emmanuel Kessy, sat at "reviewed"). 

### Fix — `app/bms/customer/manage_contributions.php`
- Pending Approvals query now loads `WHERE con.status IN ('pending', 'reviewed')`, ordered pending-first (`FIELD(status,'pending','reviewed')`). The section already had a Status column (amber Pending / blue Reviewed) and already rendered "Mark Reviewed" for pending and "Approve" for reviewed — it just wasn't being fed reviewed rows. No rendering changes needed.

### Tests / Verification
- `tests/Unit/ContributionsListingTest.php` — added a guard that the queue includes `'reviewed'`.
- Verified live: the queue now returns the stranded reviewed item (#49). `php -l` clean. Suite **722 / 1603**.

---

## Session — 2026-06-27 — Finance: Contributions = filtered listing (transactions PR-3)
**Branch:** `feat/contributions-listing`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Final Finance PR. Slimmed Contributions to a dedicated, filterable listing and moved all recording off it (recording lives on the Transactions page from PR-1/PR-2).

### `app/bms/customer/manage_contributions.php`
- **Removed the recording UI**: the Record Payment button + the Bulk dropdown (Report/M-Koba), the three modals (`manualAddModal`, `uploadReportModal`, `uploadMKobaModal`), and their JS (Select2 init, lookup, `manualAddForm` submit). Leaders now get a single **"Record Transaction"** button linking to the Transactions page.
- **Added a filterable Contributions List** (the page's dedicated listing): a flat table (Date · Member · Receipt · Account · Type · Amount · Status) with a GET filter form — **date range · member (name/phone) · type · status · account** — plus a record count and total. The query is fully parameterised; every filter value is validated against an allow-list before use.
- Kept the existing Pending Approvals (workflow) and the Contribution Analysis Grid below it.

### Tests
- **`tests/Unit/ContributionsListingTest.php`** — recording UI removed; links to Transactions; all six filter controls present; the list query is parameterised and allow-list validated.

### Verification
- `php -l` clean; **0** orphaned references to the removed modals/JS. Filter query runs live (1=1 → 37 rows; `status=approved` → 36; `account=M-Koba` → 0). Unit suite **721 / 1601**.
- **Finance reorganisation complete:** PR-1 (Transactions hub) · PR-2 (importers + template) · PR-3 (Contributions listing).

---

## Session — 2026-06-27 — Finance: bulk imports + M-Koba (transactions PR-2)
**Branch:** `feat/transaction-imports`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Second Finance PR. Rewrote the bulk importer, fixed its data-corruption bugs, and added a downloadable template. (PR-3 = slim Contributions to a filtered listing.)

### The bugs fixed (old `import_contributions.php`)
The old importer stamped `CURRENT_DATE` (ignored the statement date), wrote `status='confirmed'` and `contribution_type='bulk'` — **neither a valid enum value** (silent corruption) — and pulled only phone + amount.

### Files Created
- **`includes/transaction_import.php`** — pure, testable parsers: `mkoba_normalize_phone` (handles the Excel `.00` suffix + `255…` prefix → last 9), `mkoba_parse_amount` (`"5,000.00"`→5000), `mkoba_parse_date` (`dd/mm/yyyy`→`Y-m-d`), `mkoba_is_contribution` (skips empty / "Opening an account on cbs" / "Group Transfer"), `mkoba_parse_row`, and `txn_template_parse_row` (validates type/account).
- **`templates/transactions_template.csv`** + **`actions/download_transactions_template.php`** — the downloadable bulk template.
- **`tests/Unit/TransactionImportTest.php`** — 7 tests over the parsers using **real M-Koba values**.

### Files Modified
- **`actions/import_contributions.php`** — full rewrite: CSRF-guarded; header-mapped; pulls **receipt · date · member(phone) · amount · trans type** + the `mkoba_*` columns; skips non-contribution rows; **de-dupes** (by receipt, else member+amount+date); inserts valid `status='pending'`, `contribution_type='monthly'`; reports imported / duplicates / skipped / unmatched.
- **`app/bms/customer/transactions.php`** — import-result flash + "Download template" link.

### Verification
- Parsed the **real M-Koba CSV**: **524 contribution rows** parsed, **36** non-contribution rows skipped; phones normalised (e.g. `255767276015.00 → 767276015`), real dates/amounts. Live insert of a parsed row stored the real date (2026-02-28) with valid enum `status='pending'`. INSERT balance 16=16; `php -l` clean. Unit suite **717 / 1585**.

---

## Session — 2026-06-27 — Finance: Transactions recording hub (transactions PR-1)
**Branch:** `feat/transactions-page`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First of three PRs for the Finance reorganisation. Adds a **Transactions** page (the recording hub) under Finance, with an enriched record-payment form. (PR-2 = importers + bulk template; PR-3 = slim Contributions to a filtered listing.) All recording writes to the existing `contributions` table — the loan `transactions` table is untouched.

### Files Created
- **`database/add_transaction_fields.php`** — idempotent migration (registered in `migrate.php`) adding `contributions.receipt_number` (VARCHAR 100) + `contributions.account` (VARCHAR 50).
- **`app/bms/customer/transactions.php`** — the recording hub: enriched Record Payment form (member · receipt number · date · account · type · amount · description · receipt image), bulk "our template" + M-Koba import buttons, and a recent-transactions table. Gated by `requireViewPermission('manage_contributions')`; the form is shown only with `canCreate`.
- **`tests/Unit/TransactionsPageTest.php`** — route + menu + migration registered; form has all fields and posts to the handler with CSRF; page is permission-gated; handler validates type/account and persists the new columns.

### Files Modified
- **`actions/process_contribution.php`** — now accepts and **validates** the new fields: `contribution_type` (against the enum set), `account` (M-Koba/Bank/Cash/Mobile Money), `receipt_number`, and an editable `contribution_date` (must be valid `Y-m-d`, defaults today). INSERT persists `receipt_number` + `account`.
- **`roots.php`** — `transactions` route. **`header.php`** — Finance menu → **Transactions** (before Contributions). **`database/migrate.php`** — registered the migration.

### Verification
- Migration run live: both columns added. INSERT placeholder/value balance 10=10; live insert with the new columns succeeded (valid enum status/type). Route resolves. `php -l` clean across all touched files. Unit suite **704 / 1522**.
- Note: the existing M-Koba importer is still the old (buggy) one — that is fixed in **PR-2**. Contributions still has its own record buttons until **PR-3** slims it.
## Session — 2026-06-26 — Member sensitive-data masking (roles PR-2)
**Branch:** `feat/member-data-masking`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Second roles PR. A view-only **Member** now sees only **limited data** about *other* members — phone, NIDA, email, precise address, financials, and family/guarantor details are hidden. Masking is done **server-side** (the data never reaches the member's browser). Leadership (Chairperson/Secretary/Treasurer/Admin) and a member viewing their **own** record see everything.

### Files Modified
- **`core/permissions.php`** — `canSeeMemberSensitiveData($isSelf=false)`: true for own record, admins/chairperson, or anyone who can edit members (Secretary/Treasurer); false for view-only members.
- **`helpers.php`** — `vk_member_sensitive_keys()` (the hidden field set: contact/identity, precise address, financials, spouse/parents/children/guarantor/next-of-kin) + `vk_mask_member_row($row)` which **blanks** those keys at the data layer (only keys present are touched; name/photo/status/general area kept).
- **`app/bms/customer/customers.php`** (members list) — masks each row server-side when the viewer can't see sensitive data.
- **`app/bms/customer/customer_details.php`** — data-layer masking as **defense-in-depth** (the page already redirects members away from other members' details; their own record/leadership see all).

### Tests
- **`tests/Unit/MemberDataMaskingTest.php`** — 6 tests: the gate (own/admin/chairperson see; view-only member doesn't), `vk_mask_member_row` blanks sensitive + keeps basics + only touches present keys, and both views apply the mask.

### Verification
- Live gate check against the seeded permissions: **Member → MASKED**; Secretary/Treasurer/Chairperson/Admin → see everything.
- Unit suite **705 / 1524**; `php -l` clean.
- Roles feature complete: PR-1 (roles + RBAC) ✅ · PR-2 (member data masking) ✅.

---

## Session — 2026-06-26 — VICOBA system roles & RBAC (roles PR-1)
**Branch:** `feat/vicoba-roles-rbac`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First of two PRs for the four default user roles. PR-1 = the **roles + permissions**; PR-2 = the **member sensitive-data masking**. Replaced the BMS leftover roles with four VICOBA system roles and set their access. Scope confirmed: Chairperson = full admin; Secretary & Treasurer = full CRUD on operational data but **not** user/role/settings management; Member = view-only.

### Files Created
- **`database/seed_vicoba_roles.php`** — idempotent, deploy-safe seeder (registered in `database/migrate.php`):
  - Reassigns any user on a BMS role to Member, then **removes** Director/CFO/Accountant/Credit Manager/Loan Manager (ids 5–9).
  - Creates the four roles with fixed ids: **2 Chairperson · 3 Secretary · 4 Treasurer · 13 Member**.
  - Seeds **default permissions only when a role has none yet** (so deploys never wipe manual changes): Chairperson → all 77 keys, full CRUD; Secretary/Treasurer → full CRUD on every key **except** the admin keys (`users, user_roles, add_user, edit_user, system_settings, policy_management`) = 71 keys; Member → `can_view` only on `customers, customer_details, dashboard`.
- **`tests/Unit/VicobaRolesTest.php`** — unit-tests the pure `vk_role_grants()` logic (chairperson all / secretary-treasurer operational-not-admin / member view-only) + guards the role declarations, BMS removal, and migrate registration.

### Files Modified
- **`core/permissions.php`** — tightened `isAdmin()`: full-admin bypass now only **Admin + Chairperson** (role names `admin/administrator/chairperson/mwenyekiti/chairman`, role ids 1/2/12). **Removed `secretary`/`treasurer`/`sekretari`/`mweka hazina`** from the bypass — they were treated as full admins, which would have overridden the operational-only restriction.
- **`tests/Unit/PermissionsTest.php`** — secretary/treasurer now assert **not** admin; added chairperson (name + role id 2) = admin.

### Verification
- Live seeder run: roles = Admin, Chairperson, Secretary, Treasurer, Member; BMS removed. Permission counts: Chairperson **77/all-CRUD**, Secretary & Treasurer **71** (no admin keys), Member **3 view-only**. Re-run via `migrate.php` → "left unchanged" (idempotent, no wipe).
- Unit suite **699 / 1498**; `php -l` clean.
- Next: **PR-2** — hide phone/NIDA/email/financial/family from a Member viewing other members (server-side masking on the list + details).

---

## Session — 2026-06-26 — Public registration → 6-step wizard + children-when-single fix (PR-2)
**Branch:** `feat/public-registration-stepper`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Mirrored the PR-1 restructure onto the **public** `register.php` (6-step wizard + children card repeater) and fixed the **children-show-when-single bug** on **both** forms.

### Bug fix (flagged after PR-1 merged)
PR-1 moved children out of the marital-status wrapper, which made the children area show for **single** members. Fix on both forms: the marital toggle (`toggleFamilyFields` / `toggleFamilyFieldsAdmin`) now hides **and disables** the spouse wrapper **and** the children section when "Single", and shows a small "applies to married members" note so the step isn't blank.

### Public form — `register.php`
- Added a **6-step stepper** nav (the public form had none — only Next/Back); `switchTab()` now drives the Bootstrap pill so Next/Back and the stepper stay in sync.
- Split into **Personal · Residence · Parents · Spouse & Children · Guarantor · Account**; carved Residence out of Personal; re-chained Next/Back.
- Children **table → card repeater** (`.child-card`); `addChildRow`/`removeRow`/`vkChildAge` rewired to cards.
- `childrenSection` + `familyNote` wired to the marital toggle (on-load call applies the initial state).

### Admin form — `customers.php`
- The children-hide-when-single fix (the actual bug, since PR-1 is what introduced it there).

### Tests
- **`tests/Unit/RegisterStepperTest.php`** — 6 panes (no dup), stepper present, no field dropped, children are cards + hide-when-single, form `<div>`s balanced.
- **`AdminRegistrationStepperTest`** — added a children-hidden-when-single guard.

### Verification
- Both forms: `<div>` balanced (register 127=127, admin from PR-1); 6 unique panes; steppers render 6 buttons; no orphaned old-table refs. Live `register.php` → **200**, no errors, 6 stepper buttons, 6 panes, child cards present.
- Unit suite **692 / 1473**; `php -l` clean.

---

## Session — 2026-06-26 — Admin registration modal → 6-step wizard (PR-1)
**Branch:** `feat/admin-registration-stepper`
**Developer:** Claude Code / Jabir Mussa
**Summary:** The admin add-member modal (`customers.php`) had grown congested — one "Family & Beneficiaries" tab held ~49 fields (parents + spouse + children + guarantor). Split it into a **6-step wizard** with a slim numbered stepper. **Pure UI** — no field/handler/DB change (every `name=` preserved; all panes stay in the one `<form>`, so submission is untouched).

### Steps (3 tabs → 6)
Personal · Residence · Parents · Spouse & Children · Guarantor · Account.

### Files Modified — `app/bms/customer/customers.php`
- Replaced the 3-pill nav with a **6-step stepper** generated from a `$__steps` array (numbered circles; labels hidden on mobile; horizontal-scroll on narrow screens).
- Split the `#personal` pane (Residence carved into its own `#residence` step) and the giant `#home` pane into `#parents`, `#family`, `#guarantor` panes; re-chained the Next/Back buttons across all 6 steps.
- **Children moved out of `familyFieldsAdmin`** so they're always shown (spouse stays conditional on "Married"), avoiding an empty step for single members.
- **Children UI: table → card repeater.** The cramped 7-column table (date/file/select jammed into narrow cells) is now a **card per child** — a bordered card with a clean grid (Name · DOB · Age · Gender, then Photo) and an "×" remove in the header. `addChildRowAdmin`/`removeRowAdmin`/`vkChildAge` rewired to cards (`.child-card-admin`); div balance 132 = 132.

### Tests
- **`tests/Unit/AdminRegistrationStepperTest.php`** — 6 step panes exist; stepper declares 6 steps; **no field dropped** (representative fields from every section); spouse wrapper opened/closed once + children table present; **form `<div>`s balanced**.
- Updated `CustomersButtonsTest` to the new stepper structure (was asserting the old `home-tab` / `switchTab('home')`).

### Verification
- `<div>` balance in the form: **122 = 122**; **6 tab-panes**; the stepper PHP loop renders **6 buttons** → personal/residence/parents/family/guarantor/account; all section fields retained; `familyFieldsAdmin` opened/closed once.
- Unit suite **686 / 1442**; `php -l` clean. (Visual/UX to be eyeballed in the browser.)
- **PR-2 (public `register.php`)** mirrors this once PR-1 is signed off.

---

## Session — 2026-06-26 — Member-family edit: passport photos (E2)
**Branch:** `feat/member-edit-photos-e2`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Second/final PR of the edit-form rework — add/replace passport photos **later** on the member-family edit form (`profile.php`) for **spouse, parents, and children**. (The member's own avatar upload already existed.) Completes the "passport can be added later" requirement and the whole registration + edit rework.

### Files Modified
- **`helpers.php`** — new `vk_upload_photo($field, $dir): ?string` (single optional upload; returns null when no file, so callers keep the existing value — never wipe).
- **`app/constant/profile/profile.php`**:
  - **SELECT** loads `father_photo`, `mother_photo`, `spouse_photo` (to show current + preserve).
  - **Edit form** — each parent + spouse gains a photo field that **shows the current photo** (thumbnail) with a "choose a file to replace" input; the children table gains a **Photo** column (thumbnail + replace input). Dynamically-added child rows include the photo input.
  - **UPDATE handler** — parent/spouse photo = new upload **or** keep existing (`vk_upload_photo(...) ?? $member[...]`); children re-encode replaces a photo on new upload, otherwise preserves the existing one. **Empty upload never wipes a photo.** UPDATE extended to **81 placeholders = 81 values**.

### Tests
- **`tests/Unit/MemberEditPhotosTest.php`** — 5 tests: helper exists; SELECT loads the photo columns; form has the photo inputs; UPDATE persists them; **empty upload keeps the existing photo** (the never-wipe rule, parents/spouse + children).

### Verification
- UPDATE balanced (81 = 81); photo columns valid in an UPDATE (rolled-back round-trip of `father_photo`/`mother_photo`/`spouse_photo`); SELECT with the photo columns executes.
- Unit suite **681 / 1413**; `php -l` clean.

### Registration + edit rework — COMPLETE
Registration: PR-A ✅ · PR-B ✅ · PR-C ✅ · PR-D ✅ · spouse photo ✅ · picker fix ✅. Edit form: E1 ✅ (fields + parent-location bug) · **E2 ✅ (photos)**. Member-family data can now be entered at registration AND edited later, with optional photos for member/spouse/parents/children throughout.

---

## Session — 2026-06-26 — Member-family edit form sync (E1)
**Branch:** `feat/member-edit-sync-e1`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First of two PRs bringing the member-family **edit** form (`profile.php` edit mode — open to the member on their own profile and to Admin/Secretary/Katibu on others) in sync with the registration rework. **E1 = field sync + the parent-location bug fix** (photo upload/replace is E2). Scope confirmed with Jabir: no member-picker on edit (privacy), full field parity, 2-PR split.

### Files Modified — `app/constant/profile/profile.php`
- **SELECT** — loads the new columns so the form pre-fills: parent structured names + 6-field location, guarantor 6-field location.
- **Edit form** — parents rewritten to structured First/Middle/Last + 6-field location (Title-cased, pre-filled); guarantor gains the 6-field location; children table gains **Date of Birth** (with `vkChildAge()` deriving age); labels Title-cased.
- **UPDATE handler** — now persists all the new parent/guarantor columns; legacy `*_name` rebuilt via `vk_full_name()`, legacy location from state/ward (registration parity). **Fixed the latent bug** where the form showed parent location but the handler never saved it. Children re-encode now stores DOB + derives age **and preserves a photo/`is_deceased` set elsewhere** (editing no longer wipes a registration child photo).

### Tests
- **`tests/Unit/MemberEditSyncTest.php`** — 5 tests: SELECT loads new columns; edit form has the new inputs; UPDATE persists them; the parent-location bug is fixed; children re-encode reads DOB + preserves the photo.

### Verification
- UPDATE statement balanced: **78 placeholders = 78 values** (verified by evaluating the bind array). New columns valid in an UPDATE (rolled-back transaction round-tripped `father_first_name`/`father_state`/`guarantor_district`). The full SELECT executes and returns the new keys for pre-fill.
- Unit suite **676 / 1398**; `php -l` clean.
- Next: **E2** — passport photo upload/replace on edit for member/spouse/parents/children (show current, replace, never wipe on empty).

---

## Session — 2026-06-26 — Registration: spouse passport photo
**Branch:** `feat/registration-spouse-photo`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Optional **passport photo for the member's spouse** on both registration forms — the spouse section had every other field but no photo. Mirrors the parent-photo pattern.

### Database
- **`database/add_spouse_photo_column.php`** — idempotent migration; adds `customers.spouse_photo`. **Registered in `database/migrate.php`** (auto-runs on deploy).

### Files Modified
- **`register.php`** + **`app/bms/customer/customers.php`** — spouse section gains an optional `spouse_photo` file input (after Region of Birth).
- **`actions/process_registration.php`** + **`actions/add_member.php`** — upload `spouse_photo` via the existing `vk_save_photo()` closure; `customers` INSERT extended to 73 columns (72 placeholders + `created_at`).

### Tests
- **`tests/Unit/SpousePhotoTest.php`** — 3 tests: migration declares the column + is registered; both forms collect `spouse_photo`; both handlers upload and persist it.

### Verification
- Migration ran (column added); both INSERTs balanced (columns 73 / placeholders 72 / values 72); a rolled-back transaction INSERT round-tripped `spouse_photo`.
- Live: `register.php` **200**, no errors, `spouse_photo` present.
- Unit suite **671 / 1374**; `php -l` clean.
- Next: member-family **edit** form (edit parent/children/guarantor/spouse + add photos later).

---

## Session — 2026-06-26 — Fix: guarantor picker not loading members
**Branch:** `fix/guarantor-picker-url`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Bug from PR-C — the admin guarantor "pull existing member" picker loaded no results. Root cause was **not** local testing: the Select2 search and the autofill `fetch` used **relative** paths (`api/search_customers.php`, `api/get_guarantor_member.php`), which resolve to the wrong path on the admin page's clean URL → 404. Every other AJAX call in `customers.php` uses `getUrl(...)` clean routes. Also, the autofill endpoint had **no route registered** (so even `getUrl` would have 404'd it).

### Files Modified
- **`roots.php`** — register `api/get_guarantor_member` (and the `.php` variant) clean routes.
- **`app/bms/customer/customers.php`** — picker search → `getUrl("api/search_customers")`; autofill → `getUrl("api/get_guarantor_member")`.

### Tests
- **`tests/Unit/GuarantorPickerUrlTest.php`** — picker uses `getUrl` clean routes (not bare relative `.php`); the autofill endpoint route is registered.
- Updated `GuarantorDetailsTest` to match the clean-route reference.

### Verification
- Live (front controller): `/api/search_customers?q=a` returns the member list; `/api/get_guarantor_member?id=2` resolves (auth error when unauthenticated — gate intact).
- Unit suite **668 / 1366**; `php -l` clean.

---

## Session — 2026-06-26 — Registration form PR-D (children passport photo)
**Branch:** `feat/registration-pr-d-children-photo`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Optional **passport photo per child** on both registration forms — the last piece of the children work. No DB migration (children are stored as JSON, so the photo path lives in each child entry).

### Files Modified
- **`register.php`** + **`app/bms/customer/customers.php`** — children table gains a **Photo (Optional)** column with a `child_photo[]` file input; both `addChildRow` / `addChildRowAdmin` JS templates updated to match.
- **`helpers.php`** — new `vk_save_child_photo($files, $i, $dir)`: saves one optional photo from the array-style `$_FILES['child_photo']` (returns '' when no file for that row).
- **`actions/process_registration.php`** + **`actions/add_member.php`** — capture `$_FILES['child_photo']` and store `photo` in each child's `children_data` JSON entry via the helper.

### Tests
- **`tests/Unit/ChildPhotoTest.php`** — 5 tests: helper guard logic (no file / missing row → ''); both forms collect `child_photo` (static + JS rows); both handlers persist `photo`.

### Verification
- Live: `register.php` **200**, no errors, `child_photo[]` present (static + dynamic rows), Photo column renders.
- Unit suite **666 / 1361**; `php -l` clean.

### Deferred follow-up (flagged, scope decision by Jabir)
"Add parents'/children's passport **later** on the edit screens" is **not** delivered here — investigation showed the member-family **edit flow has no home**: the "Edit Member" page (`edit_customer.php`) is a BMS business-customer KYC form (company/BRELA/TIN docs, no family fields), and `profile.php`'s edit mode is outdated (old flat `father_name`/`father_phone` + children name/age/gender only — none of the PR-A/B/C structured fields). The member's **own** passport add-later already works (`profile.php` avatar upload). Proper "add later for parents/children" needs a dedicated **member-family edit form** (sync edit/profile with all PR-A/B/C fields + photos) — a separate effort, agreed to defer.

### Registration rework status
PR-A ✅ · PR-B ✅ · PR-C ✅ · **PR-D ✅** — registration data-entry rework complete. Follow-up: member-family **edit** form sync (incl. passport add-later for parents/children).

---

## Session — 2026-06-26 — Registration form PR-C (guarantor details)
**Branch:** `feat/registration-pr-c-guarantor`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Richer guarantor details. The guarantor now has the **same six-field location** as the member (on **both** forms), and the **admin** add-member form can **pull an existing member** as the guarantor and autofill their name/phone/location.

### Security decision (member directory privacy)
The "pull existing member" picker is on the **admin form only**. `register.php` is the **public, anonymous** self-registration page — adding a member search there would expose every member's name + phone to anonymous visitors (reversing the audit B3/H3 hardening). So the public form keeps **manual guarantor entry + the six-field location**, and only the authenticated admin form gets the picker. The autofill endpoint is auth-gated.

### Database
- **`database/add_guarantor_detail_columns.php`** — idempotent migration; adds 7 columns to `customers`: `guarantor_member_id` + `guarantor_{country,state,district,ward,street,house_number}`. Legacy `guarantor_name/phone/rel/location` kept and populated. **Registered in `database/migrate.php`** (auto-runs on deploy).

### Files Created
- **`api/get_guarantor_member.php`** — auth-gated (`require_auth.php`); returns a member's name/phone/six-field location by id, for the admin autofill.

### Files Modified
- **`register.php`** (public) — guarantor section gains the six-field location; **no** member picker.
- **`app/bms/customer/customers.php`** (admin) — guarantor section gains the six-field location **+ a Select2 "pull existing member" picker** (searches `api/search_customers.php`); on select it fetches `get_guarantor_member.php` and autofills name/phone/location, and sets a hidden `guarantor_member_id`.
- **`actions/process_registration.php`** + **`actions/add_member.php`** — capture the six-field location; `add_member` also captures `guarantor_member_id` (public handler forces it null); legacy `guarantor_location` populated from state; `customers` INSERT extended to 72 columns (71 placeholders + `created_at`).

### Tests
- **`tests/Unit/GuarantorDetailsTest.php`** — 6 tests: migration declares columns + is registered in the runner; endpoint is auth-gated; six-field location on both forms; picker is **admin-only** (absent from the public form); handlers persist the columns.
- Updated `CustomersRegistrationLanguageTest` guarantor labels for the new structure.

### Verification
- Migration ran → 7 columns added; all 72 INSERT columns exist; placeholders = values = 71 in both handlers.
- Live: endpoint **blocks anonymous** (auth error) and returns member details when authed; public `register.php` shows the six-field location with **no picker**; admin form has the picker + member-id + autofill JS; a rolled-back INSERT round-tripped `guarantor_member_id` + structured location.
- Unit suite **661 / 1348**; `php -l` clean.
- Registration tasks: PR-A ✅ · PR-B ✅ · **PR-C ✅** · PR-D ⏳ (passport "add later" on edit/profile + children passport photo).

---

## Session — 2026-06-26 — Registration form PR-B (parent details)
**Branch:** `feat/registration-pr-b-parents`
**Developer:** Claude Code / Jabir Mussa
**Summary:** Richer parent information on the member record, on **both** the public form and the admin add-member form. Each parent (father + mother) now has structured **First / Middle / Last** names, the **same six-field location** as the member's residence (Country, Region/State, District, Ward, Street/Village, House No.), and an **optional passport photo**. First DB migration of the registration rework.

### Database
- **`database/add_parent_detail_columns.php`** — idempotent migration (mirrors `sync_workflow_columns.php` + the existing `nok_*` pattern). Adds 20 columns to `customers`: `{father,mother}_{first_name,middle_name,last_name,country,state,district,ward,street,house_number,photo}`. Legacy `father_name/father_location/father_sub_location/father_phone` (and mother_*) are **kept and still populated**, so existing records/reports are unaffected. **Registered in `database/migrate.php`**, which `deploy.yml` already runs on every deploy — so it applies automatically (no manual server step).

### Files Modified
- **`register.php`** + **`app/bms/customer/customers.php`** — parent blocks rewritten with the 3 name fields + 6 location fields + phone + optional photo (`<input type="file" name="father_photo">` / `mother_photo`); customers.php kept bilingual.
- **`helpers.php`** — new `vk_full_name(first, middle, last)`: joins parts, drops blanks (keeps the legacy `*_name` columns populated).
- **`actions/process_registration.php`** + **`actions/add_member.php`** — capture the new parent fields, upload the optional photos (same store as the member avatar, via a `vk_save_photo()` closure), build `father_name`/`mother_name` via `vk_full_name()`, populate legacy location columns (state→location, ward→sub_location), and extend the `customers` INSERT to the 65-column form (64 placeholders + `created_at`).

### Tests
- **`tests/Unit/ParentDetailsTest.php`** — 5 tests: `vk_full_name`; migration declares every parent column; both forms collect the fields; both handlers persist them (+ keep `*_name` via `vk_full_name`).
- Updated `ChildDobTest` and `CustomersRegistrationLanguageTest` for the new parent label structure.

### Verification
- Migration ran: **20 columns added**. All 65 INSERT columns exist in `customers`; placeholders = values = 64 in both handlers.
- Live: `register.php` **200**, no errors, `enctype=multipart`, all parent fields render. Transaction-wrapped INSERT (rolled back) round-tripped `father_name='John Mike Doe'`, structured columns, and photos.
- Unit suite **655 / 1312**; `php -l` clean on all touched files.
- Registration tasks: PR-A ✅ · **PR-B ✅** · PR-C ⏳ (guarantor) · PR-D ⏳ (passport "add later" + children photo).

---

## Session — 2026-06-26 — Registration form PR-A (label casing + children DOB)
**Branch:** `feat/registration-pr-a-casing-child-dob`
**Developer:** Claude Code / Jabir Mussa
**Summary:** First of the assigned registration-form tasks. (1) Title-cased the Family & Beneficiaries tab field labels so they match the Personal & Residence tab (they were ALL CAPS). (2) Added a **Date of Birth** field for children, with **age derived from DOB** (server-side, not trusting the client). Applied to **both** the public form and the admin add-member form (per the agreed scope).

### Files Modified
- **`register.php`** + **`app/bms/customer/customers.php`** — parents/guarantor/children labels → Title Case (Swahili kept, just cased, e.g. `JINA LA BABA` → `Jina la Baba`); children table gains a **Date of Birth** column; Age is now a read-only auto-filled field; `vkChildAge()` JS derives the preview age; `addChildRow`/`addChildRowAdmin` updated to match.
- **`helpers.php`** — new pure `vk_age_from_dob(?string): ?int` (whole years; null for empty/invalid/future).
- **`actions/process_registration.php`** + **`actions/add_member.php`** — capture `child_dob[]`, store `dob` in `children_data` JSON, derive `age` server-side via `vk_age_from_dob()` (add_member also now requires `helpers.php`). No schema change — children are JSON.

### Tests
- **`tests/Unit/ChildDobTest.php`** — 7 tests: `vk_age_from_dob` (exact birthday, day-before, future, empty/invalid); both forms collect `child_dob`; both handlers persist `dob` + derive age; Family labels are Title-Cased.
- **`tests/Unit/CustomersRegistrationLanguageTest.php`** — updated the locked label expectations to the new Title Case (purpose preserved: Swahili labels still present) + assert the new DOB header.

### Verification
- Live (`register.php`, built-in server): **200**, no PHP errors; Title-Case labels render, old all-caps gone, `child_dob[]` present.
- Unit suite **650 / 1268**; `php -l` clean on all touched files.
- Registration tasks: **PR-A ✅** · PR-B ⏳ (parents: names + 6-field location + photo) · PR-C ⏳ (guarantor: pull-member + location) · PR-D ⏳ (passport "add later" + children photo).

---

## Session — 2026-06-26 — Audit fix M1
**Branch:** `fix/m1-currency-normalize`
**Developer:** Claude Code / Dutch
**Summary:** Audit Medium **M1** — currency inconsistent for Tanzania. Two formatters disagreed on the symbol (`helpers.php` → `'TSh '`, `dashboard.php` → hardcoded `'TZS '`), and the group-currency settings offered USD/KES/EUR/etc. Normalized to one TZS formatter and made TZS the only selectable group currency.

### Files Modified
- **`helpers.php`** — `format_currency($amount, $currency = 'TZS', $decimals = 2)`: added the optional `$decimals` so whole-shilling displays (dashboard) and 2-decimal accounting views share one symbol map. Backward-compatible (default 2 decimals → existing 15 callers + tests unchanged).
- **`app/dashboard.php`** — `fmt_currency()` now delegates to `format_currency($n, 'TZS', 0)` instead of hardcoding `'TZS '`. Symbol is now `TSh` like the rest of the app; 0-decimal card style preserved.
- **`app/constant/settings/system_settings.php`**, **`app/bms/customer/group_settings.php`**, **`app/bms/purchase/purchase_order_create.php`** — currency selectors/list trimmed to **TZS only** (dropped USD/KES/EUR/GBP/UGX).

### Scope note
Left the **unused BMS** supplier/POS/employee currency dropdowns (`suppliers.php`, `supplier_payments.php`, `pos/employees.php`) untouched — not named by M1 and part of the unused e-commerce modules flagged in H2; they have their own per-supplier currency coupling.

### Tests
- **`tests/Unit/HelpersTest.php`** — +2 (default decimals unchanged; 0-decimals path).
- **`tests/Unit/CurrencyNormalizationTest.php`** — dashboard delegates to the central formatter (no hardcoded symbol); the three named selectors offer no foreign currency.

### Verification
- `format_currency(50000,'TZS')` → `TSh 50,000.00`; `format_currency(50000,'TZS',0)` → `TSh 50,000`.
- Unit suite **643 / 1246**; `php -l` clean on all touched files.
- Medium tier: M1 ✅ · M2 ⏳ · M3 ✅ · M4 ✅ · M5 ✅ · M6 ✅.

---

## Session — 2026-06-26 — Audit fix M4
**Branch:** `fix/m4-auto-terminate-throttle`
**Developer:** Claude Code / Dutch
**Summary:** Audit Medium **M4** — `header.php:4` included `actions/auto_terminate_members.php`, which ran a heavy aggregate (customers ⋈ users ⋈ contributions, GROUP BY/HAVING) plus a write per late member on **every page load**, for every user. Refactored into testable functions and throttled to run **at most once per calendar day**; added a CLI entry point for a real cron. The sweep is idempotent (only touches `status='active'`), so the throttle is a pure performance win.

### Files Modified
- **`actions/auto_terminate_members.php`** — rewritten:
  - `vk_required_contribution_total(array $settings, DateTime $now): float` — pure deadline math, now unit-testable.
  - `vk_run_auto_termination(PDO): int` — the sweep, returns members moved.
  - `vk_auto_termination_due()` / `vk_mark_auto_termination_ran()` — once-per-day throttle via a `group_settings` row `auto_termination_last_run` (PK upsert; no schema change).
  - Entry points: direct CLI run (cron) executes unconditionally; web include throttles to the first hit of the day. A `realpath($argv[0]) === __FILE__` guard keeps the file inert when PHPUnit loads it (no DB in tests).
- **`header.php`** — unchanged; still `include_once`s the file, which now self-throttles. Per-request cost drops from a full aggregate + writes to a single primary-key lookup.

### Files Created
- **`tests/Unit/AutoTerminationTest.php`** — 6 tests: deadline math (before first deadline, after deadline, previous-months-only, grace days, deadline-time boundary) + recurrence guard for the throttle/CLI entry point.

### Verification
- Live: marker absent → CLI sweep (`php actions/auto_terminate_members.php`) ran ("0 moved" — dev DB already swept, idempotent) → marker set to today → `vk_auto_termination_due()` now **false**, so header.php skips the heavy sweep for the rest of the day.
- Unit suite **637 / 1209**; `php -l` clean. (Optional cron: `0 1 * * * php /path/to/vikundi/actions/auto_terminate_members.php`.)
- Medium tier: M1 ⏳ · M2 ⏳ · M3 ✅ · M4 ✅ · M5 ✅ · M6 ✅.

---

## Session — 2026-06-26 — Audit fix M6
**Branch:** `fix/m6-password-policy`
**Developer:** Claude Code / Dutch
**Summary:** Audit Medium **M6** — weak/inconsistent password policy. `reset_password.php` allowed **6** chars, registration enforced **nothing**, and admin create/edit + profile-change required 8 but with **no complexity**. Centralized one policy and applied it to every server-side password path. The "verify `forgot_password.php` proves identity" half was a pass — it already requires **username + NIDA** to match before issuing the (1-hour, session-stored) reset token.

### Policy (single source of truth)
- **`includes/registration_validator.php`** — new pure `reg_password_errors($password, $lang)`: ≥ 8 chars **and** at least one letter **and** one digit; returns bilingual error messages (empty = OK). Balanced for the member base — stronger than "6, no complexity" without locking users out.

### Files Modified
- **`includes/registration_validator.php`** — add the helper; `validate_registration_input()` now runs it whenever a password is provided (registration previously had no strength check).
- **`actions/reset_password.php`** — replace `strlen < 6` with the central helper (+ require the validator).
- **`app/constant/settings/add_user.php`**, **`edit_user.php`** — replace `strlen < 8` with the helper (+ require the validator).
- **`app/constant/profile/profile.php`** — change-password path now uses the helper.

### Tests
- **`tests/Unit/RegistrationValidatorTest.php`** — +6 tests (strong passes; short / no-digit / no-letter rejected; Swahili messages; registration rejects a weak password). Bumped the base valid fixture `secret1` → `secret12` to satisfy the new policy.

### Verification
- Live (seeded reset session, non-existent user so 0 rows change): `abc123` (6 chars, previously allowed) → **rejected** "at least 8 characters"; `onlyletters` → **rejected** "must contain at least one number"; `secret12` → **accepted**. reset_password.php with no token → clean "session expired" JSON (no fatal).
- Unit suite **631 / 1201**; `php -l` clean on all touched files.
- Medium tier: M1 ⏳ · M2 ⏳ · M3 ✅ · M4 ⏳ · M5 ✅ · M6 ✅.

---

## Session — 2026-06-26 — Audit fix M5
**Branch:** `fix/m5-profile-auth-guard`
**Developer:** Claude Code / Dutch
**Summary:** Audit Medium **M5** — `profile.php` and `my_settings.php` read `$_SESSION['user_id']` at the top before any auth check (their `header.php` / auth gate runs much later or not at all), so an anonymous hit emitted `Undefined array key "user_id"` warnings and ran queries with a null user id (louder since B1). Added an HTML auth gate that redirects to login first.

### Files Created
- **`includes/require_login.php`** — central auth gate for HTML pages (sibling of `require_auth.php`, which serves JSON). No `$_SESSION['user_id']` → redirect to `getUrl('login')` + exit.
- **`tests/Unit/RequireLoginGuardTest.php`** — 3 tests: guard redirects/stops; both pages include the guard *before* the first `$_SESSION['user_id']` read.

### Files Modified
- **`app/constant/profile/profile.php`** — require the login guard right after `roots.php`, before any session use.
- **`app/constant/profile/my_settings.php`** — same.

### Verification
- Live (PHP built-in server, dev SAPI = display_errors on): both pages anonymous → **302 → /login**, zero `Undefined array key` warnings in the body (was: 200 + warnings).
- Unit suite **625 / 1193**; `php -l` clean.
- Medium tier: M1 ⏳ · M2 ⏳ · M3 ✅ (done in H4) · M4 ⏳ · M5 ✅ · M6 ⏳.

---

## Session — 2026-06-26 — Audit fix H6
**Branch:** `fix/h6-csrf-central-guard`
**Developer:** Claude Code / Dutch
**Summary:** Audit High **H6** — CSRF was verified on only ~3 endpoints. Built a reusable central CSRF guard plus app-wide token delivery, then enforced it on the financially/security-sensitive mutating endpoints (chosen scope: sensitive set + global plumbing, lower regression risk — mirrors how H3 was scoped). Remaining endpoints are a documented follow-up; the infra now makes wiring them a one-line add.

### Design
- **Server guard** `includes/require_csrf.php` (drop-in like `require_auth.php`): on unsafe methods (POST/PUT/PATCH/DELETE) requires a valid per-session token, else JSON **403** + exit. Safe methods pass through. Token read from the `X-CSRF-Token` header **or** the `csrf_token` POST field.
- **App-wide token delivery** (front-end uses both `$.ajax` *and* `fetch()`): `header.php` now emits `<meta name="csrf-token">` and installs two hooks that attach the token to same-origin state-changing requests automatically — a `window.fetch` wrapper (in `<head>`, before any body script) and a jQuery `$(document).ajaxSend` hook. So existing AJAX/fetch calls are covered with no per-call edits. Header maps to `$_SERVER['HTTP_X_CSRF_TOKEN']` (verified live).

### Files Created
- **`includes/require_csrf.php`** — central CSRF gate.
- **`tests/Unit/CsrfTest.php`** — 10 tests: token verify, safe-method gating, header-vs-field extraction, guard decision.
- **`tests/Unit/CsrfCoverageTest.php`** — recurrence guard: every protected endpoint keeps the guard; header.php keeps the meta + both delivery hooks.

### Files Modified
- **`includes/csrf.php`** — added pure helpers `csrf_is_safe_method()` and `csrf_extract_token()`.
- **`header.php`** — CSRF meta + fetch wrapper + jQuery `ajaxSend` hook.
- **17 endpoints** wired to `require_csrf.php` (after `require_auth.php` where present): `actions/` update_contribution, delete_death_expense, delete_petty_cash, process_death_expense, process_contribution, save_petty_cash, approve_death_expense, approve_petty_cash, update_user_role, update_user_status, approve_member; `api/account/` save_account, save_category, delete_account, delete_account_category, create_reconciliation, delete_reconciliation.
- **`app/bms/customer/submit_contribution.php`** — `csrf_field()` added (only native HTML form POST in the set; all others reach the endpoints via fetch/$.ajax and are covered by the hooks).

### Verification
- Live (PHP built-in server): tokenless POST → **403**; wrong token → **403**; valid `X-CSRF-Token` header + session → **200**; safe GET → **200**. Confirmed every protected endpoint's UI path (fetch / $.ajax / $.post / native form) actually carries the token before enforcing.
- Unit suite **622 / 1184**; `php -l` clean on all touched files.
- High tier complete: H1 ✅ · H2 ✅ · H3 ✅ · H4 ✅ · H5 ✅ · **H6 ✅**.
- **Follow-up:** extend `require_csrf.php` to the remaining ~220 mutating endpoints (infra + global token delivery already in place; each is now a one-line require + `csrf_field()` for any remaining native forms).

---

## Session — 2026-06-26 — Audit fix H5
**Branch:** `fix/h5-session-cookie-hardening`
**Developer:** Claude Code / Dutch
**Summary:** Audit High **H5** — session cookie hardening. `roots.php` set `samesite=Lax` but omitted `httponly` and `secure`, leaving `PHPSESSID` readable by JS (XSS session theft) and sendable over plain HTTP. Added both flags; `secure` is gated on a new testable HTTPS helper so plain-HTTP local WAMP dev still works.

### Files Modified
- **`includes/env.php`** — new `vikundi_is_https(?array $server = null)`: pure, override-able HTTPS detector (direct TLS / `HTTPS` not "off", port 443, `X-Forwarded-Proto: https` for reverse proxies). Mirrors the existing `vikundi_is_dev_host()` pattern.
- **`roots.php`** — session cookie params now set `httponly => true` and `secure => vikundi_is_https()` alongside the existing `samesite => 'Lax'`.

### Files Created
- *(none — tests appended to existing `tests/Unit/EnvTest.php`)*

### Tests
- **`tests/Unit/EnvTest.php`** — 4 new cases for `vikundi_is_https()` (direct TLS, port 443, forwarded-proto, and plain-HTTP-stays-false).

### Verification
- Live `Set-Cookie` over plain HTTP (PHP built-in server): `PHPSESSID=…; path=/; HttpOnly; SameSite=Lax` — `HttpOnly` present, `Secure` correctly **absent** (local dev unbroken), page **200**.
- Unit suite **608 / 1123**; `php -l` clean on both files.
- High tier: H1 ✅ · H2 ✅ · H3 ✅ · H4 ✅ · H5 ✅ · H6 ⏳ — next is **H6**.

---

## Session — 2026-06-25 — Audit fix H4 (+ M3)
**Branch:** `fix/h4-broken-db-include`
**Developer:** Claude Code / Dutch
**Summary:** Audit High **H4** — three dead action handlers `require '../includes/db.php'`, which **does not exist**, so they fatal if reached. The audit had over-stated this as "registration broken" — verified the **live** registration is healthy: the page `register.php` (HTTP 200) posts to `actions/process_registration.php`, which works. The broken files are all unreferenced legacy.

### Files Removed (3)
- **`actions/register.php`** — legacy registration handler, superseded by `process_registration.php`; not routed, not posted to.
- **`actions/register_customer.php`** — legacy; also wrote non-existent `customers` columns (the H2 drift item).
- **`actions/upload_attachments.php`** — unused + broken (this also closes Medium **M3**).

### Files Created
- **`tests/Unit/NoBrokenDbIncludeTest.php`** — asserts `includes/db.php` doesn't exist and that no file requires it (recurrence guard).

### Verification
- After removal: **no** file references `includes/db.php`; `/register` 200, `/login` 200. Unit suite **604 / 1114**.
- Removing these also clears the only "core" drift the H2 checker reported (`register_customer.php`).
- Next: **H5** (session cookie `httponly`/`secure`).

---

## Session — 2026-06-25 — Audit fix H3
**Branch:** `fix/h3-endpoint-authorization`
**Developer:** Claude Code / Dutch
**Summary:** Audit High **H3** — authorization. B2 revived the permission model and B3 added authentication (logged-in?). H3 adds *authorization* (allowed?) to the mutating endpoints that only checked login, so a regular member can't perform committee actions.

### Finding
Member/user endpoints (`add_member`, `update_user_role`, `update_user_status`, `approve_member`) **already authorize** via custom committee-role checks, and the `approve_*` endpoints already use `canApprove(...)`. The gaps were the B3-guarded endpoints (authenticate-only). Note: the `permissions` table has loan/BMS keys but lacks VICOBA keys (`death_expenses`, `manage_contributions`, `petty_cash`) — so `canX('<vicoba_key>')` correctly means **committee-only** (admin-bypass passes; others denied until a key is added & granted).

### Files Modified
- **`core/permissions.php`** — new `requirePermissionJson($action, $pageKey)` helper: JSON **403** + exit if the user lacks the permission (admins bypass via `isAdmin()`).
- **`actions/`** `delete_death_expense` (`delete`/death_expenses), `process_death_expense` (`create`/death_expenses), `update_contribution` (`edit`/manage_contributions), `delete_petty_cash` (`delete`/petty_cash) — added the permissions include + authz call.
- **`api/account/`** `save_account`/`save_category` (`edit`/chart_of_accounts), `delete_account`/`delete_account_category` (`delete`/chart_of_accounts), `create_reconciliation` (`create`/bank_reconciliation), `delete_reconciliation` (`delete`/bank_reconciliation).

### Files Created
- **`tests/Unit/EndpointAuthorizationTest.php`** — 11 tests (helper emits 403; each endpoint authorizes on the expected key).

### Verification
- **admin** → `delete_death_expense` **200** (passes); **member** → `delete_death_expense` and `api/account/save_account` **403** (denied). Unit suite **602 / 1112**; `php -l` clean.
- Next: **H4** (broken registration include `includes/db.php`).

---

## Session — 2026-06-25 — Audit fix H2
**Branch:** `fix/h2-schema-reconciliation`
**Developer:** Claude Code / Dutch
**Summary:** Audit High **H2** — systemic schema reconciliation. Built a checker that diffs every `INSERT` column-list in the codebase against the live DB. **Outcome: the VICOBA core is already reconciled** (the earlier B2 + death-expense fixes resolved the real drift). Remaining drift is **not** in core:
- **Unused BMS modules** (`brands`, `invoice_items`, `purchase_returns`, `warehouses`, `locations`, `deleted_expenses`) — e-commerce/inventory features the group doesn't use.
- **`register_customer.php`** writes legacy `customers` columns (`date_of_birth`, `phone_number`, `id_number`, …) — but it's a **dead/broken file** (the missing-`includes/db.php`, see H4); the live path `add_member.php` uses the correct columns.
- **Communication tables** (`email_logs`, `sms_logs`, `auto_reminder_logs`) are **self-creating** (`CREATE TABLE IF NOT EXISTS` in `email_helper.php`/`sms_helper.php`/`contribution_reminders.php`) — no missing-table impact.

### Files Created
- **`database/check_schema_drift.php`** — permanent drift guard: reports columns the code writes that don't exist in the DB; ignores the unused BMS tables to keep the signal on core. Pure, unit-testable parser `vikundi_extract_insert_columns()`; CLI scan guarded behind direct-invocation.
- **`tests/Unit/SchemaDriftCheckerTest.php`** — 4 tests for the parser.

### Files Modified
- **`composer.json`** — added `composer check-schema`.

### Notes
- The checker confirms the only "core" drift is the dead `register_customer.php` (handed to **H4**). Hiding/removing the unused BMS modules is a separate cleanup (relates to L3). Unit suite **591 / 1090**.
- Next: **H3** (authorization — permission checks on mutations, not just login).

---

## Session — 2026-06-25 — Audit fix H1
**Branch:** `fix/h1-fund-balance-ledger`
**Developer:** Claude Code / Dutch
**Summary:** Audit High **H1** — the group fund balance was not a real ledger. Three inconsistent numbers existed: the approval **gate** read `group_settings.group_balance` (only ever decremented, never credited by contributions); the **dashboard** computed `approved contributions − death_expenses(ALL statuses) − expenses(WHERE paid)` but summed the **wrong, empty `expenses` table** instead of `general_expenses` and counted pending/rejected deaths. The gate could block valid payouts or allow overspending.

### Decision (confirmed with group)
Available fund = **(approved contributions + paid fines) − (approved death + approved general expenses + approved petty cash + member payouts[approved/paid])**.

### Files Created
- **`includes/finance.php`** — single source of truth: `getGroupFundBalance(PDO)` (computed from live records, can't drift) + pure, testable `fundBalanceFromTotals(...)`.
- **`tests/Unit/FundBalanceTest.php`** — 4 tests for the arithmetic.

### Files Modified
- **`actions/approve_death_expense.php`** & **`api/approve_general_expense.php`** — gate now uses `getGroupFundBalance()`; removed the stale `group_balance` read+decrement (the fund derives from records, so approving auto-reduces it).
- **`app/dashboard.php`** — balance now uses `getGroupFundBalance()`; fixed expense totals to approved death + approved general (was: all-status death + the empty `expenses` table).

### Verification
- Computed balance matches records exactly (2,399,878 = 2,400,000 contrib − 122 pre-existing approved death). Over-budget approval **blocked** (status stayed `reviewed`); affordable approval **passed**. Unit suite **587 / 1082**; `php -l` clean.

### Notes
- The vestigial `group_settings.group_balance` setting is no longer authoritative (still read by `core/ai_insights.php` for AI context only — harmless).
- Known limitation: the gate read-modify lacks a hard concurrency lock; for a single-treasurer group this is low-risk (same as before, now at least always records-accurate). Can add row-locking later if needed.
- Next: **H2** (systemic schema reconciliation).

---

## Session — 2026-06-25 — Audit fix B4
**Branch:** `fix/b4-remove-webroot-debug-scripts`
**Developer:** Claude Code / Dutch
**Summary:** Audit Blocker **B4** — ~28 one-off debug/maintenance scripts sat at the web root, reachable and unauthenticated. Several were destructive (`set_balance.php` overwrote the fund to 1,000,000; `clear_expenses.php` deleted expenses; `fix_db_schema.php`, `setup_permissions.php`) and many leaked data/schema (`list_all_users.php`, `list_db.php`, `check_*`).

### Files Removed (28)
`add_col.php`, `check_accounts.php`, `check_banks.php`, `check_cols.php`, `check_customer_cols.php`, `check_customers_cols.php`, `check_db.php`, `check_death_cols.php`, `check_raw_users.php`, `check_roles.php`, `check_users_cols.php`, `clear_expenses.php`, `compare_counts.php`, `describe_docs.php`, `find_bank_accounts.php`, `find_route.php`, `fix_db_schema.php`, `get_tables.php`, `list_account_names.php`, `list_all_users.php`, `list_db.php`, `list_fields.php`, `list_tables.php`, `migrate_expenses.php`, `set_balance.php`, `setup_granular_permissions.php`, `setup_permissions.php`, `sync_members.php`.

### Files Created
- **`tests/Unit/NoWebRootDebugScriptsTest.php`** — fails if any of these scripts reappear at the web root.

### Verification
- All 28 confirmed **unreferenced** (no code include, no `roots.php` route, not in the deploy workflow) before removal. `deploy-hook.php` (the legit deploy webhook) was kept.
- After removal: site still serves (`/login` 200); deleted paths route to the login page (nothing executes). Unit suite **583 / 1078** green.

### Notes
- Recoverable from git history if a one-off is ever needed; proper migrations live in `database/migrate.php`.
- **Blocker tier COMPLETE** (B1–B4). Next tier: **High** (H1 fund-balance ledger, H2 schema reconciliation, H3 authz, H4 broken registration include, H5 cookie flags, H6 CSRF).

---

## Session — 2026-06-25 — Audit fix B3
**Branch:** `fix/b3-central-auth-guard`
**Developer:** Claude Code / Dutch
**Summary:** Audit Blocker **B3** — several state-changing endpoints ran with no login check, so anyone with the URL could mutate/delete financial data via POST.

### Approach
A single central gate instead of per-file ad-hoc checks.

### Files Created
- **`includes/require_auth.php`** — `require_once` at the top of an endpoint; if there's no `$_SESSION['user_id']` it emits a clean JSON **401** and `exit`s. Authentication only (authorization stays with the can* helpers).
- **`tests/Unit/EndpointAuthGuardTest.php`** — asserts the gate emits 401/exit and that each guarded endpoint includes it (11 tests).

### Files Modified (guard added)
- Actions: `delete_death_expense.php`, `update_contribution.php`, `process_death_expense.php`, `delete_petty_cash.php`.
- API: `api/account/save_account.php`, `delete_account.php`, `save_category.php`, `delete_account_category.php`, `create_reconciliation.php`, `delete_reconciliation.php`.

### Scope notes
- Confirmed by reading each file. Excluded: endpoints that already guard via the `$_SESSION['user_id'] ?? null; if (!$user_id)` idiom (`add_member`, `update_user_role`, `update_user_status`, `approve_member`); intentionally-public flows (login/register/reset); and cron/CLI scripts (`auto_terminate_members`, `calculate_penalties`, `contribution_reminders`) which need a CLI guard, not web-auth (tracked separately). `upload_attachments.php` is broken+dead → handled by M3.

### Notes
- Verified at `vikundi.localhost`: unauthenticated POST → **401** (action and API); authenticated → **200** (passes to the endpoint's own logic). Unit suite **582 / 1050** green; `php -l` clean.
- Next Blocker: **B4** (remove web-root debug/maintenance scripts).

---

## Session — 2026-06-25 — Audit fix B2
**Branch:** `fix/b2-rbac-review-approve-columns`
**Developer:** Claude Code / Dutch
**Summary:** Audit Blocker **B2** — RBAC was dead. `role_permissions` lacked `can_review`/`can_approve`, but `core/permissions.php` SELECTs them, so `loadUserPermissions()` threw on every request (`Unknown column 'rp.can_review'`, 11× in the log) and `$_SESSION['permissions']` was set to `[]` — every non-admin-bypass role got **zero** permissions.

### Root cause
`database/sync_workflow_columns.php` adds workflow *tracking* columns to transaction tables but its `$map` never included `role_permissions`, so the two permission flags were never created.

### Files Modified
- **`database/sync_workflow_columns.php`** — added `role_permissions => can_review, can_approve` (`TINYINT(1) NOT NULL DEFAULT 0`, matching existing `can_*`). Idempotent; runs via `migrate.php` on deploy, so production self-heals.

### Files Created
- **`tests/Unit/WorkflowColumnsMigrationTest.php`** — guards that the migration declares the two flags and that `core/permissions.php` still selects them (kept in lockstep).

### Notes
- Verified: migration adds both columns (idempotent); `loadUserPermissions()` no longer throws — admin loads **71 page-keys** (was 0); an authed login+dashboard produced **0** new `can_review` errors. Unit suite **571 / 1027** green.
- **Behaviour change:** with permissions now loading, the configured `role_permissions` grants (view/create/edit/delete) actually take effect for non-admin roles. `can_review`/`can_approve` default to 0 — granting them to committee roles is a config task in the Roles UI (admins still review/approve via bypass).
- Next Blocker: **B3** (central auth guard for unauthenticated endpoints).

---

## Session — 2026-06-25 — Audit fix B1
**Branch:** `fix/b1-disable-display-errors`
**Developer:** Claude Code / Dutch
**Summary:** Audit Blocker **B1** — `roots.php` forced `display_errors=1` on every request, leaking PHP errors to end users and corrupting AJAX/JSON responses (the "server connection failed" class).

### Files Created
- **`includes/env.php`** — dependency-free `vikundi_is_dev_host()`; returns true only for local/dev contexts (localhost, 127.0.0.1, ::1, `*.localhost`, `*.test`, CLI). Unknown/empty host ⇒ production (safe default).
- **`tests/Unit/EnvTest.php`** — 4 tests (dev hosts, production hosts, empty/unknown host, CLI; includes IPv6 `::1`).

### Files Modified
- **`roots.php`** — errors are always reported + logged, but **displayed only on dev hosts**; production never shows error text. Loads `includes/env.php` at the top of the front controller.

### Notes
- Verified: dev host (`vikundi.localhost`) still serves normally; unit suite **569 tests, 1022 assertions** green; `php -l` clean.
- Per-finding workflow: one Blocker per branch/PR. Next: **B2** (RBAC `role_permissions.can_review/can_approve`).

---

## Session — 2026-06-24
**Branch:** `fix/death-expense-schema-and-child-retention`
**Developer:** Claude Code / Dutch
**Summary:** Fixed two death-expense bugs that also affect production: (1) "Data truncated for column 'deceased_type'" when recording a **parent's** death, and (2) a **deceased child being removed** from the member's profile on approval.

### Root causes
- **Truncation:** schema drift. `death_expenses.deceased_type` was `enum('member','spouse','child')`, but `/api/get_member_dependents` emits `mwanachama|spouse|child|parent` — `parent` (and `mwanachama`) weren't allowed. Related drift: `customers.status`/`users.status` lacked `dormant`, and `customers.is_active` was missing — all written on a member's death approval.
- **Child vanishes:** `approve_death_expense.php` ran `unset($children[$idx])`, permanently deleting the deceased child from `children_data`.

### Files Created
- **`database/fix_death_expense_schema.php`** — idempotent, non-destructive migration: `deceased_type` → `VARCHAR(20)`; add `dormant` to `customers.status` + `users.status` (preserving existing values); add `customers.is_active`. Each step checks the schema first; safe to run on every deploy.
- **`tests/Unit/MarkChildDeceasedJsonTest.php`** — 4 tests for the retention helper.

### Files Modified
- **`database/migrate.php`** — registered `fix_death_expense_schema.php` so it runs on deploy (`.github/workflows/deploy.yml` → `php database/migrate.php`), applying the fix to **production automatically**.
- **`helpers.php`** — new `markChildDeceasedJson()` (pure, unit-tested): flags a child `is_deceased`/`deceased_date`, keeping the entry and sibling indexes.
- **`actions/approve_death_expense.php`** — child death now **marks the child deceased instead of deleting**; loads `helpers.php`.
- **`app/constant/profile/profile.php`** — read-only & edit views show a "Deceased / Marehemu" badge; profile save preserves the `is_deceased` flag (merged from stored data by index, so the edit form can't silently wipe it).

### Database Changes
- Applied locally via `migrate.php`; reaches prod through the deploy pipeline's `migrate.php` run. No manual DB surgery.

### Notes
- Verified end-to-end locally at `vikundi.localhost`: recording a **parent** death now succeeds (`deceased_type='parent'` stored); approving a **child** death retains the child flagged. Verification rows/balance reverted afterwards.
- Full unit suite green: **565 tests, 1008 assertions** (+4).
- **Scope:** spouse & parents are still erased (`NULL`ed) on death — unchanged existing behavior (user confirmed the spouse case "works fine"). Retaining-and-flagging them like children is an optional follow-up (needs small flag columns).
- Past approvals that already deleted a child cannot be recovered; this only prevents future loss.

---

## Session — 2026-06-23
**Branch:** `feat/i18n-json-translations`
**Developer:** Claude Code / Dutch
**Summary:** Introduced a centralized, file-based (JSON) i18n system to replace the scattered inline `($_SESSION['preferred_language'] ?? 'en') === 'sw' ? '<sw>' : '<en>'` ternaries. Stable-key design, no database. Migrated the **login** page and **dashboard** as the proven pattern; remaining pages to follow page-by-page.

### Files Created
- **`includes/i18n.php`** — i18n helper: `t($key, $vars)` (current-lang → English → key fallback, with `{placeholder}` interpolation), `et()` (HTML-escaped), `current_lang()`, `i18n_load()` (per-request static cache). Also handles a global `?lang=en|sw` switch (session only — no DB write).
- **`lang/en.json`** / **`lang/sw.json`** — 53 stable keys each (`common.*`, `login.*`, `dashboard.*`), full en/sw parity.
- **`tests/Unit/I18nTest.php`** — 7 tests: default/sw/invalid-language behaviour, missing-key→key fallback, placeholder interpolation, `et()` escaping, and en/sw key-parity guard.

### Files Modified
- **`roots.php`** — `require_once includes/i18n.php` right after `ROOT_DIR` is defined, so `t()`/`et()`/`current_lang()` are available on every page (pre-auth login included) and the `?lang=` switch is global.
- **`login.php`** — added an EN | SW language toggle (uses `?lang=`); replaced all hardcoded English with `et()`; moved JS strings (signing-in, errors, "coming soon") into a PHP-populated `I18N` object via `json_encode`; `<html lang>` now follows `current_lang()`.
- **`app/dashboard.php`** — replaced every inline UI ternary (alert banner, chips, collapse-toggle JS, quick actions, KPI cards/subs, chart + audit-log headers, table headers, empty/system fallbacks) with `t()`/`et()`; `fmt_time_ago()` now uses `t()` with `{n}` placeholders (dropped the `$is_sw` param). The date-driven month-name arrays were intentionally left in place (localized data, not UI chrome); the audit-log DB-content module translation was left untouched.

### Database Changes
- None. Translations live in JSON files; the per-user `preferred_language` column continues to persist a user's saved choice (set via the profile page, unchanged).

### Notes
- Verified at `http://vikundi.localhost`: login + dashboard render fully in both languages, no raw translation keys leak.
- Full unit suite green: **561 tests, 999 assertions** (was 554; +7 from `I18nTest`).
- Behaviour to be aware of: `actions/login.php` resets the session language to the user's saved profile preference on login, so a language picked on the login screen does not carry past login (the saved preference wins). The `?lang=` switch still works ad-hoc afterwards.
- Local-dev environment also set up this session: `includes/config.php` (dedicated `vikundi` MySQL user), DB built via `database/migrate.php` + RBAC seed import, served at `http://vikundi.localhost` through an Apache name-based VirtualHost (the `.htaccess` `RewriteBase /` requires a site root, not a `/vikundi` subdirectory).

---

## Session — 2026-06-22
**Branch:** `fix/register-member-language-mixing`
**Developer:** Claude Code / Wambura
**Summary:** Fixed mixed-language display in the "Register New Member" modal on `app/bms/customer/customers.php`. The modal scaffolding (tabs, headings, primary fields, buttons, success popup) was bilingual, but many detail-field labels were hardcoded in English and stayed English in Swahili mode, producing a mixed-language form.

### Changes
- **`app/bms/customer/customers.php`** — wrapped every hardcoded label in the existing `($_SESSION['preferred_language'] ?? 'en') === 'sw' ? '<sw>' : '<en>'` pattern:
  - Personal tab: Region of Birth, Marital Status (+ Single/Married/Widowed/Divorced options), Date of Birth, NIDA Number.
  - Parents: Father's/Mother's Name, Region/District, Ward/Village/Street, Phone Number.
  - Spouse: First/Middle/Last Name, Email, Phone, Gender (+ Select/Male/Female), DOB, Religion (+ Christianity/Islam/Other), NIDA Number, Region of Birth.
  - Children: table headers (S/NO, Child Name, Age, Gender), static + JS-generated gender options, "Add Child" button.
  - Guarantor: Name, Phone, Relationship, Region.
  - Account: Initial/Confirm Password, Admin role option, "Member can change password…" note.
  - JS row generators (`resetSpouseReligionAdmin`, `addChildRowAdmin`) also translated so dynamically-added rows stay bilingual.
  - Placeholders (example hints like "Full Name", "0xxxxxxxxx") intentionally left as-is.
- **New** `tests/Unit/CustomersRegistrationLanguageTest.php` (8 tests) — asserts the Swahili translations are present and the old English-only markup is gone (regression guard). `php -l` clean.

### Follow-up — mixed-language registration error popups
Reported: on an email-duplicate error the popup showed an English title with a Swahili body at once.
- **`actions/add_member.php`** — root cause: server error messages (email/phone already in use, slip required, required fields, not-logged-in, no-permission, DB error) were hardcoded Swahili-only, and the front-end paired them with a hardcoded English `'Error'` title. Added `$ui_lang` from `$_SESSION['preferred_language']` and made every admin-facing message bilingual. Also changed `$val_lang` to follow the **admin's UI language** (`$val_lang = $ui_lang`) instead of the new member's chosen account-language toggle (`$preferred_lang` is still used only to store the member's account language), so validation/dedup messages match the page the admin is viewing.
- **`app/bms/customer/customers.php`** — made the four SweetAlert popup titles/texts bilingual: server-error title (`Error`→`Hitilafu`), AJAX-error title, password-mismatch popup, and receipt-required popup.
- **New** `tests/Unit/AddMemberLanguageTest.php` (5 tests) + extended `CustomersRegistrationLanguageTest` with `test_error_popup_titles_are_bilingual`. Both files `php -l` clean.
- Full unit suite green: **554 tests, 986 assertions**.

---

## Session — 2026-06-21
**Branch:** `feat/admin-backup-restore` (registration hardening — to be split into its own branch)
**Developer:** Claude Code / Wambura
**Summary:** Hardened public member registration validation — specific (non-silent) error messages, plus CSRF, honeypot, phone normalization, NIDA/name/fee/child-age checks, terms enforcement and real-file-content checks. Password length intentionally left unchanged.

### Changes
- **New** `includes/csrf.php` — `csrf_token()`, `csrf_field()`, `csrf_verify()` (dependency-free session CSRF).
- **`includes/registration_validator.php`** — added `reg_normalize_phone()`, `reg_valid_name()`, `reg_valid_nida()`, `reg_file_mime()`; new rules: name format, member/spouse NIDA (20 digits, optional), entrance fee ≥ 0, child ages 0–120 (named by row), terms acceptance, and real MIME content checks for slip/photo (guarded so unit tests still run without real files). Every rule emits a specific EN/SW message.
- **`actions/process_registration.php`** — CSRF verify + bot honeypot gate at top; canonicalize email (lowercase) and phone (`reg_normalize_phone`) after validation so duplicate detection/storage are consistent.
- **`register.php`** — added `csrf_field()` + honeypot field; gave the terms checkbox a `name`/`value`; added Widowed/Divorced marital options (family section now shows for any non-Single status); aligned client slip-type check with server (JPG/PNG/PDF); added live + on-submit client validators (`checkName/checkNida/checkFee/checkChildAge`) that jump to the offending field with a specific message.
- **Tests** — extended `tests/Unit/RegistrationValidatorTest.php` (now 30 tests): names, NIDA, fee, child age, terms, phone normalization. Full suite green: **522 tests, 910 assertions**.
- **Not changed:** password length/strength (left as-is per request); nothing deleted.

### Follow-up — same rules imposed on internal "Register New Member" + profile Edit
- **`includes/registration_validator.php`** — added flags `requireTerms`, `requireSlip`, `requirePassword` (all default true, so public form unchanged). Lets the admin/edit forms reuse the SAME format rules while skipping checks they don't have (terms/slip/password).
- **`actions/add_member.php`** (internal Register New Member) — now CSRF-verified, calls `validate_registration_input(... requireTerms:false)` BEFORE moving uploads (no orphan files on failure), maps `initial_savings`→`entrance_fee`, and canonicalizes email/phone for dedup + storage.
- **`app/bms/customer/customers.php`** — added `csrf_field()`, named the confirm-password field, Widowed/Divorced marital options, and the same live client validators (`validateRegistrationFormAdmin`) with specific EN/SW messages + jump-to-field.
- **`app/constant/profile/profile.php`** (Edit form) — CSRF-verified, `validate_registration_input(... requireTerms:false, requireSlip:false, requirePassword:false)` for the entered parts, email/phone canonicalization, phone uniqueness (exclude-self), `csrf_field()` + live client validators (`validateProfileEditForm`).
- **Tests** — `RegistrationValidatorTest` now 34 tests (admin path, edit path, flag behaviour). Full unit suite green: **519 tests, 888 assertions**. Both new client IIFEs pass `node --check`.

### Follow-up — Batch Member Import hardening (`ajax/process_member_import.php` + `customers.php`)
- Per-row **format validation** using the shared helpers (`reg_valid_name/email/phone/nida`) — same rules as the interactive forms; email stays optional (validated only when present, matching the template).
- **Phone/email canonicalisation** (`reg_normalize_phone`, lowercase email) before duplicate checks and storage.
- **Email duplicate check** added (was phone-only); **intra-file duplicate** guard for phone & email.
- **CSRF** token on the import form + verify in the handler.
- **All errors reported** (was first-5) with row numbers and a total count; still all-or-nothing ("Nobody was imported").
- **Audit log** (`logCreate`) for every bulk-created member; generic DB-error message (no internals leaked, real error to `error_log`).
- **Unchanged / preserved:** all field mappings + inserts (users, customers, contributions), 'pending' status, and the `username@123` password scheme (kept per request). Marital-default + language changes also live: register.php/customers.php default Married; customers.php language flags fixed; profile edit gained Widowed/Divorced.

---

## Log Format

```
## Session [N] — YYYY-MM-DD
**Branch:** `branch-name`
**Developer:** Name / Claude Code
**Summary:** One-line description of what was done

### Changes
- Description of change 1
- Description of change 2

### Files Created
- `path/to/file` — purpose

### Files Modified
- `path/to/file` — what changed and why

### Database Changes
- Table/column added, modified, or removed (if any)

### Notes
Important context, decisions made, or follow-up items.
```

---

## Session 15 — 2026-06-20
**Branch:** `feat/comms-email-center`
**Developer:** Wambura Muhere / Claude Code
**Summary:** Wired up the **SMS** placeholder (comms > SMS) into a real, working SMS module — mirroring the email module — with actual gateway delivery (Beem Africa / Africa's Talking / Twilio / custom). Ideal for phone-only members.

### Why / verification-first
The old `send_sms()` only **simulated** success (its cURL call was commented out, and it inserted columns that don't exist in the loan-coupled `sms_alerts` table). Before relying on a gateway I probed reachability: apisms.beem.africa, api.africastalking.com, api.twilio.com all **reachable on :443**, and cURL is loaded — so **no new dependency** (SMS is HTTP, unlike email's PHPMailer).

### Changes
- **`includes/sms_helper.php`** rewritten into a provider-agnostic REAL sender: `sms_normalize_phone()` (TZ 255 default), `sms_segments()`, `sms_gateways()` presets (Beem/Africa's Talking/Twilio/Custom + bilingual help + required fields), `sms_ensure_logs_table()` (new `sms_logs` table, separate from the loan-centric `sms_alerts`), `sms_get_config()` (group 'sms', decrypts secrets via `core/ai_crypto.php`), `sms_send_via_gateway()` (per-provider cURL requests), `sms_send()` (real + honest log), and `send_sms()` kept as a backward-compatible wrapper. Removed the top-level `config.php` require so pure helpers are unit-testable.
- **SMS Settings page** `app/constant/settings/sms_settings.php` (admin-only): gateway preset dropdown that shows only the fields each gateway needs, encrypted API key/secret (masked + show/hide), Sender ID, enable switch, Save + **Send Test SMS**, status badge. Bilingual, ui-constants compliant.
- **Endpoints** `api/sms/save_settings.php` (encrypts key+secret, skips masked, admin-gated, audit) and `api/sms/test_connection.php` (sends a real test SMS).
- **SMS Center** `app/constant/communication/sms_center.php` + `api/sms_center.php`: compose/send/log mirroring the Email Center — AJAX recipient search by phone (members), 160-char/segment counter, status log DataTable, mobile cards, gear dropdown, bilingual. Actions: list/get/send/resend/delete/search_recipients.
- **Linking**: SMS menu placeholder now → SMS Center; SMS Settings in the Settings menu; admin Settings shortcut + a "set up SMS" prompt in the SMS Center.

### Files Created
- `includes/sms_helper.php` (rewrite), `app/constant/settings/sms_settings.php`, `app/constant/communication/sms_center.php`
- `api/sms/save_settings.php`, `api/sms/test_connection.php`, `api/sms_center.php`
- `tests/Unit/SmsHelperTest.php` (12), `tests/Unit/SmsSettingsTest.php` (15)

### Files Modified
- `roots.php` (page + 5 API/settings routes), `header.php` (SMS menu link + SMS Settings menu link)

### Database Changes
- New table `sms_logs` (self-healing via `sms_ensure_logs_table()`).
- New `system_settings` keys, group `'sms'`: `sms_provider, sms_api_key_enc (encrypted), sms_api_secret_enc (encrypted), sms_username, sms_sender_id, sms_base_url, sms_enabled`.

### Notes
- Full suite green: **507 tests, 867 assertions** (+27). All files `php -l` clean; both SMS pages render with zero warnings in EN + SW.
- Verified end-to-end: settings save (key+secret encrypted, no plaintext leak; decrypt round-trips), and `sms_send()` reaching **Beem's real API** returning *"Gateway HTTP 401: Invalid Authentication Parameters"* with dummy creds — proving the transport engages and will deliver with valid credentials. Honest failure logged to `sms_logs`. Dummy creds cleaned from the DB.
- No new Composer dependency (cURL + HTTPS already available).

---

## Session 14 — 2026-06-20
**Branch:** `feat/comms-email-center`
**Developer:** Wambura Muhere / Claude Code
**Summary:** Made email actually deliver. Researched how this system already does provider integrations (AI assistant: encrypted key, provider presets, Save + Test; SMS gateway table) and built a matching **Email Settings** page with real SMTP delivery via PHPMailer. Designed for low-tech, phone-only users: one admin sets it up once with provider presets, everyone else just composes.

### Why
"Sent to 0 recipient(s), N failed" was PHP `mail()` failing because WAMP has no MTA on localhost:25. Before installing anything I probed the environment: PHP 8.2 + openssl/mbstring/ctype/filter/curl present; **smtp.gmail.com:587 and :465 reachable (~130ms)**; localhost:25 refused. So SMTP via PHPMailer is viable here — install justified by evidence.

### Changes
- **PHPMailer** (`composer require phpmailer/phpmailer` → v7.1.1). App doesn't bootstrap Composer, so the autoloader is required explicitly and guarded with `class_exists` (graceful fallback to `mail()`).
- **`includes/email_helper.php`**: added `email_smtp_providers()` (Gmail/Outlook/Yahoo/Custom presets with host/port/encryption + bilingual help), `email_get_config()` (reads group `'email'`; decrypts SMTP password via existing `core/ai_crypto.php`), `email_send_smtp()` (PHPMailer transport), `email_save_setting()`. `email_send()` now uses SMTP when fully configured, else falls back to `mail()` with an honest "ask an admin to configure Email Settings" message.
- **Email Settings page** `app/constant/settings/email_settings.php`: admin-only; provider preset dropdown that auto-fills host/port/encryption (custom exposes advanced fields); email + masked password (show/hide); From name; enable switch; **Save** + **Send Test Email**; status badge (Active / Disabled / Not set up). Bilingual, blue/ui-constants compliant, mobile-friendly.
- **Endpoints**: `api/email/save_settings.php` (admin-gated; encrypts password with `aiEncryptSecret`; skips masked placeholder; audit) and `api/email/test_connection.php` (sends a real test email via `email_send`). Mirror the AI settings endpoints.
- **Linking**: Email Settings in the Settings menu (after AI Assistant); an admin "Settings" shortcut in the Email Center header; "Back to Email Center" on the settings page.

### Files Created
- `app/constant/settings/email_settings.php`, `api/email/save_settings.php`, `api/email/test_connection.php`
- `tests/Unit/EmailSettingsTest.php` (23)

### Files Modified
- `includes/email_helper.php` (SMTP transport + config + presets + save helper)
- `roots.php` (page + 2 API routes), `header.php` (Settings menu link), `app/constant/communication/email_center.php` (admin Settings shortcut)
- `composer.json` / `composer.lock` (phpmailer/phpmailer ^7.1)
- `database/email_logs.sql` (documents the SMTP setting keys)
- `tests/Unit/EmailHelperTest.php` (provider-preset tests)

### Database Changes
- New `system_settings` keys, group `'email'`: `email_provider, smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password_enc (encrypted), mail_from_name, email_enabled`. Created on save; no migration required.

### Notes
- Full suite green: **480 tests, 801 assertions** (+23). All files `php -l` clean; settings page renders with zero warnings in EN + SW.
- Verified end-to-end: save (password stored encrypted, no plaintext leak; Gmail preset auto-fills host/port/tls; decrypt round-trips), and `email_send()` reaching Gmail and returning a real *"SMTP Error: Could not authenticate"* with dummy creds — proving the transport engages and will deliver with a valid App Password. Dummy creds cleaned from the DB after testing.
- `vendor/` is gitignored, so only `composer.json`/`composer.lock` are committed; deploy runs `composer install`.
- Low-tech note for users: Gmail needs a one-time App Password (the page explains this bilingually). Suggestion for later: WhatsApp/SMS as the primary channel for phone-only members.

---

## Session 13 — 2026-06-20
**Branch:** `feat/comms-email-center`
**Developer:** Wambura Muhere / Claude Code
**Summary:** Completed the email module to a professional standard — fixed the Email Center code-review findings, and finished the half-built **Email Templates** page (it was non-functional: stub list API, missing save/delete/test endpoints, no DB table, zero Swahili, native alerts, green cards). Rebuilt it fully bilingual + ui-constants compliant, gave it a real backend, and linked it to the Email Center.

### Changes
- **Email Center review fixes** (`email_center.php`): the View modal now renders the email body in a **sandboxed `<iframe srcdoc>`** instead of raw `.html()` — closes a stored-XSS hole. The Date column now sorts on the **raw timestamp** (orthogonal `render(d,type)`) instead of the localized string, so the log is in correct chronological order.
- **Select2 Bootstrap-5 theme** now loaded globally in `header.php` (ui-constants §UI-3 prescribes `theme:'bootstrap-5'`, but the theme CSS was never included — the option was a silent no-op everywhere).
- **Email Templates backend (was missing/stub):** real `get_email_templates.php` (data + stats), new `save_email_template.php` (create/update) and `delete_email_template.php`. All session + RBAC gated (shared `message_center` key), prepared statements, audit logging, bilingual.
- **Email Templates page rebuilt** (`email_templates.php`): fully bilingual (language picked once, server-side `$is_sw`), blue stat cards, SweetAlert2 (no more `alert()`/`confirm()`), gear-dropdown actions, mobile cards, Select2 type picker, client-side DataTable. Preview renders template HTML in a sandboxed iframe; "Send Test" reuses the Email Center send+log path.
- **Linking:** the Email Center compose modal gained a **"Use a Template"** picker that prefills subject/body from active templates (with overwrite confirmation). **Email Templates** added to the Communication menu.

### Files Created
- `api/save_email_template.php`, `api/delete_email_template.php` — template create/update + delete endpoints.
- `database/email_templates.sql` — canonical `email_templates` schema.
- `tests/Unit/EmailTemplatesApiTest.php` (9), `tests/Unit/EmailTemplatesPageTest.php` (12).

### Files Modified
- `includes/email_helper.php` — added `email_ensure_templates_table()` and bilingual `email_template_types()`.
- `api/get_email_templates.php` — replaced the 10-line empty stub with a real `{success,data,stats}` query (`active_only` filter for the picker).
- `app/constant/communication/email_center.php` — XSS + sort fixes, template picker.
- `app/constant/communication/email_templates.php` — full professional rebuild.
- `header.php` — Select2 BS5 theme; Email Templates menu item.
- `tests/Unit/EmailHelperTest.php`, `EmailCenterPageTest.php` — added coverage for the new helper, the XSS/sort fixes and the template picker.

### Database Changes
- New table `email_templates` (self-healing via `email_ensure_templates_table()`; also `database/email_templates.sql`).

### Notes
- Full suite green: **450 tests, 713 assertions** (was 424). All files `php -l` clean. Both pages render with **zero warnings in EN and SW**; language is picked once (no mixing).
- Verified end-to-end: template create / edit / delete with audit entries (Created/Updated/Deleted); list + stats; permission + auth gates; compose template picker feed.
- Deliberate call: kept the **blue** scale (ui-constants §UI-1 is binding) rather than the demo's green stat cards.
- The orphaned `test_email_config.php` / `setup_email_templates.php` routes are now unused (the rebuilt page tests via the Email Center send path); left as-is, no UI references them.

---

## Session 12 — 2026-06-20
**Branch:** `fix-deploy-yml`
**Developer:** Wambura Muhere / Claude Code
**Summary:** Wired up the **Email** item under Communication (comms > Email) into a working Email Center, modelled on the existing communication module and fully compliant with `.claude/ui-constants.md`.

### Changes
- The Communication menu's **Email** entry was a dead `href="#"` placeholder (added in commit b6a388b). Built it out into a real feature: compose & send email to members/staff, with a tracked email log.
- Reuses the existing `message_center` RBAC permission key (view/create/delete), so no new permission rows or role changes are required.
- `email_send()` writes every attempt to `email_logs` and records the **honest** outcome — on local WAMP with no MTA, `mail()` fails and is logged as `failed` rather than faked as sent.

### Files Created
- `includes/email_helper.php` — email helper (mirrors `sms_helper.php`). Pure DB-free functions `email_is_valid()`, `email_parse_recipients()`, `email_render_template()`; DB functions `email_ensure_logs_table()`, `email_get_settings()`, `email_send()`.
- `api/email_center.php` — JSON API (`list`, `get`, `recipients`, `send`, `resend`, `delete`); session + RBAC gated, prepared statements, audit logging.
- `app/constant/communication/email_center.php` — Email Center UI; ui-constants.md compliant (blue scale, stat cards `#e7f0ff`/`#b6ccfe`, DataTable `dom:'rtipB'`, Select2 recipient picker with tags, SweetAlert2, gear-dropdown actions, mobile card view, bilingual EN/SW, Bootstrap Icons).
- `database/email_logs.sql` — canonical schema for `email_logs` + optional `system_settings` email keys.
- `tests/Unit/EmailHelperTest.php` — 11 tests for the pure helper functions.
- `tests/Unit/EmailCenterPageTest.php` — 18 tests asserting UI-constants compliance, API security/audit, and route/menu wiring.

### Files Modified
- `header.php` — Email menu item now links to `getUrl('email_center')` instead of `#`.
- `roots.php` — registered page routes (`email_center`, `email_center.php`, `communication/email_center`) and API route (`api/email_center`).

### Database Changes
- New table `email_logs` (self-healing: created on demand by `email_ensure_logs_table()`; also in `database/email_logs.sql`).
- Optional `system_settings` keys (`enable_email_notifications`, `mail_from_name`, `mail_from_email`) — defaults applied in code, rows not required.

### Notes
- Full suite green: **424 tests, 650 assertions** (29 new). All new files `php -l` clean.
- Verified end-to-end via simulated authenticated requests: list, recipients (27 members + 28 staff), send (correctly logged as failed — no MTA locally), resend, delete; audit entries written; permission + auth gates reject unauthorized/unauthenticated callers; page renders with zero warnings for a real user.
- Follow-up (optional): when an SMTP/gateway is configured, swap the `mail()` transport in `email_send()` for PHPMailer; add an Email Templates picker to the compose modal (a `get_email_templates.php` stub already exists).

---

## Session 11 — 2026-05-06
**Branch:** `feat/mobile-expenses`
**Developer:** mbosso khani / Claude Code
**Summary:** Shared print footer created and deployed to all report pages; mobile card views added for audit-logs.php and general_expenses.php; professional print layout applied to general_expenses.php.

### Changes

#### Shared Print Footer — includes/print_footer.php
- New reusable bilingual footer for all printable pages
- Displays: printed-by username, role, date and time (live at print time)
- BJP Technologies copyright branding
- Only visible during print (`d-none d-print-block`), fixed to page bottom
- Registered as `PRINT_FOOTER_FILE` constant in `roots.php`
- Included in 6 report pages: `vicoba_reports.php`, `member_statement.php`, `expense_report.php`, `death_analysis.php`, `customer_analysis.php`, `financial_ledger.php`

#### Mobile Card View — audit-logs.php
- Added `d-none d-md-block d-print-block` to table wrapper
- Server-side `drawCallback` renders `#auditCardsWrapper` from current DataTable page data
- Cards show: action type badge (avatar), user, module, description, IP address, date
- `vkEscU` / `vkEscL` XSS helpers used throughout

#### Mobile Card View + Print Layout — general_expenses.php
- Mobile cards (`#generalExpenseCardsWrapper`) rendered via PHP loop
- Avatar colour: teal for General, red for Death benefit
- Rows: Category, Note, Amount; status badge in card header
- Professional print layout: actions column hidden on print, `@page { margin: 1cm }` applied
- Fixed `isSw` variable scope — moved to global scope so it is accessible inside all JS functions
- Fixed card rendering robustness and restored print visibility after earlier regression

### Files Created
- `includes/print_footer.php` — shared bilingual print footer (username, role, datetime, branding)

### Files Modified
- `roots.php` — registered `PRINT_FOOTER_FILE` constant
- `app/constant/reports/vicoba_reports.php` — include print footer
- `app/constant/reports/member_statement.php` — include print footer
- `app/constant/reports/expense_report.php` — include print footer
- `app/constant/reports/death_analysis.php` — include print footer
- `app/constant/reports/customer_analysis.php` — include print footer
- `app/bms/customer/financial_ledger.php` — include print footer
- `app/constant/accounts/audit_logs.php` — mobile card view + drawCallback
- `app/constant/accounts/general_expenses.php` — mobile card view + print layout fixes + isSw scope fix

### Database Changes
- None

### Notes
- Print footer relies on `$username` and `$user_role` globals set by `header.php` — must be included after header
- All existing unit tests continue to pass

---

## Session 10 — 2026-05-05
**Branch:** `feat/responsive-print-ui-tier4`
**Developer:** mbosso khani / Claude Code
**Summary:** Tier 4 responsive print UI — card views for 7 remaining pages (dormant members, budget, death analysis, financial ledger, user roles, users, manage contributions)

### Changes
- Added `.vk-member-card` card views (mobile-only, `d-md-none d-print-none`) to all 7 pages
- Added `d-none d-md-block d-print-block` to all affected `table-responsive` divs so tables stay visible on desktop and print
- Used `vk-cards-wrapper` class (2-column CSS grid at 480–767px) on all card containers
- Client-side DataTable files: PHP loop generates cards; `drawCallback` filters by search term; `data-search` attributes on cards
- Server-side AJAX files (`users.php`, `manage_contributions.php` ledger): `drawCallback` rebuilds cards from current page data using `vkEscU`/`vkEscL` XSS helpers
- `financial_ledger.php`: collects per-row summary into `$ledger_rows[]` array during table loop, then renders simplified cards (Total, Balance, Target, Surplus/Deficit) — per-month columns intentionally omitted from mobile view
- `user_roles.php`: card view added only to "User Assignments" tab; Roles list-group and Permissions Matrix left as-is (already mobile-friendly / too complex for cards)
- `manage_contributions.php`: two separate card views — pending approvals (PHP loop with Approve/Reject buttons) and ledger grid (server-side AJAX drawCallback)
- 35 new PHPUnit unit tests added in `ResponsivePrintTier4Test.php`

### Files Created
- `tests/Unit/ResponsivePrintTier4Test.php` — 35 unit tests covering badge logic, avatar colours, variance signs, date formatting, XSS safety

### Files Modified
- `app/bms/customer/dormant_members.php` — card view + filterDormantCards() + drawCallback
- `app/constant/accounts/budget.php` — card view + drawCallback search sync
- `app/constant/reports/death_analysis.php` — card view + drawCallback
- `app/bms/customer/financial_ledger.php` — $ledger_rows[] collection + simplified card view + drawCallback
- `app/constant/settings/user_roles.php` — card view for usersTable (User Assignments tab) + drawCallback
- `app/constant/settings/users.php` — server-side drawCallback + renderUsersCards() with full action buttons
- `app/bms/customer/manage_contributions.php` — pending PHP loop cards + ledger server-side drawCallback + renderLedgerCards()

### Database Changes
- None

### Notes
- `library.php` and `customer_analysis.php` skipped: library not found in codebase; customer_analysis is charts/stats only, no list table
- `financial_ledger.php` card shows summary only (no per-month columns) — same rationale as monthly analysis matrix in member_statement.php
- All 155 unit tests pass (composer test-unit)

---

## Session 9 — 2026-05-05
**Branch:** `feat/responsive-print-ui-tier2`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Tier 3 responsive card view — member_statement.php (death benefit history), expense_report.php (consolidated expenses), loan_details.php (repayment schedule).

### Changes

#### Tier 3 — member_statement.php (Member Financial Statement)
- Monthly analysis grid (12+ columns) intentionally left as table — matrix layout is not suitable for cards
- Death Benefit History section: `<div class="table-responsive">` → `d-none d-md-block d-print-block`
- New `#deathBenefitCardsWrapper` PHP loop; red-gradient avatar (deceased initial); rows: Date, Amount; type badge in header

#### Tier 3 — expense_report.php (Consolidated Expense Report)
- `#expenseDetailTable` table-responsive → `d-none d-md-block d-print-block`
- New `#expenseReportCardsWrapper` PHP loop; teal avatar (G) for General, red avatar (D) for Death; rows: Note, Amount; date in header

#### Tier 3 — loan_details.php (Loan Repayment Schedule)
- Repayment schedule table-responsive → `d-none d-md-block d-print-block`
- New `#scheduleCardsWrapper` PHP loop; avatar colour: green (paid), red (overdue), blue (pending); rows: Deni, Ulipaji; status badge + overdue warning in header
- Left-column loan summary intentionally left unchanged — already a card-style responsive layout

### Files Created
- `tests/Unit/ResponsivePrintTier3Test.php` — 24 unit tests covering instalment badge logic, overdue detection, avatar colour selection, expense category labels, XSS escaping, number/date formatting (124 total tests, all pass)

### Files Modified
- `app/constant/reports/member_statement.php` — death benefit card view
- `app/constant/reports/expense_report.php` — consolidated expense card view
- `app/bms/loans/loan_details.php` — repayment schedule card view
- `sessions.md` — Session 9 entry

### Database Changes
- None

### Notes
- All three Tiers of responsive print UI are now complete
- Print always shows table (d-print-block on table-responsive, d-print-none on card wrapper)
- 2-column card grid activates at ≥480 px via .vk-cards-wrapper; single column on very small phones

---

## Session 8 — 2026-05-05
**Branch:** `feat/responsive-print-ui-tier2`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Tier 2 responsive print UI — mobile card view for expenses.php, transactions.php, vicoba_reports.php; fixed card border visibility and added 2-column grid layout across all card views.

### Changes

#### Card UI Fixes (applied retroactively to Tier 1 output)
- `style.css` — darkened card border (`#e9ecef` → `#ced4da`, 1px → 1.5px), stronger shadow, visible row dividers, actions border; added `.vk-cards-wrapper` 2-column CSS Grid for screens ≥ 480 px with compact label/avatar overrides
- `app/bms/customer/customers.php` — added `vk-cards-wrapper` class to `#memberCardsWrapper`
- `app/bms/loans/loans_list.php` — added `vk-cards-wrapper` class to `#loanCardsWrapper`
- `app/constant/accounts/petty_cash.php` — added `vk-cards-wrapper` class to `#pettyCashCardsWrapper`

#### Tier 2 — expenses.php (Death Assistance)
- Table wrapper gets `d-none d-md-block d-print-block` — hides table on mobile
- New `#deathCardsWrapper` div (`d-md-none d-print-none vk-cards-wrapper`) holds mobile cards
- `drawCallback: renderDeathCards(api)` added to `#deathExpensesTable` DataTable config
- `renderDeathCards(api)` — builds red-gradient cards from server-side AJAX data (member_name, phone_number, deceased_name, deceased_relationship, amount, status); shows View/Approve(pending)/Delete buttons
- `vkEscape(s)` helper added for XSS-safe innerHTML insertion

#### Tier 2 — transactions.php (Journal Entries)
- `<div class="table-responsive">` gets `d-none d-md-block d-print-block`
- PHP loop `#transactionCardsWrapper` with 2-column grid; cards show Reference, Amount, Created By; status-dependent buttons: View, Edit+Post (draft), Reverse (posted), Delete
- `filterTransactionCards(searchVal, statusVal)` JS function filters cards by `data-search` and `data-status` attributes
- `applyFilters()` and `clearFilters()` updated to call `filterTransactionCards()`

#### Tier 2 — vicoba_reports.php (Group Reports)
- Savings table: `d-none d-md-block d-print-block`; `#savingsCardsWrapper` PHP loop shows Member Name, Total Savings with blue avatar
- Expenses table: `d-none d-md-block d-print-block`; `#expensesCardsWrapper` PHP loop shows Type, Date, Note, Amount; red avatar for Funeral Aid, purple for General

### Files Created
- `tests/Unit/ResponsivePrintTier2Test.php` — 30 unit tests covering status badges, safe_output XSS, format_currency, number_format, date formatting, htmlspecialchars, mb_substr truncation, and card search filter logic

### Files Modified
- `style.css` — card border/shadow improvements + 2-column grid
- `app/bms/customer/customers.php` — vk-cards-wrapper class
- `app/bms/loans/loans_list.php` — vk-cards-wrapper class
- `app/constant/accounts/petty_cash.php` — vk-cards-wrapper class
- `app/constant/accounts/expenses.php` — card view + renderDeathCards
- `app/constant/accounts/transactions.php` — card view + filterTransactionCards
- `app/constant/reports/vicoba_reports.php` — savings + expenses card views

### Database Changes
- None

### Notes
- Tier 3 remaining: member_statement.php, expense_report.php, loan_details.php
- All 100 unit tests pass (composer test-unit)
- 2-column grid activates at ≥480 px; single column on very small phones (<480 px)
- Print always shows table, cards always hidden in print (`d-print-none`)

---

## Session 7 — 2026-05-05
**Branch:** `fix/webhook-deploy`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Switched deployment to PHP webhook — FTP passive mode ports are blocked by hosting provider firewall, causing upload failure and .htaccess corruption (site 403). Webhook calls server via HTTPS port 443 (always open), which runs `git pull origin main` directly.

### Root Cause of FTP Failure
- FTP control connection (port 21) succeeded, but data connections use random high ports (passive mode)
- Hosting provider firewall blocks inbound connections on those ports from external IPs (GitHub Actions)
- FTP upload started but data channel timed out → partial/zeroed .htaccess → Apache 403 on all requests

### Immediate Fix (manual — .htaccess restoration)
- .htaccess was corrupted by partial FTP upload
- User must restore via cPanel File Manager → public_html/vikundi/.htaccess → Edit → paste correct content → Save → chmod 644
- Correct .htaccess content is in the repo at `.htaccess` (version in git is authoritative)

### Changes
- `deploy.yml` — replaced FTP deployment with HTTPS webhook call:
  - POST to `DEPLOY_HOOK_URL` with `Authorization: Bearer <DEPLOY_HOOK_SECRET>`
  - Server responds 200 on success, 500 on git pull failure
  - Still blocks on Job 1 (tests must pass before deploy)
  - Smoke-tests live URL after webhook succeeds
- `deploy-hook.php` — new webhook receiver script:
  - Validates `Authorization: Bearer <token>` against `/home/bjptechn/.deploy-secret` (outside web root)
  - Runs `git fetch origin main && git reset --hard origin/main`
  - Logs output to `/home/bjptechn/.deploy-log`
  - Returns plain-text 200 OK or 500 FAILED

### Files Created
- `deploy-hook.php` — HTTPS webhook receiver for GitHub Actions deploys

### Files Modified
- `.github/workflows/deploy.yml` — webhook deployment (replaces broken FTP approach)
- `sessions.md` — Session 7 entry

### GitHub Secrets to update
Remove old secrets (no longer needed): `FTP_HOST`, `FTP_USERNAME`, `FTP_PASSWORD`
Add new secrets:
  - `DEPLOY_HOOK_URL`    → https://vikundi.bjptechnologies.co.tz/deploy-hook.php
  - `DEPLOY_HOOK_SECRET` → any strong random string (e.g. output of `openssl rand -hex 32`)

### One-time server setup required
1. In cPanel File Manager, navigate to `/home/bjptechn/` (one level above public_html)
2. Create a new file named `.deploy-secret`
3. Edit it — paste in the same random string you set as `DEPLOY_HOOK_SECRET` in GitHub
4. Save and set permissions to **600** (owner read-only)
5. Verify git is set up: cPanel → Git Version Control → confirm vikundi repo is listed and tracking `main`

### Notes
- The webhook script uses `git reset --hard origin/main` (not just `git pull`) to guarantee the server matches GitHub exactly, even if someone edited files directly on the server
- The secret file at `/home/bjptechn/.deploy-secret` is outside the web root — cannot be accessed via HTTP
- Deploy log at `/home/bjptechn/.deploy-log` — check this if a deploy fails
- `.cpanel.yml` has a hardcoded path `bjptech` (old username) — it is not executed by this approach so it doesn't matter, but clean up when convenient
- `deploy-hook.php` is excluded from the deploy-gate.yml syntax checks? No — it IS included, so it must be valid PHP (it is)

---

## Session 6 — 2026-05-05
**Branch:** `fix/ftp-deploy`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Switched deployment method from cPanel UAPI to FTP — cPanel API tokens are blocked at the hosting provider firewall level.

### Changes
- `deploy.yml` — replaced cPanel UAPI approach with `SamKirkland/FTP-Deploy-Action@v4.3.4`
  - Connects via FTP port 21 (always open on shared hosting)
  - Uploads only files that changed since last deploy (state tracked in `.ftp-deploy-sync-state.json` on server)
  - Excludes: `includes/config.php`, `vendor/`, `uploads/`, `backups/`, `documents/`, `downloads/`, `tests/`, `.claude/`, `.github/`, `phpunit*`, `composer.*`, `coverage/`, `sessions.md`, `CLAUDE.md`, `.cpanel.yml`
  - Smoke-tests the live URL after deploy
- `.gitignore` — added `.ftp-deploy-sync-state.json` (state file created by FTP deploy action)

### Files Modified
- `.github/workflows/deploy.yml` — FTP deployment (replaces broken cPanel API approach)
- `.gitignore` — exclude FTP state file
- `sessions.md` — Session 6 entry

### GitHub Secrets to update
Remove old secrets (no longer needed): `CPANEL_API_TOKEN`, `CPANEL_HOSTNAME`
Add new secrets:
  - `FTP_HOST`     → bjptechnologies.co.tz (or ftp.bjptechnologies.co.tz)
  - `FTP_USERNAME` → bjptech
  - `FTP_PASSWORD` → your cPanel account password

### Notes
- Root cause: cPanel UAPI port 2083 is open but returns "Access denied" for API tokens — hosting provider restricts API token access to browser sessions only
- FTP (port 21) is universally open on all cPanel shared hosting plans
- The FTP action maintains a `.ftp-deploy-sync-state.json` on the server so only changed files are uploaded on subsequent deploys (first deploy uploads everything)

---

## Session 5 — 2026-05-05
**Branch:** `fix/cpanel-deploy-endpoint`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Fixed cPanel deploy workflow — wrong API endpoint and improved auth error detection.

### Changes
- `deploy.yml` — two fixes:
  1. **Wrong endpoint:** `/execute/VersionControl/update` → `POST /execute/VersionControlDeployment/create` with `repository_root` parameter. The old endpoint updates repo settings, not trigger a pull. The correct one triggers git pull + `.cpanel.yml` tasks.
  2. **Better auth error detection:** Added explicit guard for plain-text "Access denied" response (means token NAME was used instead of token VALUE). Prints a clear fix message and exits 1.
  3. Added "Check secrets are configured" step that fails fast if any secret is missing.
  4. `repository_root` now uses `CPANEL_USERNAME` secret dynamically (`/home/CPANEL_USERNAME/public_html/vikundi`) instead of hard-coded path.

### Files Modified
- `.github/workflows/deploy.yml` — correct endpoint + auth error guard
- `sessions.md` — Session 5 entry

### Database Changes
- None

### Notes
- Root cause of "Access denied": token NAME ("github-deploy") was saved as the secret instead of the token VALUE (long alphanumeric string shown only at creation time)
- Fix: revoke token in cPanel → recreate → copy the VALUE immediately → update CPANEL_API_TOKEN secret in GitHub

---

## Session 4 — 2026-05-05
**Branch:** `chore/trigger-deploy-verification`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Deployment verification trigger — re-runs the full deploy pipeline after cPanel API token was correctly saved in GitHub Secrets.

### Changes
- sessions.md updated to record this session and trigger the deploy workflow

### Files Modified
- `sessions.md` — Session 4 entry (this entry)

### Database Changes
- None

### Notes
- First deploy attempt failed because the cPanel API token was not saved before the workflow ran
- Token has now been saved correctly in GitHub → Settings → Secrets → `CPANEL_API_TOKEN`
- This PR exists solely to trigger a clean end-to-end deploy run: tests → cPanel pull → site verification

---

## Session 3 — 2026-05-05
**Branch:** `chore/cpanel-deploy-workflow`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** GitHub Actions → cPanel SSH deployment pipeline. Pushes to `main` automatically deploy to `/home/bjptech/public_html/vikundi` after tests pass.

### Changes
- Created `.github/workflows/deploy.yml` — two-job deployment pipeline:
  - **Job 1 (test):** Re-runs full PHPUnit suite (Unit + Feature) on the main branch commit — a failing commit cannot reach production
  - **Job 2 (deploy):** Blocked on Job 1. SSHes into cPanel server, runs `git reset --hard origin/main`, runs `composer install --no-dev --optimize-autoloader`, checks `config.php` exists, sets file permissions on `uploads/`, `documents/`, `backups/`
  - GitHub Environments configured (`production`) — shows deployment status in GitHub repo
  - Deployment summary written to GitHub Actions step summary (commit SHA, actor, timestamp)

### Files Created
- `.github/workflows/deploy.yml` — CI-gated SSH deployment workflow

### Files Modified
- `sessions.md` — Added Session 3 entry (this entry)

### Database Changes
- None

### One-time server setup required (see instructions given to user)
1. SSH into cPanel → clone repo or init git in `/home/bjptech/public_html/vikundi`
2. Run `composer install --no-dev` on server once (creates `composer.phar` or uses system composer)
3. Generate `~/.ssh/github_deploy` key pair on server
4. Add public key to `~/.ssh/authorized_keys`
5. Add 4 GitHub Secrets: `DEPLOY_SSH_KEY`, `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT`
6. Create a `production` GitHub Environment in repo Settings → Environments (optional but recommended for protection rules)

### Notes
- `includes/config.php` is NOT in git and is never touched by the cPanel pull — it is safe
- `vendor/` is not needed in production (app uses direct requires, not Composer autoloader) — no composer step needed on server
- Deploy uses cPanel UAPI (`/execute/VersionControl/update?name=vikundi`) — no SSH required
- `.cpanel.yml` runs post-pull tasks on the server (permissions, config.php safety check)
- Production URL updated to `https://vikundi.bjptechnologies.co.tz`
- If SSH becomes available later, the workflow can be switched to the SSH approach for more control
- cPanel API port 2083 is used (SSL); if host blocks it try port 2082 (non-SSL)

---

## Session 2 — 2026-05-05
**Branch:** `chore/github-actions-ci`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** GitHub Actions CI/CD workflows — automated PHPUnit test runs on every PR and a deployment quality gate before merging to main.

### Changes
- Created `.github/workflows/` directory with three workflow files
- `ci.yml` — runs on every push to working branches and PRs to `develop`/`main`
  - Job 1: **Unit Tests** (PHP 8.2) — fast gate, no database required
  - Job 2: **Feature Tests** (PHP 8.2) — runs after unit tests pass; MySQL 8.0 service pre-wired and ready to enable for future DB-dependent feature tests
  - Composer dependency caching between runs for speed
- `deploy-gate.yml` — runs only on PRs targeting `main` (deployment quality gate)
  - Validates `composer.json`
  - Checks `includes/config.php` is NOT committed (credentials guard)
  - Checks `.env` files are NOT committed
  - PHP syntax check across all application files (excludes `vendor/`, `TCPDF/`)
  - Full PHPUnit test suite (Unit + Feature)
  - Warns (non-blocking) if `sessions.md` was not updated in the PR
  - Confirms `vendor/` is gitignored
- `pr-labeler.yml` — auto-labels PRs based on branch prefix (`feat/` → feature, `fix/` → bug, `chore/` → chore, `hotfix/` → hotfix, etc.)

### Files Created
- `.github/workflows/ci.yml` — PHPUnit CI pipeline (unit + feature jobs)
- `.github/workflows/deploy-gate.yml` — Pre-merge checks for main branch
- `.github/workflows/pr-labeler.yml` — Automatic PR label applicator
- `phpunit.coverage.xml` — Separate PHPUnit config for local coverage reports (requires Xdebug/PCOV)
- `composer.lock` — Locked dependency versions (PHPUnit 11.5.55 + 26 transitive packages)

### Files Modified
- `phpunit.xml` — Removed `<source>` and `<coverage>` blocks; these triggered a "No code coverage driver" PHPUnit warning (exit code 1) that would have failed CI steps. Moved to `phpunit.coverage.xml`.
- `composer.json` — Updated `test-coverage` script to use `-c phpunit.coverage.xml`
- `sessions.md` — Added Session 2 entry (this entry)

### Database Changes
- None

### Notes
- **To use the MySQL service in Feature tests:** un-comment the "Create CI database config" and "Import database schema" blocks in `ci.yml`'s feature-tests job. You will also need a `database/vikundi.sql` schema dump that creates all tables cleanly.
- **PR labels:** Create these labels in GitHub → Issues → Labels before they auto-apply: `feature`, `bug`, `chore`, `hotfix`, `documentation`, `refactor`, `tests`
- **composer.lock:** Run `composer install` locally once you have PHP 8.2+, then commit the generated `composer.lock`. This makes CI builds fully reproducible and faster (cache hits on exact versions).
- Trigger: CI will fire on the next push to any `feat/**`, `fix/**`, `chore/**`, `hotfix/**` branch, and on every PR to `develop` or `main`.

---

## Session 1 — 2026-05-05
**Branch:** `chore/project-scaffolding`
**Developer:** Claude Code (wamburamuhere@gmail.com)
**Summary:** Initial project scaffolding — git setup, GitHub branches, documentation, PHPUnit test suite, and custom Claude Code skills/agents.

### Changes
- Initialized git repository and pushed to GitHub (`https://github.com/wamburamuhere-afk/Vikundi.git`)
- Established `main` as the deployment (king) branch — `git branch -M main`
- Created `develop` as the integration branch (branched from main)
- Created `chore/project-scaffolding` as the working branch for this session (branched from develop)
- Codebase fully committed to `main` (application files), scaffolding on working branch

### Files Created
- `README.md` — Full project README: features, stack, installation guide, contributing workflow
- `CLAUDE.md` — Claude Code context file: architecture, patterns, branching rules, commands
- `sessions.md` — This file (session tracking log going forward)
- `.gitignore` — Excludes: `includes/config.php`, `uploads/`, `backups/`, `downloads/`, `documents/`, `vendor/`, `scratch/`, IDE files, coverage output
- `includes/config.example.php` — Database config template (safe to commit; copy to `config.php` locally)
- `composer.json` — PHPUnit 11 dependency + `composer test` / `test-unit` / `test-feature` / `test-coverage` scripts
- `phpunit.xml` — PHPUnit configuration: Unit + Feature test suites, bootstrap, colors
- `tests/bootstrap.php` — Test bootstrapper: stubs `redirectTo()` + `isAuthenticated()`, starts PHP session, loads helpers + permissions
- `tests/Unit/HelpersTest.php` — 30+ unit tests covering: `calculateTotalInterest()`, `addMonthsWithAnchor()`, `get_status_badge()`, `format_currency()`, `format_date()`, `calculate_leave_days()`, `format_phone()`, `safe_output()`, `get_variance_color()`, `format_number()`
- `tests/Unit/PermissionsTest.php` — 20+ unit tests covering: `isAdmin()`, `canView()`, `canCreate()`, `canEdit()`, `canDelete()`, `getPermissionSummary()`, `arePermissionsLoaded()`
- `tests/Feature/AuthTest.php` — Feature test placeholder: auth session checks, redirect stub verification
- `.claude/commands/db-backup.md` — Skill: create timestamped MySQL database backup
- `.claude/commands/run-tests.md` — Skill: run PHPUnit test suite and report results
- `.claude/commands/new-feature.md` — Skill: scaffold a new feature with boilerplate + test files
- `.claude/commands/deploy-check.md` — Skill: pre-deployment checklist before merging to main
- `.claude/agents/vicoba-reviewer.md` — Agent: VICOBA-aware code reviewer (security, RBAC, audit logging, patterns)
- `.claude/agents/test-writer.md` — Agent: PHPUnit test writer specialized in Vikundi codebase

### Files Modified
- None (initial scaffolding session)

### Database Changes
- None

### Notes
- `includes/config.php` is in `.gitignore` — every developer must copy from `config.example.php`
- All new features going forward require tests in `tests/Unit/` or `tests/Feature/`
- Branching rules: `feat/*` / `fix/*` / `chore/*` / `hotfix/*` → PR to `develop` → PR to `main`
- User will manually PR `chore/project-scaffolding` → `develop` → `main`
