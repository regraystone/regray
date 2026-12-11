/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    HELD_ADDRESS,
    REQUIREMENTS_STEP,
    REVIEW_STEP,
    buildInquiryFormData,
    mapInquiryErrors,
    readInquiryFlash,
} from '../../resources/js/lib/inquiry-flow.ts';

const file = (name, contents = 'x') =>
    new File([contents], name, { type: 'application/pdf' });

/** A question as InquiryDetailFieldResource sends it. */
const field = (slug, label, scope, answerType, overrides = {}) => ({
    slug,
    label,
    scope,
    answerType,
    required: true,
    allowsCustom: answerType === 'text' || answerType === 'number',
    options: [],
    suggestions: [],
    ...overrides,
});

/** The services the tests send under, as the page knows them. */
const services = {
    'countertop-backsplash': {
        requiresStones: true,
        fulfillment: 'installed',
        fields: [
            field('area_sqm', 'Project area (sqm)', 'project', 'number'),
            field('edge_profile', 'Edge profile', 'stone', 'choice'),
            field('finish', 'Finish', 'stone', 'choice'),
        ],
    },
    'kitchen-islands': {
        requiresStones: true,
        fulfillment: 'installed',
        fields: [
            field('area_sqm', 'Project area (sqm)', 'project', 'number'),
            field('finish', 'Finish', 'stone', 'choice'),
            field('waterfall_effect', 'Waterfall effect', 'project', 'boolean'),
        ],
    },
    'installation-only': {
        requiresStones: false,
        fulfillment: 'installed',
        fields: [],
    },
    'slab-supply-only': {
        requiresStones: true,
        fulfillment: 'delivery_or_pickup',
        fields: [
            field('quantity', 'How many pieces?', 'stone', 'number'),
            field('slab_size', 'Slab size', 'stone', 'text'),
            field('thickness', 'Thickness', 'stone', 'text'),
            field('edge_profile', 'Edge profile', 'stone', 'choice'),
            field('finish', 'Finish', 'stone', 'choice'),
        ],
    },
};

const serviceFor = (serviceId) => services[serviceId];

/** Where and when, once for the inquiry. */
const site = (overrides = {}) => ({
    propertyType: 'commercial',
    // Installed: asks no method, so a left-over one is not sent.
    deliveryMethod: 'delivery',
    addressId: '12',
    address: null,
    neededBy: '2030-01-02',
    ...overrides,
});

const send = (values, options = {}) =>
    buildInquiryFormData(
        { ...values, site: site(values.site) },
        { serviceFor, ...options },
    );

const project = (overrides = {}) => ({
    name: 'Kitchen counters',
    serviceTypeId: 'natural-stone-applications',
    serviceId: 'countertop-backsplash',
    stoneAdvice: false,
    stones: [
        {
            stoneId: 'marble',
            quantity: 4,
            // Typed under another service, which asked them: not sent.
            slabSize: '160 x 320 cm',
            thickness: '20 mm',
            edge: 'Straight Edge',
            finish: 'Honed',
        },
        {
            stoneId: 'onyx',
            quantity: 2,
            slabSize: '',
            thickness: '',
            edge: 'Half Bevel',
            finish: 'Polished',
        },
    ],
    answers: { area_sqm: '12.5' },
    brands: ['laminam'],
    brandNoPreference: false,
    notes: 'Ground floor.',
    attachments: [],
    ...overrides,
});

const keys = (body) => [...body.keys()];

describe('buildInquiryFormData', () => {
    it('names every field the way the form request validates it, and only what the service asks', () => {
        const body = send({ projects: [project()] });

        assert.deepEqual(Object.fromEntries(body.entries()), {
            'projects[0][name]': 'Kitchen counters',
            'projects[0][serviceId]': 'countertop-backsplash',
            'projects[0][stoneAdvice]': '0',
            'projects[0][stones][0][stoneId]': 'marble',
            'projects[0][stones][0][edge]': 'Straight Edge',
            'projects[0][stones][0][finish]': 'Honed',
            'projects[0][stones][1][stoneId]': 'onyx',
            'projects[0][stones][1][edge]': 'Half Bevel',
            'projects[0][stones][1][finish]': 'Polished',
            'projects[0][answers][area_sqm]': '12.5',
            'projects[0][brands][0]': 'laminam',
            'projects[0][notes]': 'Ground floor.',
            propertyType: 'commercial',
            addressId: '12',
            neededBy: '2030-01-02',
        });
    });

    it('leaves out an answer the service no longer asks, and sends yes or no as 1 or 0', () => {
        const body = send({
            projects: [
                project({
                    serviceId: 'kitchen-islands',
                    answers: {
                        area_sqm: '4',
                        waterfall_effect: 'yes',
                        size: '60 x 60 cm',
                    },
                }),
            ],
        });

        assert.equal(body.get('projects[0][answers][waterfall_effect]'), '1');
        assert.equal(body.get('projects[0][answers][size]'), null);
        assert.equal(body.get('projects[0][stones][0][edge]'), null);
        assert.equal(body.get('projects[0][stones][0][finish]'), 'Honed');
    });

    it('sends whether each stone is backlit, 1 or 0, only for a service that asks it', () => {
        const rows = project().stones.map((row, index) => ({
            ...row,
            backlit: index === 1,
        }));
        const offering = send(
            { projects: [project({ stones: rows })] },
            {
                serviceFor: (serviceId) => ({
                    ...services[serviceId],
                    offersBacklit: true,
                }),
            },
        );

        assert.equal(offering.get('projects[0][stones][0][backlit]'), '0');
        assert.equal(offering.get('projects[0][stones][1][backlit]'), '1');
        assert.equal(
            send({ projects: [project({ stones: rows })] }).get(
                'projects[0][stones][1][backlit]',
            ),
            null,
        );
    });

    it('sends how many pieces only for a service that asks it', () => {
        const body = send({
            projects: [project({ serviceId: 'slab-supply-only', answers: {} })],
        });

        assert.equal(body.get('projects[0][stones][0][quantity]'), '4');
        assert.equal(
            body.get('projects[0][stones][0][slabSize]'),
            '160 x 320 cm',
        );
        assert.equal(body.get('projects[0][stones][0][thickness]'), '20 mm');
        assert.equal(
            send({ projects: [project()] }).get(
                'projects[0][stones][0][thickness]',
            ),
            null,
        );
        assert.equal(
            send({ projects: [project()] }).get(
                'projects[0][stones][0][quantity]',
            ),
            null,
        );
    });

    it('sends no stones and no recommendation for a service that asks for none', () => {
        const body = send({
            projects: [
                project({
                    serviceId: 'installation-only',
                    stoneAdvice: true,
                }),
            ],
        });

        assert.equal(body.get('projects[0][stoneAdvice]'), '0');
        assert.equal(
            keys(body).some(
                (name) =>
                    name.includes('[stones]') || name.includes('[answers]'),
            ),
            false,
        );
    });

    it('sends the request for a stone recommendation, with no stones', () => {
        const body = send({
            projects: [
                project({
                    stoneAdvice: true,
                    stones: [],
                }),
            ],
        });

        assert.equal(body.get('projects[0][stoneAdvice]'), '1');
        assert.equal(
            body.get('projects[0][serviceId]'),
            'countertop-backsplash',
        );
        assert.equal(
            keys(body).some((name) => name.includes('[stones]')),
            false,
        );
    });

    it('sends one service for the project, and no work per stone', () => {
        const names = keys(send({ projects: [project()] }));

        assert.equal(
            names.some((name) =>
                /\[work\]|serviceIds|serviceTypeId|application|categor|landmark|areaSqm/i.test(
                    name,
                ),
            ),
            false,
        );
    });

    it('sends a pickup with no address', () => {
        const body = send({
            site: { deliveryMethod: 'pickup' },
            projects: [project({ serviceId: 'slab-supply-only' })],
        });

        assert.equal(body.get('deliveryMethod'), 'pickup');
        assert.equal(body.get('addressId'), null);
        assert.equal(
            keys(body).some((name) => name.startsWith('address[')),
            false,
        );
    });

    it('sends a delivery with its method and its saved address', () => {
        const body = send({
            projects: [project({ serviceId: 'slab-supply-only' })],
        });

        assert.equal(body.get('deliveryMethod'), 'delivery');
        assert.equal(body.get('addressId'), '12');
    });

    it('sends an installed service with its address and no method', () => {
        const body = send({ projects: [project()] });

        assert.equal(body.get('deliveryMethod'), null);
        assert.equal(body.get('addressId'), '12');
    });

    it('sends the site once for every project, with the address an installed one needs even when the rest is picked up', () => {
        const body = send({
            site: { deliveryMethod: 'pickup' },
            projects: [project({ serviceId: 'slab-supply-only' }), project()],
        });

        assert.equal(body.get('deliveryMethod'), 'pickup');
        assert.equal(body.get('addressId'), '12');
        assert.deepEqual(body.getAll('neededBy'), ['2030-01-02']);
        assert.equal(
            keys(body).some((name) =>
                /^projects\[\d+\]\[(deliveryMethod|addressId|neededBy|propertyType)\]/.test(
                    name,
                ),
            ),
            false,
        );
    });

    it('sends a client keeping the address the inquiry was sent with as keepAddress', () => {
        const body = send({
            site: { addressId: HELD_ADDRESS },
            projects: [project()],
        });

        assert.equal(body.get('keepAddress'), '1');
        assert.equal(body.get('addressId'), null);
    });

    it('sends the picked address by its codes for staff, never a saved one', () => {
        const body = send(
            {
                site: {
                    address: {
                        region: { code: '1300000000', name: 'NCR' },
                        province: { code: 'stale', name: 'Stale' },
                        noProvince: true,
                        city: { code: '1380300000', name: 'Makati' },
                        barangay: { code: '1380300001', name: 'Bel-Air' },
                        postalCode: '1209',
                        lat: 14.5601234567,
                        lng: 121.03,
                    },
                },
                projects: [project()],
            },
            { addressSource: 'picker' },
        );

        assert.equal(body.get('addressId'), null);
        assert.equal(body.get('address[regionCode]'), '1300000000');
        assert.equal(body.get('address[provinceCode]'), '');
        assert.equal(body.get('address[cityCode]'), '1380300000');
        assert.equal(body.get('address[barangayCode]'), '1380300001');
        assert.equal(body.get('address[postalCode]'), '1209');
        assert.equal(body.get('address[lat]'), '14.560123');
    });

    it('sends the brands, never No preference', () => {
        const body = send({
            projects: [
                project({ brands: ['laminam'], brandNoPreference: true }),
            ],
        });

        assert.equal(body.get('projects[0][brands][0]'), 'laminam');
        assert.equal(body.has('projects[0][brandNoPreference]'), false);
    });

    it('appends each file as projects[i][attachments][j], in the order attached', () => {
        const first = file('plan.pdf', 'a');
        const second = file('elevation.pdf', 'bb');
        const third = file('site.pdf', 'ccc');

        const body = send({
            projects: [
                project({ attachments: [{ file: first }, { file: second }] }),
                project({ attachments: [{ file: third }] }),
            ],
        });

        const files = [...body.entries()].filter(
            ([, value]) => value instanceof File,
        );

        assert.deepEqual(
            files.map(([name]) => name),
            [
                'projects[0][attachments][0]',
                'projects[0][attachments][1]',
                'projects[1][attachments][0]',
            ],
        );
        assert.deepEqual(
            files.map(([, value]) => value.name),
            ['plan.pdf', 'elevation.pdf', 'site.pdf'],
        );
    });

    it('numbers each project by its position', () => {
        const body = send({
            projects: [project({ name: 'One' }), project({ name: 'Two' })],
        });

        assert.equal(body.get('projects[0][name]'), 'One');
        assert.equal(body.get('projects[1][name]'), 'Two');
    });

    it('sends empty notes as an empty string, and an unanswered question not at all', () => {
        const body = send({
            projects: [
                project({
                    stones: [],
                    answers: { area_sqm: '' },
                    notes: '',
                }),
            ],
        });

        assert.equal(body.get('projects[0][notes]'), '');
        assert.equal(body.get('projects[0][answers][area_sqm]'), null);
        assert.equal(
            keys(body).some((name) => name.includes('[stones]')),
            false,
        );
    });
});

describe('mapInquiryErrors', () => {
    const projects = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];

    it('puts a complaint on the project whose index is in the key', () => {
        const { projectMessages } = mapInquiryErrors(
            { 'projects.1.stones.0.quantity': 'Enter at least 1 piece.' },
            projects,
        );

        assert.deepEqual(projectMessages, { b: 'Enter at least 1 piece.' });
    });

    it('reads a nested stone path onto its project', () => {
        const { projectMessages } = mapInquiryErrors(
            { 'projects.0.stones.1.quantity': 'Enter 9999 pieces or fewer.' },
            projects,
        );

        assert.deepEqual(projectMessages, {
            a: 'Enter 9999 pieces or fewer.',
        });
    });

    it('keeps the first complaint about a project', () => {
        const { projectMessages } = mapInquiryErrors(
            {
                'projects.0.name': 'Give this project a name.',
                'projects.0.addressId': 'Choose the delivery address.',
            },
            projects,
        );

        assert.deepEqual(projectMessages, { a: 'Give this project a name.' });
    });

    it('keeps one message per project across several projects', () => {
        const { projectMessages } = mapInquiryErrors(
            {
                'projects.0.name': 'Give this project a name.',
                'projects.2.notes':
                    'Keep the notes to 1000 characters or fewer.',
            },
            projects,
        );

        assert.deepEqual(projectMessages, {
            a: 'Give this project a name.',
            c: 'Keep the notes to 1000 characters or fewer.',
        });
    });

    it('reads an attachment path onto its project', () => {
        const { projectMessages } = mapInquiryErrors(
            {
                'projects.2.attachments.0':
                    'Attachments must be 10 MB or smaller.',
            },
            projects,
        );

        assert.deepEqual(projectMessages, {
            c: 'Attachments must be 10 MB or smaller.',
        });
    });

    it('puts a complaint about the list on the request, not on a project', () => {
        const { projectMessages, sectionMessages } = mapInquiryErrors(
            { projects: 'An inquiry can hold up to 10 projects.' },
            projects,
        );

        assert.deepEqual(projectMessages, {});
        assert.deepEqual(sectionMessages, {
            [REQUIREMENTS_STEP]: 'An inquiry can hold up to 10 projects.',
        });
    });

    it('drops a complaint about a project that is no longer there', () => {
        const { projectMessages, alertErrors } = mapInquiryErrors(
            { 'projects.7.name': 'Give this project a name.' },
            projects,
        );

        assert.deepEqual(projectMessages, {});
        assert.deepEqual(alertErrors, ['Give this project a name.']);
    });

    it('says every distinct complaint once in the alert', () => {
        const { alertErrors } = mapInquiryErrors(
            {
                'projects.0.name': 'Give this project a name.',
                'projects.1.name': 'Give this project a name.',
                'projects.1.addressId': 'Choose the delivery address.',
            },
            projects,
        );

        assert.deepEqual(alertErrors, [
            'Give this project a name.',
            'Choose the delivery address.',
        ]);
    });

    it('puts a complaint about the site on its field and on Review, and keepAddress on the address', () => {
        const { projectMessages, sectionMessages, siteMessages } =
            mapInquiryErrors(
                {
                    neededBy: 'Choose a date at least 14 days from today.',
                    keepAddress: 'Choose the installation address.',
                },
                projects,
            );

        assert.deepEqual(projectMessages, {});
        assert.deepEqual(siteMessages, {
            neededBy: 'Choose a date at least 14 days from today.',
            addressId: 'Choose the installation address.',
        });
        assert.equal(
            sectionMessages[REVIEW_STEP],
            'Choose a date at least 14 days from today.',
        );
    });

    it('maps nothing from no errors', () => {
        assert.deepEqual(mapInquiryErrors({}, projects), {
            projectMessages: {},
            sectionMessages: {},
            siteMessages: {},
            alertErrors: [],
        });
    });
});

describe('readInquiryFlash', () => {
    it('reads a success with its title and reference', () => {
        assert.deepEqual(
            readInquiryFlash({
                inquiry: {
                    status: 'success',
                    title: 'Kitchen counters',
                    reference: 'INQ-0012',
                },
            }),
            {
                status: 'success',
                title: 'Kitchen counters',
                reference: 'INQ-0012',
            },
        );
    });

    it('reads an error with its message', () => {
        assert.deepEqual(
            readInquiryFlash({
                inquiry: { status: 'error', message: 'Try again.' },
            }),
            { status: 'error', message: 'Try again.' },
        );
    });

    it('reads an error with no message', () => {
        assert.deepEqual(readInquiryFlash({ inquiry: { status: 'error' } }), {
            status: 'error',
        });
    });

    it('reads nothing from a page with no inquiry flash', () => {
        assert.equal(readInquiryFlash({}), null);
        assert.equal(readInquiryFlash(undefined), null);
        assert.equal(readInquiryFlash({ inquiry: 'nope' }), null);
        assert.equal(readInquiryFlash({ inquiry: { status: 'other' } }), null);
    });
});
