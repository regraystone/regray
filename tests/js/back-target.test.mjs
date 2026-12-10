/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    backFromUrl,
    backTarget,
    safeBack,
    withBack,
} from '../../resources/js/lib/back-target.ts';

const LANDINGS = ['/dashboard/home', '/dashboard/insight'];

const target = (component, url, crumbs) =>
    backTarget({
        component,
        url,
        crumbs,
        landingUrls: LANDINGS,
        landing: '/dashboard',
    });

describe('the Back button on a phone or tablet', () => {
    it('goes to the landing page from a page with no link above it, such as Saved', () => {
        assert.equal(
            target('saved', '/dashboard/saved', [
                { label: 'Regray' },
                { label: 'Dashboard' },
                { label: 'Saved', href: '/dashboard/saved' },
            ]),
            '/dashboard',
        );
    });

    it('goes one level up the trail: a stone to its brand, a brand to Home', () => {
        const home = { label: 'Home', href: '/dashboard/home' };
        const brand = {
            label: 'Regray Stone',
            href: '/dashboard/brands/regray-stone',
        };

        assert.equal(
            target(
                'stone-profile',
                '/dashboard/brands/regray-stone/stones/arctic-pink',
                [{ label: 'Regray' }, home, brand, { label: 'Arctic Pink' }],
            ),
            brand.href,
        );
        assert.equal(
            target(
                'brand-profile',
                '/dashboard/brands/regray-stone?collection=stones',
                [{ label: 'Regray' }, home, brand],
            ),
            home.href,
        );
    });

    it('is not shown on a landing page', () => {
        assert.equal(target('home', '/dashboard/home', []), null);
        assert.equal(
            target('insight', '/dashboard/insight?from=2026-12-01', []),
            null,
        );
    });

    it('is not shown on a page with its own way back', () => {
        for (const component of [
            'inbox',
            'ai-assistant',
            'showcase-profile',
            'inquiry-details',
        ]) {
            assert.equal(
                target(component, '/dashboard/somewhere', [
                    { label: 'Home', href: '/dashboard/home' },
                    { label: 'Here' },
                ]),
                null,
            );
        }
    });
});

describe('a link that says where it was opened from (?back=)', () => {
    const ORIGIN = 'https://regraystone.com';

    it('adds the page it is on to a relative link, keeping its own query', () => {
        assert.equal(
            withBack('/quote/inquire', '/dashboard/brands/acme', ORIGIN),
            '/quote/inquire?back=%2Fdashboard%2Fbrands%2Facme',
        );
        assert.equal(
            withBack(
                '/quote/inquire?furniture=oval-table',
                '/dashboard/brands/acme/furniture/oval-table',
                ORIGIN,
            ),
            '/quote/inquire?furniture=oval-table&back=%2Fdashboard%2Fbrands%2Facme%2Ffurniture%2Foval-table',
        );
    });

    it("turns this site's absolute link (a notification's) into its path, and leaves another site's alone", () => {
        assert.equal(
            withBack(`${ORIGIN}/quote/RG-1001`, '/dashboard/saved', ORIGIN),
            '/quote/RG-1001?back=%2Fdashboard%2Fsaved',
        );
        assert.equal(
            withBack('https://elsewhere.test/page', '/dashboard/saved', ORIGIN),
            'https://elsewhere.test/page',
        );
    });

    it('reads the page back from the URL, with its own query', () => {
        const from = '/dashboard/leads?search=ana';

        assert.equal(
            backFromUrl(withBack('/inquiry/inquire?lead=LD-7', from, ORIGIN)),
            from,
        );
        assert.equal(backFromUrl('/quote/inquire'), null);
    });

    it('never leads off the site, nor back to the page itself', () => {
        for (const value of [
            '//evil.test',
            '/\\evil.test',
            'https://evil.test',
            'javascript:alert(1)',
            '',
            null,
        ]) {
            assert.equal(safeBack(value), null, String(value));
        }
        assert.equal(backFromUrl('/quote/inquire?back=%2F%2Fevil.test'), null);
        assert.equal(
            backFromUrl('/quote/RG-1?back=%2Fquote%2FRG-1%3Ftab%3Dfiles'),
            null,
        );
    });
});
