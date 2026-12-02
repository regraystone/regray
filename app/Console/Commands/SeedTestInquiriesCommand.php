<?php

namespace App\Console\Commands;

use App\Actions\Inquiry\CreateInquiryAction;
use App\Enums\DeliveryMethod;
use App\Enums\DetailAnswerType;
use App\Enums\DetailFieldScope;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Http\Requests\Inquiry\StoreClientInquiryRequest;
use App\Models\Brand;
use App\Models\ClientAddress;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\Service;
use App\Models\Stone;
use App\Models\User;
use App\Services\ScheduleService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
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

    protected $signature = 'inquiries:seed-test
                            {--client= : The email of the client account the inquiries are for}
                            {--count=25 : How many inquiries to create}
                            {--with-emails : Send the client the "inquiry received" emails}';

    protected $description = 'Create pending test inquiries on a client account, as if the client sent them. Remove them with inquiries:clear-test.';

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

        $this->info("Creating {$count} pending test inquiries for {$client->email}.");

        $created = 0;

        for ($index = 0; $index < $count; $index++) {
            $project = $candidates[$index % count($candidates)];
            $neededBy = now(ScheduleService::timezone())->addDays(max(14, $project['lead_days']) + $index)->toDateString();

            try {
                $inquiry = $createInquiry->execute($client, $this->validated($client, $project['payload']($index + 1, $neededBy)))[0];
                $created++;

                $this->line(sprintf('  %-9s %-9s %s', $inquiry->reference, $inquiry->status->label(), $inquiry->name));
            } catch (ValidationException $exception) {
                $this->warn('  #'.($index + 1).' refused: '.implode(' ', $exception->validator->errors()->all()));
            } catch (Throwable $exception) {
                $this->warn('  #'.($index + 1)." failed: {$exception->getMessage()}");
            }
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
        $request = StoreClientInquiryRequest::create('/inquire', 'POST', ['projects' => [$project]]);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));
        $request->setUserResolver(fn (): User => $client);
        $request->validateResolved();

        return $request->inquiryInput();
    }
}
