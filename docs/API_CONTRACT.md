# API Contract — Aveno Marketplace

Base URL (local dev): `http://localhost:8000/api`
Auth: Laravel Sanctum bearer token. Register or log in once, store the `token`, then send `Authorization: Bearer <token>` on every authenticated call. There are no cookies/CSRF to deal with from Flutter.

All responses are JSON. List endpoints are paginated (Laravel's default shape: `data`, `links`, `meta`). Errors follow Laravel's default validation shape: `{"message": "...", "errors": {"field": ["..."]}}` with HTTP 422, or `{"message": "..."}` with 401/403/404.

**Rate limits:** every `/api` route allows 120 requests/minute per user (or per IP when logged out). Login, register and the password-reset endpoints allow 5 attempts/minute per phone-or-email + IP and 20/minute per IP. Over the limit → `429` with a `Retry-After` header.

**Phone numbers:** Syrian mobiles only, stored as `09XXXXXXXX`. Any common spelling is accepted and normalised on register, login and reset (`+963 999 111 222`, `00963999111222`, `963…`, `999111222`, dashes/spaces, Arabic-Indic digits) — so the same number can never become two accounts. Anything else → `422` on `phone`.

**Contact details are private:** a `UserResource`'s `phone` and `email` keys are only present for the account owner (and admins). Everywhere else — an ad's seller, a rater, the other side of a chat, a public profile — the keys are absent.

This file is the contract between the Laravel backend and the Flutter app. **A route, field, or status code doesn't change without this file changing in the same commit** — that's the rule that keeps two people building against each other without breaking each other daily.

## Auth

| Method | Path | Auth | Body | Notes |
|---|---|---|---|---|
| POST | `/auth/register` | – | `name, phone, password, email?, governorate_id?, city_id?` | 201, returns `{user, token}` |
| POST | `/auth/login` | – | `phone, password` | 200, returns `{user, token}`; 422 on bad credentials, 403 if banned |
| POST | `/auth/logout` | ✓ | – | revokes the current token |
| GET | `/auth/me` | ✓ | – | current user profile, with `governorate` and `city` |
| PUT/PATCH | `/auth/me` | ✓ | JSON, any of: `name, email, governorate_id, city_id, remove_avatar` | partial update; returns the user with `governorate`/`city` |
| POST | `/auth/me` | ✓ | multipart, same fields + `avatar` (image, max 5 MB) | use POST for the avatar upload — PHP can't read multipart on PUT |
| POST | `/auth/change-password` | ✓ | `current_password, password` (min 8, must differ) | keeps the current token, revokes all others; 422 on wrong `current_password` |
| DELETE | `/auth/me` | ✓ | `password` | deletes the account (ads, favorites, ratings, tokens); chats stay for the other side with the sender shown as "مستخدم محذوف"; phone/email freed. 422 on wrong password |
| POST | `/auth/forgot-password` | – | `phone` **or** `email` | emails a 6-digit code (valid 30 min) to the account's email. Always the same `200` message, whether or not the account exists or has an email |
| POST | `/auth/reset-password` | – | `phone` or `email`, `code` (6 digits), `password` (min 8) | sets the password and revokes **all** tokens — log in again. 422 on `code` if wrong/expired/used |

## Categories

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/categories` | – | top-level categories + `children`, for the home screen |
| GET | `/categories/{id}` | – | one category + `attributes` (the dynamic spec fields to render for "post an ad") |

Every category has `kind`: `sale` (normal), `donation_request` (people asking for help) or `free_giveaway` (things given away free). A subcategory always has its parent's kind. On the publish form: **no price / currency / negotiable** for the two donation kinds, and a **"hide my identity"** switch (`hide_identity`) only for `donation_request`.

## Locations

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/governorates` | – | active governorates with their `cities`, ordered by id — unpaginated. For location pickers and the `governorate_id` / `city_id` filters on `GET /ads` |

## Ads

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/ads` | – | public feed, `status=approved` only. Query params: `category_id, governorate_id, city_id, user_id, kind (sale\|donation_request\|free_giveaway), min_price, max_price, q, sort` (`newest`\|`price_asc`\|`price_desc`\|`popular`\|`nearest`; `nearest` additionally requires `lat`, `lng`) + one param per filterable `category_attribute.key` (e.g. `?fuel_type=بنزين`) |
| GET | `/ads/{id}` | – | full detail (the only endpoint that includes `description`, `attributes` and `user`), increments `views_count` (not for the owner); visible to everyone for `approved` and `sold`, and **to its owner in any status** (send the token) so a pending/rejected ad can be reviewed and edited; 404 for anyone else |
| GET | `/ads/{id}/similar` | – | same-category ads, price within ±30% when the ad has one — unpaginated, max 10 |
| GET | `/my/ads` | ✓ | the caller's own ads, any status |
| GET | `/my/ads/stats` | ✓ | aggregate counts across the caller's ads: by status, total views, favorites, conversations |
| POST | `/ads` | ✓ | multipart: `category_id, governorate_id, city_id, title, description, price?, currency?, latitude?, longitude?, images[] (1-12), attributes[<key>]=<value>, is_negotiable?, address?, allow_chat? (default true), allow_calls? (default true), hide_phone? (default false), hide_identity? (default false; donation_request only)`. Created as `status=pending`. In a donation section `price` is ignored (saved as null) |
| PUT/PATCH | `/ads/{id}` | ✓ (owner) | partial update; edits re-queue the ad for review — except when only `allow_chat`/`allow_calls`/`hide_phone`/`hide_identity` change |
| DELETE | `/ads/{id}` | ✓ (owner) | soft delete |
| POST | `/ads/{id}/images` | ✓ (owner) | multipart: `images[]` — appends photos, up to 12 total; re-queues for review |
| DELETE | `/ads/{id}/images/{imageId}` | ✓ (owner) | can't remove the ad's last photo |
| POST | `/ads/{id}/mark-sold` | ✓ (owner) | `approved` → `sold`; drops out of the public feed but stays viewable |
| POST | `/ads/{id}/relist` | ✓ (owner) | `sold`/`expired` → `pending`, re-queues for review |
| POST | `/ads/{id}/report` | ✓ | body: `{reason: spam\|inappropriate\|scam\|other, details?}` |

For the ad's owner (and admins) every ad also has `rejection_reason` — the admin's text when `status` is `rejected`, else `null`; the key is absent for everyone else. Every ad also has `is_negotiable, address, allow_chat, allow_calls, hide_phone`. `GET /ads/{id}` adds `contact_phone`: the seller's phone when `allow_calls && !hide_phone` and the caller is logged in, else `null`. With `allow_chat: false`, `POST /ads/{id}/conversations` → 422 (unless a conversation already exists).

**Donation sections.** Every ad has `kind` (copied from its category) and `hide_identity`. For `donation_request` / `free_giveaway` ads `price` is always `null` — show a **"طلب تبرع"** / **"مجاني"** badge instead of a price, and hide the ⭐ Feature button (`POST /ads/{id}/feature-requests` → 422). A `sold` donation ad means "done" — label the mark-sold action accordingly.

**Anonymous donation requests** (`hide_identity: true`): to everyone except the poster and admins, the ad's `user` is a stand-in — `{"id": null, "name": "صاحب الطلب", "avatar_url": null, "rating_average": 0, "rating_count": 0, "is_anonymous": true, …}` — so don't link to a profile when `user.id` is `null`. Its phone is always hidden (`hide_phone` is forced on; contact is by chat). The same stand-in replaces the requester in `GET /conversations` (`seller`) and in `GET /conversations/{id}/messages` (`sender` of their messages), and the donor's `new_message` notification has `sender_id: null`, `sender_anonymous: true`. These ads are left out of `GET /ads?user_id=` and the profile counts. The donor can't block the anonymous requester (no id) — **Report** the ad instead.

Every ad returned anywhere has `is_favorited` (for the caller — send the token on public routes too; `false` for guests). Every list (`/ads`, `/ads/{id}/similar`, `/favorites`, `/my/ads`) includes `user` (seller: `id, name, avatar_url, rating_*` — no phone/email), `category`, `governorate`, `city`, `images`.

## Users (public profiles)

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/users/{id}` | – | name, avatar, governorate, city, rating, `created_at` (member since), `active_ads_count`, `sold_ads_count`, and — when the caller is logged in and it's someone else — `is_blocked` (the caller blocked them). 404 if banned/deleted. Their ads: `GET /ads?user_id={id}` |
| GET | `/users/{id}/ratings/summary` | – | `{average, count, stars: {"5": n, …, "1": n}}` |

## Favorites

| Method | Path | Auth |
|---|---|---|
| GET | `/favorites` | ✓ | — only ads that are still `approved` or `sold` |
| POST | `/ads/{id}/favorite` | ✓ |
| DELETE | `/ads/{id}/favorite` | ✓ |

## Chat

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/conversations` | ✓ | caller's conversations, as buyer or seller, most recent first; each has `last_message {id, body, sender_id, created_at}` (or `null`), `unread_count` (messages from the other side not yet read) and `is_blocked` (either side blocked the other → show the thread read-only). Chats with people the caller blocked are left out |
| POST | `/ads/{id}/conversations` | ✓ | start (or fetch existing) conversation about this ad |
| GET | `/conversations/{id}/messages` | ✓ (participant) | default: paginated (50), oldest first. `?order=desc`: paginated, newest first (page 1 = latest). `?after_id={messageId}`: only newer messages, oldest first, **unpaginated** (max 200) — use for polling |
| POST | `/conversations/{id}/messages` | ✓ (participant) | body: `{body}`. 422 if the other person deleted their account; 403 if either side blocked the other |
| POST | `/conversations/{id}/read` | ✓ (participant) | marks the other person's messages read → `{"data": {"marked": n}}`. Reading messages does **not** mark them read by itself |

MVP is polling — while a chat screen is open, call `/messages?after_id=<last id you have>` every few seconds. A push/broadcast upgrade later doesn't change these routes.

## Ratings

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/users/{id}/ratings` | – | public, shown on a seller's profile |
| POST | `/users/{id}/ratings` | ✓ | body: `{ad_id?, score (1-5), comment?}`; one rating per (rater, rated, ad) |
| POST | `/users/{id}/report` | ✓ | body: `{reason: spam\|inappropriate\|scam\|other, details?}` |

Rating someone you blocked, or who blocked you → 403.

## Blocking (required by Apple for user-generated content)

| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/users/{id}/block` | ✓ | → `{"data": {"user_id", "is_blocked": true}}`; repeating it is fine. 422 for yourself |
| DELETE | `/users/{id}/block` | ✓ | → `{"data": {"user_id", "is_blocked": false}}`; repeating it is fine |
| GET | `/my/blocked-users` | ✓ | the people the caller blocked, newest first (paginated, 50) — for a "Blocked users" screen with an Unblock button |

When A blocks B: B's ads disappear from A's `/ads` (feed and search) and `/ads/{id}/similar` — **send the token on these public routes**; chats with B leave A's `/conversations`; neither can start a chat (`POST /ads/{id}/conversations` → 403), send a message (403) or rate the other (403). B is not notified. Put **Block** on the seller profile and in the chat screen (next to **Report**).

## Notifications

| Method | Path | Auth |
|---|---|---|
| GET | `/notifications` | ✓ |
| GET | `/notifications/unread-count` | ✓ — `{"data": {"count": n}}` |
| POST | `/notifications/{id}/read` | ✓ |
| POST | `/notifications/read-all` | ✓ |

## Push notification device registration

Code-complete but inactive without `FIREBASE_CREDENTIALS_JSON` — see `App\Services\PushNotificationService`.

| Method | Path | Auth | Body |
|---|---|---|---|
| POST | `/device-tokens` | ✓ | `{token, platform?: android\|ios\|web}` — upserts by token |
| DELETE | `/device-tokens` | ✓ | `{token}` — call on logout |

## Banners (sponsored, home-screen carousel)

Separate from `ads` — a business pays the admin directly (outside this app) for a spot in the home-screen carousel; no in-app payment flow.

| Method | Path | Auth | Body | Notes |
|---|---|---|---|---|
| GET | `/banners` | – | – | only banners currently inside their window and not paused, ordered by `sort_order` |
| GET | `/admin/banners` | admin | – | every banner, any status (management view) |
| POST | `/admin/banners` | admin | multipart: `image, title?, link_url?, starts_at, ends_at, sort_order?` | `link_url` must be `https://...` or `tel:...` if given |
| PUT/PATCH | `/admin/banners/{id}` | admin | any of: `title, link_url, starts_at, ends_at, sort_order, is_active` | no image replacement — delete + recreate instead |
| DELETE | `/admin/banners/{id}` | admin | – | also deletes the image file |

## Payments — featured ads, paid manually through Sham Cash

The seller transfers the package price **inside the Sham Cash app** to the account shown, then uploads a screenshot of the receipt. An admin checks it and approves (the ad is featured for the package's days) or rejects it (with a reason). The seller gets a notification either way (`type: feature_approved` / `feature_rejected`, with `ad_id`).

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/ad-packages` | – | active packages (`id, name_ar, name_en, duration_days, price, currency`) + `meta.shamcash` (where to pay) |
| GET | `/payments/shamcash` | – | `{account_name, account_number, instructions}` — set by the admin; `account_number` may be `null` if not configured yet (then disable the "pay" step) |
| POST | `/ads/{id}/feature-requests` | ✓ (owner) | multipart: `ad_package_id`, `receipt` (image, max 8 MB), `transaction_reference?`, `note?` → **201** `PaymentResource` with `status: pending`. 422 if the ad isn't the caller's, isn't `approved`, is in a donation section, or already has a pending request |
| GET | `/my/payments` | ✓ | the caller's requests, newest first (paginated): `status` = `pending` \| `paid` \| `rejected`, `rejection_reason`, `package`, `ad {id, title, is_featured, featured_until}`, `receipt_url` |
| GET | `/payments/{id}/receipt` | ✓ (that seller, or admin) | the receipt image itself (send the token); 404 for anyone else — receipts are never public |

**Featured is time-limited.** `is_featured` is `true` only while the paid time runs (`featured_until` in the future); afterwards the ad is ordinary again everywhere — no action needed. A new package on an already-featured ad is added to the remaining time.

## App config

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/app-config` | – | `{privacy_policy_url, privacy_policy_url_en, privacy_policy_updated_at, terms_url, terms_url_en, terms_updated_at, contact_email, contact_phone, shamcash}` — show the privacy policy and the terms of use from these URLs (link both on sign-up and in settings) |

## Admin (requires the `admin` role, in addition to auth)

| Method | Path | Notes |
|---|---|---|
| GET/POST/PUT/DELETE | `/admin/categories[/{id}]` | category CRUD; `kind` (`sale`\|`donation_request`\|`free_giveaway`) on create/update |
| POST | `/admin/categories/{id}/attributes` | add a dynamic spec field to a category |
| GET | `/admin/users?q=` | search/list users |
| POST | `/admin/users/{id}/ban` \| `/unban` | – |
| GET | `/admin/ads?status=pending` | review queue |
| POST | `/admin/ads/{id}/approve` | – |
| POST | `/admin/ads/{id}/reject` | body: `{reason}` |
| GET | `/admin/reports?status=pending` | review queue (reason, reporter, and the reported ad/user) |
| POST | `/admin/reports/{id}/resolve` \| `/dismiss` | triage marker only — doesn't itself ban/unlist anything |

**Admin panel:** everything above also has a server-rendered UI at `/admin-panel` (session-login, not Sanctum) — same rules, same backend, just a second client. See `HOW_IT_WORKS.md` § The Admin Side.

## Current implementation status

Fully implemented: `Auth`, `Categories` (read), `Ads` (create/read/update/destroy, incl. image upload + resize and dynamic attributes, similar-ads, mark-sold/relist), ad photo management (`POST`/`DELETE /ads/{id}/images[/{imageId}]`), seller stats (`/my/ads/stats`), `Favorites`, `Chat`, `Ratings`, `Reporting`, `Notifications` (read), `Banners`, `Admin ▸ Categories/Users/Ads/Banners/Reports`, the `/admin-panel` web UI.

Code-complete but needs an external account to actually activate (silently no-ops without it — see `HOW_IT_WORKS.md` § Known gaps): push notifications (`FIREBASE_CREDENTIALS_JSON`), S3/R2 image storage (`FILESYSTEM_DISK=s3` + `AWS_*`), Sentry error tracking (`SENTRY_LARAVEL_DSN`).

Featured-ad payments are manual (receipt upload + admin approval) — there is no Sham Cash API integration and no `501` stub any more.

See [`HOW_IT_WORKS.md`](HOW_IT_WORKS.md) for how all of the above fit together screen-by-screen.
