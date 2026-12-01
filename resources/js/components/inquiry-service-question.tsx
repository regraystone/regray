import { useFormContext, useWatch } from 'react-hook-form';
import { fieldMessage } from '@/components/form-field';
import InquiryPictureChoice from '@/components/inquiry-picture-choice';
import { useInquiryCatalog } from '@/hooks/use-inquiry-catalog';
import {
    APPLICATION_CHOICE_LABEL,
    asksApplication,
    serviceAsksPropertyType,
    serviceChoiceLabel,
    type ServiceField,
} from '@/lib/inquiry-flow';
import type {
    InquiryDraftInput,
    InquiryDraftValues,
} from '@/lib/inquiry-schema';

const SERVICE_INFO_ID = 'inquiry-service-info';

/**
 * One of step 2's questions as a list of picture cards: each option's
 * picture has its name printed in. Required, with no other answer.
 */
const pictureQuestion = (
    slug: string,
    label: string,
    options: ReadonlyArray<{
        id: string;
        name: string;
        image?: string | null;
    }>,
): ServiceField => ({
    slug,
    label,
    scope: 'project',
    answerType: 'choice',
    required: true,
    allowsCustom: false,
    pictures: true,
    options: options.map(({ id, name, image }) => ({
        value: id,
        label: name,
        image: image ?? null,
    })),
    suggestions: [],
});

// The cards say what they are; nothing to do when one loses focus.
const noop = () => {};

/**
 * The first question: a service type, then one of its services, then what that
 * service includes. A service with an installation (Slab Supply and
 * Installation, Installation Only) then asks a third: which application the
 * work is for (Countertop and Backsplash, Flooring…). One with slabs notes
 * that it covers both the slabs and their installation, and says how long its
 * slabs take to arrive, or, with no slabs, that installation comes at an
 * extra cost. Last, every service asks whether the project is residential or
 * commercial. Each is a row of picture cards (the name printed in each
 * picture), one under the other, and each, like the panel, waits for the
 * choice before it. The page owns the writes, because changing the type clears
 * the service, and the service its application.
 */
const InquiryServiceQuestion = ({
    onServiceType,
    onService,
    onApplication,
}: {
    onServiceType: (serviceTypeId: string) => void;
    onService: (serviceId: string) => void;
    onApplication: (applicationId: string) => void;
}) => {
    const { serviceTypes, propertyTypes } = useInquiryCatalog();
    const {
        control,
        setValue,
        clearErrors,
        formState: { errors },
    } = useFormContext<InquiryDraftInput, unknown, InquiryDraftValues>();
    const serviceTypeId = useWatch({ control, name: 'serviceTypeId' });
    const serviceId = useWatch({ control, name: 'serviceId' });
    const applicationId = useWatch({ control, name: 'applicationId' });
    const propertyType = useWatch({ control, name: 'propertyType' });

    const serviceType = serviceTypes.find(({ id }) => id === serviceTypeId);
    const service = serviceType?.services.find(({ id }) => id === serviceId);
    const application = asksApplication(service)
        ? service?.applications?.find(({ id }) => id === applicationId)
        : undefined;
    const error = fieldMessage(errors.serviceId);
    // Asked once the service, and its application if it asks one, is chosen; never for furniture.
    const asksPropertyType =
        service !== undefined &&
        serviceAsksPropertyType(service) &&
        (!asksApplication(service) || application !== undefined);

    const chooseProperty = (value: string) => {
        setValue('propertyType', value, { shouldDirty: true });
        clearErrors('propertyType');
    };

    return (
        <div className="space-y-8">
            <InquiryPictureChoice
                id="inquiry-service-type"
                field={pictureQuestion(
                    'service_type',
                    'Service type',
                    serviceTypes,
                )}
                value={serviceTypeId ?? ''}
                onChange={onServiceType}
                onBlur={noop}
                namedPictures="landscape"
                // With no type chosen, this is the only place to say so.
                error={serviceType === undefined ? error : undefined}
            />

            {serviceType === undefined ? null : (
                <InquiryPictureChoice
                    // A new type's services start at their first card.
                    key={serviceType.id}
                    id="inquiry-service"
                    field={pictureQuestion(
                        'service',
                        serviceChoiceLabel(serviceType.id),
                        serviceType.services,
                    )}
                    value={serviceId ?? ''}
                    onChange={onService}
                    onBlur={noop}
                    namedPictures="landscape"
                    error={error}
                />
            )}

            {service !== undefined && asksApplication(service) ? (
                <InquiryPictureChoice
                    key={service.id}
                    id="inquiry-application"
                    field={pictureQuestion(
                        'application',
                        APPLICATION_CHOICE_LABEL,
                        service.applications ?? [],
                    )}
                    value={applicationId ?? ''}
                    onChange={onApplication}
                    onBlur={noop}
                    namedPictures="landscape"
                    error={fieldMessage(errors.applicationId)}
                />
            ) : null}

            {/* What the service picked includes, under its cards. */}
            {service === undefined ? null : (
                <div
                    id={SERVICE_INFO_ID}
                    className="flex flex-col gap-3 border-l-2 border-foreground bg-muted px-6 py-5.5"
                    data-testid="service-info"
                >
                    <p className="text-xs font-semibold tracking-[0.12em] text-foreground uppercase">
                        {service.name}
                    </p>
                    <p className="text-[0.9375rem] leading-normal">
                        {service.description}
                    </p>
                    <ul className="space-y-2">
                        {service.features.map((feature) => (
                            <li
                                key={feature}
                                className="flex gap-2.5 text-sm leading-normal text-secondary-foreground before:content-['—']"
                            >
                                {feature}
                            </li>
                        ))}
                    </ul>
                    {/*
                     * A service the team supplies the slabs for and installs (Slab Supply and Installation, and each
                     * application under it) says it does both, from its own settings, so it is not mistaken for either alone.
                     */}
                    {service.fulfillment === 'installed' &&
                    service.requiresStones ? (
                        <p
                            className="border border-foreground/20 bg-background px-4 py-3 text-sm leading-normal"
                            data-testid="supply-and-installation-note"
                        >
                            <span className="font-semibold">
                                Note: this covers both the slabs and their
                                installation.
                            </span>{' '}
                            We supply the stone and our team installs it on
                            site. Need only one? Choose Slab Supply Only or
                            Installation Only.
                        </p>
                    ) : null}
                    {/* The application picked, said under the service it is for. */}
                    {application === undefined ? null : (
                        <div
                            className="mt-1 border-t border-border pt-4"
                            data-testid="application-info"
                        >
                            <p className="text-xs font-semibold tracking-[0.12em] text-foreground uppercase">
                                {application.name}
                            </p>
                            <p className="mt-2 text-[0.9375rem] leading-normal">
                                {application.description}
                            </p>
                        </div>
                    )}
                    {/*
                     * Every service the team installs says so, from its own setting, so no wording has to be kept in step:
                     * how long its slabs take to arrive, or, for one with no slabs (Installation Only), that it costs extra.
                     */}
                    {service.fulfillment === 'installed' ? (
                        service.requiresStones ? (
                            <p
                                className="mt-1 border-t border-border pt-3 text-sm leading-normal"
                                data-testid="installation-lead-time-note"
                            >
                                <span className="font-semibold">
                                    Lead time:
                                </span>{' '}
                                35–40 days for indent slabs, 50–60 days for
                                monumental. On-hand stock arrives within 5–10
                                days.
                            </p>
                        ) : (
                            <p
                                className="mt-1 border-t border-border pt-3 text-sm leading-normal"
                                data-testid="installation-cost-note"
                            >
                                <span className="font-semibold">
                                    Installation comes at an extra cost.
                                </span>{' '}
                                Our team will include it in your quotation.
                            </p>
                        )
                    ) : null}
                </div>
            )}

            {asksPropertyType ? (
                <InquiryPictureChoice
                    id="inquiry-property-type"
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
                    error={fieldMessage(errors.propertyType)}
                />
            ) : null}
        </div>
    );
};

export default InquiryServiceQuestion;
