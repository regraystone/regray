# Appointment emails for clients — design

## Intent

Clients already get an in-app (bell) notification for each step of their appointment, but no email. For **showroom visits only**, they should also get an email for each of those steps, plus reminders: one at midnight as the appointment day starts, and one an hour before.

## Goals

- **Showroom visits only.** Installations and deliveries for orders get no emails at all.
- Email the client at the same points the bell tells them, with the same wording rules: request sent, confirmed, updated, cancelled, served and expired.
- **Night-before reminder:** at 12:00 AM (Asia/Manila) on the appointment day, email every client with a **confirmed showroom visit** that day.
- **Hour-before reminder:** about one hour before a **confirmed showroom visit**, email the client.
- **Never a duplicate reminder**, even if a command is re-run or retried.

## Non-goals

- No emails to staff. They already have the bell and the hourly `schedules:remind`.
- No emails for inquiry site visits (`isInquiryVisit()`), which follow the inquiry's own emails.
- No emails to walk-ins, who have no account.
- No new email preference setting.

## Anti-goals

- Emailing a client about an appointment they don't know of yet. For example, a booking marketing made must stay quiet until sales confirms it.
- The email rules drifting away from the bell's rules.
- The same reminder reaching a client twice.

## Constraints

- Copy `InquiryStatusUpdatedNotification`: queued, verified email only, and sent even if the client opted out of marketing emails, because it's about their own booking.
- Times are shown in `config('schedule.timezone')`, in the same format as the bell.
- Copy the locking in `RemindSchedulesCommand`: re-check under `findForUpdate()`, stamp the row, then send.

## Approaches

1. **Chosen:** one email class, sent next to each of the client's bell calls in `ScheduleNotificationService`. The "is the client told?" rules live in one place.
2. A separate email listener on `ScheduleBooked`/`ScheduleChanged`: rejected, because it would duplicate the client-visibility rules.
3. One email class per step: rejected, because it means near-identical classes.

## Design

- **`App\Notifications\ScheduleUpdatedNotification`** (mail, queued) takes the `Schedule`, the step (a `ScheduleChangeKind`, a "requested" step, or a reminder step for "today" or "in an hour") and the arrival time as the change left it. It picks the subject and lines by step, and has an action button to **My Schedule** (`route('profile.schedule')`).
- **`ScheduleNotificationService`** emails the client, for a showroom visit only (`ScheduleKind::ShowroomVisit`), at every place it currently sends the client a bell line: `booked()` (the client's own booking; never `bookedForOrder()`), `changedBySomeone()` (client updated or cancelled, or staff did once the appointment is known to the client), and confirmed, served and expired. It skips the email when the account has no verified email.
- **No duplicates:** a migration adds two nullable timestamps to `schedules`, `client_day_reminded_for` and `client_hour_reminded_for`. When a reminder is sent, the stamp is set to the `arrival_at` it was sent for. A reminder is due only when its stamp differs from the current `arrival_at`. Re-runs and retries then send nothing, and a reschedule re-arms both reminders without any reset code.
- **`schedules:remind-clients {window}`**, where `window` is `day` or `hour`:
    - `day` runs `dailyAt('00:00')` in Asia/Manila, `onOneServer()`. It covers confirmed showroom visits with a client account whose arrival falls on the current day in the studio's timezone.
    - `hour` runs `everyFiveMinutes()`, `withoutOverlapping()`, `onOneServer()`. It covers confirmed showroom visits with a client account whose arrival is in the next 60 minutes and hasn't passed yet.
- **Tests (feature):**
    - The email goes out for each step the bell tells the client, and is absent where the bell is silent (a marketing booking before it's confirmed, a walk-in, an inquiry visit, an installation or delivery, an unverified email).
    - `day` sends for today's confirmed showroom visits only.
    - `hour` sends for showroom visits within the hour only.
    - A second run sends nothing.
    - A reschedule re-arms both reminders.

## Left to the builder

- The exact email wording.

## Decisions (agreed)

- The night-before reminder is sent at 12:00 AM as the appointment day begins.
- Every email in this design, step emails and both reminders, is for showroom visits only.
- There are no duplicate reminders.
- The "served" email is a short thank-you for visiting the showroom, inviting the client to send an inquiry or message the team.
- An appointment confirmed after midnight for later that same day gets no night-before reminder; the confirmation email covers it.
- A showroom visit confirmed less than an hour before it starts gets the hour-before reminder right after its confirmation email.

## Calls I made (check these)

- The hour-before check runs every 5 minutes, so the email lands 55–60 minutes ahead.
