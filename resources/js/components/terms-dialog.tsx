import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { TERMS } from '@/components/public/legal-documents';
import { privacy, refunds } from '@/routes/company';

/**
 * The Terms & Conditions, over the page that asks about them, so nothing
 * typed into a form is lost by reading them. The same wording as the public
 * Terms page (components/public/legal-documents); when it changes, change
 * TERMS_VERSION too (config/legal.php). The Privacy and Refund pages it
 * links to open in a new tab, for the same reason.
 *
 * With `onAgree` the footer also offers "I agree", for the sign-up form to
 * tick its box with; without it there is only Close.
 */
const TermsDialog = ({
    open,
    onOpenChange,
    version,
    onAgree,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The version a new agreement is stored with (config/legal.php). */
    version: string;
    onAgree?: () => void;
}) => (
    <Dialog open={open} onOpenChange={onOpenChange}>
        <DialogContent className="flex max-h-[85vh] flex-col gap-0 p-0">
            <DialogHeader className="border-b border-border p-5 pr-14">
                <DialogTitle className="text-lg font-bold tracking-[-0.03em]">
                    Terms &amp; Conditions
                </DialogTitle>
                <DialogDescription>Version {version}</DialogDescription>
            </DialogHeader>

            <div className="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
                <p className="text-sm leading-relaxed text-secondary-foreground">
                    {TERMS.intro}
                </p>
                {TERMS.sections.map((section) => (
                    <section key={section.heading} className="space-y-1.5">
                        <h3 className="text-sm font-bold tracking-[-0.02em]">
                            {section.heading}
                        </h3>
                        {section.paragraphs.map((paragraph) => (
                            <p
                                key={paragraph}
                                className="text-sm leading-relaxed text-secondary-foreground"
                            >
                                {paragraph}
                            </p>
                        ))}
                        {section.list ? (
                            <ul className="list-disc space-y-1 pl-5 text-sm leading-relaxed text-secondary-foreground">
                                {section.list.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        ) : null}
                    </section>
                ))}
                <p
                    className="text-sm leading-relaxed text-secondary-foreground"
                    data-test="terms-related"
                >
                    Please read our{' '}
                    <a
                        href={privacy.url()}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-medium text-foreground underline underline-offset-4"
                    >
                        Privacy Policy
                    </a>{' '}
                    and{' '}
                    <a
                        href={refunds.url()}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-medium text-foreground underline underline-offset-4"
                    >
                        Return &amp; Refund Policy
                    </a>{' '}
                    too. They open in a new tab.
                </p>
            </div>

            <DialogFooter className="border-t border-border p-5">
                <Button
                    type="button"
                    variant={onAgree === undefined ? 'default' : 'outline'}
                    onClick={() => onOpenChange(false)}
                >
                    Close
                </Button>
                {onAgree === undefined ? null : (
                    <Button
                        type="button"
                        onClick={onAgree}
                        data-test="terms-agree"
                    >
                        I agree
                    </Button>
                )}
            </DialogFooter>
        </DialogContent>
    </Dialog>
);

export default TermsDialog;
