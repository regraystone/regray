<?php

namespace App\Http\Controllers\BackJob;

use App\Actions\BackJob\WriteBackJobAction;
use App\Data\WrittenFiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackJob\BackJobStatusRequest;
use App\Http\Requests\BackJob\BackJobStepRequest;
use App\Http\Requests\BackJob\SaveBackJobRequest;
use App\Models\BackJob;
use App\Models\User;
use App\Services\BackJobService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Every back-job step, each one transaction (WriteBackJobAction) through
 * BackJobService, which checks who may and that the state allows it. The
 * references stay plain strings, looked up through the visibility scopes, so
 * one the user does not read is a 404.
 */
class BackJobController extends Controller
{
    public function __construct(
        public readonly BackJobService $service,
        public readonly WriteBackJobAction $write,
    ) {}

    public function store(SaveBackJobRequest $request, string $reference): RedirectResponse
    {
        $backJob = $this->write->execute(fn (WrittenFiles $written): BackJob => $this->service->create($this->user($request), $reference, $request->title(), $request->concern(), $request->photos(), $written));

        return $this->done("Back job {$backJob->reference} logged on {$reference}.");
    }

    public function update(SaveBackJobRequest $request, string $reference): RedirectResponse
    {
        $this->write->execute(fn (WrittenFiles $written): BackJob => $this->service->update($this->user($request), $reference, $request->title(), $request->concern(), $request->photos(), $written));

        return $this->done("{$reference} updated.");
    }

    public function cancel(BackJobStepRequest $request, string $reference): RedirectResponse
    {
        $this->write->execute(fn (): BackJob => $this->service->cancel($this->user($request), $reference, (string) $request->text('reason')));

        return $this->done("{$reference} cancelled.");
    }

    public function scope(BackJobStepRequest $request, string $reference): RedirectResponse
    {
        $backJob = $this->write->execute(fn (): BackJob => $this->service->decideScope($this->user($request), $reference, $request->scope(), $request->text('note')));

        return $this->done("{$reference} is {$backJob->scope?->label()}.");
    }

    public function handOff(BackJobStepRequest $request, string $reference): RedirectResponse
    {
        $this->write->execute(fn (): BackJob => $this->service->handOff($this->user($request), $reference, $request->text('note')));

        return $this->done("{$reference} is with logistics.");
    }

    public function propose(BackJobStepRequest $request, string $reference): RedirectResponse
    {
        $this->write->execute(fn (): BackJob => $this->service->proposeSchedule($this->user($request), $reference, $request->time('startsAt') ?? now(), $request->time('endsAt'), $request->text('note')));

        return $this->done("Visit proposed for {$reference}. The coordinator decides on it.");
    }

    public function approve(BackJobStepRequest $request, string $reference, int $schedule): RedirectResponse
    {
        $this->write->execute(fn (): BackJob => $this->service->decideSchedule($this->user($request), $reference, $schedule, true, $request->text('note')));

        return $this->done("Visit for {$reference} approved.");
    }

    public function reject(BackJobStepRequest $request, string $reference, int $schedule): RedirectResponse
    {
        $this->write->execute(fn (): BackJob => $this->service->decideSchedule($this->user($request), $reference, $schedule, false, $request->text('note')));

        return $this->done("Visit for {$reference} rejected. Logistics proposes another.");
    }

    public function process(BackJobStepRequest $request, string $reference): RedirectResponse
    {
        $backJob = $this->write->execute(fn (): BackJob => $this->service->moveProcess($this->user($request), $reference, $request->processTo(), (string) $request->text('note')));

        return $this->done("{$reference} is {$backJob->process_status?->label()}.");
    }

    /** Release 2: a sales (quotation) or payment move. */
    public function status(BackJobStatusRequest $request, string $reference): RedirectResponse
    {
        $backJob = $this->write->execute(fn (WrittenFiles $written): BackJob => $this->service->moveTrack($this->user($request), $reference, $request->track(), $request->to(), $request->note(), $request->uploads(), $request->amount(), $written, $request->approverId(), $request->paymentMethod()));

        return $this->done($backJob->awaitingQuotationApproval()
            ? "{$reference}: quotation sent to the owner for approval."
            : "{$reference} updated.");
    }

    private function user(BackJobStatusRequest|BackJobStepRequest|SaveBackJobRequest $request): User
    {
        /** @var User */
        return $request->user();
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
