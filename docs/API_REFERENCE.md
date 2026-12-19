# API Reference — Aveno Marketplace

This is the detailed companion to [`API_CONTRACT.md`](API_CONTRACT.md). That file is the *contract* (route, auth, one-line note) the Flutter app is built against — this file is the *manual*: what each endpoint actually does, exactly what to send it, and exactly what it sends back, with real example payloads.

Every endpoint below has been exercised against a running instance of this API (both directly with curl/PHP and via the automated test suite in `tests/Feature/`) — the shapes here are observed, not guessed.

## Conventions used throughout

- **Base URL (local dev):** `http://localhost:8000/api`
- **Auth header:** `Authorization: Bearer <token>` (Laravel Sanctum personal access token, obtained from `/auth/register` or `/auth/login`). No cookies, no CSRF.
- **Always send** `Accept: application/json`.
- **List endpoints** that are paginated return Laravel's default paginator shape:
  ```json
  {
    "data": [ ... ],
    "links": { "first": "...", "last": "...", "prev": null, "next": null },
    "meta": { "current_page": 1, "from": 1, "last_page": 1, "per_page": 20, "to": 2, "total": 2, "path": "...", "links": [...] }
  }
  ```
  A few admin list endpoints (noted below) return the **full unpaginated set** instead — same `{"data": [...]}` wrapper, but no `links`/`meta`.
- **Single-item endpoints** return `{"data": { ... }}` (via a Laravel API Resource), except a handful of legacy actions that return a plain object or a `{"message": "..."}` acknowledgement — noted per endpoint.
- **Validation errors** → `422` with `{"message": "...", "errors": {"field": ["reason"]}}`.
- **Unauthenticated** → `401` with `{"message": "Unauthenticated."}`.
- **Forbidden** (wrong role / not the resource owner) → `403` with `{"message": "..."}`.
- **Not found** → `404` with `{"message": "..."}` (also used deliberately for ads that exist but aren't `approved` yet, to a non-owner — see Ads below).
- A `UserResource` (used inside many responses below) always has this shape:
  ```json
  {
    "id": 3, "name": "Test User", "phone": "0999111222", "email": null,
    "avatar_url": null, "rating_average": 0, "rating_count": 0,
    "is_banned": false, "created_at": "2026-09-03T19:13:45.000000Z"
  }
  ```
  **`phone` and `email` are only present when the viewer is that user (or an admin).** On anyone else — an ad's seller, a rater, the other side of a chat, a public profile — those two keys are absent, not `null`. `rating_count` is always an integer.
  `governorate`/`city` (each `{id, name_ar, name_en, latitude, longitude, …}`) appear on `/auth/register`, `/auth/login`, `/auth/me` and `PUT /auth/me`; elsewhere they're absent.
- **Rate limits** → `429` `{"message": "Too Many Attempts."}` with a `Retry-After` header (seconds). 120 requests/minute per user (or IP) on all of `/api`; 5/minute per phone-or-email + IP (and 20/minute per IP) on `/auth/login`, `/auth/register`, `/auth/forgot-password`, `/auth/reset-password`.
- **Phone numbers** are Syrian mobiles stored as `09XXXXXXXX`. Send any common spelling — `+963 999 111 222`, `00963999111222`, `963999111222`, `999111222`, with dashes/spaces or Arabic-Indic digits — it's normalised before validation and lookup. Anything that doesn't normalise to `09` + 8 digits → `422` on `phone`.

---

## Auth

### `POST /auth/register`
**Auth:** none.
**Does:** Creates a new user account and immediately logs them in (returns a usable token — no separate login step needed after registering).
**Input (JSON body):**
| Field | Required | Notes |
|---|---|---|
| `name` | yes | string, max 100 |
| `phone` | yes | Syrian mobile in any common spelling (normalised to `09XXXXXXXX`), must be unique — this is the login identifier |
| `password` | yes | string, min 8 |
| `email` | no | must be a valid, unique email if given |
| `governorate_id` | no | must exist in `governorates` |
| `city_id` | no | must exist in `cities` |

**Output — `201`:**
```json
{
  "user": { "id": 3, "name": "Test User", "phone": "0999111222", "email": null, "avatar_url": null, "governorate": null, "city": null, "rating_average": 0, "rating_count": 0, "is_banned": false, "created_at": "..." },
  "token": "4|JuyvPN0mHQqJir2X1y344aBi0wmr2R3ch7jGWf9K8775e271"
}
```
**Errors:** `422` if `phone`/`email` already taken or any rule fails.

---

### `POST /auth/login`
**Auth:** none.
**Does:** Authenticates by phone + password, returns a fresh token. Blocks banned users.
**Input (JSON body):** `phone` (required, any common spelling — normalised), `password` (required).
**Output — `200`:** same shape as register (`{"user": ..., "token": "..."}`).
**Errors:**
- `429` — more than 5 attempts a minute for this phone from this IP.
- `422` `{"message": "بيانات الدخول غير صحيحة"}` — wrong phone or password.
- `403` `{"message": "تم إيقاف هذا الحساب"}` — account is banned (`is_banned = true`).

---

### `POST /auth/logout`
**Auth:** required.
**Does:** Revokes the token used to make *this* request (other tokens/sessions for the same user, if any, stay valid).
**Input:** none.
**Output — `200`:** `{"message": "تم تسجيل الخروج"}`.

---

### `GET /auth/me`
**Auth:** required.
**Does:** Returns the caller's own profile — the standard way to check "am I still logged in" and to read `rating_average`/`rating_count` after a rating event.
**Input:** none.
**Output — `200`:** a single `UserResource` under `data`, including `phone`, `email`, `governorate` and `city`.

---

### `PUT/PATCH /auth/me` and `POST /auth/me` (edit profile)
**Auth:** required.
**Does:** Partial update of the caller's profile — send only the fields that change. Use **`POST` with `multipart/form-data`** when uploading an avatar (PHP does not parse multipart bodies on `PUT`); plain JSON `PUT`/`PATCH` works for everything else.
**Input:**
| Field | Notes |
|---|---|
| `name` | string, max 100 |
| `email` | valid email, unique; send `null` to clear |
| `governorate_id`, `city_id` | must exist; `null` clears |
| `avatar` | image (jpg/png/webp…), max 5 MB; resized to max 1600px. Replaces the previous one |
| `remove_avatar` | `true` deletes the current avatar |

**Output — `200`:** `{"data": UserResource}` with `governorate` and `city` loaded and the new `avatar_url`.
**Errors:** `422` (e.g. `email` taken, `avatar` not an image).

---

### `POST /auth/change-password`
**Auth:** required.
**Input:** `current_password`, `password` (min 8, different from the current one).
**Output — `200`:** `{"message": "تم تغيير كلمة المرور."}`. The token used for this request stays valid; **every other token of this user is revoked** (other devices are signed out).
**Errors:** `422` on `current_password` if it's wrong.

---

### `DELETE /auth/me` (delete account)
**Auth:** required.
**Input (JSON body):** `password`.
**Does:** Permanently deletes the account — required by Google Play and the App Store. Removes the user's ads (they disappear from every list), favorites, ratings given and received (sellers' averages are recomputed), device tokens, notifications and all API tokens. The user row is anonymised (name becomes `"مستخدم محذوف"`, phone/email/avatar/location wiped) and soft-deleted, so the same phone number and email can sign up again.
**Conversations are kept** so the other person doesn't lose their history: `GET /conversations` and `/messages` still return them, with this user shown as `{"name": "مستخدم محذوف", "avatar_url": null, ...}` and the ad still present.
**Output — `200`:** `{"message": "تم حذف حسابك."}`. Discard the token.
**Errors:** `422` on `password` if it's wrong.

---

### `POST /auth/forgot-password`
**Auth:** none. Rate-limited (5/min).
**Input:** `phone` **or** `email` (one is required).
**Does:** If the account exists, isn't banned and has an email address, emails a 6-digit code valid for **30 minutes** to that address (requesting again replaces the previous code). Accounts with no email can't reset this way — the user has to contact support.
**Output — `200` always** (same message whether or not the account exists, so the endpoint can't be used to discover accounts): `{"message": "إذا كان للحساب بريد إلكتروني، فقد أرسلنا إليه رمزًا ..."}`.

---

### `POST /auth/reset-password`
**Auth:** none. Rate-limited (5/min).
**Input:** `phone` or `email` (same one used above), `code` (6 digits), `password` (min 8).
**Output — `200`:** `{"message": "تم تعيين كلمة المرور الجديدة. سجّل الدخول بها الآن."}`. The code is single-use, and **all** of the user's tokens are revoked — call `/auth/login` with the new password.
**Errors:** `422` on `code` (`"الرمز غير صحيح أو منتهي الصلاحية."`) if wrong, expired or already used.

---

## Categories

### `GET /categories`
**Auth:** none.
**Does:** Top-level (no parent), active categories only, with their immediate children — this is what feeds the home-screen category grid.
**Input:** none.
**Output — `200`:**
```json
{
  "data": [
    { "id": 1, "name_ar": "سيارات", "name_en": null, "slug": "cars", "icon_url": null, "is_active": true, "children": [] }
  ]
}
```
(No `attributes` key here — that only loads on the single-category endpoint below. No pagination wrapper — this returns the full active top-level list every time.)

---

### `GET /categories/{id}`
**Auth:** none.
**Does:** One category with its dynamic spec fields (`attributes`) and its children — this is what renders the "post an ad" form once a category is picked, so the Flutter app knows which fields to show and how to validate them client-side.
**Input:** `{id}` path param.
**Output — `200`:**
```json
{
  "data": {
    "id": 1, "name_ar": "سيارات", "name_en": null, "slug": "cars", "icon_url": null, "is_active": true,
    "children": [],
    "attributes": [
      { "id": 1, "key": "condition", "label_ar": "الحالة", "label_en": null, "type": "select", "options": ["جديدة", "مستعملة", "مصدومة"], "is_required": true },
      { "id": 3, "key": "year", "label_ar": "سنة الصنع", "label_en": null, "type": "number", "options": null, "is_required": true }
    ]
  }
}
```
`type` is one of `text|number|boolean|select|multiselect` — it tells the client how to render the field, and the server how to validate it on `POST/PUT /ads`. `options` is only non-null for `select`/`multiselect`.
**Errors:** `404` if the category doesn't exist.

---

## Ads

This is the core of the app. `status` is one of `pending|approved|rejected|expired|sold` — every new ad starts `pending`, and only an admin approving it (see Admin ▸ Ads) makes it visible on the public feed.

### `GET /ads`
**Auth:** none.
**Does:** The public browse/search feed. **Only `status = approved` ads are ever returned here.** Default order (no `sort` given, or `sort=newest`) is featured ads first, then newest first — the same as before `sort` existed, so omitting it doesn't change anything for existing clients.
**Input (all query params optional):**
| Param | Type | Does |
|---|---|---|
| `category_id` | int | exact match |
| `governorate_id` | int | exact match |
| `city_id` | int | exact match |
| `user_id` | int | one seller's ads (still `approved` only) — the "ads" tab of a public profile |
| `min_price` / `max_price` | number | inclusive range on `price` |
| `q` | string | matches against `title` **or** `description` (`LIKE %q%`). If that comes back empty, falls back to a typo-tolerant match on `title` only (multibyte-safe edit distance, e.g. "Totoya" still finds "Toyota") — the exact pass always wins outright when it finds anything, the fuzzy pass never runs otherwise. |
| `sort` | string | one of `newest` (default), `price_asc`, `price_desc`, `popular` (by `views_count` descending), `nearest`. Picking any value other than `newest` **replaces** the default featured-first ordering entirely — it doesn't layer on top of it. |
| `lat` / `lng` | number | **required when `sort=nearest`** (`422` otherwise) — the caller's own coordinates, to sort by. Only ads with both `latitude` and `longitude` set participate in `nearest`; ads without a location are excluded from the results entirely for that sort (not pushed to the end). Distance is an unscaled flat-earth approximation (fine for sort order, not an actual km/mi value) — not returned in the response. |
| any category-attribute key (e.g. `fuel_type`, `condition`) | string | matches ads whose dynamic attribute of that key equals the given value. If the key is defined on more than one category (e.g. `condition` exists on both "cars" and "motorcycles"), matches are OR'd across all of them unless `category_id` is also given to disambiguate. Only attributes with `is_filterable = true` are matchable this way; unrecognized params are silently ignored (not an error). |

**Output — `200`:** paginated list of `AdResource` (20/page). Each item (note: `description` is **omitted** here — only present on the single-ad `show` endpoint):
```json
{
  "id": 1, "title": "كيا سبورتاج 2019 للبيع", "slug": "kia-sportage-2019-test",
  "price": 15000, "currency": "USD", "status": "approved", "is_featured": false, "views_count": 0,
  "is_favorited": false,
  "latitude": null, "longitude": null,
  "category": { "id": 1, "name_ar": "سيارات", ... },
  "governorate": { "id": 1, "name_ar": "دمشق", ... },
  "city": { "id": 1, "governorate_id": 1, "name_ar": "دمشق", ... },
  "user": { "id": 4, "name": "Seller One", "avatar_url": null, "rating_average": 4.5, "rating_count": 2, ... },
  "images": [ { "id": 1, "url": "http://.../storage/ads/1/xyz.jpg", "is_cover": true } ],
  "created_at": "...", "published_at": "..."
}
```
**`is_favorited`** is on every ad the API returns (feed, detail, similar, favorites, my ads): `true` when the caller (send the bearer token even on these public routes) has it in their favorites, `false` for other ads and for guests. **`user`** (the seller, no phone/email), `category`, `governorate` and `city` are on every ad in every list — `/ads`, `/ads/{id}/similar`, `/favorites`, `/my/ads` — as well as on the detail.

---

### `GET /ads/{id}`
**Auth:** none.
**Does:** Full ad detail — the only endpoint that includes `description`, and the only one that includes `attributes` (the dynamic spec values) and the seller's `user` info. Also increments `views_count` by 1 on every call (no dedup — a refresh counts again).
**Input:** `{id}` path param.
**Output — `200`:** a single `AdResource`, plus:
```json
"attributes": [ { "key": "condition", "label_ar": "الحالة", "value": "مستعملة" }, { "key": "year", "label_ar": "سنة الصنع", "value": "2020" } ],
"contact_phone": "0999111222"
```
**`contact_phone`** (detail only) is the seller's phone when the ad has `allow_calls: true` **and** `hide_phone: false` **and** the caller is logged in (send the token); otherwise `null`. It's the only place another user's phone ever appears (`user.phone` is never shown to others). Use it for the "Call" button; hide the "Message" button when `allow_chat` is `false`.
**Owner access:** the ad's owner (send the bearer token — this route is public, so the token is optional for everyone else) can open their own ad in **any** status — `pending`, `rejected`, `expired` — to review the description and specs and then edit with `PUT /ads/{id}`. The owner's own visits don't increment `views_count`. The owner also gets `rejection_reason` (the admin's reason when `status` is `rejected`, otherwise `null`).
**Errors:** `404` — either the ad doesn't exist, **or** it isn't `approved`/`sold`, **or** its seller is banned, and the caller isn't its owner (or an admin). Guests and other users can never see a pending or rejected ad, even by direct ID.

---

### `GET /my/ads`
**Auth:** required.
**Does:** The caller's own ads, **any status** (pending/approved/rejected/etc.) — this is how a seller sees "my listing was rejected" or checks review status.
**Input:** none.
**Output — `200`:** paginated `AdResource` collection (20/page), same shape as the public feed items, **plus `rejection_reason`** on every item (the admin's reason for `rejected` ads, `null` otherwise) — show it in "My ads". `rejection_reason` is only ever returned to the ad's owner (and admins); other users never see the key.

---

### `POST /ads`
**Auth:** required. **Content-Type:** `multipart/form-data` (it carries files).
**Does:** Creates a new ad as `status = pending`, awaiting admin review. Validates the dynamic `attributes[]` against the chosen category's `category_attributes` (required-ness, `select`/`multiselect` option membership, `number` type-checking). Resizes/compresses every uploaded image (max 1600×1600, re-encoded JPEG q80) before storing it — see `app/Services/ImageService.php`.
**Input (form fields):**
| Field | Required | Notes |
|---|---|---|
| `category_id` | yes | must exist |
| `governorate_id` | yes | must exist |
| `city_id` | yes | must exist |
| `title` | yes | string, max 150 |
| `description` | yes | string, max 5000 |
| `price` | no | numeric ≥ 0 |
| `currency` | no | 3-letter code, defaults to `USD` |
| `latitude` / `longitude` | no | numeric, valid coordinate range |
| `images[]` | yes | 1–12 image files, each ≤ 5MB (`max:5120` KB) |
| `attributes[<key>]` | conditionally | one field per dynamic spec on the category, e.g. `attributes[condition]=مستعملة&attributes[year]=2020`; required keys depend on the category (see `GET /categories/{id}`) |
| `is_negotiable` | no | boolean (`1`/`0`/`true`/`false`), default `false` |
| `address` | no | string, max 255 — free-text street address shown on the ad |
| `allow_chat` | no | boolean, default `true` — `false` stops **new** conversations (`POST /ads/{id}/conversations` → `422`; an existing conversation still opens) |
| `allow_calls` | no | boolean, default `true` |
| `hide_phone` | no | boolean, default `false` — the phone is shared (as `contact_phone`) only when `allow_calls` is true and `hide_phone` is false |

Every `AdResource` now carries `is_negotiable`, `address`, `allow_chat`, `allow_calls`, `hide_phone`.

**Output — `201`:** a single `AdResource` with `status: "pending"`, including `images` and `attributes` (freshly created).
**Errors:**
- `401` if not authenticated.
- `422` — either standard field validation, **or** `{"errors": {"attributes": ["الحقل \"...\" مطلوب.", "قيمة \"...\" غير صالحة."]}}` for dynamic-attribute problems.

---

### `PUT/PATCH /ads/{id}`
**Auth:** required, **must be the ad's owner**.
**Does:** Partial update (only send the fields you're changing) — `title`, `description`, `price`, `attributes`, `is_negotiable`, `address`, `allow_chat`, `allow_calls`, `hide_phone`. Photos are **not** managed here — see `POST`/`DELETE /ads/{id}/images` below. **An edit resets the ad to `status = pending`** and clears `rejection_reason`/`reviewed_by`/`reviewed_at`, forcing a fresh admin review — **except** when the request only changes `allow_chat`, `allow_calls` and/or `hide_phone` (contact preferences don't change what's published, so the ad stays live).
**Input (JSON or form body, all optional):** `title`, `description`, `price`, `attributes` (object — same dynamic-attribute rules as create, but required-ness isn't re-enforced on a partial edit; an empty value for a key clears that attribute), plus the five option fields above.
**Output — `200`:** the updated `AdResource`.
**Errors:** `403` if the caller isn't the owner; `422` on validation failure.

---

### `DELETE /ads/{id}`
**Auth:** required, **must be the ad's owner**.
**Does:** Soft-deletes the ad (recoverable in the DB, but gone from every endpoint immediately).
**Input:** none.
**Output — `200`:** `{"message": "تم حذف الإعلان"}`.
**Errors:** `403` if not the owner.

---

### `POST /ads/{id}/images`
**Auth:** required, **must be the ad's owner**. **Content-Type:** `multipart/form-data`.
**Does:** Adds one or more photos to an ad that already exists, **appending** to its current gallery rather than replacing it (so adding one more photo doesn't require re-sending the rest). Same resize/compression as ad creation (max 1600×1600, JPEG q80). If the ad had no images at all (shouldn't normally happen, since creation requires ≥1), the first image added becomes the cover; otherwise the existing cover is left alone. Like any other edit, **resets the ad to `status = pending`** for re-review.
**Input (form fields):**
| Field | Required | Notes |
|---|---|---|
| `images[]` | yes | 1 or more image files, each ≤ 5MB. Total images on the ad (existing + new) cannot exceed 12. |

**Output — `200`:** the updated `AdResource`, including the full `images` array.
**Errors:**
- `403` if the caller isn't the owner.
- `422` — bad/undecodable file, or the 12-image cap would be exceeded.

---

### `DELETE /ads/{id}/images/{imageId}`
**Auth:** required, **must be the ad's owner**.
**Does:** Removes one photo from the ad. An ad must always keep **at least one** photo — removing the last one is rejected (delete the whole ad instead if that's the goal). If the removed photo was the cover, the next photo by `sort_order` is automatically promoted to cover. Like any other edit, **resets the ad to `status = pending`** for re-review.
**Input:** none. `{imageId}` is the `id` from an item in the ad's `images` array.
**Output — `200`:** the updated `AdResource`.
**Errors:**
- `403` if the caller isn't the owner.
- `404` if `{imageId}` doesn't belong to this ad.
- `422` `{"message": "يجب أن يحتوي الإعلان على صورة واحدة على الأقل — احذف الإعلان بالكامل إذا أردت إزالته."}` if it's the ad's only remaining photo.

---

## Favorites

### `GET /favorites`
**Auth:** required.
**Does:** The caller's saved/bookmarked ads.
**Output — `200`:** paginated `AdResource` collection — the caller's favorited ads that are still `approved` or `sold` (a favorited ad that went back to `pending` or was `rejected` is left out, since `GET /ads/{id}` would 404 for it).

### `POST /ads/{id}/favorite`
**Auth:** required.
**Does:** Saves the ad to the caller's favorites. Idempotent — calling it twice doesn't create a duplicate.
**Output — `200`:** `{"message": "أُضيف إلى المفضلة"}`.
**Errors:** `404` if the ad isn't `approved` — a pending/rejected ad was never shown to anyone, so it can't be favorited, same rule as `GET /ads/{id}`.

### `DELETE /ads/{id}/favorite`
**Auth:** required.
**Does:** Removes the ad from the caller's favorites (no-op, still `200`, if it wasn't favorited).
**Output — `200`:** `{"message": "أُزيل من المفضلة"}`.

---

## Chat

One conversation exists per `(ad, buyer)` pair — starting it twice for the same ad, as the same buyer, returns the same conversation rather than creating a second one.

### `GET /conversations`
**Auth:** required.
**Does:** All conversations the caller is part of, as either buyer or seller, newest-activity first.
**Output — `200`:** paginated `ConversationResource` collection:
```json
{ "id": 1, "ad": { ...AdResource }, "buyer": { ...UserResource }, "seller": { ...UserResource }, "last_message_at": "2026-09-03T...",
  "last_message": { "id": 41, "body": "Is it still available?", "sender_id": 7, "created_at": "..." },
  "unread_count": 2 }
```
`last_message` is `null` for a conversation with no messages yet. `unread_count` = messages from the other participant with `read_at = null`. `is_blocked` = either side blocked the other: show the thread read-only (no message box). Conversations with people the caller blocked are not listed at all. If either side deleted their account, the conversation is still listed and that side shows as `{"name": "مستخدم محذوف", ...}`.

### `POST /ads/{id}/conversations`
**Auth:** required.
**Does:** Starts (or fetches the existing) conversation with the ad's owner about that ad. The caller becomes the `buyer`.
**Output:** a `ConversationResource`. **`201`** the first time (new conversation), **`200`** on every subsequent call for the same ad+buyer (Laravel auto-201s a POST whose result was freshly created — treat both as success).
**Errors:**
- `404` if the ad isn't `approved` — same visibility rule as `GET /ads/{id}` and favoriting; you can't message about an ad you couldn't have seen.
- `422` `{"message": "لا يمكنك مراسلة نفسك"}` if you try to message yourself about your own ad.
- `422` `{"message": "البائع أوقف المراسلة على هذا الإعلان."}` if the ad has `allow_chat: false` and you don't already have a conversation about it.

### `GET /conversations/{id}/messages`
**Auth:** required, **must be a participant** (buyer or seller on that conversation).
**Does:** The message history. Three modes (query params):
| Params | Order | Paging | Use for |
|---|---|---|---|
| none | oldest first | 50/page | full history |
| `order=desc` | newest first | 50/page — page 1 is the latest 50 | opening a chat and scrolling back |
| `after_id={messageId}` | oldest first | **unpaginated**, max 200, only messages with `id > after_id` | polling every few seconds (send the last id you have; `after_id=0` = everything) |

**Output — `200`:** `MessageResource` items (with `links`/`meta` in the paginated modes, just `{"data": [...]}` for `after_id`):
```json
{ "id": 1, "conversation_id": 1, "sender": { ...UserResource }, "body": "Hello, is this still available?", "read_at": null, "created_at": "..." }
```
Reading does **not** mark messages as read — call `POST /conversations/{id}/read`.
**Errors:** `403` if the caller isn't a participant; `422` on an invalid `order`/`after_id`.

### `POST /conversations/{id}/read`
**Auth:** required, **must be a participant**.
**Does:** Sets `read_at` on every message in this conversation sent by the *other* participant that isn't read yet (the caller's own messages are untouched).
**Output — `200`:** `{"data": {"marked": 3}}` (how many were marked).

### `POST /conversations/{id}/messages`
**Auth:** required, **must be a participant**.
**Does:** Sends a message, bumps the conversation's `last_message_at`, and **notifies the other participant** (see Notifications — `type: "new_message"`).
**Input:** `{"body": "..."}` (required, max 2000 chars).
**Output:** a `MessageResource` (`200`/`201`, same auto-201 note as above).
**Errors:** `403` if not a participant, or `{"message": "لا يمكنك مراسلة هذا المستخدم."}` if either side blocked the other; `422` if `body` missing/too long, or `{"message": "هذا المستخدم حذف حسابه، لا يمكن إرسال رسائل جديدة."}` if the other participant deleted their account.

---

## Ratings

`(rater, rated, ad)` is a unique triple — rating the same person again (for the same `ad_id`, including both `null`) **updates** the existing rating rather than creating a second one, and the target's `rating_average`/`rating_count` are recomputed from scratch every time (see `app/Services/RatingService.php`).

### `GET /users/{id}` (public profile)
**Auth:** none.
**Output — `200`:** `{"data": UserResource}` with `governorate`, `city` and two extra counts — **no `phone`/`email`** (unless the caller is that user):
```json
{ "id": 4, "name": "Seller One", "avatar_url": null, "governorate": {...}, "city": {...},
  "rating_average": 4.5, "rating_count": 2, "is_banned": false, "created_at": "...",
  "active_ads_count": 7, "sold_ads_count": 3, "is_blocked": false }
```
`is_blocked` (only when the caller is logged in and viewing someone else): the caller has blocked this user — show **Unblock** instead of **Block**. Their listings: `GET /ads?user_id={id}`. **Errors:** `404` for banned or deleted accounts.

### `GET /users/{id}/ratings/summary`
**Auth:** none.
**Output — `200`:** `{"data": {"average": 3.75, "count": 4, "stars": {"5": 2, "4": 1, "3": 0, "2": 0, "1": 1}}}` — every star 1–5 is always present. `404` for banned/deleted accounts.

### `GET /users/{id}/ratings`
**Auth:** none — shown on a public seller profile.
**Output — `200`:** paginated `RatingResource` collection:
```json
{ "id": 2, "score": 4, "comment": "good seller", "rater": { ...UserResource }, "created_at": "..." }
```

### `POST /users/{id}/ratings`
**Auth:** required.
**Does:** Rates another user, then immediately recomputes their `rating_average`/`rating_count`, then **notifies them** (`type: "new_rating"`). **No proof of an actual transaction/conversation is required** — a rating can reference any ad the rater could plausibly have seen (home feed or search), which by definition means an approved one.
**Input:** `score` (required, integer 1–5), `comment` (optional, max 1000), `ad_id` (optional — must be an `approved` ad if given; not required to have any connection to the rater/rated beyond existing and being approved).
**Output:** a `RatingResource` (`200`/`201`).
**Errors:**
- `422` `{"message": "لا يمكنك تقييم نفسك"}` if `{id}` is your own user id.
- `422` if `ad_id` is given but the ad isn't `approved`.

---

## Blocking

Required by Apple (App Review guideline 1.2) for apps where users post content and chat. Put **Block** on the seller profile and in the chat screen, next to **Report**, and a **Blocked users** list (with Unblock) in settings.

When A blocks B:
- B's ads leave A's `GET /ads` (feed, search, `?user_id=`) and `GET /ads/{id}/similar` — **send the token on these public routes**, or the filter can't apply;
- chats with B leave A's `GET /conversations`;
- neither can start a chat (`POST /ads/{id}/conversations` → `403`), send a message (`403`) or rate the other (`POST /users/{id}/ratings` → `403`);
- B is not notified. Unblocking restores everything.

### `POST /users/{id}/block`
**Auth:** required. **Output — `200`:** `{"data": {"user_id": 9, "is_blocked": true}}` — calling it again is harmless. **Errors:** `422` blocking yourself; `404` unknown/deleted user.

### `DELETE /users/{id}/block`
**Auth:** required. **Output — `200`:** `{"data": {"user_id": 9, "is_blocked": false}}` — calling it again is harmless.

### `GET /my/blocked-users`
**Auth:** required. **Output — `200`:** paginated (50) `UserResource` collection, newest block first, each with `"is_blocked": true`.

---

## Donation sections (pets, animals, donation requests, free giveaways)

Four sections were added (2026-12): **حيوانات أليفة** (`pets`), **حيوانات** (`animals`), **طلبات تبرع** (`donation-requests`) and **تبرعات مجانية** (`free-giveaway`). Pets and animals are ordinary `sale` sections with their own spec fields. The other two have a special `kind`:

| `kind` | Price | Paid featuring | Hide identity |
|---|---|---|---|
| `sale` | yes (optional) | yes | no |
| `donation_request` | none (`null`) | no (422) | optional (`hide_identity`) |
| `free_giveaway` | none (`null`) | no (422) | no |

- `GET /categories` → each category has `kind`; render the publish form from it (no price fields for donation kinds; a **"إخفاء هويتي"** switch for `donation_request`, sent as `hide_identity: true`).
- Every ad has `kind` and `hide_identity`. Badge instead of price: `donation_request` → "طلب تبرع", `free_giveaway` → "مجاني".
- `GET /ads?kind=donation_request` (or `free_giveaway`, `sale`) filters the feed; donation ads also appear in the normal feed.
- **Anonymous request** (`hide_identity: true`): everyone except the poster and admins gets `user` = `{"id": null, "name": "صاحب الطلب", "avatar_url": null, "rating_average": 0, "rating_count": 0, "is_banned": false, "is_anonymous": true, "created_at": null}` — on the ad, as `seller` in `GET /conversations`, and as `sender` of the requester's messages. `contact_phone` is always `null` (the phone is hidden automatically). The `new_message` notification to the donor has `sender_id: null` and `sender_anonymous: true`. The ad is excluded from `GET /ads?user_id=` and the profile's counts. Don't open a profile (or offer Block) when `user.id` is `null`; **Report** the ad instead.

---

## Notifications

Backed by Laravel's standard database-notifications table (`Notifiable` trait on `User`). Every notification's `data` payload always has at least `type` and a human-readable Arabic `message`; extra fields vary by type (see below).

| `type` | Fired when | Extra `data` fields |
|---|---|---|
| `ad_approved` | Admin approves your ad | `ad_id`, `title` |
| `ad_rejected` | Admin rejects your ad, or removes it after it was live | `ad_id`, `title`, `reason`, `removed` (`true` = it was live and the admin took it down) |
| `new_message` | Someone messages you in a conversation | `conversation_id`, `sender_id`, `sender_name`, `body` |
| `new_rating` | Someone rates you | `rating_id`, `rater_id`, `rater_name`, `score` |

### `GET /notifications/unread-count`
**Auth:** required.
**Output — `200`:** `{"data": {"count": 3}}` — for the bell badge.

### `GET /notifications`
**Auth:** required.
**Does:** The caller's notifications, newest first, read and unread mixed together (check `read_at` per item to distinguish).
**Output — `200`:** paginated (30/page) raw notification rows (not a custom Resource — this is Laravel's default `DatabaseNotification` shape):
```json
{
  "id": "141cc664-62f1-42cc-99c0-0f1a919f1ae6",
  "type": "App\\Notifications\\AdApproved",
  "notifiable_type": "App\\Models\\User", "notifiable_id": 3,
  "data": { "type": "ad_approved", "ad_id": 2, "title": "Test Car Ad", "message": "تمت الموافقة على إعلانك \"Test Car Ad\" وهو الآن منشور." },
  "read_at": null, "created_at": "...", "updated_at": "..."
}
```
Note `id` here is a UUID string, not an integer — pass it as-is to the two endpoints below.

### `POST /notifications/{id}/read`
**Auth:** required.
**Does:** Marks one notification read (`{id}` is the UUID from the list above). Silently succeeds even if the id doesn't exist or belongs to someone else (no-op, not an error — nothing to leak either way).
**Output — `200`:** `{"message": "تم التحديث"}`.

### `POST /notifications/read-all`
**Auth:** required.
**Does:** Marks every one of the caller's unread notifications as read.
**Output — `200`:** `{"message": "تم التحديث"}`.

---

## Banners (sponsored, home-screen carousel)

Separate from `ads` entirely — no owner, no approval workflow, no in-app payment. A business pays the admin directly (e.g. a Sham Cash transfer arranged outside the app, same as cash) for a slot in the home-screen carousel for an agreed window, and the admin creates the banner here. See `docs/HOW_IT_WORKS.md` § Sponsored Banners for the full story.

### `GET /banners`
**Auth:** none.
**Does:** The banners currently inside their `starts_at`/`ends_at` window **and** not paused (`is_active = true`) — exactly what the home-screen carousel should render. Ordered by `sort_order`, then creation order.
**Output — `200`:**
```json
{
  "data": [
    { "id": 1, "title": "Pizza Palace", "image_url": "http://.../storage/banners/xyz.jpg", "link_url": "tel:+963911111111", "starts_at": "...", "ends_at": "...", "sort_order": 0, "is_active": true }
  ]
}
```
(Unpaginated — the full active set every time, like `/categories` and `/ad-packages`.)

### `GET /admin/banners`
**Auth:** admin.
**Does:** Every banner regardless of its window or `is_active` — the admin's own management list, not what the public carousel shows.
**Output — `200`:** paginated (30/page) `BannerResource` collection.

### `POST /admin/banners`
**Auth:** admin. **Content-Type:** `multipart/form-data` (carries the image).
**Does:** Creates a banner. Resized/compressed the same way as ad photos (max 1600×1600, JPEG q80).
**Input (form fields):**
| Field | Required | Notes |
|---|---|---|
| `image` | yes | image file, ≤5MB |
| `title` | no | string, max 150 — admin-facing label, also returned to the client |
| `link_url` | no | must start with `https://`, `http://`, or `tel:` if given — whatever tapping the banner should open |
| `starts_at` / `ends_at` | yes | datetimes; `ends_at` must be ≥ `starts_at` |
| `sort_order` | no | integer, defaults to 0 — lower sorts first |

**Output — `201`:** the new `BannerResource`.
**Errors:** `422` on validation failure (including a rejected `link_url` scheme, e.g. `javascript:...`).

### `PUT/PATCH /admin/banners/{id}`
**Auth:** admin.
**Does:** Partial update of any of `title, link_url, starts_at, ends_at, sort_order, is_active`. Flipping `is_active` to `false` is how an admin pauses a banner early **without** recalculating its dates. Does **not** support replacing the image — delete and recreate the banner instead.
**Output — `200`:** the updated `BannerResource`.

### `DELETE /admin/banners/{id}`
**Does:** Deletes the banner and its stored image file.
**Output — `200`:** `{"message": "تم الحذف"}`.

---

## Payments — featured ads, paid manually through Sham Cash

Flow: the seller picks a package → transfers the price in the Sham Cash app to the account from `GET /payments/shamcash` → uploads the receipt with `POST /ads/{id}/feature-requests` → an admin approves or rejects it in the admin panel → the seller is notified (`feature_approved` / `feature_rejected`). Replaces the old `/ads/{id}/checkout` and `/payments/shamcash/webhook` stubs, which no longer exist.

### `GET /ad-packages`
**Auth:** none.
**Output — `200`:** the active packages, shortest first, plus where to pay:
```json
{ "data": [ { "id": 1, "name_ar": "إبراز 15 يوم", "name_en": "Featured for 15 days", "duration_days": 15, "price": 5.0, "currency": "USD" } ],
  "meta": { "shamcash": { "account_name": "Simsar", "account_number": "0999000111", "instructions": "..." } } }
```

### `GET /payments/shamcash`
**Auth:** none.
**Output — `200`:** `{"data": {"account_name": "...", "account_number": "...", "instructions": "..."}}` — edited by the admin (panel ▸ Settings). Any field can be `null`; if `account_number` is `null`, payments aren't set up yet — show a "not available" message instead of the upload step.

### `POST /ads/{id}/feature-requests`
**Auth:** required, must be the ad's owner. **Content-Type:** `multipart/form-data`.
**Input:**
| Field | Required | Notes |
|---|---|---|
| `ad_package_id` | yes | an active package |
| `receipt` | yes | image of the Sham Cash transfer receipt, max 8 MB (stored privately, resized) |
| `transaction_reference` | no | the Sham Cash transaction number, max 100 |
| `note` | no | message to the admin, max 500 |

**Output — `201`:** a `PaymentResource`:
```json
{ "data": { "id": 7, "status": "pending", "amount": 5.0, "currency": "USD", "transaction_reference": "TX-123", "note": null,
  "rejection_reason": null, "receipt_url": "https://simsar-sy.com/api/payments/7/receipt",
  "package": { "id": 1, "name_ar": "إبراز 15 يوم", "name_en": "Featured for 15 days", "duration_days": 15 },
  "ad": { "id": 12, "title": "...", "is_featured": false, "featured_until": null },
  "reviewed_at": null, "paid_at": null, "created_at": "..." } }
```
**Errors:** `422` — missing/invalid `receipt` or `ad_package_id`; or on `ad`: not your ad, the ad isn't `approved`, or it already has a `pending` request (wait for the admin's decision).

### `GET /my/payments`
**Auth:** required. **Output — `200`:** paginated `PaymentResource` list, newest first. `status`: `pending` (waiting for the admin), `paid` (approved — the ad is featured until `ad.featured_until`), `rejected` (see `rejection_reason`; the seller may send a new request).

### `GET /payments/{id}/receipt`
**Auth:** required — the seller who sent it, or an admin. Returns the image (`image/jpeg`). `404` for anyone else.

### Featured is time-limited
After approval, the ad gets `is_featured: true` and `featured_until` = approval time + the package's days (added to any featured time it still had). Once `featured_until` passes, `is_featured` is `false` again everywhere (feed order, badge) automatically. `featured_until` is `null` whenever `is_featured` is `false`.

---

## App config

### `GET /app-config`
**Auth:** none.
**Output — `200`:**
```json
{ "data": { "privacy_policy_url": "https://simsar-sy.com/privacy", "privacy_policy_url_en": "https://simsar-sy.com/privacy?lang=en",
  "privacy_policy_updated_at": "2026-12-14",
  "terms_url": "https://simsar-sy.com/terms", "terms_url_en": "https://simsar-sy.com/terms?lang=en", "terms_updated_at": "2026-12-14",
  "contact_email": null, "contact_phone": null,
  "shamcash": { "account_name": null, "account_number": null, "instructions": null } } }
```
Open the privacy policy in a WebView or the browser from `privacy_policy_url` (Arabic) or `privacy_policy_url_en`, and the terms of use from `terms_url` / `terms_url_en`. Link both on the sign-up screen ("By creating an account you agree to the Terms of use and the Privacy policy") and in settings. The privacy URL goes into the Google Play / App Store listing; the terms URL is the app's EULA for App Review.

---

## Admin (requires the `admin` role in addition to auth — `403` `{"message": "Admins only."}` otherwise)

### Admin ▸ Categories

#### `GET /admin/categories`
**Does:** Every category (regardless of `is_active`), each with `children` **and** `attributes` loaded — the full management view.
**Output — `200`:** `{"data": [ ...CategoryResource ]}` — **unpaginated**, full set every time.

#### `POST /admin/categories`
**Input:** `parent_id` (optional), `name_ar` (required), `name_en` (optional), `sort_order` (optional). `slug` is auto-generated from `name_en`/`name_ar` + a random suffix.
**Output — `201`:** the new `CategoryResource`.

#### `PUT/PATCH /admin/categories/{id}`
**Input (all optional):** `name_ar`, `name_en`, `is_active`, `sort_order`.
**Output — `200`:** the updated `CategoryResource`.

#### `DELETE /admin/categories/{id}`
**Output — `200`:** `{"message": "تم الحذف"}`.
**Errors:** `409` `{"message": "لا يمكن حذف هذه الفئة لوجود إعلانات مرتبطة بها أو بإحدى فئاتها الفرعية."}` if any ad (directly or via a subcategory) still references this category.

#### `POST /admin/categories/{id}/attributes`
**Does:** Adds one dynamic spec field to the category.
**Input:** `key` (required, e.g. `fuel_type`), `label_ar` (required), `label_en` (optional), `type` (required, one of `text|number|boolean|select|multiselect`), `options` (array, required in practice for `select`/`multiselect`), `is_required` (bool), `is_filterable` (bool — whether it's usable as a `GET /ads` query filter).
**Output — `201`:** the raw `CategoryAttribute` row as JSON (not wrapped in `{"data": ...}` — this one endpoint returns the model directly).

### Admin ▸ Users

#### `GET /admin/users?q=`
**Does:** Search/list users by name or phone (`q` optional — omit for the full paginated list).
**Output — `200`:** paginated `UserResource` collection (30/page).

#### `POST /admin/users/{id}/ban`
**Does:** Sets `is_banned = true` **and immediately revokes every one of the user's existing Sanctum tokens**, so a banned user is logged out everywhere right away, not just blocked from their *next* login. Their ads disappear from every list and page for everyone else (admins still see them); unbanning brings them back unchanged. Admins can't ban other admins (including themselves) — there's no way to un-admin someone through this endpoint.
**Output — `200`:** the updated `UserResource` (`is_banned: true`).
**Errors:** `422` if `{id}` has the `admin` role.

#### `POST /admin/users/{id}/unban`
**Output — `200`:** the updated `UserResource` (`is_banned: false`).

### Admin ▸ Ads

#### `GET /admin/ads?status=`
**Does:** The moderation queue. `status` optional — filters to `pending`/`approved`/`rejected`/etc., or omit for everything.
**Output — `200`:** paginated `AdResource` collection (30/page), each including `user` and `category`.

#### `POST /admin/ads/{id}/approve`
**Does:** Sets `status = approved`, stamps `published_at`/`reviewed_by`/`reviewed_at`, and **notifies the owner** (`type: "ad_approved"`).
**Output — `200`:** the updated `AdResource`.

#### `POST /admin/ads/{id}/reject`
**Does:** Sets `status = rejected`, stores the reason, stamps `reviewed_by`/`reviewed_at`, and **notifies the owner** (`type: "ad_rejected"`).
**Input:** `{"reason": "..."}` (required, max 500).
**Output — `200`:** the updated `AdResource`.
**Errors:** `422` if `reason` is missing.
