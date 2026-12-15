<?php

namespace Database\Seeders;

use App\Actions\BackJob\WriteBackJobAction;
use App\Data\WrittenFiles;
use App\Enums\BackJobProcessStatus;
use App\Enums\BackJobScope;
use App\Enums\InquiryStatusTrack;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\InquiryHandler;
use App\Models\User;
use App\Services\BackJobService;
use App\Services\CoordinatorService;
use App\Services\QuotationApprovalService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The demo Backlog, from database/seeders/data/back_jobs.php.
 *
 * First each closed demo inquiry is given its service coordinator, by the
 * logistics member who closed it, at the moment it closed (CoordinatorService:
 * the coordinator joins its group chat). Then each back job is taken to its
 * status one step at a time through BackJobService, as the Backlog's buttons
 * do, by the person whose step it is, with the clock set to the step's time:
 * so the policies, the rules, the activity log, the visits, the files and the
 * notifications are what the app itself would have made. Visits are relative
 * to today, so the Backlog and the Schedule page always have something this
 * week. A back job that does not end at the status its data `shows` stops
 * the seeder.
 *
 * Documents are small generated PDFs, stored on the inquiry disk like any
 * upload. Back jobs are logged without photos, as the Log dialog does.
 *
 * Demo data only: it throws in production, like InquirySeeder. Runs after
 * InquirySeeder and ConversationSeeder (DatabaseSeeder), or on its own on an
 * already seeded database (`php artisan db:seed --class=BackJobSeeder`):
 * a coordinator already given and a back job already there are skipped.
 */
class BackJobSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, string> Generated sample files, by kind. */
    private array $samples = [];

    public function __construct(
        private readonly BackJobService $backJobs,
        private readonly CoordinatorService $coordinators,
        private readonly WriteBackJobAction $write,
        private readonly QuotationApprovalService $approvals,
    ) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('BackJobSeeder cannot run in production.');
        }

        $data = require database_path('seeders/data/back_jobs.php');
        $today = CarbonImmutable::now()->startOfDay();

        try {
            foreach ($data['coordinators'] as $reference => $assignment) {
                $this->giveCoordinator($reference, $assignment['coordinator'], $assignment['by'], $assignment['sales'] ?? null);
            }

            foreach ($data['back_jobs'] as $backJob) {
                $this->seedBackJob($backJob, $today);
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();

            foreach ($this->samples as $path) {
                @unlink($path);
            }
        }
    }

    private function giveCoordinator(string $reference, string $coordinator, string $by, ?string $sales): void
    {
        $inquiry = Inquiry::query()->where('reference', $reference)->first()
            ?? throw new RuntimeException("{$reference} is not seeded.");
        $closedAt = CarbonImmutable::parse($inquiry->process_status_changed_at)->addMinute();

        // Its sales contact for the back jobs, by the owner, when it closed.
        if ($sales !== null) {
            InquiryHandler::query()->insertOrIgnore([
                'inquiry_id' => $inquiry->id,
                'user_id' => $this->person($sales)->id,
                'assigned_by' => $this->person('amara')->id,
                'assigned_at' => $closedAt,
            ]);
        }

        if ($inquiry->coordinator_id !== null) {
            return;
        }

        $this->at($closedAt);

        DB::transaction(fn () => $this->coordinators->assign($inquiry, $this->person($coordinator), $this->person($by)));
    }

    /**
     * @param  array{inquiry: string, title: string, concern: string, shows: string, steps: list<array<string, mixed>>}  $data
     */
    private function seedBackJob(array $data, CarbonImmutable $today): void
    {
        $inquiry = Inquiry::query()->where('reference', $data['inquiry'])->firstOrFail();

        // Run again on a seeded database, it adds only what is missing.
        if (BackJob::query()->where('inquiry_id', $inquiry->id)->where('title', $data['title'])->exists()) {
            return;
        }

        $coordinator = User::query()->findOrFail($inquiry->coordinator_id);
        $sales = $inquiry->salesHandlers()->first()
            ?? throw new RuntimeException("{$inquiry->reference} has no sales member to decide the scope: give it one in back_jobs.php's `coordinators`.");
        $reference = null;

        foreach ($data['steps'] as $step) {
            [$day, $hour] = $step['at'];
            $this->at($today->addDays($day)->addHours($hour));

            $note = isset($step['note']) ? (string) $step['note'] : null;
            $by = fn (string $default): User => $this->person((string) ($step['by'] ?? $default));

            if ($step['do'] === 'log') {
                $reference = $this->write->execute(fn (WrittenFiles $written): BackJob => $this->backJobs->create($coordinator, $inquiry->reference, $data['title'], $data['concern'], [], $written))->reference;

                continue;
            }

            $reference ?? throw new RuntimeException("{$data['title']}: the first step must be log.");

            $this->write->execute(fn (WrittenFiles $written): BackJob => match ($step['do']) {
                'scope' => $this->backJobs->decideScope($sales, $reference, BackJobScope::from($step['scope']), $note),
                'handOff' => $this->backJobs->handOff($coordinator, $reference, $note),
                'cancel' => $this->backJobs->cancel($coordinator, $reference, (string) $note),
                'propose' => $this->backJobs->proposeSchedule(
                    $by('tomas'),
                    $reference,
                    $today->addDays($step['visit'][0])->addHours($step['visit'][1]),
                    $today->addDays($step['visit'][0])->addHours($step['visit'][1] + $step['visit'][2]),
                    $note,
                ),
                'approve', 'reject' => $this->backJobs->decideSchedule(
                    $coordinator,
                    $reference,
                    $this->proposedVisit($reference),
                    $step['do'] === 'approve',
                    $note,
                ),
                'process' => $this->backJobs->moveProcess($by('tomas'), $reference, BackJobProcessStatus::from($step['to']), $note ?? 'Moved to '.str_replace('_', ' ', $step['to']).'.'),
                'quote', 'revise' => $this->backJobs->moveTrack($sales, $reference, InquiryStatusTrack::Sales, $step['do'] === 'quote' ? 'quoted' : 'revision', (string) $note, [
                    'quotation' => [$this->sample('pdf', "{$reference}-quotation.pdf")],
                ], $step['amount'], $written, $by('owner')->id),
                'won', 'declined' => $this->backJobs->moveTrack($sales, $reference, InquiryStatusTrack::Sales, $step['do'] === 'won' ? 'won' : 'rejected', $note ?? 'The client '.($step['do'] === 'won' ? 'approved' : 'declined').' the quotation.', $step['do'] === 'won' ? [
                    'job_order' => [$this->sample('pdf', "{$reference}-job-order.pdf")],
                ] : [], null, $written),
                'bill' => $this->backJobs->moveTrack($by('accounting'), $reference, InquiryStatusTrack::Payment, 'awaiting', $note ?? 'Sent the billing statement.', [
                    'billing_statement' => [$this->sample('pdf', "{$reference}-billing-statement.pdf")],
                ], $step['amount'], $written),
                'paid' => $this->backJobs->moveTrack($by('accounting'), $reference, InquiryStatusTrack::Payment, $step['to'], $note ?? 'Payment received.', [
                    'receipt' => [$this->sample('pdf', "{$reference}-receipt.pdf")],
                    'invoice' => [$this->sample('pdf', "{$reference}-invoice.pdf")],
                ], $step['amount'], $written, method: PaymentMethod::BankTransfer),
                default => throw new RuntimeException("{$data['title']}: there is no step {$step['do']}."),
            });

            // A quotation waits for the owner, who approves it here.
            if (in_array($step['do'], ['quote', 'revise'], true)) {
                DB::transaction(fn (): BackJob => $this->approvals->approveForBackJob(
                    $by('owner'),
                    $reference,
                    BackJob::query()->where('reference', $reference)->sole()->pendingQuotationApproval()->value('id')
                        ?? throw new RuntimeException("{$reference} has no quotation waiting for the owner."),
                ));
            }
        }

        $status = BackJob::query()->withDisplayStatus()->where('reference', $reference)->sole()->status->value;

        if ($status !== $data['shows']) {
            throw new RuntimeException("{$reference} ({$data['title']}) shows {$status}, not {$data['shows']}.");
        }
    }

    /** The id of the visit waiting for the coordinator. */
    private function proposedVisit(string $reference): int
    {
        $backJob = BackJob::query()->where('reference', $reference)->sole();

        return $backJob->proposedSchedule()->id
            ?? throw new RuntimeException("{$reference} has no proposed visit.");
    }

    private function at(CarbonImmutable $time): void
    {
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time);
    }

    /**
     * A demo person by their id in clients.php's `people`, or a demo account
     * by its role (`service_coordinator`, `sales`, `accounting`, `logistics`).
     */
    private function person(string $id): User
    {
        if (isset($this->people[$id])) {
            return $this->people[$id];
        }

        $email = Role::tryFrom($id) !== null ? "{$id}@example.com" : null;

        if ($email === null) {
            $names = array_column((require database_path('seeders/data/clients.php'))['people'], 'name', 'id');
            $name = $names[$id] ?? throw new RuntimeException("There is no demo person {$id}.");
            $email = strtolower(str_replace(' ', '.', $name)).'@example.com';
        }

        return $this->people[$id] = User::query()->where('email', $email)->first()
            ?? throw new RuntimeException("{$email} is not seeded.");
    }

    /** A small generated sample PDF, uploaded as `$name`. */
    private function sample(string $kind, string $name): UploadedFile
    {
        $this->samples[$kind] ??= $this->pdf();

        return new UploadedFile($this->samples[$kind], $name, 'application/pdf', null, true);
    }

    /** A one-page PDF marked as a sample. */
    private function pdf(): string
    {
        $stream = 'BT /F1 18 Tf 72 720 Td (SAMPLE DOCUMENT - not a real document) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($number + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= 'trailer
<< /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        $path = $this->temporary();
        file_put_contents($path, $pdf);

        return $path;
    }

    private function temporary(): string
    {
        return tempnam(sys_get_temp_dir(), 'demo-back-job-') ?: throw new RuntimeException('Could not write a sample file to the temporary directory.');
    }
}
