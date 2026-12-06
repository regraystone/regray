import { api, expect, fixtures, test } from './support/fixtures';

/*
 * H. Inquiry and status automation (R8, R9). E2EMessageSeeder binds a group to
 * INQ-E2E-B1..B3 directly, rather than through marketing's group form, and
 * leaves INQ-E2E-F1 without one.
 */

type ThreadMessage = {
    type: string;
    inquiryCard: { reference: string; announcedStatus: string } | null;
};

test('39 · "Message the team" shows only for an inquiry with a group chat the viewer is in', async ({
    sessions,
}) => {
    const { bound } = fixtures();
    const { page } = await sessions.open('cardClient');

    await page.goto(`/dashboard/quote/${bound.shown.reference}`);
    const link = page.getByRole('link', { name: 'Message the team' });
    await expect(link).toBeVisible();
    await link.click();
    await page.waitForURL(
        (url) =>
            url.pathname === '/dashboard/inbox' &&
            url.searchParams.get('conversation') ===
                String(bound.shown.conversationId),
    );
    await expect(page.getByTestId('thread-title')).toHaveText(bound.shown.name);

    await page.goto(`/dashboard/quote/${bound.free.reference}`);
    await expect(page.getByRole('heading').first()).toBeVisible();
    await expect(
        page.getByRole('link', { name: 'Message the team' }),
    ).toHaveCount(0);
});

test('40 · cancelling an inquiry posts one card into its group; repeating it posts none', async ({
    sessions,
}) => {
    const { bound } = fixtures();
    const { page } = await sessions.open('cardClient');
    sessions.allowConsole(/status of 422/);
    await page.goto('/dashboard/inbox');

    const cards = async (): Promise<ThreadMessage[]> => {
        const thread = await api(
            page,
            'GET',
            `/dashboard/inbox/${bound.cancel.conversationId}/messages?limit=100`,
        );

        return ((thread.json?.messages ?? []) as ThreadMessage[]).filter(
            (message) => message.type === 'inquiry_card',
        );
    };

    expect(await cards()).toHaveLength(0);

    // A successful cancel redirects back to the page it came from.
    const first = await api(
        page,
        'PATCH',
        `/dashboard/quote/${bound.cancel.reference}/cancel`,
        undefined,
        'manual',
    );
    expect(first.redirected, `cancel status ${first.status}`).toBe(true);
    await expect.poll(async () => (await cards()).length).toBe(1);

    const [card] = await cards();
    expect(card.inquiryCard).toMatchObject({
        reference: bound.cancel.reference,
        announcedStatus: 'cancelled',
    });

    const again = await api(
        page,
        'PATCH',
        `/dashboard/quote/${bound.cancel.reference}/cancel`,
    );
    expect(again.status).toBe(422);
    expect(await cards()).toHaveLength(1);
});
