import { BUSINESS, CONTACT } from '@/components/public/public-links';
import {
    REDEMPTION_VALUES,
    REWARD_BENEFITS,
    REWARD_KINDS,
    REWARD_TERMS,
    REWARD_TIERS,
    benefitAudience,
    formatPoints,
    pointsValue,
} from '@/lib/rewards';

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

/** "For all members" as "for all members", keeping a tier's capital. */
const lowerFirst = (text: string) =>
    text.charAt(0).toLowerCase() + text.slice(1);

/** What points redeem for, as one phrase: "product credits, …, and furniture …". */
const rewardKinds = REWARD_KINDS.map((reward) => lowerFirst(reward.label));
const redeemableFor = `${rewardKinds.slice(0, -1).join(', ')}, and ${rewardKinds.at(-1)}`;

const reachUs = `Email ${CONTACT.email}, call ${CONTACT.phones.map((phone) => phone.label).join(' or ')}, or visit our showroom at ${BUSINESS.address}.`;

const registration = `SEC Registration No. ${BUSINESS.secRegistration}, TIN ${BUSINESS.tin}`;

/** The consumer's rights no term may take away, in one sentence. */
const consumerRights =
    'Nothing in these terms limits your rights under the Consumer Act of the Philippines (Republic Act No. 7394) and the Civil Code, including the warranties against hidden defects, or your right to have a defective item, or one that is not as described, repaired, replaced or refunded.';

export const TERMS: LegalDocument = {
    title: 'Terms & Conditions',
    updated: TERMS_UPDATED,
    intro: `Regray Design Group is a group of brands run by ${company} (${registration}), a corporation registered with the Securities and Exchange Commission of the Philippines, with its office and showroom at ${BUSINESS.address} ("Regray", "we", "us"). These terms apply when you use this website, open a client account, ask us for a quotation or buy from us.`,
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
                'A quotation is valid for 30 days unless it states another period. A discount given in a quotation is reviewed again if the quotation is not accepted within that period. Measurements taken on site may change the final quantities, and we will tell you before anything changes the price.',
            ],
        },
        {
            heading: 'Prices and payment',
            paragraphs: [
                'Prices are in Philippine pesos and do not include VAT: 12% VAT is added to the quoted prices. Once you approve a quotation, we send a billing statement with the total contract amount, VAT included, and the payments due.',
                'Installation is paid in one of two ways, as your quotation states:',
            ],
            list: [
                'in full before we schedule our installers to go to your site; or',
                '70% before we schedule our installers, and the remaining 30% once installation is complete.',
            ],
        },
        {
            heading: 'How to pay',
            paragraphs: [
                'You may pay in cash or by check at our showroom, by bank deposit or transfer to the BDO account named in your quotation, or online by card, GCash, Maya or QR Ph. Our accounting team issues an official invoice registered with the Bureau of Internal Revenue (BIR) for your payments. The email we send when an online payment goes through is an acknowledgement of payment, not the invoice.',
                'Online payments are processed by PayMongo Payments, Inc., which is licensed by the Bangko Sentral ng Pilipinas. You enter your card or e-wallet details on PayMongo’s secure page; we never see or keep your full card number. We do not add any fee for paying online: you pay the amount due and nothing more.',
            ],
        },
        {
            heading: 'Delivery and installation',
            paragraphs: [
                'Unless your quotation says otherwise, delivery takes about 10 to 20 days for items we have on hand and about 30 to 45 days for items we order for you (indent orders). We agree the delivery and installation dates with you. Please make sure the site is ready and that our team can reach it safely on the agreed day. Delays caused by site conditions, access or changes requested after ordering may move the schedule and, where they add work, the price.',
                'For deliveries, as our quotations also set out:',
            ],
            list: [
                'A person you authorize must be present to supervise the delivery.',
                'The drop-off point must be reachable by our boom truck. The truck comes with its driver and two helpers only. To unload, you may provide at least six people of your own, guided by three of our delivery team, or ask us for extra manpower at ₱800 per person.',
                'Additional charges for manpower, mobilization and delivery may apply. They are stated in your quotation.',
                'For projects outside Metro Manila, our workers’ transport and accommodation are at your cost, and are agreed and written into the contract before work starts. If you ask us to book our workers’ flights, you pay for them in advance. Meals for our workers are optional.',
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
                'Every project is made for its client: stone is chosen, ordered, cut and fitted for your space. So we review each refund request on its own, following these rules, which our Return & Refund Policy also sets out:',
            ],
            list: [
                'Inquiries, site visits and quotations come before any payment. Until you approve a quotation, you can cancel your inquiry yourself from your account, and there is nothing to refund. After you approve it, message us to cancel.',
                'To cancel after you have paid, tell us in writing, through the chat in your account or by email, with your inquiry reference. What can be refunded depends on how far the work has gone: materials already ordered, imported or reserved for you; stone already cut, fabricated or finished to your measurements; delivery, installation and other work already done; and costs a supplier will not return to us.',
                'Stone and other materials cut, fabricated or specially ordered for your project cannot be returned because you changed your mind once that work has started. This never applies to items that are defective or not what your quotation describes.',
                'Check your items at delivery and tell us as soon as you can if anything is damaged, defective or not what you ordered. Photos help us act quickly, but they are not required. Where the fault is ours, we will repair or replace the item, or refund it if neither is possible.',
                'Once we agree a refund, we confirm the amount with you in writing. Online payments (card, GCash, Maya, QR Ph) are refunded to the same card or e-wallet through PayMongo; cash, check and bank payments are refunded by bank transfer or check to the person or company that paid.',
                'If a project is refunded, in full or in part, the Regray Rewards points it earned are taken back and it no longer counts toward your membership tier.',
            ],
        },
        {
            heading: 'Visits and appointments',
            paragraphs: [
                'You can change or cancel a visit from your account. Please do it as early as you can, so the time can be offered to someone else.',
            ],
        },
        {
            heading: 'Regray Rewards: membership tiers',
            paragraphs: [
                'Regray Rewards is a lifetime membership for our clients. You earn points on every purchase, and your tier follows your lifetime purchases and sets how much you earn back in points:',
            ],
            list: REWARD_TIERS.map(
                (tier) =>
                    `${tier.label} (${lowerFirst(tier.range)}): ${tier.rate} back in points.`,
            ),
        },
        {
            heading: 'Regray Rewards: benefits',
            paragraphs: [
                'Every member earns rewards and gets member-exclusive promotions. More benefits unlock as you move up:',
            ],
            list: REWARD_BENEFITS.map(
                (benefit) =>
                    `${benefit.label}: ${lowerFirst(benefitAudience(benefit))}.`,
            ),
        },
        {
            heading: 'Regray Rewards: redeeming points',
            paragraphs: [
                `Points can be used towards your next project, for ${redeemableFor}. What points are worth:`,
            ],
            list: REDEMPTION_VALUES.map(
                (points) =>
                    `${formatPoints(points)} points: ${pointsValue(points)}.`,
            ),
        },
        {
            heading: 'Regray Rewards: program rules',
            paragraphs: ['Membership, points and benefits follow these rules:'],
            list: REWARD_TERMS,
        },
        {
            heading: 'Your information',
            paragraphs: [
                'We use your information to run your account, answer your inquiries, carry out your project and arrange your visits. Promotional emails and announcements are only sent if you ask for them, and you can turn them off at any time from Account & Security in your profile.',
                'We do not sell your personal information. We share it only as needed with PayMongo, which processes online payments; the providers that host our website and files, deliver our emails and alert us to errors; the AI service our staff use to look up project details and draft documents; the brands, suppliers and installation partners working on your project; and government agencies, courts or regulators when the law requires it. Some of these providers store or process information outside the Philippines; we remain responsible for it wherever it is. We keep your information while your account is open, and project and payment records for as long as tax and accounting laws require.',
                'Under the Data Privacy Act of 2012 you have the right to be informed about how your information is used; to see it; to have it corrected; to object to its use or withdraw your consent; to have it blocked or deleted when it is no longer needed or was used unlawfully; to receive a copy in a common electronic format; to claim damages; and to file a complaint with the National Privacy Commission. Our Privacy Policy sets this out in full.',
            ],
        },
        {
            heading: 'Our responsibility',
            paragraphs: [
                `We are responsible for supplying and installing what your agreed quotation describes, with reasonable care and skill. We are not responsible for losses we could not reasonably have foreseen, or for delays caused by events outside our control. ${consumerRights}`,
            ],
        },
        {
            heading: 'Governing law',
            paragraphs: [
                'These terms are governed by the laws of the Philippines. Any court case will be brought before the proper courts of Makati City. This does not affect your right to file a consumer complaint with the Department of Trade and Industry (DTI).',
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
            paragraphs: [`${company}, ${registration}. ${reachUs}`],
        },
    ],
};

export const PRIVACY: LegalDocument = {
    title: 'Privacy Policy',
    updated: '14 December 2026',
    intro: `${company} (${registration}, "Regray", "we", "us") runs this website and the client accounts on it, and is the personal information controller of the information you give us. This policy explains what personal information we collect, why, who we share it with, and the rights you have under the Data Privacy Act of 2012 (Republic Act No. 10173).`,
    sections: [
        {
            heading: 'What we collect',
            paragraphs: ['We collect only what we need to serve you:'],
            list: [
                'Account details: your name, email address, phone number and password (stored scrambled, never in plain text), and a profile photo if you add one. If you sign in with Google, we receive your name, email address and Google account ID from Google.',
                'Project details: the addresses, site details, measurements, photos, files and chat messages you send us about your inquiries and projects, and the visits you book.',
                'Payment details: the amounts you pay, how you paid, and for online payments the card brand and its last four digits or the e-wallet used, with the payment provider’s reference. We never receive or keep your full card number or security code.',
                'Technical details: your IP address and browser, kept with your sign-in session, and the cookies needed to keep you signed in and your account secure.',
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
                'PayMongo Payments, Inc., which processes online payments. Card and e-wallet details are entered on PayMongo’s secure page and handled under its own privacy policy and the card industry’s security standard (PCI DSS).',
                'Service providers that host our website, database and files, deliver our emails, and alert us to errors on the website.',
                'An AI service our staff use to look up project details and draft documents such as quotations. It receives only what a staff member’s request needs, and its terms do not allow it to use our information to train its models.',
                'The brands, suppliers and installation partners working on your project, only what they need to supply, deliver or install it.',
                'Government agencies, courts or regulators, when the law requires it.',
            ],
        },
        {
            heading: 'Information stored outside the Philippines',
            paragraphs: [
                'Some of our service providers store or process information on servers outside the Philippines. We use only providers bound by contract to keep it confidential and secure, and we remain responsible for your information wherever it is processed, as the Data Privacy Act requires.',
            ],
        },
        {
            heading: 'How long we keep it',
            paragraphs: [
                'We keep your account information while your account is open. Project and payment records are kept for as long as tax, accounting and other laws require. After that, we delete or anonymise them.',
                'You can delete your account yourself from Account & Security in your profile. If it is still linked to an inquiry, a booking or another record we must keep, we keep what the law requires and tell you why.',
            ],
        },
        {
            heading: 'How we protect it',
            paragraphs: [
                'Your information travels over an encrypted connection, access to it is limited to the staff who need it for their work, and our systems are monitored and backed up every day. No system is perfectly secure, so please keep your password private and tell us at once if you think your account has been misused.',
                'If a breach of your personal information is likely to put you at real risk, we will notify you and the National Privacy Commission within 72 hours of learning of it, as the law requires.',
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
                'We use only the cookies needed for the website to work: to keep you signed in, remember your settings and protect forms against misuse. We do not use advertising or tracking cookies.',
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
    intro: `Every project we take on is made for its client: stone is chosen, ordered, cut and fitted for your space. So ${company} ("Regray") reviews each refund request on its own, case by case, following the rules below. ${consumerRights.replace('these terms', 'this policy')}`,
    sections: [
        {
            heading: 'Before you approve a quotation',
            paragraphs: [
                'Inquiries, site visits and quotations come before any payment, so there is nothing to refund. Until you approve a quotation, you can cancel your inquiry yourself from your account. After you approve it, message us to cancel.',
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
                'Stone and other materials cut, fabricated or specially ordered for your project cannot be returned because you changed your mind once that work has started. This never applies to items that are defective or not what your quotation describes. Natural variations in colour, veining and markings are part of the material and are not defects.',
            ],
        },
        {
            heading: 'Defects, damage and wrong items',
            paragraphs: [
                'Please check your items at delivery and tell us as soon as you can if anything is damaged, defective or not what you ordered. Photos help us act quickly, but they are not required. Where the fault is ours, we will repair or replace the item, or refund it if neither is possible.',
            ],
        },
        {
            heading: 'How refunds are paid',
            paragraphs: [
                'Once we agree a refund, we confirm the amount with you in writing and note it on your inquiry.',
            ],
            list: [
                'Online payments (card, GCash, Maya, QR Ph) are refunded to the same card or e-wallet through PayMongo. How soon it shows depends on your bank or e-wallet.',
                'Cash, check and bank payments are refunded by bank transfer or check to the person or company that paid.',
                'If a project is refunded, in full or in part, the Regray Rewards points it earned are taken back and it no longer counts toward your membership tier.',
            ],
        },
        {
            heading: 'Complaints',
            paragraphs: [
                'If you are not satisfied with how we handled your request, you may file a consumer complaint with the Department of Trade and Industry (DTI).',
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
