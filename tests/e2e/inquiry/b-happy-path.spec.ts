import { credentialsFor, inquiryFixtures } from '../support/accounts';
import {
    expect,
    inquiryReferences,
    php,
    shot,
    test,
} from '../support/fixtures';
import {
    CATALOG,
    DELIVERY_METHOD_ID,
    REVIEW,
    addStoneProject,
    answerDeadline,
    answerDiningTable,
    openQuotationCard,
    chooseInSelect,
    expectStep,
    fillSlabSizes,
    fillThicknesses,
    locationField,
    openInquire,
    pickService,
    pickStone,
    pressNext,
    renameProject,
    projectPayload,
    sendInquiry,
    sendAndReadReference,
    answerStoneRow,
} from '../support/inquiry-flow';

/* B. Happy path: from the first click to the saved inquiry. */

test('6 · a pickup asks for no address, and sends @layout', async ({
    actors,
}, testInfo) => {
    const { page } = await actors.open('client');
    const width = page.viewportSize()?.width ?? 0;
    const name = (step: string) => `06-${step}-${width}`;

    await openInquire(page);
    await pickService(page);
    await shot(page, name('1-service'), testInfo);

    await pressNext(page, 1);
    await pickStone(page, CATALOG.stones[0]);
    await shot(page, name('2-stones'), testInfo);

    await pressNext(page, 2);
    await fillSlabSizes(page);
    await fillThicknesses(page);
    await shot(page, name('3-details'), testInfo);
    await page.getByRole('button', { name: 'Continue to review' }).click();

    // Where and when, on Review: a delivery asks the address, a pickup none.
    await expectStep(page, REVIEW);
    await chooseInSelect(page, DELIVERY_METHOD_ID, 'Delivery');
    await expect(locationField(page)).toBeVisible();
    await chooseInSelect(page, DELIVERY_METHOD_ID, 'Pickup');
    await expect(locationField(page)).toHaveCount(0);
    await answerDeadline(page);
    await shot(page, name('4-review'), testInfo);
    const reference = await sendAndReadReference(page);

    await expect(
        page.getByRole('dialog', { name: "We've received your order" }),
    ).toContainText(
        `Our team will get back to you about ${CATALOG.service} within 1 to 3 days, or sooner.`,
    );
    await shot(page, name('5-result'), testInfo);

    expect(
        php<Record<string, string | null>>(
            `App\\Models\\Inquiry::query()->where('reference', '${reference}')->first(['delivery_method', 'address_city_code'])->toArray()`,
        ),
    ).toEqual({
        delivery_method: 'pickup',
        address_city_code: null,
    });
});

test('7 · two stones under one furniture service send with its own questions, and Review shows the type, the service and the answers @layout', async ({
    actors,
}, testInfo) => {
    const { page } = await actors.open('client');
    const width = page.viewportSize()?.width ?? 0;
    const name = (step: string) => `07-${step}-${width}`;

    await openInquire(page);
    await pickService(page, CATALOG.furnitureType, CATALOG.furniture);
    await shot(page, name('1-service'), testInfo);

    await pressNext(page, 1);
    await pickStone(page, CATALOG.stones[0]);
    await pickStone(page, CATALOG.stones[1]);
    await shot(page, name('2-stones'), testInfo);

    await pressNext(page, 2);
    // Dining Tables asks no slab size of a stone.
    await expect(page.locator('#requirements-slab-size-0')).toHaveCount(0);
    await answerStoneRow(page, 0, {
        edge: CATALOG.edges[0],
        finish: CATALOG.finishes[0],
    });
    await answerStoneRow(page, 1, {
        edge: CATALOG.edges[1],
        finish: CATALOG.finishes[1],
    });
    await answerDiningTable(page);
    await shot(page, name('3-details'), testInfo);
    await page.getByRole('button', { name: 'Continue to review' }).click();

    await expectStep(page, REVIEW);
    // Dining Tables asks no piece count: the footer counts the stones only.
    await expect(page.getByText(/· 2 stones$/)).toBeVisible();
    await expect(page.getByText(/ pcs$/)).toHaveCount(0);
    await expect(
        page.getByText(`Edge profile: ${CATALOG.edges[0]}`),
    ).toBeVisible();
    await expect(page.getByTestId('review-answers')).toContainText(
        'Number of seaters7',
    );
    await expect(page.getByTestId('review-service')).toContainText(
        CATALOG.furnitureType,
    );
    await expect(page.getByTestId('review-service')).toContainText(
        CATALOG.furniture,
    );
    await renameProject(page, 'Kitchen and island');
    await shot(page, name('4-review'), testInfo);

    const reference = await sendAndReadReference(page);

    await expect(
        page.getByRole('dialog', { name: "We've received your order" }),
    ).toContainText(
        'Our team will get back to you about Kitchen and island within 1 to 3 days, or sooner.',
    );
    await shot(page, name('5-result'), testInfo);

    expect(
        php<string>(
            `App\\Models\\Inquiry::query()->where('reference', '${reference}')->first()->projects()->first()->service->slug`,
        ),
    ).toBe(CATALOG.furnitureSlug);
    expect(
        php<Record<string, string | null>>(
            `App\\Models\\Inquiry::query()->with('detailAnswers.detailField', 'detailAnswers.option')->where('reference', '${reference}')->first()->detailAnswers->mapWithKeys(fn ($answer) => [$answer->detailField->slug => $answer->option?->slug ?? $answer->number_value])`,
        ),
    ).toEqual({
        seaters: '7.00',
        table_shape: 'oval',
        table_base_design_dining: 'diamond',
    });
    expect(
        php<string[]>(
            `App\\Models\\Inquiry::query()->with('stones.stone')->where('reference', '${reference}')->first()->stones->sortBy('sort_order')->pluck('stone.name')->values()`,
        ),
    ).toEqual([...CATALOG.stones]);
});

test('8 · the reference on the result page is the one new inquiries row for that client', async ({
    actors,
}) => {
    const { clientAId } = inquiryFixtures();
    const { page } = await actors.open('client');
    const before = inquiryReferences(clientAId);

    await openInquire(page);
    await addStoneProject(page, { location: 'Pasig' });
    const reference = await sendAndReadReference(page);

    const after = inquiryReferences(clientAId);
    const added = after.filter((entry) => !before.includes(entry));

    expect(added).toEqual([reference]);
});

test('9 · the new inquiry is Pending in the Quote list, and its details show the project, the quantity and the requirements', async ({
    actors,
}) => {
    const { page } = await actors.open('client');

    await openInquire(page);
    await addStoneProject(page, {
        name: 'Guest bath vanity',
        rows: [
            {
                quantity: 7,
                edge: CATALOG.edges[1],
                finish: CATALOG.finishes[1],
            },
        ],
        location: 'Quezon City',
        notes: 'Second floor, no lift.',
    });
    const reference = await sendAndReadReference(page);

    const card = await openQuotationCard(page, reference);
    await expect(card).toHaveCount(1);
    await expect(card).toContainText('Pending');

    await card.getByRole('link').first().click();
    await expect(page).toHaveURL(new RegExp(`/quote/${reference}(\\?|$)`));

    const main = page.locator('main');
    await expect(main).toContainText(reference);
    await expect(main).toContainText('Guest bath vanity');
    await expect(main).toContainText(CATALOG.stones[0]);
    await expect(main).toContainText(CATALOG.serviceType);
    await expect(main).toContainText(CATALOG.service);
    await expect(main).toContainText('7 pcs');
    // Quezon City stands for the client's saved Site address, in Antipolo.
    await expect(main).toContainText('Antipolo');
    await expect(main).toContainText('Second floor, no lift.');
});

test('9a · Log out asks first, and only leaves when told to', async ({
    actors,
}) => {
    const { email, password } = credentialsFor('client');
    const { page } = await actors.open('guest');

    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('[data-test="login-button"]').click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
    await page.goto('/dashboard/profile/settings');

    await page.locator('[data-test="logout-button"]').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Log out?');

    await dialog.getByRole('button', { name: 'Stay logged in' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page).toHaveURL(/\/dashboard\/profile\/settings/);

    await page.locator('[data-test="logout-button"]').click();
    await dialog.getByRole('button', { name: 'Log out' }).click();
    await expect(page).not.toHaveURL(/\/dashboard/);
});

test('10 · Cancel on the Quote card asks first, and only cancels when told to', async ({
    actors,
}) => {
    const { clientAId } = inquiryFixtures();
    const { page } = await actors.open('client');
    await page.goto('/dashboard/quote');

    const sent = await sendInquiry(page, {
        projects: [projectPayload({ name: 'To be cancelled' })],
    });
    expect([302, 303], `store answered ${sent.status}`).toContain(sent.status);
    const [reference] = inquiryReferences(clientAId);

    const card = await openQuotationCard(page, reference);
    await expect(card).toContainText('Pending');

    // Cancel is in the card's More menu.
    const cancel = async (): Promise<void> => {
        await card
            .getByRole('button', { name: `More for ${reference}` })
            .click();
        await page
            .getByRole('menuitem', { name: 'Cancel', exact: true })
            .click();
    };
    const dialog = page.getByRole('dialog');

    await cancel();
    await expect(dialog).toContainText('Cancel this inquiry?');
    await dialog.getByRole('button', { name: 'Keep inquiry' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(card).toContainText('Pending');

    await cancel();
    await dialog.getByRole('button', { name: 'Cancel inquiry' }).click();
    await expect(dialog).toHaveCount(0);

    await page.reload();
    await expect(card).toContainText('Cancelled');
    expect(
        php<string>(
            `App\\Models\\Inquiry::query()->where('reference', '${reference}')->first()->status->value`,
        ),
    ).toBe('cancelled');
});
