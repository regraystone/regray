import PersonAvatar from '@/components/person-avatar';
import type { QuoteInquiryDetails } from '@/types/quote';
import { CountBadge, DetailsCard, type AssignedStaffMember } from './shared';

/**
 * The client account the inquiry came from, for staff: their profile photo
 * (or initials), their name and the company they gave on their profile.
 */
export const ClientAccountCard = ({
    client,
}: {
    client: NonNullable<QuoteInquiryDetails['clientAccount']>;
}) => (
    <DetailsCard
        titleId="inquiry-client-title"
        title="Client"
        testId="inquiry-client-account"
    >
        <div className="flex items-center gap-3 border-t border-sidebar-border px-4 py-4 sm:px-5">
            <PersonAvatar
                name={client.name}
                photo={client.avatar}
                className="size-12"
            />
            <div className="min-w-0">
                <p className="text-sm font-bold break-words">{client.name}</p>
                {client.company ? (
                    <p className="text-xs break-words text-secondary-foreground">
                        {client.company}
                    </p>
                ) : null}
            </div>
        </div>
    </DetailsCard>
);

/**
 * A closed inquiry's service coordinator: who looks after the client now the
 * project is done. The client reads it as their after-sales contact.
 */
export const CoordinatorCard = ({
    coordinator,
    isClient,
}: {
    coordinator: NonNullable<QuoteInquiryDetails['coordinator']>;
    isClient: boolean;
}) => (
    <DetailsCard
        titleId="inquiry-coordinator-title"
        title="Service Coordinator"
        testId="inquiry-coordinator"
    >
        <div className="flex items-center gap-3 border-t border-sidebar-border px-4 py-4 sm:px-5">
            <PersonAvatar name={coordinator.name} />
            <div className="min-w-0">
                <p className="text-sm font-bold break-words">
                    {coordinator.name}
                </p>
                <p className="text-xs text-secondary-foreground">
                    {isClient
                        ? 'Your after-sales contact'
                        : "Looks after the client's concerns"}
                </p>
            </div>
        </div>
    </DetailsCard>
);

/**
 * Who on the team is handling the inquiry, and as what, in the order the
 * server sends them. Only the assignment as it stood when the page loaded: a
 * reassignment shows on the next visit. Nobody yet is normal for a new
 * inquiry, not something gone wrong.
 */
export const AssignedStaffCard = ({
    staff,
}: {
    staff: AssignedStaffMember[];
}) => (
    <DetailsCard
        titleId="inquiry-assigned-staff-title"
        title="Assigned Staff"
        aside={<CountBadge count={staff.length} />}
        testId="inquiry-assigned-staff"
    >
        <div className="border-t border-sidebar-border px-4 sm:px-5">
            {staff.length > 0 ? (
                <ul className="divide-y divide-dashed divide-sidebar-border">
                    {staff.map((member, index) => (
                        // Names are not unique; the server's order is the identity.
                        <li
                            key={`${index}-${member.name}`}
                            className="flex items-center gap-3 py-3"
                        >
                            <PersonAvatar name={member.name} />
                            <div className="min-w-0">
                                <p className="text-sm font-bold break-words">
                                    {member.name}
                                </p>
                                {member.roleLabel !== null ? (
                                    <p className="text-xs text-secondary-foreground">
                                        {member.roleLabel}
                                    </p>
                                ) : null}
                            </div>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="py-4 text-sm text-secondary-foreground sm:py-5">
                    No staff have been assigned to this inquiry yet.
                </p>
            )}
        </div>
    </DetailsCard>
);
