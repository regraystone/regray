import type { Page } from '@playwright/test';
import { inquiryFixtures } from '../support/accounts';
import { expect, php, test } from '../support/fixtures';

/*
 * R. The owner approves every quotation. Sales sends one from the Inquiry
 * list's Update Status dialog; it waits with an "Awaiting owner approval"
 * badge while the client sees nothing of it. The owner rejects it with a
 * reason from the panel on the inquiry's page, sales sends a corrected one,
 * and the owner approves it: only then does the inquiry move to Quoted and
 * the client see it.
 */

/** A fresh inquiry of client A's at Negotiation, assigned to sales: its reference. */
const inquiryToQuote = (): string => {
    const { users } = inquiryFixtures();

    return php<string>(
        `(function () {
            $client = App\\Models\\User::query()->where('email', '${users.clientA}')->firstOrFail();
            $sales = App\\Models\\User::query()->where('email', '${users.sales}')->firstOrFail();
            $inquiry = new App\\Models\\Inquiry;
            $inquiry->forceFill([
                'reference' => 'INQ-E2E-Q'.now()->format('His'),
                'client_id' => $client->id,
                'name' => 'Approval kitchen',
                'delivery_method' => App\\Enums\\DeliveryMethod::Delivery,
                'sales_status' => App\\Enums\\SalesStatus::Negotiation,
                'sales_status_changed_at' => now(),
                ...Database\\Seeders\\DemoPlaces::address('Makati')->toColumns(App\\Models\\Inquiry::ADDRESS_PREFIX),
            ])->save();
            $inquiry->projects()->create([
                'sort_order' => 0,
                'name' => 'Approval kitchen',
                'service_id' => App\\Models\\Service::query()->where('slug', 'slab-supply-only')->value('id'),
                'brand_no_preference' => true,
            ]);
            App\\Models\\InquiryHandler::query()->insertOrIgnore(['inquiry_id' => $inquiry->id, 'user_id' => $sales->id, 'assigned_by' => $sales->id, 'assigned_at' => now()]);

            return $inquiry->reference;
        })()`,
    );
};

/** The name of DemoAccountsSeeder's owner, as the dialog lists them. */
const ownerName = (): string =>
    php<string>(
        `App\\Models\\User::query()->where('email', '${inquiryFixtures().users.owner}')->value('name')`,
    );

type Approval = { status: string; toStatus: string; approver: string | null };

const approvalsOf = (reference: string): Approval[] =>
    php<Approval[]>(
        `App\\Models\\QuotationApproval::query()
            ->whereHas('inquiry', fn ($query) => $query->where('reference', '${reference}'))
            ->with('approver:id,email')->orderBy('id')->get()
            ->map(fn ($approval) => ['status' => $approval->status->value, 'toStatus' => $approval->to_status->value, 'approver' => $approval->approver?->email])->all()`,
    );

const salesStatusOf = (reference: string): string | null =>
    php<string | null>(
        `App\\Models\\Inquiry::query()->where('reference', '${reference}')->firstOrFail()->sales_status?->value`,
    );

/** Sales sends a quotation for `reference` from the Inquiry list. */
const sendQuotation = async (
    page: Page,
    reference: string,
    total: string,
): Promise<void> => {
    await page.goto(`/dashboard/inquiry?search=${reference}`);
    const action = page.getByRole('button', {
        name: `Sales status · ${reference}`,
    });

    if (await action.isVisible()) {
        await action.click();
    } else {
        await page
            .getByRole('button', { name: `More actions for ${reference}` })
            .click();
        await page.getByRole('menuitem', { name: 'Sales status' }).click();
    }

    const dialog = page.getByTestId('status-update-dialog');
    await expect(dialog).toBeVisible();
    await dialog.getByRole('radio', { name: 'Quoted' }).click();
    await dialog.locator('#status-note').fill('Prices as discussed.');
    await dialog
        .locator('input[type="file"]')
        .first()
        .setInputFiles({
            name: 'quotation.pdf',
            mimeType: 'application/pdf',
            buffer: Buffer.from('%PDF-1.4\n%E2E quotation\n%%EOF\n'),
        });
    await dialog.getByLabel('Quoted total (PHP)').fill(total);

    // With several owners and no quotation letter, sales names the one who approves it.
    await dialog.getByRole('combobox', { name: 'Owner to approve it' }).click();
    await page.getByRole('option', { name: ownerName(), exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm Update' }).click();
    await expect(dialog).toBeHidden();
};

test('70 · the owner approves a quotation before it reaches the client', async ({
    actors,
}, testInfo) => {
    const reference = inquiryToQuote();
    const sales = await actors.open('sales');
    const owner = await actors.open('owner');
    const client = await actors.open('client');

    // Sales sends it: it waits for the owner, and nothing moves.
    await sendQuotation(sales.page, reference, '1500');
    await expect(
        sales.page.getByText('Awaiting owner approval').first(),
    ).toBeVisible();
    expect(salesStatusOf(reference)).toBe('negotiation');
    expect(approvalsOf(reference)).toEqual([
        {
            status: 'pending',
            toStatus: 'quoted',
            approver: inquiryFixtures().users.owner,
        },
    ]);
    await sales.page.screenshot({ path: testInfo.outputPath('1-sent.png') });

    // The client sees no quotation.
    await client.page.goto(`/dashboard/quote/${reference}`);
    await expect(
        client.page.getByText('Approval kitchen').first(),
    ).toBeVisible();
    await expect(client.page.getByTestId('pending-quotation')).toHaveCount(0);
    await expect(client.page.getByText('Awaiting owner approval')).toHaveCount(
        0,
    );

    // The owner rejects it, with a reason.
    await owner.page.goto(`/dashboard/inquiry/${reference}`);
    const panel = owner.page.getByTestId('pending-quotation');
    await expect(panel).toBeVisible();
    await expect(panel).toContainText('₱1,500.00');
    await expect(panel).toContainText('Prices as discussed.');
    await owner.page.screenshot({
        path: testInfo.outputPath('2-owner-panel.png'),
        fullPage: true,
    });
    await panel.getByRole('button', { name: 'Reject' }).click();
    const decision = owner.page.getByTestId('pending-quotation-dialog');
    await decision.getByLabel('Reason').fill('Add the delivery fee.');
    await decision.getByRole('button', { name: 'Reject' }).click();
    await expect(owner.page.getByTestId('pending-quotation')).toHaveCount(0);
    expect(approvalsOf(reference).map((approval) => approval.status)).toEqual([
        'rejected',
    ]);
    expect(salesStatusOf(reference)).toBe('negotiation');

    // Sales sends a corrected one, and the owner approves it.
    await sendQuotation(sales.page, reference, '1650');
    await owner.page.reload();
    await expect(owner.page.getByTestId('pending-quotation')).toContainText(
        '₱1,650.00',
    );
    await owner.page
        .getByTestId('pending-quotation')
        .getByRole('button', { name: 'Approve' })
        .click();
    await owner.page
        .getByTestId('pending-quotation-dialog')
        .getByRole('button', { name: 'Approve' })
        .click();
    await expect(owner.page.getByTestId('pending-quotation')).toHaveCount(0);
    expect(approvalsOf(reference).map((approval) => approval.status)).toEqual([
        'rejected',
        'approved',
    ]);
    expect(salesStatusOf(reference)).toBe('quoted');

    // Now the client has it.
    await client.page.reload();
    await expect(client.page.getByText('Quoted').first()).toBeVisible();
    await client.page.screenshot({
        path: testInfo.outputPath('3-client-quoted.png'),
        fullPage: true,
    });
});
