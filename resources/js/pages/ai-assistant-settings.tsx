import { Head, router, usePage } from '@inertiajs/react';
import {
    Ban,
    Bot,
    Database,
    FileText,
    Gauge,
    PlugZap,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { update as saveSettings } from '@/routes/assistant/settings';
import type { AssistantSettings, AssistantUsage } from '@/types/assistant';

type PageProps = {
    settings: AssistantSettings;
    usage: AssistantUsage;
    /** Whether the server has an API key; without one the chat says it is not set up. */
    configured: boolean;
};

const HISTORY_OPTIONS = [
    { value: 30, label: '30 days' },
    { value: 90, label: '90 days' },
    { value: 365, label: '1 year' },
];

const Card = ({
    icon: Icon,
    title,
    description,
    children,
}: {
    icon: typeof Bot;
    title: string;
    description: string;
    children: ReactNode;
}) => (
    <section className="rounded-md border border-sidebar-border">
        <header className="flex items-start gap-3 border-b border-sidebar-border px-4 py-3 sm:px-5">
            <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-md bg-secondary">
                <Icon className="size-4" aria-hidden />
            </span>
            <div>
                <h3 className="font-bold tracking-[-0.02em]">{title}</h3>
                <p className="text-xs text-secondary-foreground">
                    {description}
                </p>
            </div>
        </header>
        <div className="space-y-5 px-4 py-5 sm:px-5">{children}</div>
    </section>
);

const ToggleRow = ({
    id,
    label,
    hint,
    checked,
    onChange,
}: {
    id: string;
    label: string;
    hint: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) => (
    <div className="flex items-start justify-between gap-4">
        <div>
            <Label htmlFor={id} className="font-bold">
                {label}
            </Label>
            <p className="mt-1 text-xs text-secondary-foreground">{hint}</p>
        </div>
        <Switch id={id} checked={checked} onCheckedChange={onChange} />
    </div>
);

/** A choice of a few, laid out as buttons so all of them are in view. */
const Segmented = <T extends string>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: T;
    options: Array<{ value: T; label: string; hint: string }>;
    onChange: (value: T) => void;
}) => (
    <fieldset className="space-y-2">
        <legend className="mb-2 text-sm font-medium">{label}</legend>
        <div className="grid gap-2 sm:grid-cols-3">
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    aria-pressed={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'rounded-md border px-3 py-2.5 text-left transition-colors',
                        value === option.value
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-sidebar-border hover:bg-secondary',
                    )}
                >
                    <span className="block text-sm font-bold">
                        {option.label}
                    </span>
                    <span
                        className={cn(
                            'block text-xs',
                            value === option.value
                                ? 'opacity-80'
                                : 'text-secondary-foreground',
                        )}
                    >
                        {option.hint}
                    </span>
                </button>
            ))}
        </div>
    </fieldset>
);

/**
 * How the AI Assistant behaves, what it may read, what it refuses and its
 * limits. The admin's alone. Every save is recorded in the audit log.
 */
const AiAssistantSettings = () => {
    const { settings: saved, usage, configured } = usePage<PageProps>().props;
    const [settings, setSettings] = useState<AssistantSettings>(saved);
    const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
    const [processing, setProcessing] = useState(false);
    const dirty = JSON.stringify(settings) !== JSON.stringify(saved);

    // After a save the server's copy is the one to edit.
    useEffect(() => setSettings(saved), [saved]);

    const set = <K extends keyof AssistantSettings>(
        key: K,
        value: AssistantSettings[K],
    ) => setSettings((current) => ({ ...current, [key]: value }));

    const save = () =>
        router.put(saveSettings.url(), settings, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setErrors({}),
            onError: (bag) => setErrors(bag),
        });

    return (
        <>
            <Head title="Settings · AI Assistant" />
            <PageHeader
                variant="action"
                title="AI Settings"
                subtitle="Control how the assistant behaves, what it can read and what it must refuse. Changes apply to everyone's next message."
                action={
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={!dirty}
                            onClick={() => {
                                setSettings(saved);
                                setErrors({});
                            }}
                        >
                            Discard
                        </Button>
                        <Button
                            type="button"
                            disabled={!dirty || processing}
                            onClick={save}
                        >
                            Save changes
                        </Button>
                    </>
                }
            />

            {configured ? null : (
                <p
                    className="mb-5 flex items-start gap-2 rounded-md border border-sidebar-border bg-secondary/60 px-4 py-3 text-sm"
                    role="status"
                >
                    <PlugZap
                        className="mt-0.5 size-4 shrink-0 text-secondary-foreground"
                        aria-hidden
                    />
                    <span>
                        <span className="font-bold">Not set up yet.</span> The
                        server needs an Anthropic API key (ANTHROPIC_API_KEY)
                        before the assistant can answer. These settings are
                        saved meanwhile.
                    </span>
                </p>
            )}

            <dl className="mb-5 grid grid-cols-3 divide-x divide-sidebar-border rounded-md border border-sidebar-border">
                {[
                    ['Messages this month', usage.messages.toLocaleString()],
                    ['Active users', String(usage.activeUsers)],
                    ['Estimated cost', usage.estimatedCost],
                ].map(([label, value]) => (
                    <div key={label} className="px-3 py-3 sm:px-5">
                        <dt className="text-[0.6875rem] font-bold tracking-[0.08em] text-secondary-foreground uppercase">
                            {label}
                        </dt>
                        <dd className="mt-1 text-lg font-bold tracking-[-0.03em] sm:text-2xl">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="grid gap-5 xl:grid-cols-2">
                <Card
                    icon={Bot}
                    title="Behavior"
                    description="Its name, how it speaks and how much it thinks."
                >
                    <ToggleRow
                        id="enabled"
                        label="Assistant is on"
                        hint="Turn it off to pause the assistant for everyone. History is kept."
                        checked={settings.enabled}
                        onChange={(value) => set('enabled', value)}
                    />
                    <div className="space-y-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            value={settings.name}
                            onChange={(event) =>
                                set('name', event.target.value)
                            }
                            maxLength={60}
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="instructions">Instructions</Label>
                        <Textarea
                            id="instructions"
                            rows={5}
                            value={settings.instructions}
                            onChange={(event) =>
                                set('instructions', event.target.value)
                            }
                            maxLength={4000}
                        />
                        <InputError message={errors.instructions} />
                        <p className="text-xs text-secondary-foreground">
                            What the assistant should know about Regray and how
                            it should help. Written as you'd brief a new
                            colleague.
                        </p>
                    </div>
                    <Segmented
                        label="Tone"
                        value={settings.tone}
                        onChange={(value) => set('tone', value)}
                        options={[
                            {
                                value: 'friendly',
                                label: 'Friendly',
                                hint: 'Warm and approachable',
                            },
                            {
                                value: 'professional',
                                label: 'Professional',
                                hint: 'Polished and formal',
                            },
                            {
                                value: 'concise',
                                label: 'Concise',
                                hint: 'Straight to the point',
                            },
                        ]}
                    />
                    <Segmented
                        label="Answer length"
                        value={settings.length}
                        onChange={(value) => set('length', value)}
                        options={[
                            {
                                value: 'short',
                                label: 'Short',
                                hint: 'A few sentences',
                            },
                            {
                                value: 'balanced',
                                label: 'Balanced',
                                hint: 'As long as needed',
                            },
                            {
                                value: 'detailed',
                                label: 'Detailed',
                                hint: 'Thorough, with steps',
                            },
                        ]}
                    />
                    <Segmented
                        label="Thinking effort"
                        value={settings.effort}
                        onChange={(value) => set('effort', value)}
                        options={[
                            {
                                value: 'low',
                                label: 'Fast',
                                hint: 'Quick replies, lowest cost',
                            },
                            {
                                value: 'medium',
                                label: 'Balanced',
                                hint: 'Recommended',
                            },
                            {
                                value: 'high',
                                label: 'Thorough',
                                hint: 'Best for analysis, slower',
                            },
                        ]}
                    />
                </Card>

                <div className="space-y-5">
                    <Card
                        icon={Database}
                        title="What it can read"
                        description="Every source is limited to what the person asking may already see."
                    >
                        <ToggleRow
                            id="read-sales"
                            label="Sales"
                            hint="Contracts won, total sales by month and service, open quotes, pipeline."
                            checked={settings.read_sales}
                            onChange={(value) => set('read_sales', value)}
                        />
                        <ToggleRow
                            id="read-projects"
                            label="Projects"
                            hint="Each inquiry: what it is, its client, when it started, its status and history."
                            checked={settings.read_projects}
                            onChange={(value) => set('read_projects', value)}
                        />
                        <ToggleRow
                            id="read-payments"
                            label="Payments and collections"
                            hint="What each project has paid and what is left to collect."
                            checked={settings.read_payments}
                            onChange={(value) => set('read_payments', value)}
                        />
                        <ToggleRow
                            id="read-schedules"
                            label="Schedules"
                            hint="Site visits, measurements and installations, with who is going."
                            checked={settings.read_schedules}
                            onChange={(value) => set('read_schedules', value)}
                        />
                        <ToggleRow
                            id="read-backlog"
                            label="Backlog"
                            hint="Back jobs after a project closes: the concern, its scope, payment and visit."
                            checked={settings.read_backlog}
                            onChange={(value) => set('read_backlog', value)}
                        />
                    </Card>

                    <Card
                        icon={FileText}
                        title="What it can do"
                        description="Only for people who may already move an inquiry's sales status."
                    >
                        <ToggleRow
                            id="allow-quotation-letters"
                            label="Quotation letters"
                            hint="Drafts a quotation letter from an inquiry with the studio's template, and changes it when asked. Prices always come from the person."
                            checked={settings.allow_quotation_letters}
                            onChange={(value) =>
                                set('allow_quotation_letters', value)
                            }
                        />
                    </Card>

                    <Card
                        icon={Ban}
                        title="Policies"
                        description="What it must not do, and what it reminds people of."
                    >
                        <div className="space-y-2">
                            <Label htmlFor="refused">
                                Topics it must refuse
                            </Label>
                            <Textarea
                                id="refused"
                                rows={4}
                                value={settings.refused_topics}
                                onChange={(event) =>
                                    set('refused_topics', event.target.value)
                                }
                            />
                            <p className="text-xs text-secondary-foreground">
                                One per line. It politely declines and suggests
                                who to ask instead.
                            </p>
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="disclaimer">
                                Disclaimer under the chat
                            </Label>
                            <Input
                                id="disclaimer"
                                value={settings.disclaimer}
                                onChange={(event) =>
                                    set('disclaimer', event.target.value)
                                }
                                maxLength={200}
                            />
                            <InputError message={errors.disclaimer} />
                        </div>
                        <p className="flex items-start gap-2 rounded-md bg-secondary/60 px-3 py-2 text-xs text-secondary-foreground">
                            <ShieldCheck
                                className="mt-0.5 size-3.5 shrink-0"
                                aria-hidden
                            />
                            Always on: it looks everything up again for each
                            answer, only from what the person asking can see in
                            Regray, and never guesses a number. Stock is out of
                            its scope.
                        </p>
                    </Card>

                    <Card
                        icon={Gauge}
                        title="Limits"
                        description="Keep usage and cost in check."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="daily-limit">
                                    Messages per person per day
                                </Label>
                                <Input
                                    id="daily-limit"
                                    type="number"
                                    min={1}
                                    max={1000}
                                    value={settings.daily_limit}
                                    onChange={(event) =>
                                        set(
                                            'daily_limit',
                                            Number(event.target.value),
                                        )
                                    }
                                />
                                <InputError message={errors.daily_limit} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="keep-history">
                                    Keep chat history
                                </Label>
                                <Select
                                    value={String(settings.keep_history_days)}
                                    onValueChange={(value) =>
                                        set('keep_history_days', Number(value))
                                    }
                                >
                                    <SelectTrigger
                                        id="keep-history"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {HISTORY_OPTIONS.map((option) => (
                                            <SelectItem
                                                key={option.value}
                                                value={String(option.value)}
                                            >
                                                {option.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                    </Card>
                </div>
            </div>
        </>
    );
};

export default AiAssistantSettings;
