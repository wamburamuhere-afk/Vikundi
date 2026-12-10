# Vikundi portal — one login for all groups

Confirmed by UKUU's boss on 2026-12-10. People in several groups (71 are in both UKUU and Marafiki Daima) sign in once at
`https://vikundi.bjptechnologies.co.tz` and open any of their groups with one click. Every group's own address and login keep working.

## How it fits together

| Piece | Where | What it does |
|---|---|---|
| Phone directory | `vikundi_control.portal_directory` | per phone: group, user_id, name, role. Nothing else crosses groups |
| Directory worker | `bin/portal_sync.php` (timer, every 15 min) | reads each group's **active** logins with its own login, writes the registry as the provisioner. A phone shared by several logins in one group is left out for that group |
| Signing keys | `/etc/vikundi/portal.php` (public), `/etc/vikundi/portal_private.php` (private) | `bin/portal_keys.php --generate`. Groups hold only the public key, so no group can make a ticket |
| Ticket | `includes/portal.php` | Ed25519-signed: group, user_id, phone, 60 s life (120 s maximum), random id |
| Group check | `sso.php` (route `sso`) | signature, this group, not expired, **used once** (`portal_sso_used`), user still active with the same phone → logged in exactly like the login form (`includes/login_session.php`) |
| Group setting | `tenants.portal`: `off` (default) / `leaders` / `all` | `bin/provision_tenant.php --portal=<g> --access=…`. The sync lists only who the setting allows; `/sso` checks it again at login. UKUU = leaders, Marafiki Daima = all (2026-12-10) |
| Portal site | `portal/` (own Apache site, `deploy/apache/vikundi-portal.conf`) | phone → password, or first time / forgot: 6-digit SMS code (10 min, 5 tries, hashed) → set password → "Vikundi Vyangu" → Open (60 s ticket to the group's `/sso`). Lockout 5 wrong passwords = 15 min; SMS limits 1/min, 3/hour, 6/day per phone, 15/hour per IP; no JavaScript, strict CSP, CSRF on every form; audit in `portal_audit` |

## Releases

1. **Directory + group-side ticket check** — nothing visible to users. Live 2026-12-10.
2. **Portal site** at `vikundi.bjptechnologies.co.tz` + per-group access (the test site moved to `test.vikundi.bjptechnologies.co.tz` on 2026-12-10). Live 2026-12-10.
3. **"Badili kikundi"** in the user menu of every group, shown only to people who came in through the portal (`$_SESSION['via_portal']`); it opens the portal's "Vikundi Vyangu" (`vk_portal_switch_url()`, the host without the group's prefix). The group stays logged in. No server steps. Live 2026-12-10.
4. **The app API** (`portal/src/api.php`, reference `docs/PORTAL_APP_API.md`): the same sign-in for the mobile app under `https://vikundi.bjptechnologies.co.tz/api/v1` (phone → password or SMS code → portal token → "my groups" → one-time ticket), and on every group `POST /api/v1/auth/portal`, which turns the ticket into that group's normal app tokens. App sign-ins live in `portal_api_tokens` (sha256 only; 30 days idle, 90 days at most; revoked by logout or a new password). Server step: `sudo mysql -u root -p vikundi_control < database/control/add_portal_api.sql`.

## Server steps for Release 2 (after it is deployed)

1. The portal's MySQL login + tables (`openssl rand -hex 24` makes the password; keep it for step 2):
   `CREATE USER 'vikundi_portal'@'localhost' IDENTIFIED BY '<password>';` then
   `sudo mysql -u root -p vikundi_control < database/control/add_portal_site.sql`
2. `/etc/vikundi/portal_site.php` from `deploy/portal_site.example.php` (root:www-data, 0640): the password and an approved Sender ID.
3. The portal reads the private key: `sudo chgrp www-data /etc/vikundi/portal_private.php && sudo chmod 0640 /etc/vikundi/portal_private.php`
4. Who can use it: `php bin/provision_tenant.php --portal=ukuu --access=leaders` and `--portal=marafikidaima --access=all`, then `php bin/portal_sync.php`.
5. Apache: swap the old test-site config of `vikundi.bjptechnologies.co.tz` for `deploy/apache/vikundi-portal.conf` (uses the existing certificate: no certbot).

## Server steps for Release 1 (done 2026-12-10)

```
cd /srv/vikundi/app
sudo mysql -u root -p vikundi_control < database/control/add_portal.sql
sudo php bin/portal_keys.php --generate
php bin/portal_sync.php --dry-run
php bin/portal_sync.php
sudo cp deploy/systemd/vikundi-portal-sync.* /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now vikundi-portal-sync.timer
```

Test a one-click login (your own phone, a group you are in; the link lasts 60 seconds and works once):

```
sudo php bin/portal_keys.php --ticket --tenant=ukuu --phone=07XXXXXXXX
```
