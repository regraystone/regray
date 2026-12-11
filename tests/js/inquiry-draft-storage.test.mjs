/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { beforeEach, describe, it } from 'node:test';

const memory = new Map();

globalThis.window = {
    localStorage: {
        getItem: (key) => memory.get(key) ?? null,
        setItem: (key, value) => memory.set(key, value),
        removeItem: (key) => memory.delete(key),
    },
};

const {
    draftStoneSlugs,
    inquiryDraftState,
    keepKnownStones,
    readInquiryDraft,
    writeInquiryDraft,
} = await import('../../resources/js/lib/inquiry-draft-storage.ts');

const USER = 7;
const KEY = `regray.inquiry-draft.v11:${USER}`;
const V10_KEY = `regray.inquiry-draft.v10:${USER}`;
const OLD_KEY = `regray.inquiry-draft.v9:${USER}`;

const draft = (overrides = {}) => ({
    name: '',
    serviceTypeId: '',
    serviceId: '',
    stoneAdvice: false,
    stoneIds: [],
    stones: [],
    brands: [],
    brandNoPreference: false,
    answers: {},
    notes: '',
    attachments: [],
    ...overrides,
});

/** Where and when, once for the inquiry. */
const site = (overrides = {}) => ({
    propertyType: '',
    deliveryMethod: '',
    addressId: '',
    address: null,
    neededBy: '',
    ...overrides,
});

const stateOf = (values, step = 2, projects = [], where = site()) =>
    inquiryDraftState({
        step,
        editingProjectId: null,
        site: where,
        projects,
        draft: values,
    });

/** Only the site answered, the draft untouched. */
const siteState = (overrides) => stateOf(draft(), 2, [], site(overrides));

/** A record as the previous version of this app wrote it, with a landmark and an area. */
const versionEightRecord = () =>
    JSON.stringify({
        version: 8,
        savedAt: '2026-11-01T00:00:00.000Z',
        step: 2,
        editingProjectId: null,
        projects: [],
        draft: {
            ...draft(),
            ...site(),
            answers: undefined,
            stoneIds: ['marble'],
            landmark: 'Near the church',
            areaSqm: '12.5',
        },
        droppedAttachments: 0,
    });

const catalog = {
    stones: [],
    brands: [
        { id: 'atlas-concorde', name: 'Atlas Concorde', logo: '' },
        { id: 'laminam', name: 'Laminam', logo: '' },
    ],
    serviceTypes: [
        {
            id: 'custom-stone-furniture',
            name: 'Custom Stone Furniture',
            services: [{ id: 'dining-tables', name: 'Dining Tables' }],
        },
    ],
};

describe('an old draft', () => {
    beforeEach(() => memory.clear());

    it('is dropped from its old key without an error', () => {
        memory.set(OLD_KEY, versionEightRecord());

        assert.equal(readInquiryDraft(USER), null);
        assert.equal(memory.has(OLD_KEY), false);
    });

    it("is moved on from version 10, with its first project's site as the inquiry's", () => {
        const project = (name, where) => ({
            id: name,
            name,
            serviceTypeId: '',
            serviceId: '',
            applicationId: '',
            stoneAdvice: false,
            stones: [],
            answers: {},
            brands: [],
            brandNoPreference: false,
            notes: '',
            ...site(where),
        });

        memory.set(
            V10_KEY,
            JSON.stringify({
                version: 10,
                savedAt: '2026-12-01T00:00:00.000Z',
                step: 5,
                editingProjectId: null,
                projects: [
                    project('Kitchen', {
                        deliveryMethod: 'delivery',
                        addressId: '12',
                        neededBy: '2030-01-02',
                        propertyType: 'residential',
                    }),
                    project('Bath', { deliveryMethod: 'pickup' }),
                ],
                draft: { ...draft(), ...site(), attachments: undefined },
                droppedAttachments: 0,
            }),
        );

        const stored = readInquiryDraft(USER);

        assert.equal(memory.has(V10_KEY), false);
        assert.deepEqual(stored.site, {
            propertyType: 'residential',
            deliveryMethod: 'delivery',
            addressId: '12',
            address: null,
            neededBy: '2030-01-02',
        });
        assert.deepEqual(
            stored.projects.map(({ name }) => name),
            ['Kitchen', 'Bath'],
        );
        assert.equal('deliveryMethod' in stored.projects[1], false);
    });

    it('is dropped when a version 8 record sits under the current key', () => {
        memory.set(KEY, versionEightRecord());

        assert.equal(readInquiryDraft(USER), null);
        assert.equal(memory.has(KEY), false);
    });
});

describe('a stored draft', () => {
    beforeEach(() => memory.clear());

    it('reads a stone row saved before thickness was asked as unanswered', () => {
        writeInquiryDraft(
            USER,
            stateOf(
                draft({
                    serviceTypeId: 'natural-stone-applications',
                    serviceId: 'slab-supply-only',
                    stoneIds: ['marble'],
                    stones: [
                        {
                            stoneId: 'marble',
                            quantity: 2,
                            slabSize: '160 x 320 cm',
                            thickness: '0.75 in',
                            edge: 'Straight Edge',
                            finish: 'Honed',
                        },
                    ],
                }),
            ),
        );

        assert.equal(
            readInquiryDraft(USER).draft.stones[0].thickness,
            '0.75 in',
        );

        // The same record as an older page wrote it: no thickness key at all.
        const record = JSON.parse(memory.get(KEY));
        delete record.draft.stones[0].thickness;
        memory.set(KEY, JSON.stringify(record));

        const [row] = readInquiryDraft(USER).draft.stones;

        assert.equal(row.thickness, '');
        assert.equal(row.slabSize, '160 x 320 cm');
    });

    it('comes back after a refresh with its service', () => {
        writeInquiryDraft(
            USER,
            stateOf(
                draft({
                    serviceTypeId: 'custom-stone-furniture',
                    serviceId: 'dining-tables',
                }),
            ),
        );

        const stored = readInquiryDraft(USER);

        assert.equal(stored.draft.serviceTypeId, 'custom-stone-furniture');
        assert.equal(stored.draft.serviceId, 'dining-tables');
        assert.equal(stored.step, 2);
    });

    it('keeps a draft of nothing but a service type', () => {
        writeInquiryDraft(
            USER,
            stateOf(draft({ serviceTypeId: 'custom-stone-furniture' })),
        );

        assert.equal(
            readInquiryDraft(USER).draft.serviceTypeId,
            'custom-stone-furniture',
        );
    });

    it('comes back with delivery or pickup', () => {
        writeInquiryDraft(USER, siteState({ deliveryMethod: 'pickup' }));

        assert.equal(readInquiryDraft(USER).site.deliveryMethod, 'pickup');
    });

    it('keeps a draft of nothing but Help me choose', () => {
        writeInquiryDraft(USER, stateOf(draft({ stoneAdvice: true })));

        assert.equal(readInquiryDraft(USER).draft.stoneAdvice, true);
    });

    it('keeps a draft saved with no delivery method unanswered', () => {
        writeInquiryDraft(USER, stateOf(draft({ stoneIds: ['marble'] })));

        assert.equal(readInquiryDraft(USER).site.deliveryMethod, '');
    });

    it('leaves nothing behind for a stepper on the default saved address', () => {
        writeInquiryDraft(USER, siteState({ addressId: '12' }));

        assert.equal(memory.has(KEY), false);
    });

    it('comes back with its brands, dropping those no longer offered', () => {
        writeInquiryDraft(
            USER,
            stateOf(draft({ brands: ['laminam', 'retired'] })),
        );

        assert.deepEqual(readInquiryDraft(USER, catalog).draft.brands, [
            'laminam',
        ]);
    });

    it('comes back with residential or commercial', () => {
        writeInquiryDraft(USER, siteState({ propertyType: 'commercial' }));

        assert.equal(readInquiryDraft(USER).site.propertyType, 'commercial');
    });

    it('comes back with No preference', () => {
        writeInquiryDraft(USER, stateOf(draft({ brandNoPreference: true })));

        assert.equal(readInquiryDraft(USER).draft.brandNoPreference, true);
    });

    it('comes back with the saved address it picked', () => {
        writeInquiryDraft(
            USER,
            stateOf(
                draft({ serviceId: 'dining-tables' }),
                2,
                [],
                site({ addressId: '12' }),
            ),
        );

        assert.equal(readInquiryDraft(USER).site.addressId, '12');
    });

    it('still leaves nothing behind for a stepper that was only opened', () => {
        writeInquiryDraft(USER, stateOf(draft()));

        assert.equal(memory.has(KEY), false);
    });

    it('names each of its stones once, and drops those the server no longer offers', () => {
        const row = (stoneId) => ({
            stoneId,
            quantity: 1,
            edge: 'Straight Edge',
            finish: 'Honed',
        });

        writeInquiryDraft(
            USER,
            stateOf(
                draft({
                    stoneIds: ['marble', 'gone'],
                    stones: [row('marble'), row('gone')],
                }),
            ),
        );

        const stored = readInquiryDraft(USER, catalog);

        assert.deepEqual(draftStoneSlugs(stored), ['marble', 'gone']);

        const kept = keepKnownStones(stored, new Set(['marble']));

        assert.deepEqual(kept.draft.stoneIds, ['marble']);
        assert.deepEqual(
            kept.draft.stones.map(({ stoneId }) => stoneId),
            ['marble'],
        );
    });

    it('drops a service no longer in the catalogue', () => {
        writeInquiryDraft(
            USER,
            stateOf(
                draft({
                    serviceTypeId: 'custom-stone-furniture',
                    serviceId: 'retired',
                }),
            ),
        );

        const { draft: stored } = readInquiryDraft(USER, catalog);

        assert.equal(stored.serviceTypeId, 'custom-stone-furniture');
        assert.equal(stored.serviceId, '');
    });

    it('drops a service type no longer in the catalogue, with its service', () => {
        writeInquiryDraft(
            USER,
            stateOf(
                draft({ serviceTypeId: 'gone', serviceId: 'dining-tables' }),
            ),
        );

        const { draft: stored } = readInquiryDraft(USER, catalog);

        assert.equal(stored.serviceTypeId, '');
        assert.equal(stored.serviceId, '');
    });

    it('keeps an address entered with the picker', () => {
        const address = {
            region: { code: '1300000000', name: 'National Capital Region' },
            province: null,
            noProvince: true,
            city: { code: '1380300000', name: 'City of Makati' },
            barangay: { code: '1380300001', name: 'Bel-Air' },
            postalCode: '1209',
            lat: 14.56,
            lng: 121.03,
        };

        writeInquiryDraft(USER, siteState({ address }));

        const { site: stored } = readInquiryDraft(USER, catalog);

        assert.equal(stored.address.city.name, 'City of Makati');
        assert.equal(stored.address.postalCode, '1209');
    });
});
