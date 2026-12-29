# contao-planning v2 — design

Date: 2026-12-29 · Branch: `claude/evos`
Source: "Specs : dépôts GitHub Contao publics de Web Ex Machina" (28/12/2026), row `planning`.

## Intent

Web ex Machina sells Contao sites. Many clients (salons, practices, coaches)
need online booking. v2 makes `contao-planning` a bundle we can drop into a
Contao 5.7 site and sell: visitors book a slot with one of several people,
staff confirm, visitors move or cancel through a private link, everyone gets
emails.

The v1 code (Contao 3 module) is thrown away. Only the idea stays.
v1 has a real security hole: anyone holding or guessing a token can cancel
another person's booking. v2 must close it.

## Goals (v2.0)

1. Several **resources** (people or rooms) per planning, each with own weekly
   hours and closed days.
2. **Booking types** (e.g. "Haircut 30 min"), each with duration, buffer, and
   the list of resources that can do it.
3. **Slot rules**: weekly hours, closed days (per resource or whole planning),
   minimum notice, max days ahead, slot step.
4. Front-end booking flow: type → resource (or "anyone free") → day → slot →
   contact form → done.
5. **Confirmation**: per booking type, auto-confirm or manual confirm by staff
   in the back office (confirm / refuse buttons).
6. **Move / cancel by personal secure link**, allowed until X hours before.
7. **Emails** via Notification Center 2: booked (client + staff), confirmed,
   refused, moved, cancelled, reminder X hours before.

8. **Calendar sync** per resource (details: see Calendar sync section).
9. **Online payment** through gateway SDKs, Stripe and PayPal first
   (details: see Payment section).

## Non-goals (later)

- Installation schema, Go Live check, MCP integration (other bundles of the
  spec; they will declare against this bundle later).
- Any upgrade from v1: no data migration, no compat layer, no 1.x branch.
  Old sites pin the 0.1.x tags.
- Recurring bookings, group bookings (several people in one slot), waiting list.

## Anti-goals

- Two visitors get the same slot.
- Anyone but the booker (or staff) can view, move or cancel a booking.
- A link keeps working after the booking has started or was cancelled.
- Staff must edit code or templates to set up a planning.

## Constraints

- Contao 5.7, Symfony 7.4, PHP 8.3. Bundle type `contao-bundle`.
- `terminal42/notification_center` ^2 for all emails.
- Twig templates for front end.
- Must work without JavaScript (plain forms); JS may only enhance.
- Contao request token (CSRF) on every POST.
- Languages: EN + FR.

## Approaches considered

| | How free slots are known | Trade-off |
|---|---|---|
| **A. Compute live (picked)** | Store rules only. On request, build slots = hours − closures − bookings. | Rules change once, everything follows. No big table. Sync plugs in as more busy blocks. Needs solid tests. |
| B. Pre-generate slot rows | Cron writes one row per slot, weeks ahead. | Simple reads and locks, but hour changes need rebuilds; table grows; v1 did roughly this. |
| C. Live + per-day cache | A plus cache. | Faster on big sites, but cache invalidation bugs. Not needed at V1 size. |

User picked **A** (2026-12-29).

## Decided by user

- Many people can receive bookings (multi-resource).
- Slot engine: compute live (A).
- Sensitive behaviour from spec: confirmation, secure personal link, reminders.
- A resource can serve one or several plannings; admin chooses (configurable).
  A shared resource can never be double-booked across plannings.
- Back-office visibility is configurable per user/group: each account sees and
  acts only on what it is granted.
- Pending bookings auto-expire after a configurable delay (0 = never).
  No confirm after the booking's start.

## Design

### Package

- `webexmachina/contao-planning` 2.0, namespace `WEM\PlanningBundle`,
  `src/`, PSR-4, Contao Manager Plugin.
- Old files (`config/`, `dca/`, `library/`, `assets/`, `templates/`,
  `languages/`) removed from the branch.
- Dev: PHPUnit, PHPStan, PHP-CS-Fixer (Contao coding standard), GitHub Actions CI.

### Data (all times stored as Unix timestamps; local logic in the site time zone)

`tl_wem_planning` — one agenda (e.g. "Salon Lyon").
title, alias, slotStep (min, default 15), minNotice (hours), maxAhead (days),
changeUntil (hours before start that move/cancel is allowed; 0 = never),
reminderBefore (hours; 0 = off), expireAfter (hours a booking may stay
`pending`; 0 = never), manageJumpTo (page with the manage element),
staffEmail, notification ids (booked, confirmed, refused, moved, cancelled,
expired, reminder), published.

`tl_wem_planning_resource` (top-level, not a child of a planning) — a person
or room. name, email (optional; gets staff mails), description, image,
plannings (multi-select: one or several), user (optional linked back-office
user), sorting, published.

`tl_wem_planning_hours` (pid → resource) — weekly opening ranges.
planning (0 = all plannings of the resource), weekday (1–7, ISO), startTime,
endTime (minutes from midnight). Several rows per day allowed (lunch break =
two ranges). Lets Marie work Monday in salon A, Tuesday in salon B.

`tl_wem_planning_closure` (top-level) — closed periods.
planning (0 = all), resource (0 = all resources of the planning), start, end,
label. A resource holiday is planning 0 + that resource.

`tl_wem_planning_type` (pid → planning) — what can be booked.
title, alias, description, duration (min), bufferBefore, bufferAfter (min),
resources (multi-select of the planning's resources), autoConfirm,
payment fields (see Payment), sorting, published.

`tl_wem_planning_booking` (pid → planning).
type, resource, start, end, status (`awaiting_payment|pending|confirmed|refused|cancelled|expired`),
firstname, lastname, email, phone, message, tokenHash, createdAt,
reminderSentAt, history (serialized log of status changes).

### Slot engine

`AvailabilityCalculator` — pure service, no Contao globals, fully unit tested.
Input: planning rules, booking type, one or more resources, date range, now.
For each resource and day:
1. Take hour ranges for that weekday.
2. Remove closures (planning-wide and resource).
3. Remove busy blocks: existing `awaiting_payment` (while held), `pending` and `confirmed` bookings of that
   resource **in every planning**, each widened by its type's buffers.
4. Walk the ranges in `slotStep` steps; keep starts where
   `[start − bufferBefore, start + duration + bufferAfter]` fits.
5. Drop slots earlier than now + minNotice or later than now + maxAhead.

"Anyone free": union of slots; on booking the first free resource (by sorting)
is assigned.

Busy blocks come from a `BusyBlockProviderInterface` (tagged services). V1 ships
one provider (bookings). Calendar sync later adds another.

DST: compute in `DateTimeImmutable` with the site time zone, convert to
timestamps at the end. Tests cover the March and October switch days.

### Double-booking guard

`BookingService::book()` runs in a DB transaction:
`SELECT … FROM tl_wem_planning_resource WHERE id = ? FOR UPDATE`, re-check the
slot with the calculator, insert, commit. Lost race → user sees "slot just
taken, pick another".

### Secure personal link

- Token = base64url(HMAC-SHA256(kernel.secret, "{id}:{nonce}")), nonce =
  16 random bytes per booking. Store nonce + `sha256(token)` in `tokenHash`.
  Server can rebuild the link for later mails (confirmed, moved, reminder).
  Cancel/refuse/expire clear both.
- Link: `{manageJumpTo}?booking={token}`.
- Lookup by hash, compare with `hash_equals`.
- Link works only while status is `pending|confirmed` and now < start.
  Move/cancel buttons show only while now < start − changeUntil.
- Moving keeps the same token. Cancelling ends it.
- Manage page sends `X-Robots-Tag: noindex` and no-cache headers.

### Front end (Twig content elements)

`planning_booking` (element setting: planning, optional fixed type).
Steps, each a GET or POST to the same page, state in query string (no session
needed):
1. Pick type (skipped if fixed or only one).
2. Pick resource or "anyone" (skipped if only one).
3. Pick day: week view, days with slots are links; prev/next week.
4. Pick slot.
5. Contact form (firstname, lastname, email, phone, message, consent checkbox),
   Contao request token.
6. Done page: summary, status, note that an email is coming.

`planning_manage`: reads `booking` token, shows summary + "move" (reuses steps
3–4 for same type/resource) + "cancel" (confirm screen). Wrong/expired token →
neutral "link not valid" message, HTTP 404.

Templates overridable, BEM classes, no CSS framework imposed; small default CSS.

### Back office

Menu "Planning": Plannings (→ types, bookings), Resources (→ hours),
Closures.
Bookings list: filter by status/resource/date, sorted by start, colored status.
Row operations: confirm, refuse, cancel (each sends its notification).
Confirm is refused once the booking has started.
Editing a booking's start/resource in BE re-checks availability (warns, staff
may force).

### Calendar sync (two-way, user decided)

Per resource, one or more connected calendars.
- **Read:** busy events from the staff calendar become busy blocks
  (a second `BusyBlockProviderInterface`). Synced into
  `tl_wem_planning_busy` (resource, connection, start, end, externalId,
  updatedAt) so slot pages never call a remote API live.
- **Write:** each `pending`/`confirmed` booking is pushed as an event in the
  chosen calendar; move updates it, cancel/refuse/expire deletes it.
  Mapping kept on the booking (`externalEventId`, `connection`).
- Providers (builder's call, user did not object): Google Calendar and
  Microsoft 365 (Graph) by OAuth 2; ICS URL as read-only fallback for the rest
  (Apple, others). Provider = tagged `CalendarProviderInterface`.
- `tl_wem_planning_calendar` (pid → resource): provider, label, calendarId,
  read (bool), write (bool), encrypted refresh token, lastSyncAt, lastError.
  Tokens encrypted with a key from the environment (`WEM_PLANNING_SECRET`).
- Staff connect their own account from the back office (OAuth redirect);
  admin can connect for them. OAuth client id/secret per site in
  `config/config.yaml` / env, not in DB.
- Sync: incremental pull every 5 min via Contao cron + console command;
  push right after each booking change (Symfony Messenger, sync transport by
  default so it works without a worker).
- Before booking, re-check against fresh busy data for that resource (one
  pull if lastSyncAt is older than 5 min). Remote failure never blocks a
  booking; it is logged and shown in the back office.

### Payment

Per booking type: `paymentMode` (none / optional / required), `price`,
`depositType` (full / fixed / percent), `depositValue`, `gateways`
(which enabled gateways are offered).

Flow: after the contact form, booking is created with status
`awaiting_payment` and the slot is held for `paymentHold` minutes (planning
setting, default 15). Visitor is redirected to the gateway. Paid → normal
flow (`pending` or `confirmed` per autoConfirm). Not paid in time → cron sets
`expired`, slot freed. Payment state is driven by the gateway **webhook**,
verified by signature; the return URL only displays status (no trust in the
browser — the spec's Paytweak/Sherlock bug).

`tl_wem_planning_payment` (pid → booking): gateway, externalId, amount,
currency, status (`pending|paid|failed|refunded|partially_refunded`), raw
payload (last webhook), createdAt, updatedAt. Several rows allowed
(payment + refunds).

Gateways: `PaymentGatewayInterface` (tagged services): createCheckout,
handleWebhook, refund(amount), capabilities (supportsRefund,
supportsPartialRefund). V1 ships Stripe (stripe/stripe-php, Checkout
Session) and PayPal (paypal server SDK, Orders v2). Keys and webhook secrets in
env; test/live per environment. Later gateways (bank contracts like LCL
Sherlock, Paytweak) plug in the same way.

**Refund policy is configurable** (user decided), because it depends on each
gateway's bank contract. Per planning, overridable per booking type:
- `refundOnCancel`: none / manual (staff decide) / automatic full /
  automatic percent (`refundPercent`).
- `refundUntil`: hours before start (after that, falls back to
  `refundLateMode`: none / manual).
- `refundOnRefuse`: none / manual / automatic full.
Automatic modes run only if the gateway reports the matching capability;
otherwise they degrade to manual and the back office shows "refund to do".
Staff can always refund by hand (any amount up to paid) from the booking.
Notification events add: payment received, payment failed, refunded.

### Permissions (back office)

Standard Contao pattern (like news archives), fields on `tl_user` and
`tl_user_group`:
- `wem_planning_plannings`: plannings the account can see.
- `wem_planning_planningp`: create / edit / delete plannings.
- `wem_planning_resources`: resources the account can see ("own" = only the
  resources linked to this user).
- `wem_planning_bookingp`: allowed booking actions (view, confirm, refuse,
  cancel, edit, delete).
Admins see all. Bookings list and every action check both planning and
resource grants. An account without a grant gets 403 on direct URLs.

### Notifications

Notification Center 2 type `wem_planning`. Tokens: booking_* (id, start date,
start time, end time, status, firstname, lastname, email, phone, message),
type_title, resource_name, resource_email, planning_title, staff_email,
manage_url. Planning picks one notification per event.

### Reminders

Contao cron (`#[AsCronJob('hourly')]`): bookings `confirmed`, start within
reminderBefore, `reminderSentAt` empty → send, set `reminderSentAt`.
Same cron expires bookings `pending` longer than expireAfter, or whose start
has passed: status → `expired`, slot freed, "expired" notification to client
and staff.
Also a console command `wem:planning:run-cron` (reminders + expiry) for
servers using a real crontab.

### Tests

- Unit: `AvailabilityCalculator` (hours, closures, buffers, step, notice,
  ahead, multi-resource union, DST), token service, status transitions.
- Integration (SQLite or MySQL in CI, Doctrine DBAL): `BookingService` race
  guard, reminder selection.
- CI: PHP 8.3 + 8.4, cs-fixer, phpstan, phpunit.

## Builder's calls (not discussed with user)

- Table and field names above.
- HMAC token with stored nonce (revocable, rebuildable for later mails;
  rotating kernel.secret kills open links).
- State in query string rather than session.
- 404 for invalid manage links.
- Consent checkbox on contact form (GDPR); retention left to form-data-manager
  / Go Live later.
- Console command for reminders in addition to Contao cron.
- Buffers: gap between two bookings = max(A.bufferAfter, B.bufferBefore),
  not the sum. Buffers may fall outside opening hours; the booking itself
  (start → end) must fit inside them.
- Move: if the type is autoConfirm, booking stays `confirmed`. Otherwise it
  goes back to `pending` and staff get a new request; the old slot is freed
  at once. "moved" notification replaces "confirmed" for that event.
- v2 reaches `main` by PR, tagged 2.0.0.
