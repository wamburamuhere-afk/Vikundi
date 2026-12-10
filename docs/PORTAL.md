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
| Portal site | Release 2 | phone + one password (SMS code to set up / forgot), "Vikundi Vyangu" list |

## Releases

1. **Directory + group-side ticket check** (this one) — nothing visible to users.
2. Portal site at `vikundi.bjptechnologies.co.tz` (the test site moved to `test.vikundi.bjptechnologies.co.tz` on 2026-12-10).
3. "Badili kikundi" button inside each group + guide. Later: the mobile app.

## Server steps for Release 1 (after it is deployed)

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
