import { Head, Link } from '@inertiajs/react';
import { PageIntro, body, frame } from '@/components/public/company-ui';
import {
    LEGAL_DOCUMENTS,
    type LegalDocumentKey,
} from '@/components/public/legal-documents';
import PublicLayout from '@/layouts/public-layout';
import { privacy, refunds, terms } from '@/routes/company';

/** The three documents, in the order the switcher lists them. */
const DOCUMENTS: { key: LegalDocumentKey; label: string; href: string }[] = [
    { key: 'terms', label: 'Terms & Conditions', href: terms.url() },
    { key: 'privacy', label: 'Privacy Policy', href: privacy.url() },
    { key: 'refunds', label: 'Return & Refund Policy', href: refunds.url() },
];

/**
 * One of the legal pages the footer links to: the Terms & Conditions, the
 * Privacy Policy or the Return & Refund Policy, with links between the three.
 * The wording is in components/public/legal-documents.
 */
export default function CompanyLegal({
    document,
}: {
    document: LegalDocumentKey;
}) {
    const legal = LEGAL_DOCUMENTS[document];

    return (
        <PublicLayout>
            <Head title={legal.title} />

            <PageIntro
                eyebrow={`Last updated ${legal.updated}`}
                title={legal.title}
            >
                <p className="text-muted-foreground">{legal.intro}</p>
            </PageIntro>

            <nav
                aria-label="Legal pages"
                className={`flex flex-wrap justify-center gap-x-6 gap-y-3 border-y border-border py-5 ${frame}`}
            >
                {DOCUMENTS.map((item) => (
                    <Link
                        key={item.key}
                        href={item.href}
                        aria-current={
                            item.key === document ? 'page' : undefined
                        }
                        className="text-base font-medium underline-offset-4 hover:underline aria-[current=page]:underline"
                    >
                        {item.label}
                    </Link>
                ))}
            </nav>

            <article
                className={`mx-auto flex max-w-180 flex-col gap-[clamp(2rem,4vw,2.75rem)] pt-[clamp(2.5rem,5vw,4rem)] pb-[clamp(5rem,9vw,8rem)] ${frame}`}
                data-testid={`legal-${document}`}
            >
                {legal.sections.map((section, index) => (
                    <section
                        key={section.heading}
                        aria-labelledby={`legal-section-${index}`}
                        className="flex flex-col gap-3"
                    >
                        <h2
                            id={`legal-section-${index}`}
                            className="font-display text-[clamp(1.25rem,1.7vw,1.5rem)] font-light"
                        >
                            {index + 1}. {section.heading}
                        </h2>
                        {section.paragraphs.map((paragraph) => (
                            <p key={paragraph} className={body}>
                                {paragraph}
                            </p>
                        ))}
                        {section.list ? (
                            <ul className={`list-disc space-y-2 pl-6 ${body}`}>
                                {section.list.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        ) : null}
                    </section>
                ))}
            </article>
        </PublicLayout>
    );
}
