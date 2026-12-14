import { BUSINESS, CONTACT } from '@/components/public/public-links';

/**
 * The Terms & Conditions, Privacy Policy and Refund Policy, as public pages
 * (company/legal) and, for the terms, in the sign-up dialog too. PayMongo
 * asks every merchant's website to show all three.
 *
 * When the terms' wording changes, change `legal.terms_version` too
 * (config/legal.php), so each stored agreement says which wording it was,
 * and change `TERMS_UPDATED` to match.
 */

export type LegalSection = {
    heading: string;
    paragraphs: string[];
    /** Points shown as a list after the paragraphs. */
    list?: string[];
};

export type LegalDocumentKey = 'terms' | 'privacy' | 'refunds';

export type LegalDocument = {
    title: string;
    updated: string;
    intro: string;
    sections: LegalSection[];
};

/** The day the terms last changed: the same date as `legal.terms_version`. */
const TERMS_UPDATED = '14 December 2026';

const company = BUSINESS.registeredName;

const reachUs = `Email ${CONTACT.email}, call ${CONTACT.phones.map((phone) => phone.label).join(' or ')}, or visit our showroom at ${BUSINESS.address}.`;

export const TERMS: LegalDocument = {
    title: 'Terms & Conditions',
    updated: TERMS_UPDATED,
    intro: `Regray Design Group is a group of brands run by ${company}, a corporation registered in the Philippines ("Regray", "we", "us"). These terms apply when you use this website, open a client account, ask us for a quotation or buy from us.`,
    sections: [
        {
            heading: 'Your account',
            paragraphs: [
                'You are responsible for the details you give us and for keeping your password to yourself. Tell us straight away if you think someone else has used your account.',
            ],
        },
        {
            heading: 'Inquiries and quotations',
            paragraphs: [
                'An inquiry is a request, not an order. Prices, stock and lead times are confirmed in the quotation we send you, and a quotation is only binding once both sides have agreed to it.',
                'A quotation is valid for the period it states. Measurements taken on site may change the final quantities, and we will tell you before anything changes the price.',
            ],
        },
        {
            heading: 'Prices and payment',
            paragraphs: [
                'Prices are in Philippine pesos and include or exclude VAT as the quotation states. Once you approve a quotation, we send a billing statement with the total contract amount and the payments due.',
                'You may pay by bank transfer, at our showroom, or online by card, GCash, Maya or QR Ph. We issue an official BIR invoice for each payment.',
                'Online payments are processed by PayMongo, a payment provider licensed in the Philippines. You enter your card or e-wallet details on their secure page; we never see or keep your full card number. A convenience fee may apply to an online payment. It is shown, with the total, before you pay, and it is not part of the contract amount.',
            ],
        },
        {
            heading: 'Delivery and installation',
            paragraphs: [
                'We agree the delivery and installation dates with you. Please make sure the site is ready and that our team can reach it safely on the agreed day. Delays caused by site conditions, access or changes requested after ordering may move the schedule and, where they add work, the price.',
            ],
        },
        {
            heading: 'Natural stone',
            paragraphs: [
                'Stone is a natural material. Colour, veining and markings vary from slab to slab and from the photos on this site. These natural variations are part of the material and are not defects.',
            ],
        },
        {
            heading: 'Cancellations and refunds',
            paragraphs: [
                'How we handle a cancellation, a refund or a defect is set out in our Refund Policy, which forms part of these terms.',
            ],
        },
        {
            heading: 'Visits and appointments',
            paragraphs: [
                'Please change or cancel a visit through your account as early as you can, so the time can be offered to someone else.',
            ],
        },
        {
            heading: 'Regray Rewards',
            paragraphs: [
                'Membership in Regray Rewards, its points and its benefits follow the program rules on the Regray Rewards page.',
            ],
        },
        {
            heading: 'Your information',
            paragraphs: [
                'We use your information to run your account, answer your inquiries, carry out your project and arrange your visits, as our Privacy Policy explains. Promotional emails and announcements are only sent if you ask for them, and you can turn them off at any time from Account & Security in your profile.',
            ],
        },
        {
            heading: 'Our responsibility',
            paragraphs: [
                'We are responsible for supplying and installing what your agreed quotation describes, with reasonable care and skill. We are not responsible for losses we could not reasonably have foreseen, or for delays caused by events outside our control. Nothing in these terms limits your rights as a consumer under Philippine law.',
            ],
        },
        {
            heading: 'Governing law',
            paragraphs: [
                'These terms are governed by the laws of the Philippines. Any dispute will be brought before the proper courts of Makati City.',
            ],
        },
        {
            heading: 'Changes to these terms',
            paragraphs: [
                'We may update these terms. The version you agreed to is kept with your account, and this page always shows the latest one.',
            ],
        },
        {
            heading: 'Contact us',
            paragraphs: [reachUs],
        },
    ],
};

export const PRIVACY: LegalDocument = {
    title: 'Privacy Policy',
    updated: '14 December 2026',
    intro: `${company} ("Regray", "we", "us") runs this website and the client accounts on it. This policy explains what personal information we collect, why, who we share it with, and the rights you have under the Data Privacy Act of 2012 (Republic Act No. 10173).`,
    sections: [
        {
            heading: 'What we collect',
            paragraphs: ['We collect only what we need to serve you:'],
            list: [
                'Account details: your name, email address, phone number and password (stored scrambled, never in plain text). If you sign in with Google, we receive your name, email address and profile photo from Google.',
                'Project details: the addresses, site details, measurements, photos, files and messages you send us about your inquiries and projects, and the visits you book.',
                'Payment details: the amounts you pay, how you paid, and for online payments the card brand and its last four digits or the e-wallet used, with the payment provider’s reference. We never receive or keep your full card number or security code.',
                'Technical details: your IP address, browser and the cookies needed to keep you signed in and your account secure.',
                'Your preferences, such as whether you want promotional emails.',
            ],
        },
        {
            heading: 'How we use it',
            paragraphs: [
                'We use your information to create and run your account; to answer your inquiries and prepare quotations; to carry out, deliver and install your project; to take and record payments and issue receipts and invoices; to arrange visits; to keep you updated by email and in your account; to run Regray Rewards; to keep the website secure and fix problems; and, only if you ask for them, to send you promotions.',
                'We process it because we need to in order to carry out what you asked of us or our agreement with you, because the law requires it (for example, tax and accounting records), for our legitimate interest in running and securing our business, or with your consent, which you may withdraw at any time.',
            ],
        },
        {
            heading: 'Who we share it with',
            paragraphs: [
                'We do not sell your personal information. We share it only as needed with:',
            ],
            list: [
                'PayMongo, which processes online payments. Card and e-wallet details are entered on PayMongo’s secure page and handled under its own privacy policy and the card industry’s security standard (PCI DSS).',
                'Service providers that host our website and files, deliver our emails, monitor errors and provide tools our team uses, under agreements that keep your information confidential.',
                'The brands, suppliers and installation partners working on your project, only what they need to supply, deliver or install it.',
                'Government agencies, courts or regulators, when the law requires it.',
            ],
        },
        {
            heading: 'How long we keep it',
            paragraphs: [
                'We keep your account information while your account is open. Project and payment records are kept for as long as tax, accounting and other laws require. After that, we delete or anonymise them.',
            ],
        },
        {
            heading: 'How we protect it',
            paragraphs: [
                'Your information travels over an encrypted connection, access to it is limited to the staff who need it for their work, and our systems are monitored and backed up. No system is perfectly secure, so please keep your password private and tell us at once if you think your account has been misused.',
            ],
        },
        {
            heading: 'Your rights',
            paragraphs: [
                'Under the Data Privacy Act you have the right to be informed about how your information is used; to see the information we hold about you; to have it corrected; to object to its use or withdraw your consent; to have it blocked or deleted when it is no longer needed or was used unlawfully; to receive a copy in a common electronic format; and to claim damages. You may also file a complaint with the National Privacy Commission.',
                'You can update most of your details yourself in your profile, and turn promotional emails off in Account & Security. For anything else, contact our Data Protection Officer below.',
            ],
        },
        {
            heading: 'Cookies',
            paragraphs: [
                'We use only the cookies needed for the website to work: to keep you signed in, remember your settings and protect forms against misuse. We do not use advertising cookies.',
            ],
        },
        {
            heading: 'Children',
            paragraphs: [
                'Client accounts are for adults. We do not knowingly collect information from anyone under 18.',
            ],
        },
        {
            heading: 'Changes to this policy',
            paragraphs: [
                'We may update this policy. This page always shows the latest version and the date it changed.',
            ],
        },
        {
            heading: 'Contact our Data Protection Officer',
            paragraphs: [
                `For questions about your information or to use your rights, email ${CONTACT.email} with "Data privacy" in the subject, or write to the Data Protection Officer, ${company}, ${BUSINESS.address}.`,
            ],
        },
    ],
};

export const REFUNDS: LegalDocument = {
    title: 'Return & Refund Policy',
    updated: '14 December 2026',
    intro: `Every project we take on is made for its client: stone is chosen, ordered, cut and fitted for your space. So ${company} ("Regray") reviews each refund request on its own, case by case, following the rules below.`,
    sections: [
        {
            heading: 'Before you approve a quotation',
            paragraphs: [
                'Inquiries, site visits and quotations come before any payment, so there is nothing to refund. You may withdraw an inquiry at any time from your account.',
            ],
        },
        {
            heading: 'Cancelling after you have paid',
            paragraphs: [
                'Tell us in writing, through the chat in your account or by email, with your inquiry reference. We look at how far the work has gone when deciding what can be refunded, including:',
            ],
            list: [
                'materials already ordered, imported or reserved for you;',
                'stone already cut, fabricated or finished to your measurements;',
                'delivery, installation and other work already done;',
                'costs a supplier will not return to us.',
            ],
        },
        {
            heading: 'Items that cannot be returned',
            paragraphs: [
                'Stone and other materials cut, fabricated or specially ordered for your project cannot be returned once that work has started, unless they are defective or not what your quotation describes. Natural variations in colour, veining and markings are part of the material and are not defects.',
            ],
        },
        {
            heading: 'Defects, damage and wrong items',
            paragraphs: [
                'Please check your items at delivery and tell us as soon as you can, with photos, if anything is damaged, defective or not what you ordered. Where the fault is ours, we will repair or replace it, or refund it if neither is possible.',
            ],
        },
        {
            heading: 'How refunds are paid',
            paragraphs: [
                'Once we agree a refund, we confirm the amount with you in writing and note it on your inquiry.',
            ],
            list: [
                'Online payments (card, GCash, Maya, QR Ph) are refunded to the same card or e-wallet through PayMongo. How soon it shows depends on your bank or e-wallet.',
                'Other payments are refunded by bank transfer to the account of the person or company that paid.',
                'Convenience fees charged on online payments cover the payment provider’s charges and are generally not refunded, unless the refund is because of our error.',
                'Regray Rewards points earned on an amount that is refunded are taken back.',
            ],
        },
        {
            heading: 'Contact us',
            paragraphs: [`To ask for a refund or report a problem: ${reachUs}`],
        },
    ],
};

export const LEGAL_DOCUMENTS: Record<LegalDocumentKey, LegalDocument> = {
    terms: TERMS,
    privacy: PRIVACY,
    refunds: REFUNDS,
};
