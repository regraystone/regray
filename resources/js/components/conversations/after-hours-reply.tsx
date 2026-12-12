import MessageBubble from '@/components/conversations/message-bubble';
import type { ChatMessage } from '@/types/message';

/** Who the after-hours auto-reply is shown as coming from. */
export const AFTER_HOURS_SENDER = 'Regray Sales Team';

/**
 * The automatic reply a client gets for writing outside business hours, drawn
 * as a message from the team. Its words come from the server in `body`; it
 * has no sender of its own, and nobody can reply to, edit or remove it.
 */
const AfterHoursReply = ({
    message,
    isTouch,
}: {
    message: ChatMessage;
    isTouch: boolean;
}) => (
    <div data-testid="after-hours-reply">
        <MessageBubble
            message={{
                ...message,
                sender: { id: 0, name: AFTER_HOURS_SENDER },
            }}
            isOwn={false}
            showName
            showAvatar
            isTouch={isTouch}
        />
    </div>
);

export default AfterHoursReply;
