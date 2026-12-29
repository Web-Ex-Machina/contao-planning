# Planning v2 — Core Booking Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Contao 5.7 bundle where visitors book a slot with one of several resources, staff confirm/refuse, visitors move/cancel by secure link, emails and reminders go out, pending bookings expire.

**Architecture:** Pure slot engine (`src/Availability`, no Contao/DB) fed by DBAL repositories. `BookingService` owns every status change inside a DB transaction with a row lock on the resource. Front end = two Twig content elements; back office = DCA + operation listeners; emails = Notification Center 2 via one notifier.

**Tech Stack:** PHP 8.3, Contao 5.7, Symfony 7.4, Doctrine DBAL 3/4, terminal42/notification_center ^2, PHPUnit 11, PHPStan, PHP-CS-Fixer (contao/easy-coding-standard), Docker (MySQL 8 for integration tests), GitHub Actions.

**Spec:** `docs/superpowers/specs/2026-12-29-planning-v2-design.md`

**Out of this plan:** Calendar sync and payment (own plans, after this one merges). This plan leaves two seams for them: `BusyBlockProviderInterface` (tagged `wem_planning.busy_provider`) and the `awaiting_payment` status in `BookingStatus` (defined, unused).

## Global Constraints

- `composer.json`: name `webexmachina/contao-planning`, type `contao-bundle`, `php: ^8.3`, `contao/core-bundle: ^5.7`, `terminal42/notification_center: ^2.0`, license `LGPL-3.0-or-later`.
- Namespace `WEM\PlanningBundle\`, PSR-4 from `src/`. Tests `WEM\PlanningBundle\Tests\` from `tests/`.
- Contao resources under `contao/` (`contao/dca`, `contao/languages/{en,fr}`, `contao/templates`, `contao/config`).
- All times stored as Unix timestamps (int). Local logic uses the site time zone (`Config::get('timeZone')`, passed in as `\DateTimeZone`).
- Durations, buffers, slotStep in minutes; minNotice, changeUntil, reminderBefore, expireAfter in hours; maxAhead in days.
- Statuses exactly: `awaiting_payment|pending|confirmed|refused|cancelled|expired`.
- Token: base64url HMAC-SHA256 (kernel.secret, id + random nonce); only nonce + `sha256(token)` stored; lookup by hash, compare with `hash_equals`; nonce cleared ends the link.
- Every front POST carries the Contao request token. Front works with JS off.
- Languages EN + FR for every label and front message.
- No v1 upgrade: no migration, no compat code. All old files deleted.
- Commit message trailer: `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **DST switch days** (29 Mar 2026, 25 Oct 2026, Europe/Paris): slots must follow wall-clock hours, no slot duplicated or missing an hour → Task 2 `testDstSpringForward`, `testDstFallBack`.
2. **Tampered query string** (front step 5 posted with a start not in the computed slots, or past maxAhead, or another planning's resource) → booking rejected, not created → Task 6 `testRejectsSlotNotOffered`, Task 7 `testPostWithForgedStartShowsError`.
3. **Shared resource, planning-specific hours** (Marie: Mon in A, Tue in B) → booking in A on Tuesday impossible, booking in A blocks same time in B → Task 2 `testPlanningScopedHours`, Task 5 `testBusyAcrossPlannings`.
4. **Reused link after cancel / after start** → 404 neutral message → Task 8 `testCancelledTokenIs404`, `testStartedBookingTokenIs404`.
5. **Ranges not multiple of slotStep / closure across midnight** → last partial slot dropped, closure 22:00→08:00 next day removes both mornings correctly → Task 2 `testPartialTailDropped`, `testClosureAcrossMidnight`.

---

### Task 1: Bundle scaffold, tooling, CI

**Files:**
- Delete: `config/`, `dca/`, `library/`, `assets/`, `templates/`, `languages/`
- Create: `composer.json` (rewrite), `src/WemPlanningBundle.php`, `src/ContaoManager/Plugin.php`, `config/services.yaml`, `phpunit.xml.dist`, `ecs.php`, `phpstan.neon`, `.github/workflows/ci.yml`, `compose.test.yaml`, `tools/test.sh`, `README.md` (rewrite), `CHANGELOG.md` (add 2.0.0 Unreleased), `.gitignore` (add `vendor/`, `.phpunit.cache`)
- Test: `tests/ContaoManager/PluginTest.php`

**Interfaces:**
- Produces: `WemPlanningBundle` (extends `AbstractBundle`, `getPath()` = repo root); `config/services.yaml` autowires `src/`, excludes `src/Availability/*` value objects; `_instanceof BusyBlockProviderInterface: tags: [wem_planning.busy_provider]`.
- Produces: `tools/test.sh [phpunit args]` — runs PHPUnit in `php:8.3-cli` + MySQL 8 via `compose.test.yaml`, env `DATABASE_URL=mysql://root:root@mysql:3306/planning_test`.

- [ ] **Step 1:** `git rm -r config dca library assets templates languages`; commit "Remove v1 code".
- [ ] **Step 2: Failing test** `PluginTest::testLoadsAfterContaoCoreAndNotificationCenter`: `getBundles()` returns one `BundleConfig` for `WemPlanningBundle` whose `getLoadAfter()` contains `ContaoCoreBundle::class` and `Terminal42\NotificationCenterBundle\NotificationCenterBundle::class`.
- [ ] **Step 3:** Write composer.json (+ `extra.contao-manager-plugin`), dev deps `phpunit/phpunit ^11`, `contao/test-case ^5.7`, `phpstan/phpstan ^2`, `contao/easy-coding-standard ^6`; scripts `test`, `cs`, `stan`. `composer install`.
- [ ] **Step 4:** Implement Plugin + bundle. Run `vendor/bin/phpunit tests/ContaoManager` → PASS.
- [ ] **Step 5:** CI workflow: matrix PHP 8.3, 8.4; MySQL 8 service; jobs `ecs check`, `phpstan analyse` (level 6), `phpunit`. `compose.test.yaml` + `tools/test.sh`. Run `tools/test.sh` → PluginTest PASS.
- [ ] **Step 6:** README (install, config, cron, link to spec), CHANGELOG. Commit "Scaffold v2 bundle".

### Task 2: Slot engine

**Files:**
- Create: `src/Availability/TimeRange.php`, `BusyBlock.php`, `PlanningRules.php`, `BookingTypeRules.php`, `ResourceSchedule.php`, `Slot.php`, `AvailabilityCalculator.php`, `BusyBlockProviderInterface.php`
- Test: `tests/Availability/AvailabilityCalculatorTest.php`

**Interfaces (all `final readonly`):**
- `TimeRange(\DateTimeImmutable $start, \DateTimeImmutable $end)`; `overlaps(TimeRange): bool`.
- `BusyBlock(TimeRange $range, int $bufferBefore, int $bufferAfter)`.
- `PlanningRules(int $planningId, int $slotStep, int $minNoticeHours, int $maxAheadDays, \DateTimeZone $timeZone)`.
- `BookingTypeRules(int $duration, int $bufferBefore, int $bufferAfter)`.
- `ResourceSchedule(int $resourceId, int $sorting, array $weeklyHours, array $closures, array $busy)` — `$weeklyHours`: `array<int<1,7>, list<array{0:int,1:int}>>` minutes from midnight, **already filtered to this planning** (rows with planning 0 or = planningId); `$closures`: `list<TimeRange>`; `$busy`: `list<BusyBlock>`.
- `Slot(int $resourceId, \DateTimeImmutable $start, \DateTimeImmutable $end)`.
- `AvailabilityCalculator::compute(PlanningRules $rules, BookingTypeRules $type, array $schedules, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeImmutable $now): list<Slot>` — sorted by start then resource sorting.
- `AvailabilityCalculator::isAvailable(..same.., int $resourceId, \DateTimeImmutable $start): bool`.
- `AvailabilityCalculator::firstFreeResource(list<Slot> $slots, \DateTimeImmutable $start): ?int` — lowest sorting.
- `BusyBlockProviderInterface::getBusyBlocks(int $resourceId, TimeRange $window, ?int $ignoreBookingId = null): list<BusyBlock>`.

Conflict rule (spec: gap = max, not sum; buffers may leave opening hours, the booking itself may not):

```
candidate [s, e) conflicts with busy B iff
  s < B.end + max(B.bufferAfter, type.bufferBefore)  &&
  e + max(type.bufferAfter, B.bufferBefore) > B.start
candidate valid iff [s, e) inside one opening range, not overlapping any closure,
  no conflict, s >= now + minNotice, s <= now + maxAhead
candidates: range.start, range.start + step, … while s + duration <= range.end
```

- [ ] **Step 1: Failing tests** (tz Europe/Paris, `now` = 2026-03-02 08:00 Mon unless stated; type 30 min, step 15):
  - `testOpenRangeYieldsSteppedSlots`: hours Mon 09:00–10:00 → starts 09:00, 09:15, 09:30.
  - `testTwoRangesLunchBreak`: 09–12 + 14–18, no slot starts 11:45 or 13:45.
  - `testClosureRemovesSlots`, `testClosureAcrossMidnight` (closure Sun 22:00 → Mon 10:00 ⇒ first Mon slot 10:00).
  - `testBufferGapIsMaxNotSum`: busy 10:00–10:30 bufferAfter 10, type bufferBefore 15 ⇒ first slot after is 10:45 (not 10:55).
  - `testBufferMayFallOutsideHours`: hours 09–10, type bufferBefore 15 ⇒ 09:00 offered.
  - `testPartialTailDropped`: hours 09:00–09:50, step 15, duration 30 ⇒ 09:00, 09:15 only.
  - `testMinNotice` (minNotice 2h ⇒ nothing before 10:00), `testMaxAhead` (maxAhead 7 ⇒ nothing after 2026-03-09 08:00).
  - `testMultiResourceUnionAndFirstFree`: R1 sorting 2, R2 sorting 1, both free 09:00 ⇒ two slots; `firstFreeResource` = R2.
  - `testPlanningScopedHours`: schedule with only Tue hours ⇒ no Mon slot.
  - `testDstSpringForward` (Sun 29 Mar 2026 hours 01:00–04:00, step 60, dur 60 ⇒ local starts 01:00, 03:00; no 02:00), `testDstFallBack` (Sun 25 Oct 2026 hours 01:00–04:00 ⇒ wall-clock 01:00, 02:00, 03:00 once each).
- [ ] **Step 2:** `vendor/bin/phpunit tests/Availability` → FAIL (classes missing).
- [ ] **Step 3:** Implement value objects + calculator. Build day ranges with `setTime()` on local `DateTimeImmutable` per date (handles DST); step with `modify('+N minutes')` on the absolute timeline.
- [ ] **Step 4:** Run → PASS. `vendor/bin/phpstan analyse src/Availability` → no errors.
- [ ] **Step 5:** Commit "Add slot engine".

### Task 3: Tables (DCA), back-office menu, translations

**Files:**
- Create: `contao/dca/tl_wem_planning.php`, `tl_wem_planning_resource.php`, `tl_wem_planning_hours.php`, `tl_wem_planning_closure.php`, `tl_wem_planning_type.php`, `tl_wem_planning_booking.php`; `contao/config/config.php` (BE_MOD `wem_planning` group: `wem_planning_plannings` → tables planning/type/booking, `wem_planning_resources` → resource/hours, `wem_planning_closures` → closure); `contao/languages/{en,fr}/` one `.xlf` per table + `modules.xlf` + `default.xlf`.
- Test: `tests/Dca/DcaSchemaTest.php`

**Interfaces:**
- Produces: field names exactly as spec "Data" section + `tl_wem_planning.paymentHold` deferred (not added here). Booking status options = `BookingStatus::values()` (Task 5 defines enum; this task may hardcode the six strings and Task 5 swaps to the enum).
- `tl_wem_planning_resource.plannings`: `blob` serialized ids, `foreignKey tl_wem_planning.title`, checkbox multiple. `tl_wem_planning_hours.planning`: select with options from the parent resource's plannings + 0 "all".
- `tl_wem_planning_type.resources`: options callback = resources whose `plannings` contain the type's pid.
- Indexes: booking `(resource,start)`, `(status,start)`, unique `tokenHash`.

- [ ] **Step 1: Failing test** `DcaSchemaTest::testEveryTableLoadsWithFieldsAndSql`: for each table, `include` DCA with `$GLOBALS['TL_DCA']=[]`, assert `config.sql.keys.id === 'primary'`, every field has `sql`, and the field list equals the spec list (data provider per table). `testEveryFieldHasEnAndFrLabel`: parse xlf files, every field id present in both.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Write DCA, config, xlf.
- [ ] **Step 4:** Run → PASS. Manual: in a ddev Contao 5.7 test site with the bundle path-repo'd, `vendor/bin/contao-console contao:migrate --dry-run` lists only CREATE TABLE for the six tables; BE menu shows the three entries.
- [ ] **Step 5:** Commit "Add tables and back-office menu".

### Task 4: Repositories and booking busy provider

**Files:**
- Create: `src/Repository/PlanningRepository.php`, `ResourceRepository.php`, `BookingRepository.php`, `src/Availability/BookingBusyBlockProvider.php`, `src/Availability/ScheduleLoader.php`
- Test: `tests/Integration/ScheduleLoaderTest.php`, `tests/Integration/DatabaseTestCase.php` (creates the six tables from DCA `sql` via DBAL schema, truncates per test)

**Interfaces:**
- `PlanningRepository::find(int $id): ?array`, `getRules(int $id, \DateTimeZone $tz): PlanningRules`, `getTypeRules(int $typeId): BookingTypeRules`, `findPublishedTypes(int $planningId): list<array>`.
- `ResourceRepository::findForType(int $planningId, int $typeId): list<array>` (published, in planning, allowed by type); `lockForUpdate(int $resourceId): void` (`SELECT id … FOR UPDATE`).
- `BookingRepository::insert(array $row): int`, `update(int $id, array $row): void`, `find(int $id): ?array`, `findByTokenHash(string $hash): ?array`, `findBlocking(int $resourceId, int $from, int $to, ?int $ignoreId): list<array>` (status in awaiting_payment/pending/confirmed, any planning), `findDueReminders(int $now): list<array>`, `findToExpire(int $now): list<array>`.
- `BookingBusyBlockProvider implements BusyBlockProviderInterface` (buffers from the booking's type).
- `ScheduleLoader::load(int $planningId, int $typeId, list<int> $resourceIds, TimeRange $window, ?int $ignoreBookingId = null): list<ResourceSchedule>` — merges all tagged providers.

- [ ] **Step 1: Failing tests:** `testHoursFilteredByPlanning` (planning 0 rows kept, other planning dropped); `testClosuresPlanningAndResourceScopes` (planning 0 + resource = holiday applies in every planning; planning X + resource 0 applies to all resources of X only); `testBusyAcrossPlannings` (booking in planning A blocks resource in planning B); `testCancelledBookingNotBusy`; `testIgnoreBookingId`.
- [ ] **Step 2:** `tools/test.sh tests/Integration` → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run → PASS. Commit "Add repositories and schedule loader".

### Task 5: Booking service, statuses, tokens

**Files:**
- Create: `src/Booking/BookingStatus.php` (string enum), `BookingToken.php`, `BookingRequest.php`, `BookingService.php`, `Actor.php` (enum `Visitor|Staff|System`), `src/Booking/Exception/SlotTakenException.php`, `TransitionNotAllowedException.php`, `src/Booking/Event/BookingChangedEvent.php`
- Modify: `contao/dca/tl_wem_planning_booking.php` (status options from enum)
- Test: `tests/Booking/BookingStatusTest.php`, `tests/Booking/BookingTokenTest.php`, `tests/Integration/BookingServiceTest.php`

**Interfaces:**
- `BookingStatus::canTransitionTo(self $to): bool`. Allowed: `awaiting_payment→pending|confirmed|expired`, `pending→confirmed|refused|cancelled|expired|pending`(move), `confirmed→cancelled|confirmed|pending`(move). Everything else false. `values(): list<string>`.
- `BookingToken(string $secret)` service (`%kernel.secret%`): `newNonce(): string`, `forBooking(int $id, string $nonce): string` (43-char base64url), `hash(string $token): string` (sha256 hex). See Task 6 for why.
- `BookingRequest(int $planningId, int $typeId, ?int $resourceId /* null = anyone */, \DateTimeImmutable $start, string $firstname, string $lastname, string $email, string $phone, string $message)`.
- `BookingService::book(BookingRequest $r, \DateTimeImmutable $now): array{id:int, token:string}` — transaction; lock candidate resource(s) by id ascending; recompute with `AvailabilityCalculator::isAvailable` (anyone: `firstFreeResource`); else `SlotTakenException`. Status `confirmed` if type autoConfirm else `pending`.
- `move(int $id, \DateTimeImmutable $newStart, Actor $by, \DateTimeImmutable $now, bool $force = false): void` — ignore own booking in busy; autoConfirm type keeps `confirmed`, else → `pending`; resets `reminderSentAt`. Visitor only if `now < start − changeUntil`. `force` only for Staff.
- `confirm(int $id, \DateTimeImmutable $now)` — throws if `now >= start`. `refuse`, `cancel(int $id, Actor $by, \DateTimeImmutable $now)` (Visitor window rule), `expire(int $id)`.
- Every change appends `{at, from, to, actor}` to `history` and dispatches `BookingChangedEvent(int $bookingId, string $event /* booked|confirmed|refused|moved|cancelled|expired */)` after commit.

- [ ] **Step 1: Failing tests:** status matrix (data provider over all 36 pairs); token: `forBooking` 43-char base64url, deterministic for same id+nonce, differs for new nonce, `hash` = sha256 hex; integration: `testBookAutoConfirm`, `testBookManualIsPending`, `testRejectsSlotNotOffered` (start 09:07 ⇒ `SlotTakenException`), `testAnyoneAssignsLowestSorting`, `testConcurrentBookingOneWins` (two DBAL connections, first holds lock, second gets `SlotTakenException` after first commits), `testMoveManualTypeBackToPending`, `testVisitorCannotCancelInsideChangeUntil`, `testConfirmAfterStartFails`, `testHistoryAndEventDispatched`.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** `tools/test.sh` → all PASS. Commit "Add booking service".

### Task 6: Notifications

**Files:**
- Create: `src/Notification/PlanningNotificationType.php` (NC2 `NotificationTypeInterface`, name `wem_planning`), `src/Notification/BookingTokenCollection.php`, `src/EventListener/BookingNotificationListener.php`
- Modify: `contao/dca/tl_wem_planning.php` (notification selects: booked, confirmed, refused, moved, cancelled, expired, reminder — filtered to type `wem_planning`)
- Test: `tests/Notification/BookingNotificationListenerTest.php`

**Interfaces:**
- Tokens exactly: `booking_id, booking_date, booking_start, booking_end, booking_status, booking_firstname, booking_lastname, booking_email, booking_phone, booking_message, type_title, resource_name, resource_email, planning_title, staff_email, manage_url`. Dates/times formatted with Contao `dateFormat`/`timeFormat` in site tz; status label translated.
- `manage_url` = absolute URL of `manageJumpTo` + `?booking={token}`. Mails after `booked` (confirmed, moved, reminder) need the link, so the token must be rebuildable server-side: token = base64url(HMAC-SHA256(`kernel.secret`, "{id}:{tokenNonce}")). Booking stores `tokenNonce` (16 random bytes hex) and `tokenHash` = sha256(token) for lookup. Cancel/refuse/expire clear `tokenNonce` and `tokenHash` (link dead). This replaces Task 5's `BookingToken::generate()` with `BookingToken::forBooking(int $id, string $nonce): string` + `newNonce(): string` — implement Task 5 with these directly.
- `BookingNotificationListener::__invoke(BookingChangedEvent $e): void` — sends the planning's notification id for `$e->event` if set (0 = skip).

- [ ] **Step 1: Failing tests:** `testSendsConfiguredNotificationWithTokens` (mock `NotificationCenter::sendNotification`, assert id + token values incl. manage_url = jumpTo + `?booking=` + `BookingToken::forBooking(id, nonce)`), `testSkipsWhenNotConfigured`, `testCancelledBookingHasEmptyManageUrl`.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit "Add notifications".

### Task 7: Front booking element

**Files:**
- Create: `src/Controller/ContentElement/PlanningBookingController.php` (`#[AsContentElement('planning_booking', category: 'wem_planning')]`), `src/Front/BookingFlow.php` (pure step resolver), `contao/templates/content_element/planning_booking.html.twig`, `contao/templates/component/_planning_week.html.twig`, `public/planning.css`, `contao/dca/tl_content.php` (fields `wem_planning`, `wem_planning_type`)
- Test: `tests/Front/BookingFlowTest.php`, `tests/Controller/PlanningBookingControllerTest.php`

**Interfaces:**
- Query params: `type`, `resource` (`any` or id), `week` (ISO `2026-W10`), `day` (`Y-m-d`), `slot` (`Y-m-d\TH:i`). POST to same URL with `REQUEST_TOKEN`.
- `BookingFlow::resolve(array $query, array $types, array $resources, ?int $fixedType): FlowState` — `FlowState{step: 'type'|'resource'|'day'|'slot'|'form', typeId, resourceId, week, day, slot}`; skips type if fixed or single, resource if single. Unknown ids ⇒ back to that step.
- Controller: GET renders step; POST validates form (required firstname, lastname, email valid, consent), calls `BookingService::book`, on `SlotTakenException` re-renders slot step with message `slot_taken`; success ⇒ 303 redirect to `?done={id}` and shows summary (no personal data in URL beyond id; summary reads nothing sensitive — only type, date, status).

- [ ] **Step 1: Failing tests:** flow: `testSkipsSingleTypeAndResource`, `testUnknownResourceFallsBack`, `testFixedType`; controller (Contao `ContaoTestCase`, mocked services): `testDayStepListsDaysWithSlots`, `testPostWithForgedStartShowsError`, `testPostWithoutConsentShowsError`, `testSuccessRedirects303`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS; manual on ddev site: full booking with JS disabled. **Step 5:** Commit "Add booking element".

### Task 8: Front manage element

**Files:**
- Create: `src/Controller/ContentElement/PlanningManageController.php` (`planning_manage`), `src/EventListener/ManageNotFoundListener.php`, `contao/templates/content_element/planning_manage.html.twig`
- Test: `tests/Controller/PlanningManageControllerTest.php`

**Interfaces:**
- Reads `?booking=` token → `BookingRepository::findByTokenHash(BookingToken::hash())` + `hash_equals`. Valid iff status pending|confirmed and now < start. Invalid ⇒ element renders neutral `link_invalid` message and sets request attribute `_wem_planning_404`; `src/EventListener/ManageNotFoundListener.php` (kernel.response) turns the page response into 404.
- Actions (POST + request token): `action=cancel` (confirm screen first: `?booking=…&confirm=cancel`), `action=move` with `slot`, reusing `_planning_week` component and `BookingFlow` day/slot steps for same type/resource.
- Buttons hidden when `now >= start − changeUntil`.
- Response headers: `X-Robots-Tag: noindex`, `Cache-Control: no-store`.

- [ ] **Step 1: Failing tests:** `testValidTokenShowsSummary`, `testUnknownTokenIs404`, `testCancelledTokenIs404`, `testStartedBookingTokenIs404`, `testCancelFlow`, `testMoveFlow`, `testButtonsHiddenInsideChangeUntil`, `testNoindexHeaders`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit "Add manage element".

### Task 9: Back-office bookings and permissions

**Files:**
- Create: `src/EventListener/DataContainer/BookingOperationsListener.php` (confirm/refuse/cancel buttons + actions), `BookingAvailabilityListener.php` (onsubmit re-check, warn unless `forceSlot` checkbox), `src/Security/PlanningPermissions.php` (constants), `src/Security/Voter/BookingVoter.php`, `PlanningAccessVoter.php`, `contao/dca/tl_user.php`, `contao/dca/tl_user_group.php`
- Modify: booking/planning/resource DCA (list filters, label callback with colored status, `config.onload` filter by grants)
- Test: `tests/Security/BookingVoterTest.php`, `tests/EventListener/BookingOperationsListenerTest.php`

**Interfaces:**
- User/group fields: `wem_planning_plannings` (ids), `wem_planning_planningp` (create/edit/delete), `wem_planning_resources` (ids + special `own`), `wem_planning_bookingp` (view, confirm, refuse, cancel, edit, delete).
- `PlanningPermissions::USER_CAN_ACCESS_PLANNING = 'contao_user.wem_planning_plannings'`, `USER_CAN_ACCESS_RESOURCE`, `USER_CAN_BOOKING_ACTION = 'contao_user.wem_planning_bookingp'`.
- `BookingVoter` supports attribute `wem_planning.booking.{action}` with subject booking row; grants iff admin, or planning granted AND (resource granted OR (`own` and resource.user = user.id)) AND action granted.
- Operations call `BookingService::confirm|refuse|cancel(…, Actor::Staff, now)`; failures shown with `Message::addError`.

- [ ] **Step 1: Failing tests:** voter matrix (admin; planning ok/resource no; `own` match/no match; action not granted); `testConfirmButtonHiddenAfterStart`; `testOperationDeniedWithoutGrantIs403`; `testEditOverlapWarnsUnlessForced`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS; manual: non-admin user with `own` sees only own bookings. **Step 5:** Commit "Add back-office actions and permissions".

### Task 10: Cron (reminders, expiry) and command

**Files:**
- Create: `src/Cron/PlanningCron.php` (`#[AsCronJob('hourly')]`), `src/Command/RunCronCommand.php` (`wem:planning:run-cron`)
- Test: `tests/Integration/PlanningCronTest.php`

**Interfaces:**
- `PlanningCron::run(\DateTimeImmutable $now): array{reminders:int, expired:int}`.
- Reminder: confirmed, `reminderBefore > 0`, `start - reminderBefore*3600 <= now < start`, `reminderSentAt = 0` ⇒ dispatch `reminder`, set `reminderSentAt`.
- Expiry: `pending` and (`expireAfter > 0 && createdAt + expireAfter*3600 <= now` OR `start <= now`) ⇒ `BookingService::expire`. `awaiting_payment` handled by the payment plan.
- Command prints `Reminders: N, expired: M`, exit 0.

- [ ] **Step 1: Failing tests:** `testSendsReminderOnce`, `testBookingMadeInsideWindowGetsReminder`, `testExpiresAfterDelay`, `testExpiresWhenStartPassed`, `testExpireAfterZeroNeverExpiresBeforeStart`, `testCommandOutput`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** `tools/test.sh` all PASS; `ecs check` and `phpstan` clean. **Step 5:** Commit "Add cron and command". Update CHANGELOG.
