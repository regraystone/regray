import { Link } from '@inertiajs/react';
import { CirclePause, Hourglass, PlugZap } from 'lucide-react';
import type { AssistantAvailability } from '@/types/assistant';
import { settings as assistantSettings } from '@/routes/assistant';

/**
 * In place of the box to write in, when the chat takes no messages: it is not
 * set up yet (no API key), the admin has paused it, or the reader has used
 * today's messages. The history stays open to read either way.
 */
const ChatUnavailable = ({
    availability,
    dailyLimit,
    canManage,
}: {
    availability: Exclude<AssistantAvailability, 'ready'>;
    dailyLimit: number;
    /** The admin is told where to turn it back on. */
    canManage: boolean;
}) => {
    const off = availability === 'off';
    const Icon =
        availability === 'unconfigured'
            ? PlugZap
            : off
              ? CirclePause
              : Hourglass;

    if (availability === 'unconfigured') {
        return (
            <div
                className="mx-auto flex w-full max-w-3xl items-start gap-3 rounded-md border border-sidebar-border bg-secondary/60 px-4 py-3"
                role="status"
                data-testid="assistant-unavailable"
            >
                <Icon
                    className="mt-0.5 size-4 shrink-0 text-secondary-foreground"
                    aria-hidden
                />
                <div className="min-w-0 text-sm">
                    <p className="font-bold">
                        The AI Assistant isn’t set up yet.
                    </p>
                    <p className="mt-0.5 text-secondary-foreground">
                        {canManage
                            ? 'It needs an Anthropic API key (ANTHROPIC_API_KEY) on the server before it can answer.'
                            : 'Ask the admin to finish setting it up.'}
                    </p>
                </div>
            </div>
        );
    }

    return (
        <div
            className="mx-auto flex w-full max-w-3xl items-start gap-3 rounded-md border border-sidebar-border bg-secondary/60 px-4 py-3"
            role="status"
            data-testid="assistant-unavailable"
        >
            <Icon
                className="mt-0.5 size-4 shrink-0 text-secondary-foreground"
                aria-hidden
            />
            <div className="min-w-0 text-sm">
                <p className="font-bold">
                    {off
                        ? 'The AI Assistant is turned off for now.'
                        : `You’ve used today’s ${dailyLimit} messages.`}
                </p>
                <p className="mt-0.5 text-secondary-foreground">
                    {off ? (
                        canManage ? (
                            <>
                                Your past chats are still here.{' '}
                                <Link
                                    href={assistantSettings.url()}
                                    className="font-medium text-foreground underline underline-offset-2"
                                >
                                    Turn it on in Settings
                                </Link>
                                .
                            </>
                        ) : (
                            'Your past chats are still here. Ask the admin when it will be back.'
                        )
                    ) : (
                        'You can ask again tomorrow. Your past chats are still here to read.'
                    )}
                </p>
            </div>
        </div>
    );
};

export default ChatUnavailable;
