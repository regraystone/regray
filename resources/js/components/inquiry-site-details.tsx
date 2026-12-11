import type { MouseEvent } from 'react';
import { useFormContext, useWatch } from 'react-hook-form';
import FormField, { fieldMessage } from '@/components/form-field';
import InquiryAddressField from '@/components/inquiry-address-field';
import InquiryPictureChoice from '@/components/inquiry-picture-choice';
import { pictureQuestion } from '@/components/inquiry-service-question';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useInquiryCatalog } from '@/hooks/use-inquiry-catalog';
import {
    DELIVERY,
    DELIVERY_METHODS,
    PICKUP,
    addDaysIso,
    latestNeededBy,
    siteAddressLabel,
    siteAsksDeliveryMethod,
    siteAsksPropertyType,
    siteLeadDays,
    siteNeedsAddress,
    type ServiceOption,
    type SiteAnswers,
} from '@/lib/inquiry-flow';
import {
    todayIsoDate,
    type InquiryFormInput,
    type InquiryFormValues,
} from '@/lib/inquiry-schema';

/** The ids the page scrolls to when one of these is missing. */
export const INQUIRY_DELIVERY_METHOD_ID = 'inquiry-delivery-method';
export const INQUIRY_NEEDED_BY_ID = 'inquiry-needed-by';
export const INQUIRY_PROPERTY_TYPE_ID = 'inquiry-property-type';

/** What a delivery costs, said once Delivery is picked: six words, as Sir Mark asked. */
const DELIVERY_FEE_NOTE =
    'Delivery fee depends on your location. Additional charges may apply.';

/**
 * A line a service's admin wrote under one of these controls (its delivery
 * time, how long it takes), which the control is described by.
 */
const ServiceNote = ({ id, children }: { id: string; children: string }) => (
    <p
        id={id}
        className="mt-2 text-sm leading-normal text-secondary-foreground"
        data-testid="service-note"
    >
        {children}
    </p>
);

const describedByIds = (...ids: (string | undefined | null)[]) =>
    ids.filter(Boolean).join(' ') || undefined;

/** A date field opens its calendar on a click anywhere in it, not only on the icon. */
const openPickerOnClick = (event: MouseEvent<HTMLInputElement>): void => {
    try {
        event.currentTarget.showPicker?.();
    } catch {
        // Nothing to do: the field is still typeable.
    }
};

const lockedDateFormatter = new Intl.DateTimeFormat(undefined, {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

const formatLockedDeadline = (date: string): string =>
    date === ''
        ? 'Not set'
        : lockedDateFormatter.format(new Date(`${date}T00:00`));

/** Each note once, in project order: two projects of one service say it once. */
const distinctNotes = (notes: Array<string | null | undefined>): string[] => [
    ...new Set(notes.filter((note): note is string => Boolean(note))),
];

// The cards say what they are; nothing to do when one loses focus.
const noop = () => {};

/**
 * Where and when, asked once for every project of the inquiry: residential
 * or commercial, the date, how it is got and the address. Which of them is
 * asked is what the projects' services ask between them (siteProblems):
 * the date has to give the slowest of them room, a method is asked when any
 * of them is delivered or picked up, and the address is the installation's
 * when any of them is installed, else the delivery's.
 *
 * Asked on Review, once the projects are in, because only then is it known
 * what they ask. `serverMessages` are what the server said about a field
 * after a send, shown until the reader changes it.
 */
const InquirySiteDetails = ({
    services,
    deadlineLockReason = null,
    serverMessages = {},
}: {
    /** The service each project is asked under, with its application. */
    services: ReadonlyArray<ServiceOption | undefined>;
    /**
     * Why the date can no longer be changed, when editing a sent inquiry
     * whose visit has moved on. It is then shown, not asked.
     */
    deadlineLockReason?: string | null;
    serverMessages?: Partial<Record<keyof SiteAnswers, string>>;
}) => {
    const { propertyTypes } = useInquiryCatalog();
    const {
        control,
        register,
        setValue,
        clearErrors,
        formState: { errors, isSubmitted },
    } = useFormContext<InquiryFormInput, unknown, InquiryFormValues>();
    const propertyType = useWatch({ control, name: 'site.propertyType' });
    const neededBy = useWatch({ control, name: 'site.neededBy' });
    const deliveryMethod = useWatch({ control, name: 'site.deliveryMethod' });

    const asksPropertyType = siteAsksPropertyType(services);
    const asksMethod = siteAsksDeliveryMethod(services);
    const asksAddress = siteNeedsAddress(services, deliveryMethod ?? '');
    const isDelivery = deliveryMethod === DELIVERY;

    const today = todayIsoDate();
    // The slowest service decides how soon it can be.
    const earliest = addDaysIso(today, siteLeadDays(services));
    const scheduleNotes = distinctNotes(
        services.map((service) => service?.scheduleNote),
    );
    // How long a delivery takes: said only once Delivery is picked.
    const deliveryNotes = isDelivery
        ? distinctNotes(services.map((service) => service?.deliveryNote))
        : [];

    const error = (field: keyof SiteAnswers): string | undefined =>
        fieldMessage(errors.site?.[field]) ?? serverMessages[field];

    const chooseProperty = (value: string) => {
        setValue('site.propertyType', value, { shouldDirty: true });
        clearErrors('site.propertyType');
    };

    const chooseDeliveryMethod = (next: string) => {
        setValue('site.deliveryMethod', next, {
            shouldDirty: true,
            shouldValidate: isSubmitted,
        });

        if (next === PICKUP) {
            clearErrors(['site.addressId', 'site.address']);
        }
    };

    return (
        <div className="space-y-6" data-testid="inquiry-site">
            {asksPropertyType ? (
                <InquiryPictureChoice
                    id={INQUIRY_PROPERTY_TYPE_ID}
                    field={pictureQuestion(
                        'property_type',
                        'Residential or commercial?',
                        propertyTypes.map(({ value, label, image }) => ({
                            id: value,
                            name: label,
                            image,
                        })),
                    )}
                    value={propertyType ?? ''}
                    onChange={chooseProperty}
                    onBlur={noop}
                    namedPictures="landscape"
                    error={error('propertyType')}
                />
            ) : null}

            <div className="grid gap-5 md:grid-cols-2">
                {deadlineLockReason !== null ? (
                    /*
                     * Shown rather than asked: the visit has been confirmed (or
                     * has happened), so the answer stands as it is. The value
                     * stays in the form, so saving sends it back unchanged.
                     */
                    <div>
                        <p className="text-sm font-bold">
                            When do you need it?
                        </p>
                        <p
                            id={INQUIRY_NEEDED_BY_ID}
                            className="mt-2 text-sm"
                            aria-describedby={`${INQUIRY_NEEDED_BY_ID}-locked`}
                        >
                            {formatLockedDeadline(neededBy ?? '')}
                        </p>
                        <p
                            id={`${INQUIRY_NEEDED_BY_ID}-locked`}
                            className="mt-1 text-xs text-secondary-foreground"
                        >
                            {deadlineLockReason}
                        </p>
                    </div>
                ) : (
                    <FormField
                        id={INQUIRY_NEEDED_BY_ID}
                        label="When do you need it?"
                        required
                        error={error('neededBy')}
                    >
                        {(accessibility) => (
                            <>
                                <Input
                                    id={INQUIRY_NEEDED_BY_ID}
                                    type="date"
                                    min={earliest}
                                    max={latestNeededBy(today)}
                                    {...register('site.neededBy')}
                                    onClick={openPickerOnClick}
                                    aria-describedby={describedByIds(
                                        accessibility.describedBy,
                                        scheduleNotes.length > 0
                                            ? `${INQUIRY_NEEDED_BY_ID}-note`
                                            : null,
                                    )}
                                    aria-invalid={accessibility.invalid}
                                    className="rounded-none [&::-webkit-calendar-picker-indicator]:hidden"
                                />
                                {scheduleNotes.length > 0 ? (
                                    <ServiceNote
                                        id={`${INQUIRY_NEEDED_BY_ID}-note`}
                                    >
                                        {scheduleNotes.join(' ')}
                                    </ServiceNote>
                                ) : null}
                            </>
                        )}
                    </FormField>
                )}

                {asksMethod ? (
                    <FormField
                        id={INQUIRY_DELIVERY_METHOD_ID}
                        label="How would you like to get it?"
                        required
                        error={error('deliveryMethod')}
                    >
                        {(accessibility) => (
                            <>
                                <Select
                                    value={deliveryMethod ?? ''}
                                    onValueChange={chooseDeliveryMethod}
                                >
                                    <SelectTrigger
                                        id={INQUIRY_DELIVERY_METHOD_ID}
                                        aria-describedby={describedByIds(
                                            accessibility.describedBy,
                                            isDelivery
                                                ? 'inquiry-delivery-fee-note'
                                                : null,
                                            deliveryNotes.length > 0
                                                ? 'inquiry-delivery-note'
                                                : null,
                                        )}
                                        aria-invalid={accessibility.invalid}
                                        className="w-full rounded-none text-base data-[size=default]:h-11"
                                    >
                                        <SelectValue placeholder="Choose one" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {DELIVERY_METHODS.map((option) => (
                                            <SelectItem
                                                key={option.value}
                                                value={option.value}
                                                className="rounded-none"
                                            >
                                                {option.title}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {isDelivery ? (
                                    <p
                                        id="inquiry-delivery-fee-note"
                                        className="mt-2 text-sm leading-normal font-semibold"
                                        data-testid="delivery-fee-note"
                                    >
                                        {DELIVERY_FEE_NOTE}
                                    </p>
                                ) : null}
                                {deliveryNotes.length > 0 ? (
                                    <ServiceNote id="inquiry-delivery-note">
                                        {deliveryNotes.join(' ')}
                                    </ServiceNote>
                                ) : null}
                            </>
                        )}
                    </FormField>
                ) : null}

                {asksAddress ? (
                    <InquiryAddressField
                        label={siteAddressLabel(services)}
                        serverError={
                            serverMessages.addressId ?? serverMessages.address
                        }
                    />
                ) : null}
            </div>
        </div>
    );
};

export default InquirySiteDetails;
