# Showroom Visit Emails Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Email clients at each step of their showroom visit, and remind them at midnight on the day and an hour before, never twice.

**Architecture:** One queued mail notification (`ScheduleUpdatedNotification`), keyed by a small enum (`ScheduleEmail`). It is sent from `ScheduleNotificationService` right where the client's bell line is sent, so the bell's "is the client told?" rules apply unchanged. The reminders come from one new command, `schedules:remind-clients {window}`. It follows `RemindSchedulesCommand`'s lock-then-stamp loop, and each stamp holds the `arrival_at` its reminder was sent for.

**Tech Stack:** Laravel 12, Pest, PostgreSQL (`timestampTz`).

**Spec:** `docs/superpowers/specs/2026-12-08-schedule-emails-design.md`

## Global Constraints

- Showroom visits only: `schedule.kind === ScheduleKind::ShowroomVisit`. Never inquiry visits (`isInquiryVisit()`), installations or deliveries.
- Email only a client account with `email_verified_at !== null`. Ignore marketing-email consent. Walk-ins (`client_id === null`) are never emailed.
- Dates in the email use the same format and timezone as the bell: `->setTimezone(config('schedule.timezone'))->format('M j, Y \a\t g:i A')`.
- Reminders go only to `status === ScheduleStatus::Confirmed`, arriving after now.
- `day` runs at `00:00` Asia/Manila. `hour` runs every five minutes and covers arrivals within the next 60 minutes.
- A reminder is never sent twice for the same `arrival_at`. A reschedule re-arms it.

## Review Focus

1. A visit cancelled after its midnight reminder must not get the hour-before one. The status check under the lock covers this, and Task 3 tests it.
2. Midnight boundary: a visit at 23:30 tonight is "today", but one at 00:30 tomorrow is not. Task 3 tests it.
3. Rescheduled to another day after its midnight reminder: it gets that day's midnight reminder too. Task 3 tests it.
4. A marketing booking changed before sales confirms it: no email, because the bell is silent. Task 2 tests it.
5. A client whose email is unverified gets the bell but no email. Task 2 tests it.

---

### Task 1: The email

**Files:**

- Create: `app/Enums/ScheduleEmail.php`
- Create: `app/Notifications/ScheduleUpdatedNotification.php`
- Test: `tests/Feature/Notification/ScheduleEmailTest.php`

**Interfaces:**

- Produces:
    - `enum ScheduleEmail: string`, with cases `Requested`, `Confirmed`, `Updated`, `Cancelled`, `Served`, `Expired`, `Today`, `InAnHour`.
    - `ScheduleEmail::reminderColumn(): ?string`. It returns `'client_day_reminded_for'` for `Today`, `'client_hour_reminded_for'` for `InAnHour`, and null for every other case.
    - `new ScheduleUpdatedNotification(Schedule $schedule, ScheduleEmail $step, CarbonInterface $arrivalAt, bool $byClient = false)`: mail only, `ShouldQueue`, `Queueable`. Copy the docblock style of `InquiryStatusUpdatedNotification`.

- [ ] **Step 1: Write the failing test.** Render `toMail($client)` for each step and assert the subject. Assert the action URL: `route('quote.inquire')` for `Served` and `route('profile.schedule')` for every other step. Assert that one line is `'When: Oct 16, 2026 at 10:00 AM'` for a visit at 2026-10-16 10:00 Manila. These subjects are fixed:

| step      | subject                                                                                      |
| --------- | -------------------------------------------------------------------------------------------- |
| Requested | `We received your showroom visit request`                                                    |
| Confirmed | `Your showroom visit is confirmed`                                                           |
| Updated   | byClient: `You updated your showroom visit`, else `Your showroom visit has been updated`     |
| Cancelled | byClient: `You cancelled your showroom visit`, else `Your showroom visit has been cancelled` |
| Served    | `Thank you for visiting our showroom`                                                        |
| Expired   | `Your showroom visit request has expired`                                                    |
| Today     | `Reminder: your showroom visit is today`                                                     |
| InAnHour  | `Reminder: your showroom visit starts in an hour`                                            |

- [ ] **Step 2: Run the test and verify it fails.** `php artisan test tests/Feature/Notification/ScheduleEmailTest.php`. Expected: FAIL, class not found.
- [ ] **Step 3: Implement the enum and the notification.** The greeting is `Hi {name},`, followed by one explanation line per step (wording is the builder's call), then the `When:` line, then the action. `Served` is a thank-you that invites the client to send an inquiry (action `Send an inquiry`) or message the team. The other steps use the action `View your schedule`.
- [ ] **Step 4: Run the test and verify it passes.** Same command. Expected: PASS.
- [ ] **Step 5: Commit.** `feat(schedule): showroom visit email`

### Task 2: Send it alongside the client's bell

**Files:**

- Modify: `app/Services/Notification/ScheduleNotificationService.php`
- Test: `tests/Feature/Notification/ScheduleNotificationTest.php` (append, to reuse `scheduleCast()`, `clientBooking()`, `marketingBooking()` and `friday()`)

**Interfaces:**

- Consumes: `ScheduleEmail` and `ScheduleUpdatedNotification` from Task 1.
- Produces: `ScheduleNotificationService::remindClient(Schedule $schedule, ScheduleEmail $reminder): void`, which emails only (no bell) through the private `email()` below.

- [ ] **Step 1: Write the failing tests.** Each test calls `Notification::fake()`.
    - A client booking sends `Requested` to the client.
    - A client update then cancel sends `Updated` then `Cancelled`, both with `byClient === true`.
    - A marketing booking, then a marketing update before it's confirmed, sends nothing to the client.
    - Confirm, then marketing update, then marketing cancel sends `Confirmed`, `Updated` (`byClient === false`) and `Cancelled` (`byClient === false`).
    - Serve sends `Served`. A no-show sends `Cancelled`.
    - Expiry of a client booking sends `Expired`.
    - A client made with `->unverified()` gets the bell but `Notification::assertNotSentTo`.
    - An installation (`forceFill` a schedule with `kind => ScheduleKind::Installation` for the client, then call `->changed($it, ScheduleChangeKind::Confirmed, $it->arrival_at, $sales->id)`) is not emailed.
    - Check `step` and `arrivalAt` with `Notification::assertSentTo($client, ScheduleUpdatedNotification::class, fn ($n) => …)`.
- [ ] **Step 2: Run the tests and verify they fail.** `php artisan test tests/Feature/Notification/ScheduleNotificationTest.php`. Expected: the new tests FAIL, and the existing bell tests still pass.
- [ ] **Step 3: Implement.**
    - Add `private function email(?User $client, Schedule $schedule, ScheduleEmail $step, CarbonInterface $arrivalAt, bool $byClient = false): void`. It returns early unless the client is non-null and verified, and `$schedule->kind === ScheduleKind::ShowroomVisit`.
    - Call it next to each client `send()`:
        - in `booked()`'s client branch (`Requested`, with `$schedule->arrival_at`);
        - in `changedBySomeone()`. Add a `CarbonInterface $arrivalAt` parameter, passed from `changed()`. Map `'updated'`/`'cancelled'` to the enum. Pass `byClient: true` in the `$staffActor === null` branch.
        - in `toClientAndTeam()`. Add `ScheduleEmail $email, CarbonInterface $arrivalAt` parameters and call it inside `if ($client !== null)`. Pass `Confirmed`, `Served` and `Expired` from `changed()`.
    - Do not touch `bookedForOrder()`. `remindClient()` calls `email($this->clientAccount($schedule), $schedule, $reminder, $schedule->arrival_at)`.
- [ ] **Step 4: Run the tests and verify they pass.** Same command. Expected: PASS (all tests, old and new).
- [ ] **Step 5: Commit.** `feat(schedule): email the client each step of their showroom visit`

### Task 3: Reminders, once each

**Files:**

- Create: `database/migrations/2026_12_08_000001_add_client_reminders_to_schedules.php`
- Modify: `app/Models/Schedule.php` (Fillable, casts, `@property` lines, a new method)
- Modify: `app/Repositories/Contracts/ScheduleRepositoryInterface.php`, `app/Repositories/Eloquent/EloquentScheduleRepository.php`
- Create: `app/Console/Commands/RemindClientsCommand.php`
- Modify: `routes/console.php`
- Test: `tests/Feature/Schedule/ScheduleClientRemindersTest.php`

**Interfaces:**

- Consumes: `ScheduleEmail::reminderColumn()` (Task 1) and `ScheduleNotificationService::remindClient()` (Task 2).
- Produces:
    - columns `client_day_reminded_for` and `client_hour_reminded_for`, both `timestampTz` nullable, cast `datetime`;
    - `Schedule::isDueClientReminder(ScheduleEmail $reminder, CarbonInterface $now): bool`;
    - `ScheduleRepositoryInterface::dueClientReminderIds(ScheduleEmail $reminder, CarbonInterface $now): array` (`list<int>`);
    - command `schedules:remind-clients {window : day|hour}`.

Due means all of the following. The repository query and the model method must agree, the same way `dueSalesReminderIds` and `isDueSalesReminder` do:

- `inquiry_id` is null;
- `kind = showroom_visit`;
- `status = confirmed`;
- `client_id` is not null;
- `arrival_at > now`;
- the reminder's column is null or not equal to `arrival_at` (in SQL, `whereColumn(col, '!=', 'arrival_at')`);
- for `Today`, also `arrival_at <= now in Manila ->endOfDay()`; for `InAnHour`, also `arrival_at <= now + 60 minutes`.

- [ ] **Step 1: Write the failing tests.** Use `Notification::fake()`. "Now" is 2026-10-16 00:00 Manila for the `day` tests. Build visits with a helper named `confirmedVisit(User $client, string $at, ScheduleKind $kind = ScheduleKind::ShowroomVisit)`; it must not reuse `waitingOn`.
    - `day` emails a confirmed visit at 10:00 and one at 23:30 (`Today`). It doesn't email a visit at 00:30 tomorrow, a pending visit, an installation, or a walk-in.
    - Running `day` twice sends once.
    - After `day`, reschedule the visit to the next day at 10:00 through `ScheduleChangeService::update`, then confirm it again (`confirm`). Travel to the next midnight and run `day`: a second `Today` email goes out, for the new `arrivalAt`.
    - At 09:05, `hour` emails the 10:00 visit (`InAnHour`) and not an 11:30 visit. Running it again sends nothing more.
    - A visit cancelled after `day` gets no `InAnHour`.
    - An unknown window fails: `artisan('schedules:remind-clients week')->assertFailed()`.
- [ ] **Step 2: Run the tests and verify they fail.** `php artisan test tests/Feature/Schedule/ScheduleClientRemindersTest.php`. Expected: FAIL, command not found.
- [ ] **Step 3: Implement.**
    - The migration adds both columns `->nullable()->after('marketing_reminded_at')`, and `down()` drops them.
    - Add the model method and the repository method.
    - The command maps the window `day` → `ScheduleEmail::Today` and `hour` → `ScheduleEmail::InAnHour`; any other value prints an error and returns `FAILURE`. It reuses `RemindSchedulesCommand`'s loop: in a transaction, `findForUpdate`, re-check `isDueClientReminder`, set `update($locked, [$column => $locked->arrival_at])`, then send `remindClient` after the commit.
- [ ] **Step 4: Register the schedules in `routes/console.php`** with a one-line comment above each, matching the existing entries:
    - `Schedule::command('schedules:remind-clients day')->dailyAt('00:00')->timezone('Asia/Manila')->onOneServer();`
    - `Schedule::command('schedules:remind-clients hour')->everyFiveMinutes()->withoutOverlapping()->onOneServer();`
- [ ] **Step 5: Run the tests and verify they pass.** Run `php artisan test tests/Feature/Schedule tests/Feature/Notification`. Expected: PASS.
- [ ] **Step 6: Run the full suite.** Run `php artisan test`. Expected: PASS.
- [ ] **Step 7: Commit.** `feat(schedule): midnight and hour-before showroom visit reminders, once each`
