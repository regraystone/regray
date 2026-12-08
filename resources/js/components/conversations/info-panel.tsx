import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Bell,
    BellOff,
    FileText,
    Play,
    Plus,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import ImageLightbox, {
    LightboxTrigger,
    type LightboxImage,
} from '@/components/image-lightbox';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import {
    ApiError,
    fetchConversationInfo,
    fetchInfoAttachments,
    setConversationMuted,
} from '@/lib/message-api';
import { formatFileSize } from '@/lib/message-attachments';
import { ACTIVE_NOW, lastSeenLabel } from '@/lib/last-seen';
import { cn } from '@/lib/utils';
import type {
    ConversationInfo,
    ConversationSummary,
    InfoAttachment,
} from '@/types/message';

type Tab = 'media' | 'files';

const fileMeta = (file: InfoAttachment): string => {
    const extension = file.name.includes('.')
        ? file.name.split('.').pop()!.toUpperCase()
        : null;
    const sent = new Date(file.sentAt).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

    return [extension, formatFileSize(file.size), sent]
        .filter(Boolean)
        .join(' · ');
};

/**
 * The thread's info panel, opened by the ⓘ in its header: who the thread is
 * with (a group's members, each with their role and when they were last
 * active), muting it, its inquiry for an inquiry's group chat, and the photos,
 * videos and files sent in it, 30 at a time. A column beside the thread, the
 * whole screen on a phone; Escape closes it. Loaded each time it opens, so it
 * is never stale.
 */
const InfoPanel = ({
    conversation,
    subtitle,
    onClose,
    onAddMembers,
}: {
    conversation: ConversationSummary;
    subtitle: string | null;
    onClose: () => void;
    onAddMembers: () => void;
}) => {
    const getInitials = useInitials();
    const [info, setInfo] = useState<ConversationInfo | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [tab, setTab] = useState<Tab>('media');
    const [muting, setMuting] = useState(false);
    const [loadingMore, setLoadingMore] = useState(false);
    const [lightboxImage, setLightboxImage] = useState<LightboxImage | null>(
        null,
    );

    const load = useCallback(() => {
        setError(null);
        fetchConversationInfo(conversation.id)
            .then(setInfo)
            .catch((caught: unknown) =>
                setError(
                    caught instanceof ApiError
                        ? caught.message
                        : 'The details could not be loaded.',
                ),
            );
    }, [conversation.id]);

    useEffect(load, [load]);

    useEffect(() => {
        const closeOnEscape = (event: KeyboardEvent) => {
            // A dialog over the drawer (the photo viewer, adding members) takes its own Escape.
            if (
                event.key === 'Escape' &&
                document.querySelector(
                    '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]',
                ) === null
            ) {
                onClose();
            }
        };

        // Capture runs before a dialog's own Escape handling, while it still reads as open.
        window.addEventListener('keydown', closeOnEscape, true);

        return () => window.removeEventListener('keydown', closeOnEscape, true);
    }, [onClose]);

    /** The next 30 of the open tab, after the last one shown. */
    const loadMore = async () => {
        const page = info?.[tab];
        const last = page?.items.at(-1);

        if (info === null || page === undefined || last === undefined) {
            return;
        }

        setLoadingMore(true);

        try {
            const next = await fetchInfoAttachments(
                conversation.id,
                tab,
                last.id,
            );
            setInfo((current) =>
                current === null
                    ? current
                    : {
                          ...current,
                          [tab]: {
                              items: [...current[tab].items, ...next.items],
                              hasMore: next.hasMore,
                          },
                      },
            );
        } catch (caught) {
            toast.error(
                caught instanceof ApiError
                    ? caught.message
                    : 'Those could not be loaded. Please try again.',
            );
        } finally {
            setLoadingMore(false);
        }
    };

    const toggleMute = async () => {
        if (info === null || info.muted === null) {
            return;
        }

        setMuting(true);

        try {
            const { muted } = await setConversationMuted(
                conversation.id,
                !info.muted,
            );
            setInfo({ ...info, muted });
            toast.success(
                muted ? 'Notifications muted' : 'Notifications turned on',
            );
        } catch (caught) {
            toast.error(
                caught instanceof ApiError
                    ? caught.message
                    : 'That did not work. Please try again.',
            );
        } finally {
            setMuting(false);
        }
    };

    const now = Date.now();
    const list = info?.[tab].items ?? [];

    return (
        <aside
            aria-label="Conversation details"
            className="flex min-w-0 flex-1 flex-col overflow-hidden md:w-64 md:flex-none md:shrink-0 md:border-l md:border-sidebar-border xl:w-80 2xl:w-96"
            data-testid="info-panel"
        >
            <header className="flex h-14 shrink-0 items-center gap-2 border-b border-sidebar-border px-2 sm:h-16 md:border-b-0 md:px-3">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    onClick={onClose}
                    aria-label="Back to the conversation"
                    className="h-11 w-11 cursor-pointer rounded-md md:hidden"
                >
                    <ArrowLeft className="size-5" aria-hidden />
                </Button>
                <h2 className="text-base font-bold md:sr-only">Details</h2>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    onClick={onClose}
                    aria-label="Close details"
                    className="ml-auto hidden cursor-pointer rounded-md md:inline-flex"
                >
                    <X className="size-5" aria-hidden />
                </Button>
            </header>

            <div className="min-h-0 flex-1 overflow-y-auto">
                <div className="flex flex-col items-center gap-1 px-6 pt-2 pb-5 text-center">
                    <Avatar className="mb-2 h-18 w-18 border border-border">
                        {conversation.avatar ? (
                            <AvatarImage src={conversation.avatar} alt="" />
                        ) : null}
                        <AvatarFallback className="bg-primary text-xl font-bold text-primary-foreground">
                            {getInitials(conversation.name)}
                        </AvatarFallback>
                    </Avatar>
                    <p className="text-base font-bold break-words">
                        {conversation.name}
                    </p>
                    {subtitle ? (
                        <p className="text-sm text-secondary-foreground">
                            {subtitle}
                        </p>
                    ) : null}

                    {info !== null &&
                    (info.muted !== null || info.inquiryUrl !== null) ? (
                        <div className="mt-4 flex flex-wrap justify-center gap-2">
                            {info.muted !== null ? (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => void toggleMute()}
                                    disabled={muting}
                                    aria-pressed={info.muted}
                                    className="cursor-pointer"
                                    data-testid="info-mute"
                                >
                                    {info.muted ? (
                                        <Bell className="size-4" aria-hidden />
                                    ) : (
                                        <BellOff
                                            className="size-4"
                                            aria-hidden
                                        />
                                    )}
                                    {info.muted ? 'Unmute' : 'Mute'}
                                </Button>
                            ) : null}
                            {info.inquiryUrl !== null ? (
                                <Button asChild variant="secondary">
                                    <Link href={info.inquiryUrl}>
                                        <FileText
                                            className="size-4"
                                            aria-hidden
                                        />
                                        View inquiry
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                    ) : null}
                </div>

                {error !== null ? (
                    <div className="flex flex-col items-center gap-2 border-t border-sidebar-border px-6 py-6 text-center">
                        <p className="text-sm text-secondary-foreground">
                            {error}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={load}
                            className="cursor-pointer"
                        >
                            Try again
                        </Button>
                    </div>
                ) : info === null ? (
                    <p className="border-t border-sidebar-border px-6 py-6 text-center text-sm text-secondary-foreground">
                        Loading…
                    </p>
                ) : (
                    <>
                        {info.members.length > 0 ? (
                            <section
                                aria-labelledby="info-members"
                                className="border-t border-sidebar-border py-3"
                            >
                                <h3
                                    id="info-members"
                                    className="flex items-center justify-between px-4 pb-1 text-sm font-bold"
                                >
                                    Members
                                    <span className="font-normal text-secondary-foreground">
                                        {info.members.length}
                                    </span>
                                </h3>
                                <ul>
                                    {info.members.map((member) => {
                                        const seen = lastSeenLabel(
                                            member.lastSeenAt,
                                            now,
                                        );

                                        return (
                                            <li
                                                key={member.id}
                                                className="flex items-center gap-3 px-4 py-2"
                                                data-testid="info-member"
                                            >
                                                <span className="relative shrink-0">
                                                    <Avatar className="h-9 w-9 border border-border">
                                                        {member.avatar ? (
                                                            <AvatarImage
                                                                src={
                                                                    member.avatar
                                                                }
                                                                alt=""
                                                            />
                                                        ) : null}
                                                        <AvatarFallback className="bg-primary text-xs font-bold text-primary-foreground">
                                                            {getInitials(
                                                                member.name,
                                                            )}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    {seen === ACTIVE_NOW ? (
                                                        <span
                                                            className="absolute -right-0.5 -bottom-0.5 size-3 rounded-full border-2 border-background bg-green-600"
                                                            aria-hidden
                                                        />
                                                    ) : null}
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-semibold">
                                                        {member.name}
                                                    </span>
                                                    {seen ? (
                                                        <span className="block truncate text-xs text-secondary-foreground">
                                                            {seen}
                                                        </span>
                                                    ) : null}
                                                </span>
                                                {member.roleLabel ? (
                                                    <span className="max-w-32 shrink-0 truncate rounded-full bg-secondary px-2 py-0.5 text-xs font-semibold">
                                                        {member.roleLabel}
                                                    </span>
                                                ) : null}
                                            </li>
                                        );
                                    })}
                                </ul>
                                {conversation.canAddMembers ? (
                                    <button
                                        type="button"
                                        onClick={onAddMembers}
                                        className="flex w-full cursor-pointer items-center gap-3 px-4 py-2 text-left text-sm font-semibold hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                    >
                                        <span className="flex size-9 items-center justify-center rounded-full bg-secondary">
                                            <Plus
                                                className="size-4"
                                                aria-hidden
                                            />
                                        </span>
                                        Add accounting or logistics
                                    </button>
                                ) : null}
                            </section>
                        ) : null}

                        <section
                            aria-labelledby="info-media"
                            className="border-t border-sidebar-border py-3"
                        >
                            <h3
                                id="info-media"
                                className="px-4 pb-2 text-sm font-bold"
                            >
                                Media and files
                            </h3>
                            <div
                                role="tablist"
                                aria-label="Media and files"
                                className="mx-4 mb-3 flex gap-1 rounded-md bg-secondary p-1"
                            >
                                {(
                                    [
                                        ['media', 'Media'],
                                        ['files', 'Files'],
                                    ] as const
                                ).map(([id, label]) => (
                                    <button
                                        key={id}
                                        type="button"
                                        role="tab"
                                        aria-selected={tab === id}
                                        onClick={() => setTab(id)}
                                        className={cn(
                                            'h-9 flex-1 cursor-pointer rounded-sm text-sm font-semibold focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                                            tab === id
                                                ? 'bg-background shadow-xs'
                                                : 'text-secondary-foreground',
                                        )}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>

                            <div
                                role="tabpanel"
                                aria-label={tab === 'media' ? 'Media' : 'Files'}
                            >
                                {list.length === 0 ? (
                                    <p className="px-4 py-4 text-center text-sm text-secondary-foreground">
                                        {tab === 'media'
                                            ? 'No photos or videos yet'
                                            : 'No files yet'}
                                    </p>
                                ) : tab === 'media' ? (
                                    <div className="grid grid-cols-3 gap-1 px-4">
                                        {list.map((photo) => (
                                            <LightboxTrigger
                                                key={photo.id}
                                                className="relative rounded-sm"
                                                onOpen={() =>
                                                    setLightboxImage({
                                                        src: photo.url,
                                                        alt: photo.name,
                                                        video: photo.isVideo,
                                                    })
                                                }
                                            >
                                                {photo.isVideo ? (
                                                    <>
                                                        {/* Its first frame, as a still. */}
                                                        <video
                                                            src={`${photo.url}#t=0.1`}
                                                            preload="metadata"
                                                            muted
                                                            playsInline
                                                            aria-label={
                                                                photo.name
                                                            }
                                                            className="pointer-events-none aspect-square w-full bg-black object-cover"
                                                            data-testid="info-video"
                                                        />
                                                        <span className="absolute inset-0 flex items-center justify-center">
                                                            <span className="flex size-8 items-center justify-center rounded-full bg-black/60 text-white">
                                                                <Play
                                                                    className="size-4 fill-current"
                                                                    aria-hidden
                                                                />
                                                            </span>
                                                        </span>
                                                    </>
                                                ) : (
                                                    <img
                                                        src={photo.url}
                                                        alt={photo.name}
                                                        loading="lazy"
                                                        draggable={false}
                                                        className="aspect-square w-full object-cover"
                                                        data-testid="info-photo"
                                                    />
                                                )}
                                            </LightboxTrigger>
                                        ))}
                                    </div>
                                ) : (
                                    <ul className="px-2">
                                        {list.map((file) => (
                                            <li key={file.id}>
                                                <a
                                                    href={`${file.url}?download=1`}
                                                    className="flex min-w-0 items-center gap-3 rounded-md px-2 py-2 hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                                    data-testid="info-file"
                                                >
                                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-secondary">
                                                        <FileText
                                                            className="size-4"
                                                            aria-hidden
                                                        />
                                                    </span>
                                                    <span className="min-w-0">
                                                        <span className="block truncate text-sm font-semibold">
                                                            {file.name}
                                                        </span>
                                                        <span className="block text-xs text-secondary-foreground">
                                                            {fileMeta(file)}
                                                        </span>
                                                    </span>
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {info[tab].hasMore ? (
                                    <div className="flex justify-center px-4 pt-3">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={loadingMore}
                                            onClick={() => void loadMore()}
                                            className="cursor-pointer"
                                            data-testid="info-show-more"
                                        >
                                            {loadingMore
                                                ? 'Loading…'
                                                : 'Show more'}
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                        </section>
                    </>
                )}
            </div>

            <ImageLightbox
                image={lightboxImage}
                onClose={() => setLightboxImage(null)}
            />
        </aside>
    );
};

export default InfoPanel;
