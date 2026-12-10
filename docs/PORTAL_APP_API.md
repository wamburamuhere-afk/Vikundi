# Vikundi app — sign in with a phone number (central portal API)

The app's new first screens: a member signs in **once** with their phone number
and one password, sees **all their groups**, and opens one. After that, every
request goes to that group's own API exactly as today ([`API.md`](API.md)).

This replaces the group-code step (the directory lookup described in the app onboarding guide).
The old path (group code → username + password) keeps working, so older app
versions do not break and a member whose group has not switched the portal on can
still sign in.

| | |
|---|---|
| **Portal API** | `https://vikundi.bjptechnologies.co.tz/api/v1` — phone, password, SMS codes, "my groups" |
| **Group API** | e.g. `https://ukuu.vikundi.bjptechnologies.co.tz/api/v1` — everything else (from `base_url`) |

---

## 1. The whole journey

```
POST /auth/start {phone}
      │
      ├── next = "password" ──────────────► POST /auth/login {phone, password}
      │                                           │        │
      │                                           │        └─ forgot? POST /auth/code/send {phone, purpose:"reset"}
      │                                           │                      └─► (code screen, as below)
      └── next = "code" (SMS sent)                │
              │                                   │
              ▼                                   │
      POST /auth/code/verify {phone, purpose, code}│
              │  → setup_token (15 min, once)     │
              ▼                                   │
      POST /auth/password {setup_token, password} │
              │                                   │
              └──────────────► portal token + groups ◄┘
                                     │
                       (one group? open it straight away)
                                     ▼
                     POST /groups/{tenant_id}/open      (portal token)
                                     │  → ticket (60 s, once) + exchange_url
                                     ▼
                     POST {base_url}/auth/portal {ticket}
                                     │  → access_token + refresh_token + user
                                     ▼                    (same as /auth/login)
                              group home screen
```

Switching group later: `GET /groups` (portal token) → `POST /groups/{id}/open` →
`POST {base_url}/auth/portal`. No password needed while the portal token is valid.

---

## 2. Rules for every portal request

- Send JSON: `Content-Type: application/json`.
- Language: `Accept-Language: sw` (or `"lang": "sw"` in the body) for Swahili
  messages. Anything else gives English.
- Every answer has the groups' API shape:

```json
{ "status": "success", "data": { ... } }
{ "status": "error", "code": "wrong_password", "message": "Wrong password." }
```

  **Branch on `code`**, show `message` (it is already in the member's language).
- Phone numbers: send what the member typed (`0712 345 678`, `+255712345678`,
  `255712345678` all work). The server cleans it.
- Portal token: `Authorization: Bearer vkp_…` on `/me`, `/groups`, `/groups/{id}/open`, `/auth/logout`.

---

## 3. Endpoints

### POST /auth/start

```json
{ "phone": "0712 345 678" }
```

Already has a password:

```json
{ "status": "success", "data": { "next": "password", "phone_masked": "0712 *** 678" } }
```

First time — an SMS code was sent from **BJP TECH**:

```json
{ "status": "success", "data": { "next": "code", "purpose": "setup", "phone_masked": "0712 *** 678", "code_expires_in": 600 } }
```

| HTTP | code | meaning |
|---|---|---|
| 422 | `invalid_phone` | not a Tanzanian mobile number |
| 404 | `not_in_any_group` | the number is in no group that has the portal on — offer the old group-code sign-in |
| 429 | `too_many_tries` | 30 phone checks per 15 min from this network |
| 429 | `wait` / `too_many_codes` | SMS limits: 1 per minute, 3 per hour, 6 per day per phone |
| 503 | `sms_unavailable` / `sms_failed` | SMS could not be sent |

### POST /auth/code/send — resend, or "forgot password"

```json
{ "phone": "0712345678", "purpose": "reset" }
```

`purpose`: `"setup"` (resend the first-time code) or `"reset"` (forgot password).
A reset for a number with no password yet becomes `"setup"` — use the `purpose` in the answer
for the next call.

```json
{ "status": "success", "data": { "purpose": "reset", "phone_masked": "0712 *** 678", "code_expires_in": 600 } }
```

Errors as `/auth/start`.

### POST /auth/code/verify

```json
{ "phone": "0712345678", "purpose": "setup", "code": "482913" }
```

```json
{ "status": "success", "data": { "setup_token": "vkp_…", "expires_in": 900 } }
```

| HTTP | code | meaning |
|---|---|---|
| 422 | `code_wrong` | wrong code; 5 wrong tries end the code |
| 410 | `code_expired` | older than 10 minutes, used, or 5 wrong tries — ask for a new one |
| 429 | `too_many_tries` | 20 wrong codes per 15 min from this network |

### POST /auth/password — set the password (first time or after "forgot")

```json
{ "setup_token": "vkp_…", "password": "Kahawa-2026" }
```

Answers **201** with the same body as `/auth/login`. Confirm the password twice in
the app; the server checks the rules:

| HTTP | code | meaning |
|---|---|---|
| 422 | `password_short` | fewer than 6 characters |
| 422 | `password_long` | more than 72 |
| 422 | `password_weak` | e.g. `123456`, `111111`, `password` |
| 422 | `password_phone` | the phone number itself |
| 410 | `setup_expired` | the setup token is older than 15 minutes or was used — start again |

A new password **signs every other app session of this account out** (a lost phone
stops working). Group sessions are not touched.

### POST /auth/login

```json
{ "phone": "0712345678", "password": "Kahawa-2026" }
```

```json
{
  "status": "success",
  "data": {
    "token": "vkp_…",
    "token_type": "Bearer",
    "expires_at": "2027-01-10T09:30:00+03:00",
    "phone_masked": "0712 *** 678",
    "groups": [
      {
        "tenant_id": 3,
        "subdomain": "ukuu",
        "group_name": "UKUU Msakuzi",
        "member_name": "Asha Juma",
        "role": "Chairperson",
        "base_url": "https://ukuu.vikundi.bjptechnologies.co.tz/api/v1"
      }
    ]
  }
}
```

| HTTP | code | meaning |
|---|---|---|
| 401 | `wrong_password` | wrong password (also for a number with no password: no account discovery) |
| 423 | `wrong_password_locked` | that was the 5th wrong password: locked 15 minutes |
| 423 | `locked` | still locked; the message says how many minutes. Offer "forgot password" |
| 429 | `too_many_tries` | 20 failed logins per 15 min from this network |

`groups` can be empty (the group switched the portal off, or the member left):
show "no group available" and the old sign-in.

### GET /groups and GET /me

```json
{ "status": "success", "data": { "phone_masked": "0712 *** 678", "groups": [ … ] } }
```

Always ask again before showing the list: a group's setting can change at any time.

### POST /groups/{tenant_id}/open

No body. Answer:

```json
{
  "status": "success",
  "data": {
    "ticket": "eyJ2IjoxLCJh…",
    "expires_in": 60,
    "exchange_url": "https://ukuu.vikundi.bjptechnologies.co.tz/api/v1/auth/portal",
    "group": { "tenant_id": 3, "subdomain": "ukuu", "group_name": "UKUU Msakuzi", "member_name": "Asha Juma", "role": "Chairperson", "base_url": "https://ukuu.vikundi.bjptechnologies.co.tz/api/v1" }
  }
}
```

Use the ticket **immediately** (60 seconds, once). `404 group_not_available`: not in
this person's list any more — refresh the list.

### POST {base_url}/auth/portal — on the GROUP

```json
{ "ticket": "eyJ2IjoxLCJh…" }
```

Answers exactly like the group's `POST /auth/login` (`access_token`, `refresh_token`,
`expires_in`, `user`). Store them per group and carry on as today: `/auth/refresh`,
`/auth/me`, `/auth/logout` all work unchanged.

| HTTP | code | meaning |
|---|---|---|
| 422 | `ticket_required` | empty body |
| 401 | `ticket_expired` | older than 60 seconds — open again |
| 401 | `ticket_used` | already exchanged — open again |
| 401 | `ticket_invalid` | not from the portal, or for another group |
| 403 | `not_allowed` | the group lets only leaders use the portal, and this person is not one — use the old sign-in |
| 403 | `account_unavailable` | not active in this group any more, or the phone changed |
| 503 | `portal_not_set_up` | server not configured |

### POST /auth/logout (portal)

Signs this portal token out. To sign out completely, also call the group's
`/auth/logout` with its refresh token.

### GET /health

`{"status":"success","data":{"service":"vikundi-portal","time":"…"}}` — no token.

---

## 4. What to store, and where

| What | Where | Lives |
|---|---|---|
| portal `token` | secure storage | 30 days after last use, 90 days at most; ends on logout or a new password |
| `phone_masked` | anywhere | for the "signed in as" line |
| per group: `base_url`, `access_token`, `refresh_token`, `user` | secure storage, keyed by `tenant_id` | as today (1 h / 30 days) |
| last group opened | anywhere | to open it straight away next launch |

Never store the password, the SMS code, the setup token or the ticket.

**Next launch:** valid group tokens for the last group → straight to its home.
Group refresh fails → `GET /groups` with the portal token and open it again
(no password). Portal token also gone (`401 unauthenticated`) → phone screen.

---

## 5. Test checklist

1. Unknown number → `not_in_any_group`, old sign-in offered.
2. First time: code screen, wrong code, resend within a minute (`wait`), right code,
   weak password refused, password set → groups.
3. Login, wrong password ×5 → `wrong_password_locked`, then `locked`.
4. Forgot password → new password → the old portal token gets `401`.
5. Open a group → group home; open the same ticket twice → `ticket_used`.
6. Two groups → switch between them without a password.
7. Logout → `/groups` gets `401`.
