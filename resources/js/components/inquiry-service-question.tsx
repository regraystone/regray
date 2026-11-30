import { useFormContext, useWatch } from 'react-hook-form';
import { fieldMessage } from '@/components/form-field';
import ServiceOptionSelect from '@/components/service-option-select';
import { useInquiryCatalog } from '@/hooks/use-inquiry-catalog';
import {
    APPLICATION_CHOICE_LABEL,
    asksApplication,
    PROPERTY_TYPES,
    serviceChoiceLabel,
} from '@/lib/inquiry-flow';
import type {
    InquiryDraftInput,
    InquiryDraftValues,
} from '@/lib/inquiry-schema';

const SERVICE_INFO_ID = 'inquiry-service-info';

const PROPERTY_TYPE_OPTIONS = PROPERTY_TYPES.map(({ value, label }) => ({
    id: value,
    name: label,
}));

/**
 * The first question: a service type, then one of its services, then what that
 * service includes. A service with an installation (Slab Supply and
 * Installation, Installation Only) then asks a third: which application the
 * work is for (Countertop and Backsplash, Flooring…). One with slabs notes
 * that it covers both the slabs and their installation, and says how long its
 * slabs take to arrive, or, with no slabs, that installation comes at an
 * extra cost. Last, every service asks whether the project is residential or
 * commercial. Each dropdown and the panel wait for the choice
 * before them. The page owns the writes, because changing the type clears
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
    const { serviceTypes } = useInquiryCatalog();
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
    // Asked once the service, and its application if it asks one, is chosen.
    const asksPropertyType =
        service !== undefined &&
        (!asksApplication(service) || application !== undefined);

    const chooseProperty = (value: string) => {
        setValue('propertyType', value, { shouldDirty: true });
        clearErrors('propertyType');
    };

    return (
        <div className="grid items-start gap-6 md:grid-cols-2">
            <div className="space-y-6">
                <div>
                    <ServiceOptionSelect
                        id="inquiry-service-type"
                        label="Service type"
                        required
                        value={serviceTypeId}
                        onChange={onServiceType}
                        // With no type chosen, this is the only place to say so.
                        error={serviceType === undefined ? error : undefined}
                        options={serviceTypes}
                    />
                </div>

                {serviceType === undefined ? null : (
                    <div>
                        <ServiceOptionSelect
                            id="inquiry-service"
                            label={serviceChoiceLabel(serviceType.id)}
                            required
                            value={serviceId}
                            onChange={onService}
                            error={error}
                            options={serviceType.services}
                            describedBy={
                                service === undefined
                                    ? undefined
                                    : SERVICE_INFO_ID
                            }
                        />
                    </div>
                )}

                {service !== undefined && asksApplication(service) ? (
                    <div>
                        <ServiceOptionSelect
                            id="inquiry-application"
                            label={APPLICATION_CHOICE_LABEL}
                            required
                            value={applicationId}
                            onChange={onApplication}
                            error={fieldMessage(errors.applicationId)}
                            options={service.applications ?? []}
                        />
                    </div>
                ) : null}

                {asksPropertyType ? (
                    <div>
                        <ServiceOptionSelect
                            id="inquiry-property-type"
                            label="Residential or commercial?"
                            required
                            value={propertyType}
                            onChange={chooseProperty}
                            error={fieldMessage(errors.propertyType)}
                            options={PROPERTY_TYPE_OPTIONS}
                        />
                    </div>
                ) : null}
            </div>

            {/* What the service picked includes, beside the dropdowns from tablets up. */}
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
        </div>
    );
};

export default InquiryServiceQuestion;
