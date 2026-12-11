<?php

namespace App\Http\Requests\Inquiry;

use App\Data\FurnitureSize;
use App\Data\PhAddress;
use App\Data\SizeMeasurement;
use App\Data\ThicknessMeasurement;
use App\Enums\DeliveryMethod;
use App\Enums\DetailAnswerType;
use App\Enums\DetailFieldScope;
use App\Enums\PropertyType;
use App\Http\Requests\Concerns\ValidatesPhAddress;
use App\Models\Brand;
use App\Models\ClientAddress;
use App\Models\DetailField;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\Service;
use App\Models\Stone;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Rules\MeasurementRule;
use App\Services\ScheduleService;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Mirrors `inquirySchema` in resources/js/lib/inquiry-schema.ts, field for
 * field: the keys are the form's own (`serviceId`, `stones.*.stoneId`,
 * `neededBy`), so an error at `projects.0.stones.1.quantity` is the same path
 * the page already knows how to point at.
 *
 * What else a project is asked depends on its service
 * (`service_detail_fields`), so those rules are built per project from the
 * service it names: a stone row answers only the stone-scope questions its
 * service lists (`quantity`, `slabSize`, `thickness`, `edge`, `finish`) and
 * must leave out the rest (only the slab services ask how many pieces, a slab
 * size and a thickness),
 * and the project-scope answers arrive as `answers.{slug}`, each checked
 * against its answer type, whether it is required and, for a closed list, its
 * options. A suggestion is never checked: a free entry is accepted only where
 * the question allows one, and then only by its type. A slab size or
 * thickness is a measurement ("160 x 320 cm", "20 mm", MeasurementRule): any
 * well-formed one stands, not only the stone's own options, since Other takes
 * any. A service that asks for
 * no stones (Installation Only) takes none, and no Help me choose either. The
 * messages are worded from the question's name, as the page words them.
 *
 * Every project names at least one brand the client would like (`brands`, by
 * slug). Which brands are named never limits the service.
 *
 * The site is asked once for the whole inquiry, at the top level: one place,
 * one date, one way of getting it, whatever its projects. It follows the
 * projects' services, read from them and never from the request:
 *
 * - `propertyType` (residential or commercial) when any service asks it
 *   (`asks_property_type`; the furniture services do not), none otherwise;
 * - `neededBy`, at least the longest of their lead times away;
 * - `deliveryMethod` when any project is delivered or picked up
 *   (`delivery_or_pickup`); none when every project is installed;
 * - an address for a delivery, and whenever a project is installed; none for
 *   a pickup with nothing installed.
 *
 * The address comes one of two ways (addressSource()): a client picks one of
 * their own saved addresses (`addressId`), and staff enter one with the
 * address picker (`address`, PSGC codes, ValidatesPhAddress). The inquiry
 * keeps a copy of it either way.
 *
 * @phpstan-import-type InquiryInput from \App\Services\InquiryService
 */
class StoreInquiryRequest extends FormRequest
{
    use ValidatesPhAddress;

    /** Where a project's address comes from: the client's address book, or the address picker. */
    public const ADDRESS_FROM_BOOK = 'book';

    public const ADDRESS_FROM_PICKER = 'picker';

    /** The most brands one project may name: every active brand, with room to spare. */
    private const BRANDS_MAX = 50;

    /** The largest number an answer's `number_value` holds (decimal 12,2). */
    private const NUMBER_MAX = '9999999999.99';

    /** The longest free text an answer's `text_value` holds. */
    private const TEXT_MAX = 255;

    /** How far ahead a project's date may be, in years: further is taken for a typo. */
    public const DEADLINE_YEARS_MAX = 2;

    /** What a service with an installation says with no application; inquiry-flow.ts says the same. */
    public const APPLICATION_MISSING = 'Choose the application.';

    /** @var Collection<string, Service>|null */
    private ?Collection $services = null;

    /** @var Collection<int, DetailField>|null */
    private ?Collection $questions = null;

    /** The inquiry's address, once checked; null for a pickup with nothing installed. */
    private ?PhAddress $siteAddress = null;

    /** The route middleware decides access before this request is resolved. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $limits = config('inquiry.limits');
        $rules = [
            'projects' => ['required', 'array', 'min:1', 'max:'.$limits['projects']],
            'projects.*.name' => ['required', 'string', 'max:'.$limits['name']],

            // Whether it is still offered is after()'s, since an edit may keep its own.
            // An application (Flooring…) is asked under a service, not as one.
            'projects.*.serviceId' => ['required', 'string', Rule::exists('services', 'slug')->where('is_application', false)],
            // The application a service with an installation asks; whether it is asked is after()'s.
            'projects.*.applicationId' => ['nullable', 'string', Rule::exists('services', 'slug')->where('is_application', true)],

            'projects.*.stoneAdvice' => ['nullable', 'boolean'],
            'projects.*.stones' => ['nullable', 'array', 'max:'.$limits['stone_rows']],
            // An edit may keep a stone it already has, no longer shown or not (after() says when).
            'projects.*.stones.*.stoneId' => [
                'required', 'string',
                Rule::exists('stones', 'slug')->where(fn ($stones) => $stones
                    ->where(fn ($shown) => $shown->where('is_active', true)->whereNull('deleted_at')
                        ->whereIn('brand_id', Brand::query()->notArchived()->select('id')))
                    ->orWhereIn('slug', $this->heldStoneSlugs())),
            ],
            'projects.*.answers' => ['nullable', 'array'],
            // A custom choice's description, by question slug (checkCustomAnswers()).
            'projects.*.customAnswers' => ['nullable', 'array'],
            'projects.*.customAnswers.*' => ['nullable', 'string'],

            'projects.*.brands' => ['nullable', 'array', 'max:'.self::BRANDS_MAX],
            // No `distinct` here: across `projects.*` it would compare every project's brands, so two products with the same brand would be refused. brandsChosenOnce() checks each project on its own.
            'projects.*.brands.*' => ['string', Rule::exists('brands', 'slug')->where(fn ($brands) => $brands
                ->where(fn ($shown) => $shown->where('is_active', true)->whereNull('archived_at'))
                ->orWhereIn('slug', $this->heldBrandSlugs()))],
            // The site, once for the inquiry. Required where a project's service asks it (after()).
            'propertyType' => ['nullable', Rule::enum(PropertyType::class)],

            // Whether it is asked, and the address with it, is the services': see after().
            'deliveryMethod' => ['nullable', Rule::enum(DeliveryMethod::class)],
            ...$this->addressSource() === self::ADDRESS_FROM_BOOK
                ? [
                    'addressId' => ['nullable', 'integer'],
                    'keepAddress' => ['nullable', 'boolean'],
                    'address' => ['prohibited'],
                ]
                : [
                    ...$this->phAddressRules('address', required: false),
                    'addressId' => ['prohibited'],
                    'keepAddress' => ['prohibited'],
                ],
            'neededBy' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now(ScheduleService::timezone())->addYears(self::DEADLINE_YEARS_MAX)->toDateString()],
            'projects.*.notes' => ['nullable', 'string', 'max:'.$limits['notes']],

            'projects.*.attachments' => ['nullable', 'array', 'max:'.$limits['files']],
            'projects.*.attachments.*' => [
                'file',
                'mimes:'.implode(',', $limits['file_extensions']),
                'max:'.$limits['file_kilobytes'],
            ],
        ];

        foreach ($this->projectsInput() as $index => $project) {
            $service = $this->serviceOf($project);

            if ($service !== null) {
                $rules = [...$rules, ...$this->serviceRules("projects.{$index}", $service, $this->projectServiceOf($project))];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $limits = config('inquiry.limits');
        $messages = [
            'projects.required' => 'Add at least one project.',
            'projects.min' => 'Add at least one project.',
            'projects.max' => 'Send up to '.$limits['projects'].' projects at a time.',
            'projects.*.name.required' => 'Give this project a name.',
            'projects.*.name.max' => "Keep the project name to {$limits['name']} characters or fewer.",
            'projects.*.serviceId.required' => 'Choose what you need.',
            'projects.*.serviceId.exists' => 'That choice is no longer available.',
            'projects.*.applicationId.exists' => 'That application is no longer available.',
            'projects.*.stones.max' => "A project can have up to {$limits['stone_rows']} stone rows.",
            'projects.*.stones.prohibited' => 'This service needs no stones.',
            'projects.*.stones.*.stoneId.exists' => 'That stone is no longer available.',
            'projects.*.stones.*.quantity.required' => 'Enter how many pieces you need.',
            'projects.*.stones.*.quantity.integer' => 'Quantity has to be a whole number of pieces.',
            'projects.*.stones.*.quantity.min' => "Enter at least {$limits['quantity_min']} piece.",
            'projects.*.stones.*.quantity.max' => "Enter {$limits['quantity_max']} pieces or fewer.",
            'projects.*.stones.*.quantity.prohibited' => 'This service does not ask how many pieces.',
            'projects.*.stones.*.backlit.boolean' => 'Choose Yes or No.',
            'projects.*.stones.*.backlit.prohibited' => 'This service does not ask whether a stone is backlit.',
            'projects.*.answers.array' => 'This service does not ask that.',
            'projects.*.answers.prohibited' => 'This service does not ask that.',
            'projects.*.brands.max' => 'Choose fewer brands.',
            'projects.*.brands.*.exists' => 'That brand is no longer available.',
            'propertyType.Illuminate\Validation\Rules\Enum' => 'Choose residential or commercial.',
            'deliveryMethod.Illuminate\Validation\Rules\Enum' => 'Choose how you would like to get it.',
            'addressId.integer' => 'Choose one of your saved addresses.',
            'addressId.prohibited' => 'Enter the address with the address picker.',
            'keepAddress.prohibited' => 'Enter the address with the address picker.',
            'address.prohibited' => 'Choose one of your saved addresses.',
            ...$this->phAddressMessages('address'),
            'neededBy.after_or_equal' => 'Target deadline cannot be in the past.',
            'neededBy.before_or_equal' => 'Choose a date within the next '.self::DEADLINE_YEARS_MAX.' years.',
            'neededBy.date_format' => 'Choose a date from the calendar.',
            'projects.*.notes.max' => "Keep the notes to {$limits['notes']} characters or fewer.",
            'projects.*.attachments.max' => "You can attach up to {$limits['files']} files.",
            'projects.*.attachments.*.mimes' => 'Attachments must be PDF, PNG, JPG or JPEG.',
            'projects.*.attachments.*.max' => 'Attachments must be 10 MB or smaller.',
        ];

        // How many pieces keeps its own words, above.
        foreach ($this->questions()->reject(fn (DetailField $field): bool => $field->slug === DetailField::QUANTITY) as $field) {
            $key = $field->scope === DetailFieldScope::Stone
                ? 'projects.*.stones.*.'.$field->stoneInputKey()
                : "projects.*.answers.{$field->slug}";

            foreach ($this->questionMessages($field) as $rule => $message) {
                $messages["{$key}.{$rule}"] = $message;
            }
        }

        return $messages;
    }

    /**
     * Each project names a brand at most once. Products in one request may
     * share a brand: two Regray Stone products are two projects, not a
     * repeat.
     *
     * @return Closure(Validator): void
     */
    private function brandsChosenOnce(): Closure
    {
        return function (Validator $validator): void {
            foreach ((array) $this->input('projects', []) as $index => $project) {
                $brands = is_array($project) && is_array($project['brands'] ?? null) ? $project['brands'] : [];

                if (count($brands) !== count(array_unique($brands, SORT_REGULAR))) {
                    $validator->errors()->add("projects.{$index}.brands", 'That brand is already chosen.');
                }
            }
        };
    }

    /**
     * The rules that depend on what the project is for.
     *
     * A project needs a stone, or a stone left to Regray to recommend, unless
     * its service asks for none; then it may not ask for a recommendation
     * either. A service no longer offered, or whose service type is not, is
     * refused unless this inquiry already has it (heldServiceSlugs()).
     *
     * Every stone has to be offered for the project's service: shown on
     * Regray, its primary type linked to the service and switched on. The
     * error is on the stone's row. An edit that keeps its service keeps the
     * stones it already has (heldStoneSlugs()) whatever has changed since: a
     * stone switched off, archived, of an archived brand, or of a type the
     * service no longer takes. Changing the service holds none.
     *
     * An answer that means "same as the stone" (`links_to_stone`) needs a stone
     * row to be the same as, so it is refused while Regray is to recommend one.
     *
     * The inquiry needs a date, because sending it books it as a schedule,
     * for 10:00, when the showroom opens. The site is checked once the
     * projects are (checkSite()).
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            $this->brandsChosenOnce(),
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $projects = $this->projectsInput();
                $held = $this->heldServiceSlugs();
                $heldStones = $this->heldStoneSlugs();
                $shownStones = $this->shownStoneSlugsFor($projects);
                $stoneTypeIds = $this->stoneTypeIdsFor($projects);
                $stoneBrands = $this->stoneBrandSlugsFor($projects);
                $stoneThicknesses = $this->stoneThicknessKeysFor($projects);

                foreach ($projects as $index => $project) {
                    /** @var Service $service */
                    $service = $this->serviceOf($project);
                    $application = $this->applicationOf($project);
                    $asksForAdvice = filter_var($project['stoneAdvice'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    if (! $service->isOffered() && ! in_array($service->slug, $held, true)) {
                        $validator->errors()->add("projects.{$index}.serviceId", 'That choice is no longer available.');
                    }

                    $this->checkApplication($validator, $index, $project, $service, $application);

                    // A new stone's type has to be switched on; an inactive one is off the Inquire page.
                    // An application is made from its own types, where it lists any.
                    $madeFrom = $application !== null && $application->stoneTypes->isNotEmpty() ? $application : $service;
                    $linked = $madeFrom->stoneTypes->where('is_active', true)->modelKeys();
                    // The stones it already has stay while it keeps its service, whatever has changed since.
                    $keepsService = in_array($service->slug, $held, true);
                    // The Brand answer keeps the stones to those brands.
                    $chosenBrands = (array) ($project['brands'] ?? []);

                    foreach ($project['stones'] ?? [] as $row => $stone) {
                        if ($keepsService && in_array($stone['stoneId'], $heldStones, true)) {
                            continue;
                        }

                        if (! in_array($stone['stoneId'], $shownStones, true)) {
                            $validator->errors()->add("projects.{$index}.stones.{$row}.stoneId", 'That stone is no longer available.');
                        } elseif (! in_array($stoneTypeIds[$stone['stoneId']] ?? null, $linked, true)) {
                            $validator->errors()->add("projects.{$index}.stones.{$row}.stoneId", 'That stone is not offered for this service.');
                        } elseif ($chosenBrands !== [] && ! in_array($stoneBrands[$stone['stoneId']] ?? null, $chosenBrands, true)) {
                            $validator->errors()->add("projects.{$index}.stones.{$row}.stoneId", "That stone isn't from the brands you chose.");
                        }
                    }

                    $this->checkThicknesses($validator, $index, $project, $service, $keepsService ? $heldStones : [], $stoneThicknesses);

                    $this->checkBrands($validator, $index, $project);

                    if (! $service->requires_stones && $asksForAdvice) {
                        $validator->errors()->add("projects.{$index}.stoneAdvice", 'This service needs no stones.');
                    }

                    if ($service->requires_stones && empty($project['stones']) && ! $asksForAdvice) {
                        $validator->errors()->add("projects.{$index}.stones", 'Select at least one stone.');
                    }

                    foreach ($this->projectQuestions($application ?? $service) as $field) {
                        $option = $field->closedOptions()->firstWhere('slug', $project['answers'][$field->slug] ?? null);

                        if ($option?->links_to_stone && empty($project['stones'])) {
                            $validator->errors()->add("projects.{$index}.answers.{$field->slug}", "{$option->name} needs a stone. Choose another ".Str::lower($field->name).'.');
                        }
                    }

                    $this->checkCustomAnswers($validator, $index, $project, $application ?? $service);
                    $this->checkSizeByShape($validator, $index, $project, $application ?? $service);
                }

                $this->checkSite($validator, array_values(array_map(fn (array $project): Service => $this->serviceOf($project) ?? throw new \LogicException('Checked above.'), $projects)));
            },
        ];
    }

    /**
     * The site, once for the inquiry, from what its projects' services ask:
     * residential or commercial, a date at least the longest lead time away,
     * how it is got, and where.
     *
     * @param  list<Service>  $services
     */
    private function checkSite(Validator $validator, array $services): void
    {
        $asks = fn (callable $test): bool => array_any($services, $test);

        if ($asks(fn (Service $service): bool => (bool) $service->asks_property_type) && ! filled($this->input('propertyType'))) {
            $validator->errors()->add('propertyType', 'Choose residential or commercial.');
        }

        if (empty($this->input('neededBy'))) {
            $validator->errors()->add('neededBy', 'Say when this is needed.');
        } else {
            $this->checkLeadTime($validator, max(0, ...array_map(fn (Service $service): int => (int) $service->lead_days, $services)));
        }

        $this->checkFulfillment(
            $validator,
            asksMethod: $asks(fn (Service $service): bool => $service->fulfillment->asksDeliveryMethod()),
            installed: $asks(fn (Service $service): bool => ! $service->fulfillment->asksDeliveryMethod()),
        );
    }

    /**
     * A service with an installation (`has_applications`) names one of its
     * type's applications, offered unless the inquiry being edited already
     * has it (heldApplicationSlugs()); any other service names none.
     *
     * @param  array<string, mixed>  $project
     */
    private function checkApplication(Validator $validator, int $index, array $project, Service $service, ?Service $application): void
    {
        $sent = filled($project['applicationId'] ?? null);

        if (! $service->asksApplication()) {
            if ($sent) {
                $validator->errors()->add("projects.{$index}.applicationId", 'This service has no applications to choose.');
            }

            return;
        }

        if ($application === null) {
            $validator->errors()->add("projects.{$index}.applicationId", $sent ? 'That application is not offered for this service.' : self::APPLICATION_MISSING);

            return;
        }

        if (! $application->isOffered() && ! in_array($application->slug, $this->heldApplicationSlugs(), true)) {
            $validator->errors()->add("projects.{$index}.applicationId", 'That application is no longer available.');
        }
    }

    /**
     * A thickness is picked from the ones the row's stone comes in, unless the
     * question takes one of the client's own (`allows_custom`). A stone that
     * lists none takes Regray's advice instead (DetailField::THICKNESS_ADVICE),
     * and only then. A stone an edit keeps (`$heldStones`) keeps whatever
     * thickness it had.
     *
     * @param  array<string, mixed>  $project
     * @param  list<string>  $heldStones
     * @param  array<string, list<string>>  $stoneThicknesses
     */
    private function checkThicknesses(Validator $validator, int $index, array $project, Service $service, array $heldStones, array $stoneThicknesses): void
    {
        $field = $service->detailFields->firstWhere('slug', DetailField::THICKNESS);

        if ($field === null || $field->allows_custom) {
            return;
        }

        foreach ($project['stones'] ?? [] as $row => $stone) {
            $written = $stone['thickness'] ?? null;

            if (! is_string($written) || $written === '' || in_array($stone['stoneId'], $heldStones, true)) {
                continue;
            }

            $listed = $stoneThicknesses[$stone['stoneId']] ?? [];
            $fits = $written === DetailField::THICKNESS_ADVICE
                ? $listed === []
                : in_array(ThicknessMeasurement::parse($written)?->key(), $listed, true);

            if (! $fits) {
                $validator->errors()->add("projects.{$index}.stones.{$row}.thickness", 'Choose the thickness from the list.');
            }
        }
    }

    /**
     * The thicknesses each stone the projects name comes in, as keys ("20-mm").
     *
     * @param  array<int, array<string, mixed>>  $projects
     * @return array<string, list<string>>
     */
    private function stoneThicknessKeysFor(array $projects): array
    {
        $slugs = [];

        foreach ($projects as $project) {
            foreach ($project['stones'] ?? [] as $stone) {
                $slugs[] = $stone['stoneId'];
            }
        }

        return Stone::query()->withTrashed()->whereIn('slug', array_unique($slugs))->with('thicknesses')->get()
            ->mapWithKeys(fn (Stone $stone): array => [$stone->slug => array_values($stone->thicknesses->map(fn (Thickness $thickness): string => $thickness->key)->all())])
            ->all();
    }

    /**
     * A custom choice ("Custom shape") has to be described: its description
     * comes as `customAnswers.{slug}`, at most TEXT_MAX characters. Any other
     * choice takes none, so one sent with it is ignored (inquiryInput()). A
     * refusal is shown on the question itself, as the page shows the box
     * under it.
     *
     * @param  array<string, mixed>  $project
     */
    private function checkCustomAnswers(Validator $validator, int $index, array $project, Service $service): void
    {
        foreach ($this->projectQuestions($service) as $field) {
            $picked = $project['answers'][$field->slug] ?? null;
            $option = $field->answer_type === DetailAnswerType::Choice && is_string($picked) ? $field->closedOption($picked) : null;

            if ($option === null || ! $option->is_custom) {
                continue;
            }

            $text = trim((string) ($project['customAnswers'][$field->slug] ?? ''));

            if ($text === '') {
                $validator->errors()->add("projects.{$index}.answers.{$field->slug}", 'Describe your '.Str::lower($option->name).'.');
            } elseif (mb_strlen($text) > self::TEXT_MAX) {
                $validator->errors()->add("projects.{$index}.answers.{$field->slug}", 'Keep the description to '.self::TEXT_MAX.' characters or fewer.');
            }
        }
    }

    /**
     * Where a service asks both the table shape and the furniture size, the
     * size is written the way the shape asks it (FurnitureSize): a round
     * table's diameter, or width x length. A shape that asks it in the
     * client's own words, or no shape yet, leaves it free; so does a size an
     * edit already has.
     *
     * @param  array<string, mixed>  $project
     */
    private function checkSizeByShape(Validator $validator, int $index, array $project, Service $service): void
    {
        $asked = $this->projectQuestions($service)->keyBy('slug');
        $shape = $asked->get(DetailField::TABLE_SHAPE);
        $size = trim((string) ($project['answers'][DetailField::SIZE] ?? ''));
        $picked = $project['answers'][DetailField::TABLE_SHAPE] ?? null;

        if ($shape === null || ! $asked->has(DetailField::SIZE) || $size === '' || ! is_string($picked)) {
            return;
        }

        $kind = $shape->closedOption($picked)?->size_kind;

        if ($kind === null || in_array($size, $this->heldAnswers()[DetailField::SIZE] ?? [], true)) {
            return;
        }

        $problem = FurnitureSize::problem($kind, $size);

        if ($problem !== null) {
            $validator->errors()->add("projects.{$index}.answers.".DetailField::SIZE, $problem);
        }
    }

    /**
     * A service that takes time to make (`lead_days`) can't be asked for
     * sooner: the date is at least that many days from today, in the
     * showroom's time zone. An edit may keep the date it already has
     * (heldDeadline()).
     *
     * `$lead` is the longest of the projects' services'.
     */
    private function checkLeadTime(Validator $validator, int $lead): void
    {
        $date = $this->input('neededBy');

        if (! is_string($date) || $date === '' || $lead === 0 || $date === $this->heldDeadline()) {
            return;
        }

        if ($date < now(ScheduleService::timezone())->addDays($lead)->toDateString()) {
            $validator->errors()->add('neededBy', self::leadTimeMessage($lead));
        }
    }

    /** What the page says of a date sooner than a service's lead time; inquiry-flow.ts words it the same. */
    public static function leadTimeMessage(int $days): string
    {
        return 'Choose a date at least '.$days.' '.($days === 1 ? 'day' : 'days').' from today.';
    }

    /**
     * At least one brand.
     *
     * @param  array<string, mixed>  $project
     */
    private function checkBrands(Validator $validator, int $index, array $project): void
    {
        if (! is_array($project['brands'] ?? null) || $project['brands'] === []) {
            $validator->errors()->add("projects.{$index}.brands", 'Choose at least one brand.');
        }
    }

    /**
     * How the work reaches the client: a method when any project is
     * delivered or picked up (`$asksMethod`), none when every one is
     * installed. An address for a delivery and wherever a project is
     * installed (`$installed`); none for a pickup with nothing installed.
     */
    private function checkFulfillment(Validator $validator, bool $asksMethod, bool $installed): void
    {
        $method = DeliveryMethod::tryFrom((string) $this->input('deliveryMethod', ''));

        if ($asksMethod && $method === null) {
            $validator->errors()->add('deliveryMethod', 'Choose how you would like to get it.');

            return;
        }

        if (! $asksMethod && $method !== null) {
            $validator->errors()->add('deliveryMethod', 'Everything here is installed on site, so there is no delivery method to choose.');

            return;
        }

        if ($method === DeliveryMethod::Pickup && ! $installed) {
            if ($this->sentAddress()) {
                $validator->errors()->add('address', 'A pickup needs no address.');
            }

            return;
        }

        $this->siteAddress = $this->addressSource() === self::ADDRESS_FROM_BOOK
            ? $this->addressFromBook($validator, ! $installed)
            : $this->addressFromPicker($validator, ! $installed);
    }

    private function sentAddress(): bool
    {
        return ! empty($this->input('address')) || ! empty($this->input('addressId')) || filter_var($this->input('keepAddress', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * One of the client's own saved addresses, or, when editing, the address
     * the inquiry already has (`keepAddress`).
     */
    private function addressFromBook(Validator $validator, bool $isDelivery): ?PhAddress
    {
        if (filter_var($this->input('keepAddress', false), FILTER_VALIDATE_BOOLEAN)) {
            $held = $this->heldAddress();

            if ($held === null) {
                $validator->errors()->add('addressId', 'Choose one of your saved addresses.');
            }

            return $held;
        }

        $id = $this->input('addressId');

        if ($id === null || $id === '') {
            $validator->errors()->add('addressId', $isDelivery ? 'Choose the delivery address.' : 'Choose the installation address.');

            return null;
        }

        $saved = ClientAddress::query()->where('user_id', $this->user()?->id)->whereKey((int) $id)->first();

        if ($saved === null) {
            $validator->errors()->add('addressId', 'That address is no longer in your address book. Choose another.');

            return null;
        }

        return $saved->address();
    }

    /** The address staff entered with the address picker, checked as places. */
    private function addressFromPicker(Validator $validator, bool $isDelivery): ?PhAddress
    {
        if (! is_array($this->input('address'))) {
            $validator->errors()->add('address', $isDelivery ? 'Enter the delivery address.' : 'Enter the installation address.');

            return null;
        }

        return $this->checkPhAddress($validator, 'address');
    }

    /**
     * Where a client's own addresses come from: the address book. Staff
     * requests enter one with the picker.
     */
    protected function addressSource(): string
    {
        return self::ADDRESS_FROM_PICKER;
    }

    /** The address the inquiry being edited already has, which an edit may keep. A new inquiry has none. */
    protected function heldAddress(): ?PhAddress
    {
        return null;
    }

    /**
     * The services a project may keep although they are no longer offered: an edit
     * answers with the ones its inquiry already has. A new inquiry has none.
     *
     * @return list<string>
     */
    protected function heldServiceSlugs(): array
    {
        return [];
    }

    /**
     * The applications a project may keep although they are no longer
     * offered: an edit's own. A new inquiry has none.
     *
     * @return list<string>
     */
    protected function heldApplicationSlugs(): array
    {
        return [];
    }

    /**
     * The stones a project may keep although they are no longer offered: an
     * edit's own, while it keeps its service. A new inquiry has none.
     *
     * @return list<string>
     */
    protected function heldStoneSlugs(): array
    {
        return [];
    }

    /**
     * The brands a project may keep although they are no longer offered: an
     * edit's own. A new inquiry has none.
     *
     * @return list<string>
     */
    protected function heldBrandSlugs(): array
    {
        return [];
    }

    /**
     * The date a project may keep although it is now sooner than its
     * service's lead time: an edit's own (`Y-m-d`). A new inquiry has none.
     */
    protected function heldDeadline(): ?string
    {
        return null;
    }

    /**
     * The answers a project may keep although they are no longer offered, by
     * question slug: an edit's own edge profiles and finishes (by name) and
     * project answers (as the form sends them), since switched off, archived
     * or taken off the list. A new inquiry has none.
     *
     * @return array<string, list<string>>
     */
    protected function heldAnswers(): array
    {
        return [];
    }

    /**
     * The projects as sent, before validation has had its say: only the
     * entries that are arrays, by their index.
     *
     * @return array<int, array<string, mixed>>
     */
    private function projectsInput(): array
    {
        $projects = $this->input('projects', []);

        return is_array($projects) ? array_filter($projects, 'is_array') : [];
    }

    /**
     * The service a project names, with what its rules need, or null when it
     * names none that exists.
     *
     * @param  array<string, mixed>  $project
     */
    private function serviceOf(array $project): ?Service
    {
        $slug = $project['serviceId'] ?? null;

        return is_string($slug) ? $this->namedServices()->get($slug) : null;
    }

    /**
     * The application a project names, when its service asks one and it is
     * one of that service's type's: null otherwise (after() says why).
     *
     * @param  array<string, mixed>  $project
     */
    private function applicationOf(array $project): ?Service
    {
        $service = $this->serviceOf($project);
        $slug = $project['applicationId'] ?? null;

        if ($service === null || ! $service->has_applications || ! is_string($slug)) {
            return null;
        }

        $application = $this->namedServices()->get($slug);

        return $application !== null && $application->is_application && $application->service_type_id === $service->service_type_id
            ? $application
            : null;
    }

    /**
     * The service a project's own questions are asked by: its application,
     * where it names one, or its service. Each stone is still asked what the
     * service asks of a stone (serviceRules()).
     *
     * @param  array<string, mixed>  $project
     */
    private function projectServiceOf(array $project): ?Service
    {
        return $this->applicationOf($project) ?? $this->serviceOf($project);
    }

    /**
     * Every service and application the projects name, by slug, with what
     * their rules need, read once.
     *
     * @return Collection<string, Service>
     */
    private function namedServices(): Collection
    {
        return $this->services ??= Service::query()
            ->with(['serviceType', 'applications', 'stoneTypes:stone_types.id,stone_types.is_active', 'detailFields.options.services:services.id'])
            ->whereIn('slug', array_values(array_unique(array_filter([
                ...array_column($this->projectsInput(), 'serviceId'),
                ...array_column($this->projectsInput(), 'applicationId'),
            ], 'is_string'))))
            ->get()
            ->keyBy('slug');
    }

    /**
     * Every question a service can ask, for the messages.
     *
     * @return Collection<int, DetailField>
     */
    private function questions(): Collection
    {
        return $this->questions ??= DetailField::query()->orderBy('sort_order')->get();
    }

    /**
     * The project-scope questions a service asks, in order.
     *
     * @return Collection<int, DetailField>
     */
    private function projectQuestions(Service $service): Collection
    {
        return $service->detailFields
            ->filter(fn (DetailField $field): bool => $field->scope === DetailFieldScope::Project)
            ->values();
    }

    /**
     * The rules a project's service adds: which stone-row answers it takes,
     * whether it takes stones at all, and its project answers.
     *
     * @return array<string, array<int, mixed>>
     */
    private function serviceRules(string $prefix, Service $service, ?Service $projectService = null): array
    {
        $rules = [];
        $asked = $service->detailFields->keyBy('slug');
        // The project's own questions: its application's, where it names one.
        $projectService ??= $service;

        if (! $service->requires_stones) {
            $rules["{$prefix}.stones"] = ['prohibited'];
        }

        foreach (DetailField::STONE_INPUT_KEYS as $slug => $key) {
            $field = $asked->get($slug);

            $rules["{$prefix}.stones.*.{$key}"] = $field === null
                ? ['prohibited']
                : [$field->isRequiredByService() ? 'required' : 'nullable', ...$this->answerRules($field, $service)];
        }

        // Whether a stone is backlit, where the service (and its application) asks it. A stone
        // whose type cannot be backlit keeps no answer (inquiryInput()), so the page may send one for every row.
        $rules["{$prefix}.stones.*.backlit"] = $service->asksBacklit($projectService === $service ? null : $projectService)
            ? ['nullable', 'boolean']
            : ['prohibited'];

        $questions = $this->projectQuestions($projectService);

        $rules["{$prefix}.answers"] = $questions->isEmpty()
            ? ['prohibited']
            : ['nullable', 'array:'.$questions->pluck('slug')->implode(',')];

        foreach ($questions as $field) {
            $rules["{$prefix}.answers.{$field->slug}"] = [$field->isRequiredByService() ? 'required' : 'nullable', ...$this->answerRules($field, $projectService)];
        }

        return $rules;
    }

    /**
     * What one answer has to be, by its question's answer type. A closed list
     * is checked against its active options (edge profile and finish against
     * their own tables, by name, neither switched off nor archived; a
     * question's own choices against those offered for the service); a free
     * entry only by its type. An edit may also keep the answer it already has
     * (heldAnswers()), offered or not.
     *
     * @return list<mixed>
     */
    private function answerRules(DetailField $field, Service $service): array
    {
        if ($field->slug === DetailField::QUANTITY) {
            $limits = config('inquiry.limits');

            return ['integer', 'min:'.$limits['quantity_min'], 'max:'.$limits['quantity_max']];
        }

        if ($field->slug === DetailField::THICKNESS) {
            // A thickness, or Regray's advice for a stone that lists none (checkThicknesses()).
            return ['string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== DetailField::THICKNESS_ADVICE) {
                    MeasurementRule::thickness()->validate($attribute, $value, $fail);
                }
            }];
        }

        if ($field->isMeasurement()) {
            return ['string', MeasurementRule::slabSize()];
        }

        $held = $this->heldAnswers()[$field->slug] ?? [];

        if ($field->answersFromCatalog()) {
            $table = $field->slug === DetailField::EDGE_PROFILE ? 'edge_profiles' : 'finishes';

            // Archived from its Products page is no longer offered, as switched off isn't.
            return ['string', Rule::exists($table, 'name')->where(fn ($rows) => $rows
                ->where(fn ($offered) => $offered->where('is_active', true)->whereNull('deleted_at'))
                ->orWhereIn('name', $held))];
        }

        $listed = $field->allows_custom ? [] : [Rule::in([...$field->suggestions()->pluck('name')->all(), ...$held])];

        return match ($field->answer_type) {
            DetailAnswerType::Text => ['string', 'max:'.self::TEXT_MAX, ...$listed],
            DetailAnswerType::Number => ['numeric', 'gt:0', 'max:'.self::NUMBER_MAX, ...$listed],
            DetailAnswerType::Choice => ['string', Rule::in([...$field->closedOptions($service->id)->pluck('slug')->all(), ...$held])],
            DetailAnswerType::Boolean => ['boolean'],
        };
    }

    /**
     * What the page says when an answer is refused, worded from the
     * question's name. inquiry-schema.ts words them the same way.
     *
     * @return array<string, string>
     */
    private function questionMessages(DetailField $field): array
    {
        $name = Str::lower($field->name);
        $fromList = "Choose the {$name} from the list.";
        $number = 'Enter a number greater than 0.';

        return [
            'required' => in_array($field->answer_type, [DetailAnswerType::Text, DetailAnswerType::Number], true)
                ? "Enter the {$name}."
                : "Choose the {$name}.",
            'prohibited' => "This service does not ask for the {$name}.",
            'string' => $field->answer_type === DetailAnswerType::Text ? "Enter the {$name}." : $fromList,
            'max' => $field->answer_type === DetailAnswerType::Number
                ? 'Enter a smaller number.'
                : "Keep the {$name} to ".self::TEXT_MAX.' characters or fewer.',
            'numeric' => $number,
            'gt' => $number,
            'in' => $fromList,
            'exists' => $fromList,
            'boolean' => 'Choose yes or no.',
        ];
    }

    /**
     * Which of the stones the projects name are shown on Regray: switched
     * on, not archived, and of a brand not archived.
     *
     * @param  array<int, array<string, mixed>>  $projects
     * @return list<string>
     */
    private function shownStoneSlugsFor(array $projects): array
    {
        $slugs = [];

        foreach ($projects as $project) {
            foreach ($project['stones'] ?? [] as $stone) {
                $slugs[] = $stone['stoneId'];
            }
        }

        /** @var list<string> */
        return Stone::query()->active()->whereIn('slug', array_unique($slugs))->pluck('slug')->all();
    }

    /**
     * The primary stone type of every stone the projects name, by slug.
     *
     * @param  array<int, array<string, mixed>>  $projects
     * @return array<string, int>
     */
    private function stoneTypeIdsFor(array $projects): array
    {
        $slugs = [];

        foreach ($projects as $project) {
            foreach ($project['stones'] ?? [] as $stone) {
                $slugs[] = $stone['stoneId'];
            }
        }

        /** @var array<string, int> */
        return Stone::query()->withTrashed()->whereIn('slug', array_unique($slugs))->pluck('stone_type_id', 'slug')->all();
    }

    /**
     * Each picked stone's brand, by the stone's slug.
     *
     * @param  array<int, array<string, mixed>>  $projects
     * @return array<string, string>
     */
    private function stoneBrandSlugsFor(array $projects): array
    {
        $slugs = [];

        foreach ($projects as $project) {
            foreach ($project['stones'] ?? [] as $stone) {
                $slugs[] = $stone['stoneId'];
            }
        }

        /** @var array<string, string> */
        return Stone::query()->withTrashed()->join('brands', 'brands.id', '=', 'stones.brand_id')
            ->whereIn('stones.slug', array_unique($slugs))
            ->select(['stones.slug as stone_slug', 'brands.slug as brand_slug'])
            ->pluck('brand_slug', 'stone_slug')->all();
    }

    /**
     * The validated request in the shape the service writes: slugs and names
     * already turned into ids, a stone row holding only the answers its
     * service asks, the project answers as their rows, and the files collected
     * under each project.
     *
     * @return InquiryInput
     */
    public function inquiryInput(): array
    {
        /** @var list<array<string, mixed>> $projects */
        $projects = array_values($this->validated('projects'));

        $stoneSlugs = [];

        foreach ($projects as $project) {
            foreach ($project['stones'] ?? [] as $stone) {
                $stoneSlugs[] = $stone['stoneId'];
            }
        }

        $stoneIds = Stone::query()->withTrashed()->whereIn('slug', array_unique($stoneSlugs))->pluck('id', 'slug');
        // The stones whose type can be backlit: only they keep the answer.
        $backlitStones = Stone::query()->withTrashed()->whereIn('slug', array_unique($stoneSlugs))
            ->whereIn('stone_type_id', StoneType::query()->withTrashed()->where('is_backlit', true)->select('id'))
            ->pluck('slug')->all();
        // Archived ones too: an edit may keep the one it has (heldAnswers()).
        $edgeProfileIds = EdgeProfile::query()->withTrashed()->pluck('id', 'name');
        $finishIds = Finish::query()->withTrashed()->pluck('id', 'name');
        $quantityLimit = (int) config('inquiry.limits.quantity_max');

        $brandIds = Brand::query()->pluck('id', 'slug');
        $input = [];
        $services = [];

        foreach ($projects as $index => $project) {
            /** @var Service $service */
            $service = $this->serviceOf($project);
            $application = $this->applicationOf($project);
            $asked = $service->detailFields->keyBy('slug');
            $asksBacklit = $service->asksBacklit($application);
            $services[] = $service;

            $stones = [];

            // A stone holds one row per set of answers, so a repeated row adds to it.
            foreach ($project['stones'] ?? [] as $stone) {
                $size = $asked->has(DetailField::SLAB_SIZE) && filled($stone['slabSize'] ?? null) ? SizeMeasurement::parse($stone['slabSize']) : null;
                $thickness = $asked->has(DetailField::THICKNESS) && filled($stone['thickness'] ?? null) ? ThicknessMeasurement::parse($stone['thickness']) : null;
                $edgeProfileId = $asked->has(DetailField::EDGE_PROFILE) && filled($stone['edge'] ?? null) ? $edgeProfileIds[$stone['edge']] : null;
                $finishId = $asked->has(DetailField::FINISH) && filled($stone['finish'] ?? null) ? $finishIds[$stone['finish']] : null;
                // Asked and unanswered is No: a stone is backlit only when the client says so.
                $backlit = $asksBacklit && in_array($stone['stoneId'], $backlitStones, true)
                    ? filter_var($stone['backlit'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    : null;
                // By the parsed measurements, so "160x320 CM" and "160 x 320 cm" are one row.
                $row = "{$stone['stoneId']}::{$edgeProfileId}::{$finishId}::{$size?->key()}::{$thickness?->key()}::".match ($backlit) {
                    true => 'backlit',
                    false => 'not-backlit',
                    null => '',
                };

                $stones[$row] = [
                    'stone_id' => $stoneIds[$stone['stoneId']],
                    'edge_profile_id' => $edgeProfileId,
                    'finish_id' => $finishId,
                    // Only the slab services ask how many pieces; elsewhere the area says how much.
                    'quantity' => $asked->has(DetailField::QUANTITY)
                        ? min(($stones[$row]['quantity'] ?? 0) + (int) $stone['quantity'], $quantityLimit)
                        : null,
                    'slab_width' => $size?->width,
                    'slab_length' => $size?->length,
                    'slab_unit' => $size?->unit,
                    'thickness' => $thickness?->value,
                    'thickness_unit' => $thickness?->unit,
                    'is_backlit' => $backlit,
                ];
            }

            $answers = [];

            foreach ($this->projectQuestions($application ?? $service) as $field) {
                $value = $project['answers'][$field->slug] ?? null;

                if ($value !== null && $value !== '') {
                    $custom = $project['customAnswers'][$field->slug] ?? null;
                    $answers[] = $field->answerAttributes($value, is_string($custom) ? $custom : null);
                }
            }

            $files = [];

            foreach ($project['attachments'] ?? [] as $file) {
                if ($file instanceof UploadedFile) {
                    $files[] = $file;
                }
            }

            $input[] = [
                'name' => $project['name'],
                'service_id' => $service->id,
                'application_id' => $application?->id,
                'stones' => array_values($stones),
                'answers' => $answers,
                'brand_ids' => array_values(array_map(fn (string $slug): int => $brandIds[$slug], $project['brands'] ?? [])),
                // No preference is no longer offered; saving an older inquiry clears it.
                'brand_no_preference' => false,
                'notes' => $project['notes'] ?? null,
                // Choosing a stone answers the question, so the two never stand together.
                'stone_advice_requested' => $service->requires_stones && $stones === [] && filter_var($project['stoneAdvice'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'files' => $files,
            ];
        }

        if ($input === []) {
            throw new \LogicException('A validated inquiry has at least one project.');
        }

        $asksMethod = array_any($services, fn (Service $service): bool => $service->fulfillment->asksDeliveryMethod());
        $deliveryMethod = $asksMethod ? DeliveryMethod::from((string) $this->validated('deliveryMethod')) : null;

        return [
            'site' => [
                // None when no project's service asks it, whatever was sent.
                'property_type' => array_any($services, fn (Service $service): bool => (bool) $service->asks_property_type) && filled($this->validated('propertyType'))
                    ? PropertyType::from((string) $this->validated('propertyType'))
                    : null,
                'delivery_method' => $deliveryMethod,
                // The one checked in after(); none for a pickup with nothing installed.
                'address' => $this->siteAddress,
                'deadline_date' => (string) $this->validated('neededBy'),
            ],
            'projects' => $input,
        ];
    }
}
