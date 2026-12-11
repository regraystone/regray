import AxeBuilder from '@axe-core/playwright';
import type { Page } from '@playwright/test';
import { expect, shot, test } from '../support/fixtures';
import {
    CATALOG,
    QUESTIONS,
    REVIEW,
    answerStoneRow,
    expectStep,
    fillSlabSizes,
    fillThicknesses,
    futureDate,
    hasHorizontalScroll,
    openInquire,
    pickService,
    pickStone,
    pressNext,
    sendAndReadReference,
    stepper,
    walkToStones,
} from '../support/inquiry-flow';

/* I. Layout, keyboard and accessibility. */

/**
 * Walk a project of stone through every step and run `check` on each one,
 * ending on the result panel.
 */
const walkEveryStep = async (
    page: Page,
    check: (label: string) => Promise<void>,
): Promise<void> => {
    await openInquire(page);
    await pickService(page);
    await check(QUESTIONS[0]);

    await pressNext(page, 1);
    await check(QUESTIONS[1]);
    await pickStone(page, CATALOG.stones[0]);

    await pressNext(page, 2);
    await answerStoneRow(page, 0, {
        quantity: 2,
        edge: CATALOG.edges[0],
        finish: CATALOG.finishes[0],
    });
    await fillSlabSizes(page);
    await fillThicknesses(page);
    await check(QUESTIONS[2]);
    await page.getByRole('button', { name: 'Continue to review' }).click();

    await expectStep(page, REVIEW);
    await check('Review');
    await sendAndReadReference(page);
    await check('Result');
};

test('34 · no horizontal page scroll on any step @layout', async ({
    actors,
}, testInfo) => {
    const { page } = await actors.open('client');
    const width = page.viewportSize()?.width ?? 0;

    await walkEveryStep(page, async (label) => {
        const scrolls = await hasHorizontalScroll(page);

        if (scrolls) {
            await shot(page, `34-${label.toLowerCase()}-${width}`, testInfo);
        }

        expect
            .soft(scrolls, `${label} at ${width}px scrolls sideways`)
            .toBe(false);
    });
});

test('35 · at phone width the stepper is the one-line "Step N of 2 · label", not the rail @mobile', async ({
    actors,
}) => {
    const { page } = await actors.open('client');
    await openInquire(page);

    await expect(stepper(page).locator('p')).toBeVisible();
    await expect(stepper(page).locator('p')).toHaveText(
        'Step 1 of 2 · Your request',
    );
    await expect(stepper(page).locator('ol')).toBeHidden();

    await walkToStones(page);
    await expect(stepper(page).locator('p')).toHaveText(
        'Step 1 of 2 · Your request',
    );
    await expect(stepper(page).locator('ol')).toBeHidden();
});

/** What has focus, and whether the browser draws a focus ring for it. */
const focused = (page: Page) =>
    page.evaluate(() => {
        const element = document.activeElement as HTMLElement | null;

        return {
            name:
                element?.getAttribute('aria-label') ??
                element?.textContent?.trim() ??
                '',
            id: element?.id ?? '',
            // A picture card's radio: the question it answers.
            group: element?.getAttribute('name') ?? '',
            tag: element?.tagName ?? '',
            visible: element?.matches(':focus-visible') ?? false,
        };
    });

/** Press Tab until focus is on the control `matches` describes. */
const tabTo = async (
    page: Page,
    matches: (target: {
        name: string;
        id: string;
        group: string;
        tag: string;
    }) => boolean,
    description: string,
): Promise<void> => {
    // Every stone on the page is a stop or two on the way to the action bar.
    for (let presses = 0; presses < 300; presses += 1) {
        await page.keyboard.press('Tab');
        const target = await focused(page);

        if (matches(target)) {
            expect(target.visible, `focus ring on ${description}`).toBe(true);

            return;
        }
    }

    throw new Error(`Tab never reached ${description}.`);
};

test('36 · keyboard only: choose the service, pick a stone, fill the details and send, with focus visible throughout', async ({
    actors,
}) => {
    const { page } = await actors.open('client');
    await openInquire(page);

    // Each a row of picture cards: Tab reaches its first, Space picks it.
    for (const [id, label] of [
        ['inquiry-service-type', 'the service type'],
        ['inquiry-service', 'the service'],
    ] as const) {
        await tabTo(page, (t) => t.group === id, label);
        await page.keyboard.press('Space');
        await expect(page.locator(`#${id} [data-choice-picked]`)).toHaveCount(
            1,
        );
    }

    // Next shows the stones and moves focus to their heading.
    await tabTo(page, (t) => t.name === 'Next: Which stones?', 'Next');
    await page.keyboard.press('Enter');
    await expectStep(page, 2);
    await expect(
        page.getByRole('heading', { name: QUESTIONS[1] }),
    ).toBeFocused();

    await tabTo(page, (t) => t.name === CATALOG.stones[0], 'the first stone');
    await page.keyboard.press('Space');
    await expect(
        page.getByRole('checkbox', { name: CATALOG.stones[0], exact: true }),
    ).toHaveAttribute('aria-checked', 'true');

    await tabTo(page, (t) => t.name === 'Next: Other details', 'Next');
    await page.keyboard.press('Enter');
    await expectStep(page, 3);

    // A dropdown of the stone's own sizes: Enter opens it on the first, Enter picks it.
    await tabTo(page, (t) => t.id === 'requirements-slab-size-0', 'Slab size');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await expect(page.locator('#requirements-slab-size-0')).toContainText(
        '60 x 120 cm',
    );

    // Then the thicknesses that size is cut in, the same way.
    await tabTo(page, (t) => t.id === 'requirements-thickness-0', 'Thickness');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await expect(page.locator('#requirements-thickness-0')).toContainText(
        '20 mm',
    );

    await tabTo(page, (t) => t.name === 'Continue to review', 'the next step');
    await page.keyboard.press('Enter');
    await expectStep(page, REVIEW);

    // Where and when, on Review: residential or commercial, a row of picture cards.
    await tabTo(
        page,
        (t) => t.group === 'inquiry-property-type',
        'residential or commercial',
    );
    await page.keyboard.press('Space');
    await expect(
        page.locator('#inquiry-property-type [data-choice-picked]'),
    ).toHaveCount(1);

    // The date, typed.
    const [year, month, day] = futureDate(9).split('-');
    await tabTo(page, (t) => t.id === 'inquiry-needed-by', 'the date');
    await page.keyboard.type(`${month}${day}${year}`);

    // How it is got: Delivery, then the default saved address is already picked.
    await tabTo(page, (t) => t.id === 'inquiry-delivery-method', 'the method');
    await page.keyboard.press('Enter');
    await page.getByRole('option', { name: 'Delivery', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('#inquiry-delivery-method')).toContainText(
        'Delivery',
    );
    await expect(
        page
            .getByRole('radiogroup', { name: /Delivery address/ })
            .getByRole('radio', { name: /^Home/ }),
    ).toBeChecked();

    await tabTo(page, (t) => t.name === 'Send my request', 'Send my request');
    await page.keyboard.press('Enter');
    await expect(
        page.getByRole('heading', { name: "We've received your order" }),
    ).toBeVisible();
});

test('36a · the stone type filter follows the width: a dropdown from md up, a scrolling row of pills below it @layout', async ({
    actors,
}, testInfo) => {
    const { page } = await actors.open('client');
    const width = page.viewportSize()?.width ?? 0;

    await openInquire(page);
    await walkToStones(page);

    const select = page.getByTestId('stone-type-select');
    const pills = page.getByTestId('stone-type-pills');

    await shot(page, `36a-stones-${width}`, testInfo);

    if (width >= 768) {
        await expect(select).toBeVisible();
        await expect(pills).toBeHidden();
    } else {
        await expect(select).toBeHidden();
        await expect(pills).toBeVisible();
        await expect(pills).toHaveAttribute('tabindex', '0');
        await expect(pills.getByRole('button').first()).toHaveAttribute(
            'aria-pressed',
            'true',
        );
        expect(
            await pills.evaluate((row) => row.scrollWidth > row.clientWidth),
            'the pills run past the edge and scroll sideways',
        ).toBe(true);
        expect(await hasHorizontalScroll(page)).toBe(false);
    }
});

test('37 · axe finds no serious or critical violations on any step', async ({
    actors,
}) => {
    const { page } = await actors.open('client');

    await walkEveryStep(page, async (label) => {
        // A dropdown just picked from is still closing (and hides the rest of
        // the page from a screen reader until it has): wait for it to go.
        await expect(page.locator('[role="listbox"]')).toHaveCount(0);
        const { violations } = await new AxeBuilder({ page }).analyze();
        const severe = violations
            .filter(
                ({ impact }) => impact === 'serious' || impact === 'critical',
            )
            .map(
                ({ id, impact, nodes }) =>
                    `${impact} ${id}: ${nodes
                        .slice(0, 3)
                        .map(
                            (node) =>
                                `${node.target.join(' ')} ${node.html.slice(0, 160)} ${node.failureSummary ?? ''}`,
                        )
                        .join(' | ')}`,
            );

        expect.soft(severe, `axe on ${label}`).toEqual([]);
    });
});
