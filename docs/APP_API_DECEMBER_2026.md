# Vikundi Mobile API — December 2026 update

What changed in the group API (`https://<group>.vikundi.bjptechnologies.co.tz/api/v1`) so the
app can do what the website does since September. Everything else in `docs/API.md` still holds:
same envelope (`{status, data}` / `{status, code, message}`), same Bearer tokens, same refresh loop.

Sign-in across groups (the portal) is separate: see `docs/PORTAL_APP_API.md`.

The JSON below was captured from a running server (local data).

---

## 1. Group features

Some groups have Loans, Shares or Dividends switched off (UKUU and Marafiki Daima have all three
off). Hide those screens and menu items when a feature is `false`. The server refuses them anyway.

### GET `/features`

Any signed-in user.

```json
{"status":"success","data":{"features":{"shares":false,"dividends":false,"loans":false}}}
```

### GET `/auth/me`: new `features` key

The same object is now part of `/auth/me`, next to `permissions`, so one call at start-up is enough:

```json
{"status":"success","data":{"user":{…},"permissions":{…},"features":{"shares":false,"dividends":false,"loans":false}}}
```

---

## 2. Expenses: categories, Makato, edit while Pending

### GET `/expenses/categories`

`view` on `expenses`. Active categories as a tree. `charge_member: true` = a **Makato** category: the
expense is charged to the members picked, one amount each, and comes off each member's balance
once approved. A category with `children` needs a sub-category.

```json
{"status":"success","data":{"categories":[
  {"id":1,"name":"AGM","charge_member":true,"children":[]},
  {"id":2,"name":"Uniform","charge_member":true,"children":[{"id":3,"name":"T-Shirt"},{"id":4,"name":"Shirt"}]}
],"max_members":2000}}
```

Leaders add or rename categories on the web.

### POST `/expenses`: new fields

| Field | When | Meaning |
|---|---|---|
| `category_id` | optional | a top-level category id |
| `subcategory_id` | required if the category has children | one of its children |
| `member_ids` | required if the category has `charge_member: true` | 1–2000 member ids |
| `amount` | always | **per member** for a Makato category; the saved `amount` is then amount × members |

Makato example:

```json
{"description":"T-Shirts 2026","amount":15000,"expense_date":"2026-12-10",
 "category_id":2,"subcategory_id":3,"member_ids":[2,3,4]}
```

Answer (201): the expense with `amount: 45000`, `amount_each: 15000`, `charged_count: 3`,
`charged_members: [...]`.

New errors (422): `invalid_category`, `invalid_subcategory`, `subcategory_required`,
`members_required`, `unknown_members`.

### Every expense row now has

```json
"category": {"id":2,"name":"Uniform"},
"subcategory": {"id":3,"name":"T-Shirt"},
"category_label": "Uniform › T-Shirt",
"charged_to_members": true,
"charged_count": 3,
"amount_each": 15000
```

`category`/`subcategory` are `null` and `category_label` is `""` when there is none;
`charged_to_members` is `false` and `amount_each` `null` for a normal expense.

`GET /expenses/{id}` and the POST/PUT answers also carry
`"charged_members": [{"member_id":2,"name":"Juma Hassan","amount":15000}, …]` (empty for a normal expense).

### GET `/expenses`: filters

- `category_id=2` — that category or sub-category.
- `member_id=5` now also finds Makato expenses charged to member 5.
- `scope=member` includes Makato expenses; `scope=general` excludes them.

### PUT `/expenses/{id}`: Pending only

**Changed:** an expense can only be edited while `pending` (was: also `reviewed`). This is the web's rule.
After review: `409 not_editable`. Send any of `description`, `amount`, `expense_date`. For a Makato
expense `amount` is **per member** and the total is recalculated. `actions.edit` tells you whether to
show the Edit button.

### PUT `/condolences/{id}`: new

Edit a condolence (Rambirambi) while `pending`. Send any of `expense_date`, `amount`, `description`.
`edit` on `death_expenses`. The date must be from 1 Jan 2025 to today. The condolence row's `actions`
now has `edit`.

```json
{"status":"success","data":{"condolence":{…,"amount":60000,"actions":{"edit":true,"review":true,"approve":false}},"message":"Changes saved."}}
```

Errors: `409 not_editable`, `422 no_fields`, `422 invalid_fields` (message says why, e.g. the date).

### GET `/member-statement/{id}`: new `deductions`

The member's Makato (approved expenses charged to them):

```json
"deductions": {"total":20000,"items":[
  {"expense_id":3,"expense_date":"2026-12-10","category":"Uniform › T-Shirt","description":"T-Shirts 2026","amount":20000}
]}
```

---

## 3. Contributions: review or approve many at once

### POST `/contributions/batch`

Same permissions as one at a time (`view` + `review`/`approve` on `manage_contributions`).

```json
{"action":"review","ids":[1624,1625,1626,1627,1628]}
```

- `review`: pending → reviewed. `approve`: reviewed → approved. The two steps stay.
- 1–200 ids per request: send bigger selections in chunks of 200.
- Ids at another step are skipped and counted, never forced. All or nothing per request.

```json
{"status":"success","data":{"done":5,"amount":40000,"skipped":{"approved":1,"not found":1},
 "message":"5 contribution(s) marked as reviewed."}}
```

When approving without an e-signature on file, the answer adds
`"sig_warning":"No e-signature on file — approvals recorded without a signature image."`

Errors: `422 invalid_action`, `422 invalid_ids`, `403 forbidden`.

List the pending ones with the existing `GET /contributions?status=pending` (or `reviewed`).

---

## 4. Meetings: who attended, documents

### GET `/meetings/{id}`: new `attendees` and `documents`

```json
"attendees": [
  {"no":1,"member_id":4,"name":"Baraka Emmanuel Kessy"},
  {"no":2,"member_id":2,"name":"Juma Hassan Mwakyusa"}
],
"documents": [
  {"id":31,"name":"Minutes test","original_filename":"minutes.pdf","file_type":"pdf","file_size":17,
   "uploaded_at":"2026-12-12T00:45:10+03:00","download_path":"/api/v1/documents/31/download"}
]
```

`attendees` = only the members marked present, A–Z, numbered (the web's "Waliohudhuria"). The full
roster is still in `attendance`. `documents` = the ones this user may open.

### POST `/meetings/{id}/attendance`: new `present_ids`

The web's way, best for a "tick who came" screen:

```json
{"present_ids":[4,2,3]}
```

Everyone ticked is present; **everyone else on the list is marked absent**. The old
`{"attendance":[{member_id,status}]}` form still works (only the rows sent change). The answer now
includes `attendees`.

### GET `/meetings/{id}/documents`

The meeting's documents this user may open (same list as in the meeting detail).

### POST `/meetings/{id}/documents`

`edit` on `meetings`. **multipart/form-data**:

- `files[]` — one or more files: pdf, doc, docx, jpg, jpeg, png, gif; max 10 MB each
- `names[]` — optional display name per file, same order

```json
{"status":"success","data":{"saved":1,"skipped":[{"file":"bad.exe","reason":"type_not_allowed"}],
 "documents":[…],"message":"1 document(s) attached, 1 skipped."}}
```

201 when at least one was saved, 200 when none. Skip reasons: `type_not_allowed`, `too_large`,
`upload_failed`, `save_failed`. No files at all: `422 files_required`.

Download a document with `GET /documents/{id}/download` (the `download_path`).

---

## 5. SMS: audiences and the prepaid balance

All SMS endpoints are leadership only (`create` on `message_center`), as before.

### GET `/sms/balance`

```json
{"status":"success","data":{"sms":{"available":true,"sender_id":"BJP TECH","bought":5000,"sent":1200,
 "left":3800,"low":false,"price":25}}}
```

`available: false` (and the numbers `null`) when the group cannot send SMS yet (no approved Sender ID).
`low` = 100 or fewer left, or 10% of what was bought: show a warning.

### GET `/sms/audience?audience=all|owing|leaders&message=…`

Before sending to a group: how many it reaches, how many SMS (a long message is 2+ per person), the
cost and what's left. `message` is optional (used to count SMS parts).

```json
{"status":"success","data":{"audience":"all","label":{"en":"All active members","sw":"Wanachama wote hai"},
 "count":6,"sms":6,"cost":150,"left":3800}}
```

- `all` — every active member
- `owing` — active members behind on contributions today
- `leaders` — Chairperson, Secretary, Treasurer

One SMS per phone number. `cost`/`left` are `null` when the group has no prepaid SMS.

### POST `/sms`: new `audience`

```json
{"audience":"owing","message":"Habari, tafadhali lipa michango yako."}
```

`audience`: `pick` (default; send `recipients` as before), `all`, `owing`, `leaders`.

The answer adds `audience` and `reason` (why nothing or not everything went, e.g. not enough SMS
left; `null` when all were sent):

```json
{"status":"success","data":{"audience":"owing","sent_count":57,"failed_count":0,"reason":null,
 "message":"Sent to 57 recipient(s)."}}
```

New errors (422): `invalid_audience`, `no_recipients`, `placeholder_not_allowed` (the message has
`{{…}}`, which can't be filled per member).

---

## Not in the app (on purpose)

Loans, shares, Social Fund, dividends and their reports: no live group uses them (they are switched
off), so they get app endpoints only when a group turns them on. Web-only by design: the super-admin
panel, imports (members, M-Koba statements), backups, demo data, the welcome guide.
