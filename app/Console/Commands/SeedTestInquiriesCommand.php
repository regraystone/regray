<?php

namespace App\Console\Commands;

use App\Actions\BackJob\WriteBackJobAction;
use App\Actions\Inquiry\CreateInquiryAction;
use App\Actions\Inquiry\UpdateInquiryStatusAction;
use App\Actions\Message\AssignSupportConversationAction;
use App\Actions\Message\CreateGroupAction;
use App\Data\WrittenFiles;
use App\Enums\DeliveryMethod;
use App\Enums\DetailAnswerType;
use App\Enums\DetailFieldScope;
use App\Enums\DocumentType;
use App\Enums\InquiryStatusTrack;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Http\Requests\Inquiry\StoreClientInquiryRequest;
use App\Models\BackJob;
use App\Models\Brand;
use App\Models\ClientAddress;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Service;
use App\Models\Stone;
use App\Models\User;
use App\Repositories\Contracts\ConversationRepositoryInterface;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Services\BackJobService;
use App\Services\CoordinatorService;
use App\Services\InquiryStatusRules;
use App\Services\InquiryStatusService;
use App\Services\InquiryStatusUpdateService;
use App\Services\Message\GroupConversationService;
use App\Services\Message\SupportConversationService;
use App\Services\QuotationApprovalRequests;
use App\Services\ScheduleService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * @phpstan-import-type InquiryInput from CreateInquiryAction
 *
 * Test inquiries on a real client account, for trying the Quote and Inquiry
 * pages out on a live site. `inquiries:clear-test` removes them again.
 *
 * Each is sent as the client sends one from the Inquire page: the client's own
 * validation (StoreClientInquiryRequest), then CreateInquiryAction. So each
 * is pending, waiting for marketing, with its visit, its "New inquiry" card in
 * the client's Regray Team thread and the staff bells a new inquiry rings.
 * The services rotate through every offered one the form can be filled in for.
 *
 * With --stages (and the five staff emails), they are then taken through
 * every stage (PLAN), each move by the person whose move it is, as on the
 * site: marketing, who holds the client's lead, marks it won or lost and makes
 * the won one's group chat with the sales and technical members; sales quotes
 * it and wins it, then adds accounting and logistics to the group; accounting
 * records the payments and logistics moves the order. Being in the group is
 * what assigns each of them, and only they are in the group chat.
 *
 * Accounting and logistics work as teams: every member reads every inquiry at
 * their stage, assigned or not. With --accounting-teammate and
 * --logistics-teammate, a second member of each, never assigned and never in
 * the group, takes turns with the assigned one on their track (the assigned
 * one first), so the activity log names both and the teammate sees the
 * inquiry without its chat. A move that needs a file gets a small generated
 * PDF.
 *
 * Marketing has to hold the client's lead: an unclaimed Regray Team thread is
 * claimed by them first, as Inbox's Claim does (permanent).
 *
 * What marks them: the name starts with NAME_PREFIX, and only the client's
 * inquiries so named are cleared.
 *
 * The listeners run in this process (the sync queue), so everything is in
 * place when the command ends, and the client's "inquiry received" emails go
 * to the array mailer unless --with-emails. The client needs a saved address.
 */
class SeedTestInquiriesCommand extends Command
{
    /** What a test inquiry's name starts with: how `inquiries:clear-test` finds it. */
    public const NAME_PREFIX = '[TEST] ';

    public const NOTE = 'Test inquiry from `php artisan inquiries:seed-test`. Remove with `php artisan inquiries:clear-test`.';

    /**
     * Where each inquiry ends with --stages, in order; a count above 25 starts
     * again at the top. Each is reached by the moves stepsTo() lists.
     */
    private const PLAN = [
        'pending', 'pending', 'pending',
        'lost',
        'negotiation', 'negotiation', 'negotiation',
        'site_visited', 'site_visited',
        'on_hold',
        'quoted', 'quoted', 'quoted',
        'revision', 'revision',
        'rejected',
        'awaiting', 'awaiting',
        'partial', 'partial',
        'measure',
        'production',
        'dispatched',
        'completed',
        'for_refund',
    ];

    /** The staff --stages needs, by option, and the role each must hold. */
    private const STAFF = [
        'marketing' => Role::Marketing,
        'sales' => Role::Sales,
        'technical' => Role::Technical,
        'accounting' => Role::Accounting,
        'logistics' => Role::Logistics,
    ];

    /**
     * The teammates --stages may also be given, by option: each the role its
     * team holds, and the track whose moves they take turns on.
     */
    private const TEAMMATES = [
        'accounting-teammate' => [Role::Accounting, InquiryStatusTrack::Payment, 'accounting'],
        'logistics-teammate' => [Role::Logistics, InquiryStatusTrack::Process, 'logistics'],
    ];

    protected $signature = 'inquiries:seed-test
                            {--client= : The email of the client account the inquiries are for}
                            {--count=25 : How many inquiries to create}
                            {--stages : Take them through every stage, moved by the staff named below}
                            {--marketing= : With --stages: the marketing member who holds the client\'s lead}
                            {--sales= : With --stages: the sales member}
                            {--technical= : With --stages: the technical member}
                            {--accounting= : With --stages: the accounting member}
                            {--logistics= : With --stages: the logistics member}
                            {--accounting-teammate= : With --stages, optional: a second accounting member, never assigned, who takes turns recording payments}
                            {--logistics-teammate= : With --stages, optional: a second logistics member, never assigned, who takes turns moving the order}
                            {--coordinator= : With --stages, optional: the service coordinator a closed inquiry is given (default: the first active one)}
                            {--with-emails : Send the client the emails a real inquiry sends}';

    protected $description = 'Create test inquiries on a client account, pending or (--stages) at every stage. Remove them with inquiries:clear-test.';

    /** @var array<string, string> Generated PDFs by document type. */
    private array $pdfs = [];

    /** @var array<string, User> The --stages staff, by STAFF key. */
    private array $staff = [];

    /** @var array<string, User> The optional teammates, by track value. */
    private array $teammates = [];

    /** The optional --coordinator, whom a close names. */
    private ?User $coordinator = null;

    /** @var array<string, int> How many moves each track has had on the inquiry being moved, by track value. */
    private array $moves = [];

    public function handle(CreateInquiryAction $createInquiry): int
    {
        $email = $this->option('client');
        $client = is_string($email) && $email !== '' ? User::query()->where('email', $email)->first() : null;
        $count = (int) $this->option('count');

        if ($client === null || ! $client->hasRole(Role::Client->value)) {
            $this->error('Name a client account with --client=email.');

            return self::FAILURE;
        }

        if ($count < 1 || $count > 100) {
            $this->error('--count is from 1 to 100.');

            return self::FAILURE;
        }

        $address = ClientAddress::query()->where('user_id', $client->id)->orderByDesc('is_default')->orderBy('id')->first();

        if ($address === null) {
            $this->error("{$client->email} has no saved address. Add one to their address book first (Profile, Addresses).");

            return self::FAILURE;
        }

        $stages = (bool) $this->option('stages');

        if ($stages && ! $this->resolveStaff()) {
            return self::FAILURE;
        }

        // The listeners in this process, so the cards and bells are there when it ends; the client's emails nowhere unless asked.
        config(['queue.default' => 'sync']);

        if (! $this->option('with-emails')) {
            config(['mail.default' => 'array']);
        }

        $candidates = $this->projectCandidates($client, $address);

        if ($candidates === []) {
            $this->error('No offered service could be filled in. Is the catalogue seeded?');

            return self::FAILURE;
        }

        if ($stages && ! $this->ensureLead($client)) {
            return self::FAILURE;
        }

        $this->info($stages
            ? "Creating {$count} test inquiries at every stage for {$client->email}."
            : "Creating {$count} pending test inquiries for {$client->email}.");

        $created = 0;

        for ($index = 0; $index < $count; $index++) {
            $project = $candidates[$index % count($candidates)];
            $neededBy = now(ScheduleService::timezone())->addDays(max(14, $project['lead_days']) + $index)->toDateString();
            $target = $stages ? self::PLAN[$index % count(self::PLAN)] : 'pending';

            try {
                $inquiry = $createInquiry->execute($client, $this->validated($client, $project['payload']($index + 1, $neededBy)));
                $created++;

                if ($target !== 'pending') {
                    $this->move($inquiry, $client, $target);
                    $inquiry->refresh();
                }

                $this->line(sprintf('  %-9s %-14s %s', $inquiry->reference, $inquiry->status->label(), $inquiry->name));
            } catch (ValidationException $exception) {
                $this->warn('  #'.($index + 1)." {$target} refused: ".implode(' ', $exception->validator->errors()->all()));
            } catch (Throwable $exception) {
                $this->warn('  #'.($index + 1)." {$target} failed: {$exception->getMessage()}");
            }
        }

        foreach ($this->pdfs as $path) {
            @unlink($path);
        }

        $this->info("Created {$created} of {$count}. Remove them with: php artisan inquiries:clear-test --client={$client->email}");

        return $created === $count ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Each offered service the form can be filled in for, with a closure that
     * writes the Inquire form's payload for one project.
     *
     * @return list<array{lead_days: int, payload: \Closure(int, string): array<string, mixed>}>
     */
    private function projectCandidates(User $client, ClientAddress $address): array
    {
        $services = Service::query()
            ->notArchived()
            ->where('is_application', false)
            ->where('is_active', true)
            ->with(['serviceType', 'stoneTypes', 'detailFields.options', 'applications.stoneTypes', 'applications.detailFields.options'])
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (Service $service): bool => $service->isOffered())
            ->values();

        $edge = EdgeProfile::query()->where('is_active', true)->orderBy('id')->value('name');
        $finish = Finish::query()->where('is_active', true)->orderBy('id')->value('name');
        $brands = Brand::query()->where('is_active', true)->whereNull('archived_at')->pluck('slug');
        $candidates = [];

        foreach ($services as $service) {
            $application = $service->asksApplication()
                ? $service->applications->first(fn (Service $item): bool => $item->is_active && $item->archived_at === null)
                : null;
            $madeFrom = $application !== null && $application->stoneTypes->isNotEmpty() ? $application : $service;
            $stones = $service->requires_stones
                ? Stone::query()->offeredFor($madeFrom)->whereIn('brand_id', Brand::query()->where('is_active', true)->select('id'))->with(['brand', 'sizes', 'thicknesses'])->orderBy('id')->get()
                : new Collection;

            if ($service->requires_stones && $stones->isEmpty()) {
                continue;
            }

            $candidates[] = [
                'lead_days' => (int) $service->lead_days,
                'payload' => fn (int $number, string $neededBy): array => $this->payload($service, $application, $stones, $brands, $edge, $finish, $address, $number, $neededBy),
            ];
        }

        // Spread the services across the inquiries rather than in catalogue order.
        mt_srand(crc32($client->email));
        shuffle($candidates);
        mt_srand();

        return $candidates;
    }

    /**
     * One project as the Inquire page sends it.
     *
     * @param  Collection<int, Stone>  $stones
     * @param  Collection<int, string>  $brands
     * @return array<string, mixed>
     */
    private function payload(Service $service, ?Service $application, Collection $stones, Collection $brands, ?string $edge, ?string $finish, ClientAddress $address, int $number, string $neededBy): array
    {
        $asked = $service->detailFields->keyBy('slug');
        $rows = [];

        if ($stones->isNotEmpty()) {
            $picked = $stones->get(($number * 7) % $stones->count());
            $row = ['stoneId' => $picked->slug];

            foreach (DetailField::STONE_INPUT_KEYS as $slug => $key) {
                $field = $asked->get($slug);

                if ($field === null) {
                    continue;
                }

                $row[$key] = match ($slug) {
                    DetailField::QUANTITY => 1 + $number % 4,
                    DetailField::SLAB_SIZE => $picked->sizes->first()->label ?? '160 x 320 cm',
                    DetailField::THICKNESS => $picked->thicknesses->first()->label ?? ($field->allows_custom ? '20 mm' : DetailField::THICKNESS_ADVICE),
                    DetailField::EDGE_PROFILE => $edge,
                    DetailField::FINISH => $finish,
                };

                if ($row[$key] === null) {
                    unset($row[$key]);
                }
            }

            $rows[] = $row;
        }

        $projectService = $application ?? $service;
        $answers = [];
        $custom = [];
        $shapeKind = null;

        foreach ($projectService->detailFields->filter(fn (DetailField $field): bool => $field->scope === DetailFieldScope::Project) as $field) {
            if ($field->slug === DetailField::SIZE) {
                continue;
            }

            $value = $this->answer($field, $projectService, $rows !== []);

            if ($value === null) {
                continue;
            }

            $answers[$field->slug] = $value;

            if ($field->answer_type === DetailAnswerType::Choice) {
                $option = $field->closedOption((string) $value);

                if ($option?->is_custom) {
                    $custom[$field->slug] = 'Test description';
                }

                if ($field->slug === DetailField::TABLE_SHAPE) {
                    $shapeKind = $option?->size_kind;
                }
            }
        }

        $sizeField = $projectService->detailFields->first(fn (DetailField $field): bool => $field->slug === DetailField::SIZE && $field->scope === DetailFieldScope::Project);

        if ($sizeField !== null) {
            $answers[DetailField::SIZE] = $shapeKind === DetailFieldOption::SIZE_WIDTH_LENGTH || $shapeKind === null
                ? ($this->answer($sizeField, $projectService, $rows !== []) ?? '120 x 80 cm')
                : 'Ø 120 cm';

            if ($shapeKind === DetailFieldOption::SIZE_WIDTH_LENGTH) {
                $answers[DetailField::SIZE] = '120 x 80 cm';
            }
        }

        $asksMethod = $service->fulfillment->asksDeliveryMethod();
        $method = $asksMethod ? ($number % 3 === 0 ? DeliveryMethod::Pickup : DeliveryMethod::Delivery) : null;

        return array_filter([
            'name' => self::NAME_PREFIX.$service->name.' '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            'serviceId' => $service->slug,
            'applicationId' => $application?->slug,
            'stones' => $rows === [] ? null : $rows,
            'stoneAdvice' => $service->requires_stones && $rows === [] ? true : null,
            'answers' => $answers === [] ? null : $answers,
            'customAnswers' => $custom === [] ? null : $custom,
            'brands' => [$rows === [] ? $brands->get($number % max(1, $brands->count())) : $stones->firstWhere('slug', $rows[0]['stoneId'])?->brand->slug],
            'propertyType' => $service->asks_property_type ? ($number % 2 === 0 ? PropertyType::Commercial->value : PropertyType::Residential->value) : null,
            'deliveryMethod' => $method?->value,
            'addressId' => $method === DeliveryMethod::Pickup ? null : $address->id,
            'neededBy' => $neededBy,
            'notes' => self::NOTE,
        ], fn (mixed $value): bool => $value !== null);
    }

    /** An answer the form accepts for one project question, or null to leave it unanswered. */
    private function answer(DetailField $field, Service $service, bool $hasStones): string|int|bool|null
    {
        $suggestion = $field->suggestions()->first()?->name;

        return match ($field->answer_type) {
            DetailAnswerType::Choice => $field->closedOptions($service->id)
                ->first(fn (DetailFieldOption $option): bool => ! $option->is_custom && ($hasStones || ! $option->links_to_stone))?->slug,
            DetailAnswerType::Boolean => true,
            DetailAnswerType::Number => $suggestion ?? ($field->allows_custom || $field->suggestions()->isEmpty() ? 2 : null),
            DetailAnswerType::Text => $suggestion ?? ($field->allows_custom || $field->suggestions()->isEmpty() ? 'Test' : null),
        };
    }

    /**
     * The payload through the client's own Inquire validation, as the
     * service takes it.
     *
     * @param  array<string, mixed>  $project
     * @return InquiryInput
     *
     * @throws ValidationException
     */
    private function validated(User $client, array $project): array
    {
        // The site is asked once, beside the projects.
        $site = ['propertyType' => true, 'deliveryMethod' => true, 'addressId' => true, 'neededBy' => true];
        $request = StoreClientInquiryRequest::create('/inquire', 'POST', [
            ...array_intersect_key($project, $site),
            'projects' => [array_diff_key($project, $site)],
        ]);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->setUserResolver(fn (): User => $client);
        $request->validateResolved();

        return $request->inquiryInput();
    }

    /** The five --stages staff: each an active account holding its role. */
    private function resolveStaff(): bool
    {
        foreach (self::STAFF as $option => $role) {
            $email = $this->option($option);

            if (! is_string($email) || $email === '') {
                $this->error("--stages needs --{$option}=email.");

                return false;
            }

            $user = User::query()->where('email', $email)->where('is_active', true)->whereNull('archived_at')->first();

            if ($user === null || ! $user->hasRole($role->value)) {
                $this->error("{$email} is not an active {$role->value} account.");

                return false;
            }

            $this->staff[$option] = $user;
        }

        foreach (self::TEAMMATES as $option => [$role, $track, $assigned]) {
            $email = $this->option($option);

            if (! is_string($email) || $email === '') {
                continue;
            }

            $user = User::query()->where('email', $email)->where('is_active', true)->whereNull('archived_at')->first();

            if ($user === null || ! $user->hasRole($role->value)) {
                $this->error("{$email} is not an active {$role->value} account.");

                return false;
            }

            if ($user->is($this->staff[$assigned])) {
                $this->error("--{$option} has to be someone other than --{$assigned}.");

                return false;
            }

            $this->teammates[$track->value] = $user;
        }

        $email = $this->option('coordinator');

        if (is_string($email) && $email !== '') {
            $this->coordinator = User::query()->where('email', $email)->where('is_active', true)->whereNull('archived_at')->first();

            if ($this->coordinator === null || ! $this->coordinator->hasRole(Role::ServiceCoordinator->value)) {
                $this->error("{$email} is not an active service_coordinator account.");

                return false;
            }
        }

        return true;
    }

    /**
     * Marketing holds the client's lead, the one who marks their inquiries
     * won or lost: an unclaimed Regray Team thread is claimed by them, as
     * Inbox's Claim does. A lead someone else holds stays theirs, and stops
     * the command.
     */
    private function ensureLead(User $client): bool
    {
        $marketing = $this->staff['marketing'];
        $lead = Lead::query()->where('client_id', $client->id)->first();

        if ($lead === null) {
            $thread = app(ConversationRepositoryInterface::class)->findSupportFor($client)
                ?? app(SupportConversationService::class)->ensureFor($client);

            if ($thread->assigned_to === null) {
                app(AssignSupportConversationAction::class)->claim($marketing, $thread);
                $this->warn("{$client->email}'s Regray Team thread was unclaimed, so {$marketing->email} claimed it (a claim is permanent).");
            }

            $lead = Lead::query()->where('client_id', $client->id)->first();
        }

        if ($lead === null || $lead->marketing_user_id !== $marketing->id) {
            $holder = $lead === null ? null : User::query()->find($lead->marketing_user_id);
            $this->error("{$client->email}'s lead is held by ".($holder->email ?? 'someone else').", not {$marketing->email}. Name them with --marketing.");

            return false;
        }

        return true;
    }

    /**
     * The moves that take a new inquiry to `$target`, each with the track it
     * is on: marketing's decision, the group chat, then each track's moves in
     * the order the Update Status dialog allows.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function stepsTo(string $target): array
    {
        $won = [['decide', 'won'], ['group', 'create']];
        $quoted = [...$won, ['sales', 'quoted']];
        $approved = [...$quoted, ['sales', 'won'], ['group', 'add']];
        $partial = [...$approved, ['payment', 'awaiting'], ['payment', 'partial']];
        $paid = [...$approved, ['payment', 'awaiting'], ['payment', 'fully_paid']];

        return match ($target) {
            'pending' => [],
            'lost' => [['decide', 'lost']],
            'negotiation' => $won,
            'site_visited' => [...$won, ['sales', 'site_visited']],
            'on_hold' => [...$won, ['sales', 'on_hold']],
            'quoted' => $quoted,
            'revision' => [...$quoted, ['sales', 'revision']],
            'rejected' => [...$quoted, ['sales', 'rejected']],
            'awaiting' => [...$approved, ['payment', 'awaiting']],
            'partial' => $partial,
            'measure' => [...$partial, ['process', 'measure']],
            'production' => [...$paid, ['process', 'sourcing'], ['process', 'production']],
            'dispatched' => [...$paid, ['process', 'production'], ['process', 'ready'], ['process', 'dispatched']],
            'completed' => [...$paid, ['process', 'installation'], ['process', 'completed']],
            'for_refund' => [...$partial, ['sales', 'for_refund']],
            default => throw new InvalidArgumentException("There is no plan for {$target}."),
        };
    }

    /** Each move by the person whose move it is. */
    private function move(Inquiry $inquiry, User $client, string $target): void
    {
        // A round total, ₱80,000 to ₱950,000.
        $quoted = 500 * random_int(160, 1900);
        $paid = 0;
        $this->moves = [];

        foreach ($this->stepsTo($target) as [$track, $to]) {
            match ($track) {
                'decide' => DB::transaction(function () use ($inquiry, $to): void {
                    $locked = app(InquiryRepositoryInterface::class)->findByReferenceForUpdate($inquiry->reference)
                        ?? throw new RuntimeException("{$inquiry->reference} is gone.");
                    app(InquiryStatusService::class)->decide($locked, LeadStatus::from($to), $this->staff['marketing'], 'Test: marked '.$to.'.');
                }),
                'group' => $to === 'create'
                    ? app(CreateGroupAction::class)->execute(
                        $this->staff['marketing'],
                        $inquiry->reference.' '.mb_substr($inquiry->name, mb_strlen(self::NAME_PREFIX)),
                        [$this->staff['sales']->id, $this->staff['technical']->id],
                        $client->id,
                        $inquiry->id,
                    )
                    : DB::transaction(fn () => app(GroupConversationService::class)->addMembers(
                        app(ConversationRepositoryInterface::class)->groupForInquiry($inquiry->id) ?? throw new RuntimeException("{$inquiry->reference} has no group chat."),
                        $this->staff['sales'],
                        $this->staff['accounting']->id,
                        $this->staff['logistics']->id,
                    )),
                default => $this->update($inquiry, InquiryStatusTrack::from($track), $to, match ([$track, $to]) {
                    ['sales', 'quoted'] => $quoted,
                    ['sales', 'revision'] => $quoted = (int) (round($quoted * 0.95 / 500) * 500),
                    ['payment', 'awaiting'] => $quoted,
                    ['payment', 'partial'] => $paid = (int) (round($quoted / 2 / 500) * 500),
                    ['payment', 'fully_paid'] => $quoted - $paid,
                    default => null,
                }),
            };
        }

        if ($target === 'completed') {
            $this->logBackJob($inquiry);
        }
    }

    /**
     * A closed inquiry's first back job, logged by its coordinator, waiting
     * for sales to decide its scope: so the Backlog has one to work.
     */
    private function logBackJob(Inquiry $inquiry): void
    {
        $coordinator = User::query()->find($inquiry->refresh()->coordinator_id);

        if ($coordinator === null) {
            return;
        }

        app(WriteBackJobAction::class)->execute(fn (WrittenFiles $written): BackJob => app(BackJobService::class)->create(
            $coordinator,
            $inquiry->reference,
            'Test: loose tile',
            'Test: the client reports a tile by the door came loose.',
            [],
            $written,
        ));
    }

    /**
     * One Update Status move, by the track's own person: with a teammate for
     * the track, the assigned member and the teammate take turns, the
     * assigned one first.
     */
    private function update(Inquiry $inquiry, InquiryStatusTrack $track, string $to, ?int $amount): void
    {
        $turn = $this->moves[$track->value] = ($this->moves[$track->value] ?? 0) + 1;

        $by = match ($track) {
            InquiryStatusTrack::Sales => $this->staff['sales'],
            InquiryStatusTrack::Payment => $this->staff['accounting'],
            InquiryStatusTrack::Process => $this->staff['logistics'],
        };

        if ($turn % 2 === 0 && isset($this->teammates[$track->value])) {
            $by = $this->teammates[$track->value];
        }

        app(UpdateInquiryStatusAction::class)->execute(
            $by,
            $inquiry->reference,
            $track,
            $to,
            'Test: moved to '.str_replace('_', ' ', $to).'.',
            $this->files($track, $to, $inquiry->reference),
            $amount === null ? null : number_format($amount, 2, '.', ''),
            // A close names its coordinator: the one given, or the first there is.
            InquiryStatusRules::requiresCoordinator($track, $to) ? ($this->coordinator ?? app(CoordinatorService::class)->options()->first())?->id : null,
            // A quotation asks the studio's first owner, where there is one.
            QuotationApprovalRequests::owners()->orderBy('users.id')->value('users.id'),
            // A payment is a bank transfer, as most are.
            InquiryStatusRules::extraField($track, $to) === InquiryStatusRules::AMOUNT_RECEIVED ? PaymentMethod::BankTransfer : null,
        );

        if ($track === InquiryStatusTrack::Sales && in_array($to, ['quoted', 'revision'], true)) {
            $this->approveQuotation($inquiry, $by);
        }
    }

    /**
     * A quotation waits for the owner's approval; test data approves it at
     * once, as the owner it asked (else an admin, else the sales member who
     * sent it), so the later stages can go on.
     */
    private function approveQuotation(Inquiry $inquiry, User $sales): void
    {
        DB::transaction(function () use ($inquiry, $sales): void {
            $locked = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $approval = $locked->pendingQuotationApproval()->firstOrFail();
            $approver = $approval->approver()->first()
                ?? User::permission(Permission::InquiriesQuotationsApprove->value)->where('is_active', true)->orderBy('id')->first()
                ?? $sales;

            app(InquiryStatusUpdateService::class)->approveQuote($locked, $approval, $approver);
        });
    }

    /**
     * The files a move needs, one small PDF in each slot.
     *
     * @return array<string, list<UploadedFile>>
     */
    private function files(InquiryStatusTrack $track, string $to, string $reference): array
    {
        $files = [];

        foreach (InquiryStatusRules::requiredFiles($track, $to) as $group) {
            foreach ($group['slots'] as $slot) {
                $files[$slot['type']->value] = [new UploadedFile($this->pdf($slot['type']), "test-{$slot['type']->value}-{$reference}.pdf", 'application/pdf', null, true)];
            }
        }

        return $files;
    }

    /** A one-page PDF saying what it stands in for, written once per document type. */
    private function pdf(DocumentType $type): string
    {
        if (isset($this->pdfs[$type->value])) {
            return $this->pdfs[$type->value];
        }

        $text = 'TEST '.strtoupper(str_replace('_', ' ', $type->value)).' - not a real document';
        $stream = "BT /F1 18 Tf 72 720 Td ({$text}) Tj ET";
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

        $path = tempnam(sys_get_temp_dir(), 'test-inquiry-');

        if ($path === false) {
            throw new RuntimeException('Could not write a test PDF to the temporary directory.');
        }
        file_put_contents($path, $pdf);

        return $this->pdfs[$type->value] = $path;
    }
}
