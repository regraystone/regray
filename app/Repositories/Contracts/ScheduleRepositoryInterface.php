<?php

namespace App\Repositories\Contracts;

use App\Enums\BookedByType;
use App\Enums\ScheduleEmail;
use App\Enums\ScheduleKind;
use App\Enums\ScheduleStatus;
use App\Models\Inquiry;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

interface ScheduleRepositoryInterface
{
    /**
     * @param  array{client_id: ?int, booked_by: ?int, booked_by_type: BookedByType, inquiry_id: ?int, kind?: ?ScheduleKind, order_id?: ?int, title: string, arrival_at: CarbonInterface, status: ScheduleStatus, notes: ?string, approved_by?: ?int, approved_at?: ?CarbonInterface, assigned_to?: ?int, assigned_by?: ?int, assigned_at?: ?CarbonInterface}  $attributes
     */
    public function create(array $attributes): Schedule;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Schedule $schedule, array $attributes): void;

    /**
     * Every schedule arriving in `[$from, $to)`, whatever its status, ordered by
     * arrival, with its inquiry loaded, that `$viewer` reads: a client's own,
     * and for staff those Schedule::scopeVisibleTo() gives them.
     *
     * @return Collection<int, Schedule>
     */
    public function between(User $viewer, CarbonInterface $from, CarbonInterface $to): Collection;

    /**
     * The first `$limit` open (pending, awaiting sales or confirmed) schedules arriving on or after
     * `$since`, soonest first, with their inquiry loaded. Scoped like
     * between().
     *
     * @return Collection<int, Schedule>
     */
    public function nextOpenSince(User $viewer, CarbonInterface $since, int $limit): Collection;

    /**
     * Cancel the inquiry's open schedules. Served, expired and
     * already cancelled ones are left as they are.
     *
     * @return int How many were cancelled.
     */
    public function cancelOpenForInquiry(Inquiry $inquiry, CarbonInterface $cancelledAt, string $reason): int;

    /**
     * The schedule, its row locked until the transaction ends, so two changes to
     * one appointment are made one after the other. With a staff `$viewer`, only
     * one they read (Schedule::scopeVisibleTo()); any other is not found.
     *
     * @throws ModelNotFoundException
     */
    public function findForUpdate(int $id, ?User $viewer = null): Schedule;

    /**
     * The ids of the appointments still pending or awaiting sales at `$now`,
     * their time passed.
     * Never an inquiry's visit.
     *
     * @return list<int>
     */
    public function pendingPastIds(CarbonInterface $now): array;

    /**
     * The ids of the appointments whose sales member is due their reminder at
     * `$now` (Schedule::isDueSalesReminder()).
     *
     * @return list<int>
     */
    public function dueSalesReminderIds(CarbonInterface $now): array;

    /**
     * The ids of the appointments whose marketers are due their reminder to
     * assign them at `$now` (Schedule::isDueMarketingReminder()).
     *
     * @return list<int>
     */
    public function dueMarketingReminderIds(CarbonInterface $now): array;

    /**
     * The ids of the showroom visits whose client is due `$reminder` at `$now`
     * (Schedule::isDueClientReminder()).
     *
     * @return list<int>
     */
    public function dueClientReminderIds(ScheduleEmail $reminder, CarbonInterface $now): array;
}
