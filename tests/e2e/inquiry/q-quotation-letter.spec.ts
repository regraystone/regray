import { inquiryFixtures } from '../support/accounts';
import { expect, php, test } from '../support/fixtures';

/*
 * Q. The quotation letter editor: a letter drafted for an inquiry sales is
 * assigned to (as the chat's create_quotation_letter does), opened from its
 * card's link. Sales sees its PDF page by page, changes values where they are
 * printed (a price typed over the cell, a fee in the cost summary, Ms./Mr.
 * from the card under "Dear"), and saves a new version. pdf.js draws the pages in the browser, so the
 * fixture's console check also covers its worker.
 */

/**
 * A letter drafted for an inquiry with a stone, assigned to the sales
 * account, by the service the chat's tool uses: its id.
 */
const draftedLetter = (): number =>
    php<number>(
        `(function () {
            $sales = App\\Models\\User::query()->where('email', '${inquiryFixtures().users.sales}')->firstOrFail();
            $inquiry = App\\Models\\Inquiry::query()->whereHas('stones')->orderBy('id')->firstOrFail();
            App\\Models\\InquiryHandler::query()->insertOrIgnore(['inquiry_id' => $inquiry->id, 'user_id' => $sales->id, 'assigned_by' => null, 'assigned_at' => now()]);
            App\\Models\\QuotationLetter::query()->where('inquiry_id', $inquiry->id)->delete();

            return app(App\\Services\\QuotationLetter\\QuotationLetterService::class)->draft($sales, $inquiry)->id;
        })()`,
    );

test('69 · sales edits a quotation letter on the letter itself and saves it', async ({
    actors,
}, testInfo) => {
    const letter = draftedLetter();
    const { page } = await actors.open('sales');

    await page.goto(`/dashboard/ai-assistant/quotations/${letter}`);

    // The template's three pages, drawn from the PDF.
    await expect(
        page.getByRole('img', { name: 'Page 1 of 3 of the quotation letter' }),
    ).toBeVisible();
    await expect(
        page.getByRole('img', { name: 'Page 3 of 3 of the quotation letter' }),
    ).toBeVisible();
    await expect(page.getByText('Ms. or Mr. for')).toBeVisible();
    await page.screenshot({
        path: testInfo.outputPath('1-drafted.png'),
        fullPage: true,
    });

    // A price, typed over its cell.
    await page
        .getByRole('button', { name: 'Change Unit price' })
        .first()
        .click();
    const price = page.getByRole('textbox', { name: 'Unit price' });
    await expect(price).toBeFocused();
    await price.fill('200,000');
    await price.press('Enter');

    // A fee in the cost summary: an amount, or a word such as FREE.
    await page
        .getByRole('button', { name: 'Change Amount, or a word such as FREE' })
        .first()
        .click();
    await page.getByRole('textbox', { name: 'Amount (₱)' }).fill('5000');
    await page.getByRole('button', { name: 'Done' }).click();

    // Ms., from the card under "Dear".
    await page
        .getByRole('button', { name: 'Change Dear … (Ms./Mr. and first name)' })
        .click();
    await page.getByRole('radio', { name: 'Ms.' }).click();
    await page.getByRole('button', { name: 'Done' }).click();

    await expect(page.getByText('Ms. or Mr. for')).toHaveCount(0);
    await expect(
        page.locator('aside').filter({ hasText: 'Grand total' }),
    ).not.toContainText('₱0.00');
    await expect(page.getByText('Updating…')).toHaveCount(0);
    await page.screenshot({
        path: testInfo.outputPath('2-edited.png'),
        fullPage: true,
    });

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(
        page.getByText('Quotation letter saved (version 2).'),
    ).toBeVisible();

    const saved = php<{
        version: number;
        title: string;
        price: string;
        fee: string;
    }>(
        `(function () {
            $letter = App\\Models\\QuotationLetter::query()->findOrFail(${letter});

            return ['version' => $letter->version, 'title' => $letter->title, 'price' => $letter->areas()->first()->items()->first()->unit_price, 'fee' => $letter->fees()->first()->amount];
        })()`,
    );

    expect(saved).toEqual({
        version: 2,
        title: 'Ms.',
        price: '200000.00',
        fee: '5000.00',
    });
});
