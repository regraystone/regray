# A sitemap and page details for Google

**Deploy:** no migrations and no new settings; the domain comes from the request. After it is live, add the site in Google Search Console and submit `https://<domain>/sitemap.xml` once.

- **`/sitemap.xml`** lists every page a guest can open: the landing and company pages, each active brand with its stones and furniture, and the published projects. It is read from the catalog each time, so a product added, hidden or archived is in or out at once.
- **`/robots.txt`** is now a route, as it names the sitemap by its full address. It keeps search engines out of `/dashboard`. `public/robots.txt` is deleted; a file there would be sent instead of the route.
- **Company details** for search engines (name, logo, address, phone, hours, social accounts) are on the landing, About and Contact pages, from `config/company.php`. Change them together with `public-links.ts`; a test checks they match.
- **Page paths:** brand, product and project pages tell Google the pages above them (Our brands > Regray Stone > Calacatta). Products carry no schema.org `Product`, as Google reports an error on one with no price or review.
- Nothing on the pages looks different.
- **Tests:** `Home/SearchEngineTest`.

# A back job takes its job order when won

**Deploy:** one migration runs, `2026_12_15_105443_allow_job_orders_on_back_job_files`. Rebuild the front end. Nothing is reseeded.

- When sales marks an out-of-scope back job **Won** (the client approved the quotation), the dialog now requires the **job order**, as it does for an inquiry. Quoting and revising still take only the quotation.
- The job order is listed with the back job's documents, under "Job order".
- Back jobs won before this keep no job order.
- **Tests:** `BackJob/BackJobOutOfScopeTest`.

# Back jobs paid online, and how each payment was made

**Deploy: rebuild the front end.** One migration runs: `2026_12_14_120000_add_back_jobs_and_methods_to_payments`. Nothing is reseeded, and payments from before keep no method.

- **Accounting records how a payment was made.** Moving an inquiry or a back job to Partial or Fully paid now asks "Paid by": Cash, Bank transfer or Check. It is required. The method shows in the inquiry's payment records and the back job's payment list. Online payments are recorded as "Online" on their own.
- **Out-of-scope back jobs can be paid online,** like inquiries:
    - The back job's page has an **Online payments** panel for accounting. **Request payment** posts a card in the client's chat with Regray Team, naming the back job.
    - The client pays from that card: card, GCash, Maya or QR Ph. A back job has no "Pay balance"; clients never open back job pages.
    - A confirmed payment becomes the back job's own payment, method Online. Its payment status moves to Partial or Fully paid, and the coordinator is told to hand it to logistics when ready. A receipt card and email follow, as for an inquiry.
    - A back job's balance and requests stay apart from the inquiry's, and its payments never reach the inquiry's own ledger.
- **Back jobs count in sales and revenue.** On the Sales page, and in the Overview and assistant figures that share its queries, an out-of-scope back job counts as a sale of its own:
    - contracts won (dated by when it was first won), win rate and open quotes
    - cash received and cash by month, balance to collect, and the ageing of what is owed
    - payment status
    - contract value by service, under its own "Back jobs" line
    - largest balances ("Back job · {title}", linking to the back job) and recent transactions ("Back job payment")

    A cancelled back job counts nowhere. Back jobs earn no Rewards points and give sales reps no win credit.

- **Database:**
    - `payment_requests.back_job_id`, `online_payments.back_job_id` and `online_payments.back_job_payment_id` (unique).
    - `method` on `payment_transactions` and `back_job_payments` (`cash`, `bank_transfer`, `check`, `online`).
    - `back_job_payments.reference` (PayMongo's payment id, unique).
    - The paid-checkout check now accepts a back job payment as the ledger row. Only one checkout is pending per inquiry, back job and request.
- **Tests:** `Payments/BackJobOnlinePaymentTest` is new. `Inquiry/InquiryDashboardTest` and `BackJob/BackJobOutOfScopeTest` cover the payment method. `Sales/SalesReportTest` covers back jobs in the figures.

# Terms, Privacy and Refund pages, for PayMongo's website review

**Deploy: rebuild the front end.** No migrations.

PayMongo approves a merchant only if the website shows the business's Philippine address, a price range in pesos, contact details, and visible Terms & Conditions, Privacy Policy and Return & Refund Policy. The last three were missing; the terms were only in the sign-up dialog, with placeholder wording.

- **Three public pages**, linked from every public page's footer, with links between them:
    - `/terms`: Terms & Conditions.
    - `/privacy`: Privacy Policy, under the Data Privacy Act of 2012. It names PayMongo as the payment processor and gives the Data Protection Officer contact.
    - `/refund-policy`: Return & Refund Policy. Refunds are reviewed case by case. Online payments are refunded to the same card or e-wallet. The pages state every rule in place (Rewards tiers, benefits, points and rules included), match the quotation letter's terms (30-day validity, payment schemes, delivery times and charges), give the SEC registration number and TIN, and say no fee is added for paying online.
- **The sign-up dialog shows the same terms** as the Terms page, and links to the Privacy and Refund pages (they open in a new tab, so the sign-up form isn't lost). `legal.terms_version` moves to `2026-12-14`. If production sets `TERMS_VERSION`, update it there too, or remove it. Accounts that agreed earlier keep the version they agreed to.
- **The footer names the registered company,** Regray Stone & Furnitures Corp, under the showroom address, with the price range: "Prices from ₱5,000 to ₱3,000,000" (`BUSINESS.priceRange` in `components/public/public-links.ts`).
- **Before applying to PayMongo:**
    - Have the owner (or a lawyer) read the three pages.
    - Confirm the company name matches the SEC certificate exactly.
- **Tests:** `Home/CompanyPagesTest` and `Home/PageMetaTest` cover the three pages.

# Clients pay online with PayMongo (cards, GCash, Maya, QR Ph)

**Deploy: rebuild the front end.** The deploy runs four migrations, and nothing is reseeded:

- `2026_12_13_173413_create_payment_requests_table`: the amounts accounting asks a client to pay online.
- `2026_12_13_173415_create_online_payments_table`: each checkout a client opens, and the `payment_receipt_seq` for receipt numbers (AR-000001).
- `2026_12_13_173416_create_paymongo_webhook_events_table`: PayMongo's webhook deliveries, pruned after 30 days.
- `2026_12_13_173417_add_payment_cards_to_messages`: two new chat cards, the payment request and the receipt.

**Off until switched on.** Nothing changes for anyone while `PAYMENTS_ENABLED` is false (the default). To go live:

1. PayMongo account activated, with the business documents and payout bank account.
2. Set `PAYMONGO_SECRET_KEY`, `PAYMONGO_PUBLIC_KEY` (test keys first, live keys later). With Docker, set them in `.env.docker`; `.env.docker.example` lists them, and every app container (app, worker, scheduler) reads them from there.
3. Run `php artisan paymongo:webhook` once per mode, and put the secret it shows in `PAYMONGO_WEBHOOK_SECRET` (PayMongo shows it only once).
4. Set `PAYMENTS_ENABLED=true`. For a pilot, list the client emails in `PAYMENTS_PILOT_EMAILS`; only they can pay.
5. No method passes its fee on: Regray absorbs PayMongo's fees. The BSP rules that a customer pays no fee for a payment to a merchant (Circular No. 1198, and the QR Ph rules), and DTI bans card surcharges (DAO No. 10, s. 2006). Leave every `PAYMENTS_*_PASS_ON_FEE` unset or false; turning one on needs legal advice and new wording in the Terms and the Refund Policy first.

- **Accounting asks for a payment:** on the inquiry's Documents & payments tab, Online payments → Request payment (what it's for, the amount, an optional note). A payment request card with a Pay button appears in the inquiry's chat (its group chat, else the client's Regray Team thread). Open requests never add up to more than the balance. Accounting can withdraw one.
- **The client pays:** Pay on the card, or Pay / Pay balance on the inquiry page (any amount up to the balance). The dialog shows each method and the total ("No convenience fee", since none is passed on), then sends them to PayMongo's secure page. Card details never touch Regray. QR Ph is offered only up to its ₱50,000 cap.
- **Recorded by itself:** once PayMongo confirms, the payment goes into the ledger (no recorder, PayMongo's payment as the reference) and payment moves on its own: Awaiting → Partial, or → Fully paid when it reaches the total, starting logistics like a manual payment does. A second partial payment stays Partial. Requests a payment overtook are cancelled.
    - The request card turns to Paid, and a **Payment received** receipt card appears in the chat: amount, fee, method (card brand and last four), date, receipt number and PayMongo reference.
    - The client is emailed the receipt and told in the bell. The assigned staff, owner and admin are told who paid what, and that the BIR invoice is still to be uploaded.
- **Nothing the browser or a webhook says is trusted:** a payment is recorded only after Regray asks PayMongo for the checkout itself and the amount matches exactly. The webhook (`POST /webhooks/paymongo`, outside the session, checked against PayMongo's signature) only says which checkout to look at. The return page, the webhook and a five-minute sweep (`payments:sync`) all do the same check; whichever is first records it, once. The sweep also expires checkouts left open over an hour.
- **Rate limits:** `payment-request` (20 a minute), `payment-start` (10) and `paymongo-webhook` (600, per IP).
- **Not in this release:** saved cards, refunds through PayMongo, uploading the BIR invoice against an online payment, a PDF receipt, payment links for walk-ins, and the payout reconciliation export.
- **Tests:** new `Payments/PaymentRequestTest`, `Payments/OnlinePaymentTest` and `Payments/PaymongoWebhookTest`, all in the Core suite; `RateLimitsTest`; and the JS `convenience-fee` test in `test:core`.

# Loyalty & Rewards on the Profile

**Deploy: rebuild the front end.** No migrations.

- **Profile:** the Loyalty & Rewards card is no longer "Coming soon". It shows the client's tier and the points they can redeem, and opens the Rewards page.
- **Settings:** a Loyalty & Rewards row under Account opens the Rewards page too.
- Both show only to those who have a Rewards page (clients and the admin).

# Bigger chat text, closer to WhatsApp

**Deploy: rebuild the front end.** No migrations.

- **Messages:** the text in a bubble is now 20px on phones and 18px on desktop (was 14px). The sender's name, the reply quote, file names and the time inside the bubble grew with it. The after-hours reply uses the same bubble.
- **Typing:** the message box matches the bubbles, so what you type looks the size it will be sent at.
- **Around the messages:** the date lines, the system lines, the card headings ("New Inquiry") and "typing…" are one step bigger.

# The owner approves every quotation; the quotation letter names the owner

**Deploy: rebuild the front end.** The deploy runs four migrations, and nothing is reseeded:

- `2026_12_11_120000_create_quotation_approvals_table`: the quotations waiting for, or decided by, the owner.
- `2026_12_11_120001_grant_quotation_approval` gives the new `inquiries.quotations.approve` permission to the owner and admin roles. It only adds that permission and never resets a role's other permissions.
- `2026_12_11_120002_add_cellular_number_to_users`: a staff member's cellular number.
- `2026_12_11_120003_add_owner_to_quotation_letters`: the owner a letter names, and their landline.

Quotations already sent stay as they are. **After deploying:** enter each owner's cellular number (Accounts, or their own Profile). Until a letter has the owner's landline, cellular number and email, it says "contact us".

- **Every quotation waits for an owner.** Sales moving an inquiry or an out-of-scope back job to Quoted or Revision now submits the quotation for approval. The inquiry's status doesn't move, the thread gets no card, the client is told nothing and sees no PDF, and the back job's coordinator isn't told. All of that happens when the owner approves, as before, with the sales person as the one who sent it.
    - **The approving owner:** the Update Status dialog asks "Owner to approve it". It starts on the owner named on the inquiry's quotation letter, or on the studio's only owner. With several owners and no letter, sales must choose.
    - **The owner is asked** in the bell and by email ("Quotation to approve"), with a link to the inquiry or back job.
    - **On the details page,** an "Awaiting owner approval" panel shows the PDF, total, note, who submitted it and who it waits for. The named owner (or an admin) approves or rejects it; rejecting needs a reason. Sales may withdraw it.
    - **Approved:** the quotation goes out. Whoever submitted it, the inquiry's sales handlers and the named owner (when an admin approved for them) are told.
    - **Rejected:** the status stays. Whoever submitted it and the sales handlers are told the reason, in the bell and by email, and submit a corrected one.
    - **One at a time:** while a quotation waits, sales can't send another, and can't mark the inquiry or back job Won.
    - **Withdrawn by itself** when the client cancels the inquiry, sales marks it Rejected (the client declined), or the back job is cancelled. The owner is told why.
    - **An owner turned off, archived or given another role:** the quotations waiting on them go to every owner, who are asked again.
    - **Admins** decide any quotation, and approve their own at once, as does anyone holding the permission.
- **Where it shows:**
    - "Awaiting owner approval" badges on the Inquiry list and the Backlog.
    - An "Awaiting my approval" filter on both, for owners only.
    - The Overview: "Quotations awaiting your approval" for an owner (theirs only), "Quotations to approve" for the admin (every one).
    - The staff activity log: submitted, approved, rejected and withdrawn.
    - The AI Assistant's project details.
    - Sales' "Needs my action" and "Quotes unanswered" leave out what waits for the owner.
- **The quotation letter names an owner:** click under BEST REGARDS to choose one and type the landline.
    - Their name signs under BEST REGARDS.
    - The contact sentence gives the landline, their cellular number and their email.
    - The name, cellular number and email are copied from the account when the letter is saved, so a later change to the account doesn't change a letter already sent.
    - A new letter starts with the studio's only owner, and with the landline that owner's last letter gave.
    - The AI Assistant can set the owner and the landline too.
- **Staff cellular numbers:** a new optional field on Accounts (Add and Edit) and in a staff member's own Profile.
- **Demo data (local and E2E only):** the demo owner has a cellular number, and the demo back jobs' quotations are approved by the owner. `inquiries:seed-test` approves the quotations it sends.
- **Tests:**
    - New `Inquiry/QuotationApprovalTest` and `BackJob/BackJobQuotationApprovalTest`, both in the Core suite CI runs.
    - `QuotationLetter/QuotationLetterTest`: the owner, the landline and the contact sentence.
    - Updated for quotations that wait: the inquiry dashboard, quotation card, out-of-scope back job and permission matrix tests, plus the JS status-rules tests.

# Regray Rewards, the loyalty program

**Deploy: rebuild the front end.** The deploy runs two migrations: `2026_12_12_133619_create_reward_redemptions_table` (the requests to redeem, and a `reward` type for the bell) and `2026_12_12_133839_grant_regray_rewards` (the new permissions, given to the roles below without touching anything else they hold).

- **The program,** as Sir Mark set it out: a lifetime membership across Regray brands.
    - Every ₱25 spent earns 1 base point, and 1 point is worth ₱0.25.
    - Tiers follow lifetime purchases. Silver is below ₱1M and earns 1%, Gold is ₱1M to below ₱5M and earns 1.5%, Platinum is ₱5M to below ₱10M and earns 2%, and Black is ₱10M and above and earns 3%.
    - The tier upgrades on its own, never resets, and redeeming points doesn't touch it. Points never expire.
- **Earning:** points are credited when an inquiry is marked fully paid, on its contract total, at the tier the client held before that purchase. They aren't stored but counted from the inquiries (`RewardsService`), so an inquiry sent for refund or refunded stops counting straight away. An approved inquiry still being paid shows as pending points. Points belong to the client record, so walk-in clients earn too.
- **Client's Rewards page** (`/dashboard/rewards`, in the sidebar), following the concept design:
    - available points, with their value
    - the membership card, with progress to the next tier ("₱3,000,000 of ₱5,000,000 towards Platinum")
    - pending points
    - their benefits, with the ones not yet unlocked locked, plus the full benefits table
    - the tiers and the redeemable rewards
    - the points value table, points history, and terms and conditions
- **Redeeming:** Redeem Points opens a dialog. The client picks a reward (product credit, product discount, delivery credit, installation credit, or furniture and home accessories), sets the points (at least 1,000) and adds an optional note. The points are held straight away so they can't be asked for twice. Staff who decide requests are notified.
- **Staff's Redemptions page** (`/dashboard/redemptions`, under Management): the requests waiting for approval come first, each showing what the client has left, followed by the latest decided.
    - Approving spends the points.
    - Declining asks for a reason and gives the points back.
    - Either way the client is notified, and the notification opens their Rewards page.
    - A request can only be decided once. One can't be approved if the client's points have since been taken back by a refund.
- **Public page** (`/rewards`, in the header and footer): explains the program to visitors and asks them to sign up. A signed-in client gets a link to their own points.
- **Who sees what:**
    - `rewards.view`: the client.
    - `redemptions.view`: admin, owner and accounting.
    - `redemptions.update` (approve or decline): admin and accounting.
- **Rate limit:** new `redemption` limit (`RATE_LIMIT_REDEMPTION`, 10 a minute) on asking to redeem and on approving or declining.
- **Still to confirm:** storage duration, maintenance coverage, cross-brand discounts and extended price validity are "subject to final approval", as Sir Mark's note says. The pages show the benefits as proposed and include that line in the terms.
- **Tests:**
    - New `Rewards/RewardsTest` covers:
        - the tier and points math, including tier boundaries and refunds
        - the client page
        - redeeming: points held, the minimum, too many points, and the staff notification
        - approving, declining, and deciding only once
        - approving after a refund
        - the staff list
        - where the bell leads
    - Updated the permission matrix, route guards, rate limits, and the company page and page meta tests.

# The actual slab photo, second on 22 stones' product pages

**Deploy: upload the 23 new `stones/*.jpg` to the public bucket before the migration runs** (`scripts/upload-catalog-images.sh`, `--dry-run` first, never `--delete`). Then the deploy runs `2026_12_12_115501_add_actual_slab_photos_to_stone_galleries`.

- **The photos:** the studio's own photos of the actual slabs, added to each stone's gallery so they show second on the product page, after the main picture. Clicking a photo opens it full size.
    - Marble: Arabescato White, Burberry Pink, Calacatta Viola I, Cipollino Ondulato II, Crema Marfil, Emperador, Golden Black Marquina, Shangrila Pearl White, Star White, Verdi Alpi.
    - Quartzite: Picasso, Taj Mahal (Polished). Onyx: Prisma II, Royal White III. Travertine: Beige, Silver. Patagonia: Volere II.
    - Monumental: Bronze Sand Granite, Crystal Beige Marble (two photos: wall cladding and crazy cut), Crystal Gray Marble, Crystal White Marble, Limestone II.
- **Files:** resized so the longest side is at most 2000px, and saved under random names in `storage/app/public/stones/`.
- **The migration** adds each photo at the end of the stone's gallery, after any photos an admin already added. It never adds a photo twice, and skips a stone that is missing or archived. Rolling back removes only these photos.
- **Seed data:** `data/stones.php` lists them as each stone's `gallery`. StoneSeeder adds them only to a stone that has no gallery yet, so a gallery arranged on the Products page stays as it is.
- **Tests:** new `Database/StoneSlabPhotosTest` covers the seeded photos and that their files exist, the second photo on the product page, a reseed leaving an admin's gallery alone, the migration (after an admin's photo, once, rollback), and an archived stone.

# After-hours auto-reply in chat

**Deploy: rebuild the front end.** The deploy runs one migration, `2026_12_12_091745_allow_after_hours_system_messages`. It lets a system message record an after-hours reply. Rolling it back deletes those replies.

- **The reply:** when a client sends a message outside business hours, the chat answers right away, as the CEO asked:
    > Thank you for reaching out to Regray Design Group. Our team has been notified and will get back to you during our business hours, Monday to Sunday, from 10:00 AM to 6:00 PM.
    >
    > This is an automated message.
- **Business hours** (`App\Support\BusinessHours`): 10:00 AM to 6:00 PM every day, Manila time. 6:00 PM on the dot counts as closed.
- **Where:** in whichever chat the client wrote in, their Regray Team thread or an inquiry group chat. Staff messages never trigger it.
- **Once per evening per chat:** five messages one night get one reply. The next night gets a new one. Two messages sent at the same moment still get one reply.
- **How it's stored:** as a `system` message with the new `after_hours` event and no sender. Its words live in `AfterHoursReplyService::BODY`, so changing the wording changes it everywhere, older replies included. It notifies nobody and arrives live over the chat channel.
- **How it looks:** a message from the "Regray Sales Team", with no reply, edit or remove actions. The chat list previews its first line.
- **Switch:** `MESSAGE_AFTER_HOURS_REPLY` (`messaging.after_hours_reply`), on by default. The test suite turns it off in phpunit.xml, so no test depends on what time it runs.
- **Tests:** new `Message/AfterHoursReplyTest` covers the reply and what the thread shows, the hours (9:59 AM, 10:00 AM, afternoon, 5:59 PM, 6:00 PM, 2:00 AM), once per evening, group chats, staff, and the switch.

# One inquiry, several projects, and one quotation letter for all of them

**Deploy: rebuild the front end.** The deploy runs two migrations, and nothing is reseeded:

- `2026_12_11_000001_split_inquiries_into_projects` turns every existing inquiry into an inquiry with one project. References, statuses, quotes, payments, files and history stay as they are.
- `2026_12_11_000002_letters_cover_every_project` moves each saved quotation letter's stone cards into its first project table. It also turns the delivery and hauling fees into fee rows: FREE stays FREE.

Both migrations roll back while every inquiry still has one project. The first one refuses to roll back once any inquiry has more.

- **One sending, one inquiry:** sending several projects from Inquire (up to five) now makes **one** inquiry. It has one reference, one schedule, one chat card and one status. Before, each project became an inquiry of its own.
- **What belongs to the inquiry and what to each project:**
    - The inquiry: client, address, delivery or pickup, property type, date needed, staff, statuses, quote and payments.
    - Each project: its name, service and application, brands, stone advice, stones, the service's answers, notes and attachments.
- **Inquire:** "Where and when" is asked once, on Review, for every project together. Drafts saved before this keep their first project's site.
- **Edits** (client and staff) can add and remove projects, keeping at least one. A removed project's attachments are deleted with it.
- **Staff attach files too:** staff sending an inquiry for a lead's client or a walk-in, and staff editing one, get each project's file picker (plans, sketches, site photos), as clients do. On an edit they can also remove a project's files.
    - Each file records who uploaded it.
    - The rule (`InquiryFileUploads`): the inquiry's client, or staff who may create inquiries (`inquiries.create`: admin, marketing, sales). Staff with only `inquiries.edit` can't attach, and the page shows them no picker.
- **The inquiry detail page** shows a card per project, as the earlier layout did, plus one "Where and when" card. The chat's inquiry card says "N projects".
- **Labels and reports:**
    - The inquiry's name is its first project's name.
    - Its service reads as the first project's service plus "+N more".
    - Money counts under the first project's service, because a payment can't be split between projects.
- **The quotation letter covers every project,** laid out like the studio's own letters (Quotation 2026 0910):
    - **SCOPE OF THE PROJECT:** each project has its inspiration photo, a card per stone (name, origin, size, thickness) and its own price table. A project that fits on a page is never split across two.
    - **COST SUMMARY:** a row of the stones' thumbnails, then a row per project (area, item, subtotal), then the fees, then the TOTAL PRICE.
- **Fees** are rows: each has an amount, or a word printed in its place (FREE, Client Expense) that adds nothing to the total. A red note can follow the label.
    - The draft adds a Delivery Fee ("{city} – Dropoff Area only") when anything is delivered or installed, a Crating Fee always, and a Mobilization and Lodging Fee when anything is installed.
    - A fee with neither an amount nor a word is listed as missing.
- **The project photo** starts as the first photo the client attached to that project. On the letter, click it to pick another of the inquiry's photos, upload one (JPG, PNG or WebP, up to 10 MB; `POST dashboard/ai-assistant/quotations/{letter}/photos`, under the `quotation-preview` limit), or choose none.
    - Only the letter's own inquiry's photos and uploads are accepted.
    - An upload is kept on the private letters disk under `quotation-letters/photos/{inquiry id}/`.
- **The letter editor:**
    - Hovering a stone card, a project's table, a row or a fee shows move and remove buttons.
    - Hovering the cost summary adds a fee.
    - The toolbar adds a stone card to a chosen project, or adds a project.
- **Demo data (local and E2E only):** INQ-1066 (Tan & Partners) holds three projects: Reception Counter, Pantry Counter and Lobby Feature Wall.
- **Tests:**
    - New `Inquiry/InquiryProjectsTest`: one sending of three projects, the detail page, edits that add and remove projects, an unknown project refused, the composite keys, and the demo seed.
    - `QuotationLetter/QuotationLetterTest`: a three-project letter, the photos limited to the inquiry, the photo upload, the editor's photo list, and fees given as a word.
    - Updated for the new request shape: the Inquire, edit and draft JS tests, and E2E scenario 69 (it now also prices a fee).

# AI Assistant: quotation letters

**Deploy: rebuild the app image (it now has GD), run `composer install` and `npm ci`, and rebuild the front end.** The deploy runs one migration, `2026_12_10_000001_create_quotation_letters_tables`; nothing is reseeded. Nothing else to set up: the PDF is written by the app itself.

- **Ask the assistant for a quotation letter:** "create a quotation letter for INQ-1048" writes the letter on the studio's template from the inquiry:
    - To: the client's name. First name: its first word. Ms./Mr. stays blank until someone says which.
    - Subject: the service. Date: today, Manila time. Location: the city and province.
    - By: the assigned sales person, then the assigned technical person (the template's two By: lines), names only.
    - A card per stone with its name, origin and slab size. The photo is turned from portrait to landscape to fit the frame.
    - One price table with a row per stone, plus an "Installation and fabrication" row when the service installs.
- **Prices come only from the person.** Regray keeps none, so every price starts blank, and the assistant is told never to make one up. The reply lists what is still missing.
- **Changing a letter through the chat:** tell the assistant ("White Panda 200,000, discounted 170,000, hauling 10,000, delivery free"). It reads the letter, then saves it whole. Each save is a new version, and the previous version's PDF is deleted.
- **Changing a letter on the letter itself** (Open on the letter's card in the chat; letters are drafted only through the chat, and there is no list page): the page shows the letter's PDF page by page, as it prints (pdf.js). Every value is clickable where it is printed:
    - Typed over in place: To, Subject, Date, Location, the By names, the opening message, a stone's name, origin and size, a table's area name, and each row's prices, quantity and unit.
    - A small card under the value: Ms./Mr. with the first name, an item with its red remarks, the delivery fee or FREE, and a card's photo (any catalogue stone).
    - Hovering a stone card, a table or a row shows buttons to move or remove it. The toolbar adds a stone card or a price table.
    - Each change writes the PDF again within a second, unsaved, with the template's grey placeholders ("[Unit Price]") where a value is still blank. Those placeholders never print on a saved letter. Save makes a new version; Download gives the saved one. The side panel shows the totals and what is still missing.
- **Totals are worked out by Regray** (`QuotationLetterTotals`, bcmath), never by the model: each row is its discounted price (or else its unit price) × quantity, then the area subtotals, then the grand total (delivery fee unless FREE, plus hauling). Total cells can't be edited.
- **The template:** `resources/templates/quotation-letter.pdf` is Quotation Letter Template.pdf with its placeholders taken out (redacted with PyMuPDF), three pages: the cover, the header alone (for the stone cards and tables, repeated when they run longer), and the terms. `QuotationLetterPdf` writes on it with FPDI and FPDF (`setasign/fpdi`, `setasign/fpdf`, both MIT), at the places measured from the template, in Helvetica (the same widths as its Liberation Sans). It also returns where it wrote each value, which is what the editor puts its fields over. To change the template, make the same cleaned copy from the new PDF; anything that moves needs its place updated in `QuotationLetterPdf`. Text is written in Windows-1252: accents, ñ, curly quotes and dashes print; characters outside it print as "?".
- **Left out for now, as asked:** the signatory's name, landline, mobile and email (they will come from the project's owner). Until then the contact sentence reads "please feel free to contact us". The template's full sentence is kept in `QuotationLetterPdf::CONTACT` and used as soon as the three details are passed in. Sending the letter to the client as the inquiry's quotation is not part of this; sales still uploads the PDF on the status move.
- **Who:** whoever may move an inquiry's sales status (`inquiries.status.sales`: admin and sales), for inquiries they can see. Another rep's letter is a 404, the same as one that does not exist. AI Settings has a new switch, **Quotation letters** (on by default), that turns the assistant's three letter tools on or off. The preview has its own rate limit, `quotation-preview` (120 a minute).
- **Tables:** `quotation_letters`, with its lines in rows of their own: `quotation_letter_preparers`, `quotation_letter_stones`, `quotation_letter_areas`, `quotation_letter_items`. Nothing is stored as JSON and totals are not stored. Also `assistant_settings.allow_quotation_letters`. The PDF goes on the private disk under `quotation-letters/{reference}/`; each stone's landscape photo is kept in `storage/framework/cache/quotation-photos/`.
- **Tests:** `QuotationLetter/QuotationLetterTest`: the draft, the written PDF (every value, no placeholder, a landscape photo), the full contact sentence, text with `&`, parentheses and ñ, the three template pages and tables running onto more pages, totals, the unsaved preview (placeholders, fields, 422s, 404s), saving through the editor, who may open a letter, the chat's tools and card, and the AI Settings switch. `AssistantToolsTest` covers the new tools and checks that the strict lookups stay within the API's limits for one request (20 tools, 16 nullable or anyOf fields, 24 optional fields); the save lookup is not strict for that reason, and its letter is validated on the server. `WorkspacePagesTest` covers the new routes. `tests/js/quotation-letter-paths.test.mjs` covers the editor's path helpers (in `test:core`). E2E scenario 69 (`tests/e2e/inquiry/q-quotation-letter.spec.ts`): a letter drafted as the chat's tool does it; sales opens it, edits a price and Ms. on the letter, and saves.

# Security updates: Laravel 13.46, laravel/mcp, phpseclib, Guzzle

**Deploy: nothing extra** (`composer install` picks them up).

- The CI security check (`composer audit`) failed on 17 advisories published this month. Each package moves to a fixed release, inside the ranges `composer.json` already allows (only `composer.lock` changes):
    - `laravel/framework` 13.44.1 → 13.46.0 (operator injection in two-argument `whereRelation()`/`wherePivot()`/`whereNot()`, `X-Forwarded-Prefix` URL and HTML injection, an open redirect bypass in `enforceSameOrigin()`, IP spoofing, `distinct` validation bypasses and slowdowns, memory exhaustion in validation messages).
    - `laravel/mcp` 1.0.0 → 1.4.0 (SSRF through redirects and OAuth discovery, an insecure OAuth redirect).
    - `phpseclib/phpseclib` 4.0.3 → 4.0.4 (a skipped ChaCha20-Poly1305 tag check, an unbounded PBKDF2 key length, SSH2 `ping()` replaying credentials).
    - `guzzlehttp/guzzle` 7.17.2 → 7.18.0 (response header lines misread as separate headers).
- Their dependencies came along: the Symfony components 8.1 → 8.2, `guzzlehttp/psr7`, `league/commonmark`, `league/uri`, `laravel/prompts`, `webmozart/assert`.
- **Checked:** `composer audit` finds nothing; PHPStan is clean; Unit, Auth, Account, Settings, Assistant, proxy, redirect, rate limit, mail, storage URL, permission and workspace tests pass (460).

# Real photos for Inquire's applications; Wall Cladding first

**Deploy: upload the seven new pictures to the public bucket** (`services/c471ff2270c5c6934a9d18f7e99db8ed.jpg`, `services/42a12804c4303ab20150f1f4b8c1e8b5.jpg`, `services/d81a5eff6ba245d47602555429958d2e.jpg`, `services/cbf72af723b932686c16ea0cf90a71de.jpg`, `services/009da6cf949e84bfa93b329c1e4f7609.jpg`, `services/fc2710b1a5ed9941edd9cacf66ed470d.jpg` and `services/aaf31cf58b31da89ffefd40b437b40bb.jpg`, with `scripts/upload-catalog-images.sh`, `--dry-run` first, never `--delete`) **before the migrations** (`use_real_application_pictures` and `put_wall_cladding_first`, which the deploy runs).

- **Which application now shows Regray's own photos** in place of the generated ones: Countertop and Backsplash (a backlit onyx kitchen), Flooring (stone pavers set in grass by a black marble pool), Kitchen Islands (a backlit onyx island), Lavatories (a book-matched stone vanity wall), Reception Area (a curved stone reception desk) and Staircase (stone steps with a black rail). Wall Cladding gets a sharper, wider shot of the installer at the backlit onyx wall.
- Each is 960 x 720 (4:3, as the cards are): the photo above a white strip with the application's name in Hanken Grotesk, as the other cards have it, its metadata stripped, under a new file name so the bucket and browsers fetch it afresh. The seven old pictures leave the repository; the bucket keeps them for a rollback.
- **A database in use** gets them from `use_real_application_pictures`: only an application still on its seeded picture moves, so one uploaded on the Services page stays. A new database gets them from the seeder (`database/seeders/data/services.php`).
- **Wall Cladding comes first** among the applications, ahead of Countertop and Backsplash: Wall Cladding, Countertop and Backsplash, Flooring, Staircase, Kitchen Islands, Lavatories, Reception Area. A database in use gets it from `put_wall_cladding_first`, only where Countertop and Backsplash is still ahead; a new one from `data/services.php`.
- **Tests:** `Database/ServicePicturesTest` (the seven moved to the real photos and back; an uploaded picture stays; Wall Cladding put first and back, and left alone when already first). `Inquiry/InquiryControllerTest` and the E2E application lists (`support/inquiry-flow.ts`, `inquiry/c-step-rules.spec.ts`) follow the new order.

# Saved as Products and Boards; Marble before Quartzite; new Vertical and Horizontal bookmatch pictures; Home's projects; Quotations per brand

**Deploy: upload the new Vertical and Horizontal bookmatch pictures to the public bucket** (`question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg` and `question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg`, with `scripts/upload-catalog-images.sh`, `--dry-run` first) **before the migrations** (`put_marble_before_quartzite`, `use_double_height_vertical_bookmatch_picture` and `use_onyx_spa_horizontal_bookmatch_picture`, which the deploy runs), **and rebuild the front end.** Yesterday's Vertical and Horizontal (`question-choices/0ed63a3149377ae29354b06ee1568429.jpg` and `question-choices/55775f7063bc2ffbd975845ff58f420a.jpg`) leave the repository: where they were never uploaded, they need not be.

- **Saved follows Sir Mark's concept:** a **Products** and **Boards** switch at the top (two tabs; arrow keys move between them), then the chosen view's icon, name, a line on what it holds and Explore collections.
    - **Products:** "Your saved products", every saved stone and piece of furniture as one list of rounded cards: the picture, the name, and its maker and kind ("Regray Stone • Onyx", "Cucine Lube • Kitchen"), with the heart on the picture to unsave it. **Search** opens a box that narrows the list by name, maker or kind as you type; **Filter** shows all, natural stone or furniture. Two across on a phone, three on a tablet, four on a wide screen. "Ready to source these pieces?" and Request a quote stay under them.
    - **Boards:** "Your boards", each a card of its picture collage, name and count, with **Create new board** as the last tile. Search finds a board by name; Filter orders them (newest first, name, most pieces); Edit still puts an ✕ on each to delete it.
    - `?view=boards` opens Saved on the boards: a board's page links back so (its Saved breadcrumb), and deleting a board returns there.
- **Folders are called boards** wherever a client reads it: the Save to sheet ("Put it on a board too", Create new board), a board's page (Remove from board, Rename board, Delete board), its messages ("Give the board a name.", "You already have a board called …", up to 50 boards) and Inquire's "Filled in from your board …". Underneath they are still `saved_folders`.
- **Marble comes before Quartzite** (Sir Mark), on Inquire's stone types and wherever the types are listed in their order: Patagonia Quartzite, Marble, Quartzite, Onyx, Travertine, Granite, Monumental. A database in use gets it from `put_marble_before_quartzite`, only where Quartzite is still ahead of Marble, with the stones renumbered type by type; a new one from `data/stones.php`.
- **A new Vertical bookmatch picture** (Wall Cladding, Reception Area; Sir Mark's): a backlit onyx wall two storeys high in a hall, shown whole from the ceiling to the floor, its two mirrored slabs meeting halfway (a 4:3 photo, so it fills the card with no gaps; 1200 x 900, its metadata stripped). The choice and each question's copy still on yesterday's bedroom wall move to it (`use_double_height_vertical_bookmatch_picture`); one uploaded on the Choices page stays.
- **A new Horizontal bookmatch picture** (Sir Mark's): a backlit brown onyx wall over the plunge pools of a spa, shown whole, its two mirrored slabs side by side (a 4:3 photo, 1200 x 900, its metadata stripped). The choice and each question's copy still on yesterday's hall wall over a console move to it (`use_onyx_spa_horizontal_bookmatch_picture`); one uploaded on the Choices page stays.
- **Every project page shows the stones used** (Sir Mark, on CORE+ Wellness Hub and the rest): under its photos, "Stone used" or "Stones used" with each stone as its card (its picture, name and type), opening the stone's own page under its brand (the dashboard's when signed in, the public one for a guest; its Back returns to the project). Only stones shown on Regray are listed, as in Materials above. Each project's stones now carry their brand (`ShowcaseProfileResource`, `ShowcaseRepository`).
- **Home has Our Projects** (Sir Mark): under Our Brands on the signed-in Home page, the finished projects, newest first (up to 24), each a photo with its name, place and year, opening its page. Only for an account that may open a project's page (`home-showcases.view`); hidden while none is published. A project page's Return now comes back to it (`/dashboard/home#projects`).
- **Quotations opened from Profile goes back to Profile** (Sir Mark): Profile's View quotations names the Profile as its way back (`?back=`), so Back on Quotations returns there instead of to Home, through any search, tab or sort. A quotation opened from the list returns to that list as it was left (its Back to inquiries too), and from there to Profile.
- **Quotations, brand by brand, to compare them** (Sir Mark's video, and his yes to grouping per brand rather than per project): under the tabs and search, each brand the client's quotations are under, as a row with its name, how many and when the latest was sent ("3 quotations · Dec 9, 2026"), the most recent first. A quotation is under the brand of each of its stones (one with stones of two brands under both), or, with no stones yet, each brand the client picked; with neither, under **No brand yet**, last. The tabs and search narrow the brands.
    - **A brand** (`?brand=`, `none` for No brand yet): "‹ Quotations", the brand's name and how many, then its quotations as Sir Mark's cards: the brand and the status, the project's name, its stones and service, its number and date, then View quotation (View details, View order, as it stands) with ⋯ (Update, Cancel). The tabs, search and sort work inside it.
    - **Back** goes up the same way: a quotation to its brand, the brand to the brands as they were left (`returnTo`), and those to Profile when opened from there.
    - Each card now carries its brands (`ClientInquiryResource`); Quotations sends `brands`, `brand` and `returnTo` (`ClientInquiryService::brandsSummaryFor`, `InquiryRepository::brandsFor`, `BrandRepository::nameBySlug`).
- **Inquire's help card waits two minutes** (Sir Mark): it now comes up after two minutes on the page, not as it opens, saying our sales team can help with quoting in case you're having a hard time with the process, with Talk to sales (their messages) and an ✕. Still only for a client sending a new inquiry, but now on every one: closed, it stays closed for that visit only (no longer for the rest of the day).
- **Unused pictures leave the repository:** `public/images/regray-kitchen.jpg` (the Lube kitchen render Discover Regray no longer shows) and `public/images/regray_logo.png` (the old logo image, replaced by the type wordmark); nothing refers to either.
- **Tests:** `Database/MarbleBeforeQuartziteTest` (Marble and its stones moved ahead of Quartzite and back; an order already right left alone), `Database/BookmatchPicturesTest` (Vertical moved to the hall wall and Horizontal to the spa wall, and back, each leaving the other; an uploaded one stays), `Database/StoneCatalogSeedTest` (the new order), `Saved/SavedFolderTest` (the board wording; a deleted board returns to the boards), `Home/HomeProjectsTest` (Home's projects newest first, no drafts; none for an account that may not open them), `Home/ShowcaseShowTest` (each stone's brand), `WorkspacePagesTest` (the saved folders' routes, missing from its list of guarded routes), `Quote/QuoteListTest` (the brands with their counts and latest, the most recent first, another client's left out; a quotation with stones of two brands under both; one with no stones under the brands picked, one with neither under No brand yet; one brand open, with its Back; the brands under the tab and search; a brand unknown). The E2E specs that look for a card on `/dashboard/quote` now have to open its brand first.

# Carbon 3.15.2, for two security advisories

**Deploy: nothing extra** (`composer install` picks it up).

- `nesbot/carbon` 3.15.1 → 3.15.2. It fixes CVE-2026-141398 (`isoFormat()` and `translatedFormat()` slow on long format strings) and CVE-2026-140253 (`CarbonInterval::fromString()` slow on long duration strings), which failed CI's `composer audit`. Only Carbon changed in `composer.lock`.

# The Beta tag is gone from the logo

**Deploy: rebuild the front end.**

- **The logo shows no Beta tag anywhere** (sidebar, collapsed sidebar, phone top bar, phone menu). Its screen-reader label is "Regray Design Group home".
- `components/beta-badge.tsx` is deleted, and `Logo` no longer takes a `beta` prop.

# Migrations: only create migrations, each table made as it is now

**Deploy: nothing to run for this part.** Production already ran every migration this removes, and keeps their names in its `migrations` table, so `migrate` finds nothing new from it. No create migration was renamed, so none runs again. A new database gets the same schema and the same seeded data as before.

- **Column changes folded into the create migrations:** 26 migrations that added, renamed or dropped columns, indexes and checks, or made a table, are gone. Each table's create migration now makes it as it is (users, inquiries, inquiry stones, schedules, messages, brands, showcases, audit logs, services and their questions, stones and the catalogue lists).
- **Tables moved to fit the order they're made in:** the choice library (`choices`, `choice_service`) is made with the services and questions, before the options that point at it; its own `create_choice_library` file is gone. Furniture (`furniture_types`, `furniture`, `saved_furniture`) is made with `furniture_images`, after the questions its table shape and base design point at.
- **Old filenames kept:** the showcase tables' migrations keep their `create_project…` names, from before the rename, because production would run a renamed file again.
- **Data migrations removed:** 24 one-time data migrations (pictures, brand copy, showcases, stone names, permissions, the two role migrations) are gone, and so are the one-time inserts that two create migrations held (brand facts, edge profiles per stone type). The seeders already give a new database that data. The AI Assistant's permission grant stays, because production hasn't run it yet.
- **Proof:** a fresh database from the old migrations and one from the new have identical `pg_dump --schema-only` output. After the catalogue seeders, every table's rows match, with roles and permissions compared by name (their ID numbers differ only because the old role migrations made some of them before the seeder).
- **Tests:** the tests that only ran an old migration up and down are removed. The ones that check the seeders' data stay; two files are renamed for what they now check (`Database/NewShowcasesTest`, `Database/EdgeProfileSeedTest`). `Database/ChoiceMirrorTest` is new: every question option that lists a library choice still matches it.

# AI Assistant: a chat with Claude for business analysis

**Deploy: set `ANTHROPIC_API_KEY` in production first, then deploy.** The deploy runs the two migrations: `2026_12_09_000001_grant_ai_assistant` (permissions, `givePermissionTo` only) and `2026_12_09_000002_create_assistant_tables`. Rebuild the front end. Until a key is set, the chat says it isn't set up and sends nothing.

- **AI Assistant** (sidebar, after Insight): a ChatGPT-style chat answered by Claude (`claude-opus-5-5`), streamed as it is written. Admin, owner and sales chat (`assistant.use`). For owner and sales the item is a plain link to the chat. The admin gets a dropdown with Chat and **AI Settings** (`assistant.manage`).
- **What it answers:** sales (contracts won, total sales, cash, win rate, open quotes, by month and service), projects (what each is, its client, when it started, its status, dates and money), collections (balance left and the largest balances), schedules (visits, installations, deliveries) and the backlog (open back jobs). Stock is out of scope and it says so.
- **Who sees what:** every lookup runs as the person asking, through the same scopes as the pages (`Inquiry::visibleTo()`, `SalesReportRepository`, `Schedule::visibleTo()`, `BackJob::visibleTo()`). The admin and the owner see everything. Sales see their own book (assigned, opened, walk-ins they own). Someone else's project reads exactly like one that doesn't exist. Schedule and backlog lookups need the Schedule or Backlog page's permission.
- **Always fresh:** every message looks its figures up again. Earlier messages go to Claude as text only, and the prompt says not to reuse their figures. Totals come from the Sales page's own queries, never added up by the model.
- **Sources** under each answer link to the page only when the reader may open it, decided again each time the chat opens (`SourceLinks`).
- **Saved history:** each person's chats are private, the admin's included. They can be renamed, pinned and deleted. A stopped reply keeps what had arrived. Chats are pruned after the history AI Settings keeps (`model:prune`, nightly).
- **AI Settings** (admin): on/off, name, instructions, tone, answer length, thinking effort, which data it may read, topics it must decline, the disclaimer, messages per person per day and how long history is kept. Each change is audited. It also shows this month's messages, active users and estimated cost.
- **Limits:** the daily cap from AI Settings, and `RATE_LIMIT_ASSISTANT` (10 a minute).
- **Tables:** `assistant_conversations`, `assistant_messages`, with each reply's chips and sources in rows of their own (`assistant_message_tools`, `assistant_message_sources`), so no table keeps JSON. `assistant_settings` is one row; the topics it must decline are rows of `assistant_refused_topics` (typed one per line on AI Settings).
- **Tests:**
    - `Assistant/AssistantChatTest`: streaming and saving, lookups and their chips and sources, history sent as text, failures, refusals while off, not set up or over the limit, other people's chats, pruning.
    - `Assistant/AssistantToolsTest`: each lookup scoped per role, project dates and money, input checks, the toolbox, the prompt, source links.
    - `Assistant/AssistantSettingsTest`.
    - `tests/js/assistant-stream.test.mjs`, `tests/js/assistant-history.test.mjs`.

# Saved folders, as Pinterest has boards, with a quote for a folder; Inquire touches; and Slab size may vary

**Deploy: upload the three new pictures to the public bucket** (`question-choices/0ed63a3149377ae29354b06ee1568429.jpg`, `question-choices/55775f7063bc2ffbd975845ff58f420a.jpg` and `projects/611d1529446a27de9a375850ab44dbb4.jpg`, with `scripts/upload-catalog-images.sh`, `--dry-run` first) **before the migrations** (`create_saved_folders_table`, `replace_bookmatch_pictures` and `add_core_wellness_hub_lounge_photo`, which the deploy runs), **and rebuild the front end.**

- **A client can sort what they save into folders**, as Pinterest has boards (Sir Mark's "saved in folders… like a draft"). Saving with the heart works as before, then a **Save to** sheet comes up with the client's folders as picture tiles (the latest piece large, the two before it beside it) and **Create folder**. A tap puts the piece in a folder or takes it out (a check says which); closing the sheet leaves it saved either way. Made from the sheet, a new folder takes the piece in.
- **The Saved page opens with Your folders** (Create folder, then each folder's cover, name and count), above every saved piece. **Edit**, as Airbnb's wishlists have it, puts an ✕ on each folder to delete it, once asked ("Its pieces stay in your saved collection"); **Done** puts the folders back to opening. A folder's page has no Message us, which covered its Request a quote on a phone. **A folder's own page** (`/dashboard/saved/folders/{id}`, its name in the breadcrumbs) lists its pieces, with **Remove from folder** under each (it stays saved; the heart still unsaves it everywhere), **Rename** and **Delete** (its pieces stay saved).
- **Request a quote for a folder:** the folder page's bar opens Inquire with the folder's pieces filled in. Each piece of furniture becomes a product of its own, with its brand, service and table answers picked as its own Inquire button picks them, **and the folder's stones its service offers already picked** (the stone types the service is made from; a stone that fits two pieces is picked in both, to untick where it is not wanted). **Only the stones no piece takes** are picked together in one more product, whose service the client chooses; it keeps those the service offers (the others go, said as when a service changes). A folder of stones alone is just that one product; a piece no saved stone fits opens with none picked, to choose or ask Help me choose. The first goes in at once ("Filled in from your folder …"); after each product, Review offers **Next from {folder}: …** to **Add it** or **Skip**, up to the five products one quote holds. A draft already under way is the client's to finish first: the folder's pieces then wait on Review. Only the client's own folder fills anything.
- **Rules:** folders are the client's own (another's is not found); up to 50, a name up to 50 characters and not repeated among theirs, whatever its capitals. A folder holds only saved pieces: putting one in saves it, unsaving one takes it out of every folder. A folder shows only pieces still shown (one of an archived brand stays, as history, like Saved). Clients and the admin (who may save) have folders; staff do not.
    - `saved_folders`, with `saved_folder_stones` and `saved_folder_furniture`; `SavedFolder`, `SavedFolderService`, `SavedFolderController` (the sheet's routes answer in JSON, ahead of `saved/{stone}`, which would take "folders" for a stone).
- **Inquire, the CEO's comments:** a client's new inquiry brings up a card after a moment, "Need help with your quote? Talk to our agent." with **Talk to an agent** (their messages, where the Regray team answers) and an ✕; closed, it stays closed for the rest of the day (`inquiry-agent-popup`; not for staff, nor on an edit). On **Which brands would you like?**, an unavailable brand has no circle to tick (one a saved draft picked still shows its tick, to take off), and the cards sit in rows of three (two on a phone) with a short last row centred: Faer Ambienti and Res Italia under the three above.
- **"Not sure yet, advise me" is a button** (Sir Mark: "make this section a button… more accessible", after a chat's details list): on each stone's **Edge profile** and **Finish** it is no longer a blank card with a ? in the picture row, but a full-width row under the pictures, its ? icon, its name, what it means ("We will recommend a finish that suits your stone and where it goes.") and a tick once picked; the grey box that repeated it is gone. Still one radio group with the pictures (arrow keys move between them), and the same answer, so drafts and sent inquiries are unchanged (`inquiry-picture-choice`).
- **New Vertical and Horizontal bookmatch pictures** (Wall Cladding, Reception Area; Sir Mark's): a backlit bedroom wall, shown whole from its lit top edge to the floor (the portrait photo's sides drawn out to 4:3), and a backlit hall wall over a console, both 1200 x 900. The choices and each question's copy still on the old pictures move to them (`replace_bookmatch_pictures`); one uploaded on the Choices page stays. The old files leave the repository (the bucket keeps them).
- **About, The Regray Group is a moving carousel** (Sir Mark, after regraystone.com's gallery, with the photos horizontal): the brand cards, landscape photos with their logos, sit in one strip the width of the page that glides sideways in an endless loop (about 10 seconds a brand; the `marquee` utility in `app.css`). It stops while a pointer rests on it or a card has the keyboard's focus; each card still opens its brand, and All brands stays under it. The cards are there twice for the loop, the repeat hidden from screen readers and the tab order; for a reader who asks for less motion the strip stands still, one set, and scrolls by hand.
- **CORE+ Wellness Hub has a second photo** (Sir Mark): its lounge, with the Cipollino Ondulato reception counter behind it, after the reception counter, which stays the cover (1536 x 1024, its metadata stripped). A database in use gets it from `add_core_wellness_hub_lounge_photo`, once, where the showcase is there; a new one from `data/showcases.php`.
- **The Cucine Lube logo is drawn bigger** (Sir Mark) on the Brands page and About's carousel, where every brand shares one logo height and the square Lube badge read far smaller than the wordmarks beside it (`BRAND_LOGO_BOOST`, 1.9 times, in `public-links.ts`).
- **Landing, Discover Regray has a photo** (Sir Mark): under its words and Our story, a wide photo of Regray Stone's own work, a round backlit onyx dining table (`/images/regray-onyx-dining-table.jpg`, 1600 x 1200, its metadata stripped; shipped with the app, nothing to upload), 16:9 from a tablet, 4:3 on a phone.
- **Landing, Sign in first shows a video** (Sir Mark): the three numbered steps are replaced by a three-minute walkthrough of the platform (signing up, verifying the email, logging in, sending a request, booking a showroom visit, chatting with the team). It is `/videos/regray-tutorial.mp4` (H.264, 1280 x 720, no sound, 6 MB, shrunk from the 32 MB recording; plays in every browser) with its title card as the cover (`/videos/regray-tutorial-poster.jpg`). It never plays on its own and loads only the cover until pressed. Shipped with the app, nothing to upload. The heading, the text and both buttons stay.
- **Landing, Made with Regray Stone** (Sir Mark found the page short of Regray Stone's own work): a new section after Our projects, on night, with 45 photos of what Regray Stone has made (feature walls, kitchens, tables, bathrooms, reception counters and a spa, house fronts) in two rows gliding in opposite directions, as regraystone.com's gallery does. Each photo keeps its own shape and is labelled with its kind; a tap opens it large in the site's lightbox. The rows stop while a pointer rests on them or a photo has the keyboard's focus, and stand still (one set, scrolling by hand) for a reader who asks for less motion; the repeat copies for the loop are out of screen readers and the tab order. The photos are scaled to 900 px tall with their metadata stripped and named by what they show, under `public/images/regray-stone/` (shipped with the app: nothing to upload); `regray-stone-gallery.tsx`.
- **Slab size may vary:** under every stone's **Slab size** on Inquire, "Slab size will vary depending on the actual slab or bundle." (after the stone's own size note, where it has one).
- **Tests:** `Database/NewShowcasesTest` (CORE+'s lounge photo after its cover, once, and back; none where the showcase is not there), `Database/BookmatchPicturesTest` (Vertical and Horizontal moved to the new walls and back, on the library and the questions; an uploaded one stays), `tests/js/message-us.test.mjs` (none on a saved folder's page), `Saved/SavedFolderTest` (made from the sheet with its piece, which saves it; the list and which folders hold the piece; out of a folder stays saved, unsaved leaves every folder; names; rename and delete; the folder page; another's not found; an inactive piece refused; staff without `saved.manage`; the Saved page's folders), `Saved/FolderInquiryFillTest` (each piece given the folder's stones its service offers, the rest left over; a stone fitting two pieces in both; a folder of stones alone; a hidden piece left out, its stones left over; nothing for another's, unknown or no folder).

# Inquire: Bookmatch asked with picture cards

**Deploy: upload the three new pictures to the public bucket** (`question-choices/2d5ea04b119eac0cd3fd1b753c4b745d.jpg`, `question-choices/84c8451c4f355987370ae5b30132c11f.jpg`, `question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg`) **before the migration** (`2026_12_08_000004_add_bookmatch_pictures`, which the deploy runs).

- **Bookmatch** (Wall Cladding, Reception Area) is now picture cards, like Table shape: **Vertical** shows a quartzite headboard wall whose two slabs are opened side by side, **Horizontal** a backlit onyx wall, each with its name under its picture. **No bookmatch** is an icon card in the style of Other Customized Furniture's (a thin black line icon on the light grey card): two plain slabs side by side, their veins slanting the same way, nothing mirrored. **Custom layout** gets the pencil-and-ruler card Custom Shape and Custom Design have, and still opens its box to describe the layout.
- The pictures are Regray's own photos, saved at 1200 x 900 (from the 4:3 originals, a tenth of their size) under `storage/app/public/question-choices/` and listed in `docs/sample-pictures.md`. The question turns to cards on its own once one of its choices has a picture (`DetailField::asksWithPictures()`).
- The migration sets each picture only where the choice has none, so one uploaded on the Choices page stays. It sets it on the library choice and on each question's own copy of it (`detail_field_options`, which the Inquire page reads), as the Choices page's save does (`Choice::mirror()`).
- **Tests:** `Database/BookmatchPicturesTest` (the three pictures committed, Bookmatch asked with pictures, Custom layout still custom; on a database in use the migration turns it to cards and back; an uploaded picture stays, in the library and on the question).

# Inquire: Custom Stone Furniture gets a new picture card

**Deploy: run the migration** (`2026_12_08_000003_replace_custom_stone_furniture_picture`, which the deploy does) **after uploading the new file to the public bucket** (`scripts/upload-catalog-images.sh`: `service-types/47b61b0db71fa70cdef099d22f50ece3.jpg`).

- **Custom Stone Furniture** (What do you need?, the service type) now shows Regray's own travertine table on its stacked round pedestal, in the showroom, cropped to the card's photo area with the table top, the pedestal and the bowl in frame, under the same "Custom Stone Furniture" strip as before (the same font and size as the other cards).
- A new file name, so browsers and the bucket fetch it afresh. The migration moves only a type still on the old seeded picture; one uploaded on the Services page stays. The old file stays too.
- **Tests:** `Database/ServicePicturesTest` (the new picture where still seeded, and back; an admin's upload left alone; a database in use ends with the seeders' pictures).

# Our projects on the landing page, and three new projects: Perfect B, Cedo Wellness, CORE+ Wellness Hub

From Sir Mark's comments. **Deploy: run the migration** (`2026_12_08_000002_add_three_showcases`: adds the three to a database already in use, which the deploy does), **upload their photos to the public bucket** (`scripts/upload-catalog-images.sh`: the six new files under `projects/`), **and rebuild the front end.**

- **Our projects** (landing page, after Our brands): the latest six published projects, newest first, each with its photo, name, and where and when it was finished, opening the project's page; then **View all projects** (the News page). Hidden while none is published. One column on a phone, two on a tablet, three from a laptop. A project added or published on the Showcase page shows there on its own.
- **Three new projects**, all completed 2026, with the overviews from Sir Mark's cards; in `data/showcases.php` for a new database, and added by the migration to one in use (each left alone if its slug is already there, archived included):
    - **Perfect B**, a restaurant in Diliman, Quezon City: its sweeping backlit bar wall is Ocean Blue quartzite from Brazil (the catalogue's Ocean Blue (Leather)). Commercial Spaces and Wall Accents; three photos (the backlit bar as its cover, the dining room, the bar's curve).
    - **Cedo Wellness**, a recovery studio in Salcedo Village, Makati City: backlit walls in Pardo Brown onyx from Turkey (Pardo Brown I and II). Commercial Spaces and Wall Accents; two photos (the onyx wall over the plunge pools as its cover, a close view).
    - **CORE+ Wellness Hub**, Rockwell, Makati City: a curved reception counter in Cipollino Ondulato marble from Brazil (Cipollino Ondulato II). Commercial Spaces and Fixtures; one photo.
    - The PNG photos were saved as JPEG (the same picture, a fraction of the size).
- **The showroom's Gallery** shows up to twelve projects (was six), as many as News tells, so a new project no longer pushes an older one out.
- **Tests:** `Home/LandingPageTest` (Our projects: six, newest first, the three new ones first, an unpublished one left out; none while none is published), `Database/NewShowcasesMigrationTest` (added as seeded, in order and only once, their photos committed, only the missing ones added, rolled back unless given a new cover).

# Inbox on phones: the back arrow, name and Active time stay in view while typing

From Sir Mark's comments. Rebuild the front end.

- **The bug:** on a phone, typing a message (or sending one) made the thread's header disappear: no back arrow, no name, no "Active …". The phone's browser scrolled the whole page to bring the message box above the keyboard, which pushed the header up under the top bar, and nothing scrolled it back.
- **The fix:** below `md`, the Inbox is sized to the part of the screen the reader can see (`visualViewport`, which shrinks while the keyboard is open), so the box already sits above the keyboard, and the page is put back at the top whenever it scrolls, the keyboard opens or closes, or a field gains or loses focus (`usePhoneInboxViewport`, `lib/inbox-viewport.ts`). The composer refocuses without scrolling the page (`focus({ preventScroll: true })`). Tablets and desktops are unchanged.
- **Tests:** e2e `message/f-messaging` 34 (phone: the page goes back to the top, and the back arrow and name stay in view after typing and sending), `tests/js/inbox-viewport.test.mjs`.

# The admin reassigns an inquiry's staff, and its group chat follows

**Deploy: run the migration** (`2026_12_08_000001_create_inquiry_handler_reassignments`: the reassignment history, and lets a walk-in's sales owner change), **and rebuild the front end.**

- **Reassign, the admin alone:** on an inquiry's page, the **Assigned Staff** card gives the admin a **Reassign** button beside each person (Sales Representative, Technical Staff, Accounting Staff, Logistics Representative). The dialog lists the active, unarchived staff of that role who are not on the inquiry already; the toast says "Nina New is now INQ-1042's Sales Representative, in place of Olive Old."
    - **Nobody else may**, the owner included, however the request is sent (`InquiryPolicy::reassignStaff()` refuses everyone; the admin passes through `Gate::before`). Staff who do not read the inquiry get a 404. The replacement is checked on the server: the same role, active, not already assigned, and not the same person.
    - **The new one takes over:** they become one of its handlers, so they read and work it as their role does. The old one's handler row goes, so they stop reading it, unless something else still lets them (they opened it, own it as a walk-in, are its coordinator; accounting and logistics still read their team's stage, but not its chat). Its details, statuses, files and history are unchanged.
    - **A walk-in's sales member** is its owner, so replacing them moves the owner too (`inquiries_owner_guard()` now lets a walk-in's owner change, still only to a sales user).
    - **Both are told** (a bell): the new one that they were assigned in the old one's place, the old one who now has it.
- **Its group chat follows**, when it has one: the new one joins as a member who can chat, and the old one leaves it unless they still read the inquiry another way. Its messages and files stay. Their Inbox updates as it happens (`conversation.added`, and a new `conversation.removed`, `GroupMemberRemoved`); a removed member can no longer open or send in it. An inquiry with no group chat gets none.
- **The Activity tab** (staff only) gets **Staff reassigned: Nina New in place of Olive Old (Sales Representative)**, with who did it. The client never sees it.
- **Stored in `inquiry_handler_reassignments`**: the role, who left, who took over, by whom and when; never changed (a trigger), and it keeps its rows when either account is deleted later.
- **Tests:** `Inquiry/InquiryReassignmentTest` (each of the four roles with the chat moving and its history kept, the inquiry taken from a replaced sales or technical member, kept in the chat when they still read it, no chat made, a walk-in's owner, refused for the owner, inspector, its own staff and the client, a 404 for others, every refused replacement, the admin-only choices and the Activity entry, the immutable record), `Inquiry/WalkInOwnershipTest` (the owner changes only to a sales user).

# Faer Ambienti is back, and real installers, tables and a pedestal on the Inquire page's cards

**Deploy, in this order: first upload the eight new pictures to the public bucket** (`AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`; `--dry-run` first lists them), **then run the migrations** (`restore_faer_brand`, `replace_installer_and_table_service_pictures` and `add_pedestal_picture`, which the deploy does). No front-end rebuild.

- **Regray's own installers at work** on the picture cards for **Natural Stone & Installation** (the service type), **Slab Supply and Installation**, **Installation Only** and **Wall Cladding**, in place of the edited photos. **Regray's own tables** on **Center Tables**, **Side Tables** and **Dining Tables**, each under the same name strip as before (the cards print the name in the picture). The installer photos come with their name already printed, resized so the strip matches the other cards. All 960 x 720, under new file names (`service-types/`, `services/`) so the bucket and browsers fetch them afresh; the seven old ones are removed from the repository.
- **Two logos nothing uses are removed from the repository** (`brands/fa06348dbb0ab7454f4180f30881956c.png` and `brands/2b7e3a9f1c5d8a6b4e0f2c7d9a1b5e8f.png`, Reform's, which is archived and no longer seeded). The bucket keeps its copies (the upload never deletes), so the archived Reform row on production still points at a file that exists.
- **Pedestal gets its own picture card** (`services/a65ae5c32bdbc4de79da464b2fe6454a.jpg`): a stone pedestal under the name strip, printed in the cards' font and size (Hanken Grotesk 500, 46px on 960 x 720). Pedestal is no longer seeded, so the migration gives it to a database that still has it, only where it has no picture; rolled back, it takes away only that picture.
- **The seeders name the new pictures** (`data/services.php`). **On a database in use, the migration** moves each one still on its old picture to the new one (`down` moves them back). **A picture uploaded on the Services page stays.**
- **Tests:** `Database/ServicePicturesTest` (a database in use ends on the seeded pictures; the seven move only where still seeded, and back; Pedestal gets its picture only where it has none; an admin's upload stays).
- **Faer Ambienti was archived on production's Brands page on 5 December by mistake** (Reform was the brand to go), so its page was a 404 and it was gone from every brand list. The Brands page cannot bring an archived brand back, so the migration clears its `archived_at`. Archiving changed nothing else, so it returns with its products and details as they were. Reform stays archived. `down` archives Faer again.
- **Tests:** `Database/RestoreFaerBrandTest` (Faer's page and its place in the brand lists come back, Reform stays archived; back on `down`).

# Generic furniture names in the seeder, and "Additional charges may apply" under Delivery

**Deploy: rebuild the front end.** No migration. The furniture names change only where the seeder runs (a fresh or local database); production's furniture keeps its names until changed under Products.

- **Seeded furniture names say what each piece is:** Rounded Rectangle Center Table, Oval Dining Table, Square Center Table, Diamond Base Dining Table, Rectangular Dining Table and Clover Base Dining Table (the two rounded-rectangle dining tables are told apart by their base). Descriptions no longer name the pieces. The slugs and photos stay, so links keep working.
- **Delivery's fee line on the Inquire page** now reads "Delivery fee depends on your location. Additional charges may apply."

# Overview is now Insight, and each role sees only its own figures, as KPI cards

**Deploy: run the migration** (`grant_insight_to_service_coordinator`, which the deploy does) **and rebuild the front end.** No other data changes. Old links and bookmarks (`/overview`, `/dashboard/overview`) redirect, keeping their dates and View as.

- **The staff landing page is called Insight** (`/dashboard/insight`, the sidebar's **Insight** with a chart icon, the tab title "Insight"). Every staff role still lands on it after signing in; the service coordinator still lands on the Backlog. The permission keeps its name (`overview.view`), as do the classes behind the page. It greets its reader: "Welcome back, Ana. Here's your work at a glance." (the admin viewing someone else's reads "Ana's work at a glance").
- **Each section's cards come in two labelled rows:** **Within the dates** (From–To, with ▲/▼ against as many days before) and **Right now** (as of today; the admin's are split into Accounts and Catalogue). A card that counts a list opens it (the Inquiry list at that status, the Backlog's Needs my action, Leads, Inbox…). Each section's headline card is black. The "Now" tag is gone: the row says it.
- **Sales, their own deals only:** Closed (won), Value closed, Lost and Closing rate within the dates; **In negotiation**, **Quoted** (revisions counted in, "· 2 in revision") and **On hold**, each with what it was quoted, and the **Open pipeline** (every open deal and its quoted total) right now. The pipeline bar list goes; Days to close moves to the Speed insight; Quotations sent, Average deal and Visits attended go (the Quotes and Visits insights cover the rest). Needs you now: visits to confirm, visits to mark attended, quotes unanswered for 7+ days, and **back jobs waiting on you** (scope or quote). "Won without a job order" goes: Won already needs the job order.
- **Marketing:** New leads, Inquiries received, Won · passed to sales, Lost, Closing rate and Sold by sales; right now, **Waiting for your decision**, **Bookings to assign** and **Unclaimed support chats**. Time to decide moves to a Speed insight; "Inquiries you opened" goes (Where inquiries come from shows it).
- **Accounting:** Collected, Refunded and **Fully paid** (inquiries paid in full within the dates); right now, To collect, Awaiting payment, Partially paid, For refund and **Back jobs to be paid**, which is also a new to-do.
- **Logistics:** Completed and **Finished on time**; right now, Active jobs, Due within 7 days, Overdue, **On hold or delayed** and **Back jobs with you**, also a new to-do. The inspector sees the same, without the back jobs, which never wait on them.
- **Owner ("The studio"):** Won, Value won, Closing rate and Collected; right now, To collect, **Open pipeline**, **Active jobs** and Overdue jobs. The Trend and Every inquiry by stage now come before the Marketing and Sales tables, then Needs you now; the rest is unchanged.
- **Admin, a new section on top:** Accounts and catalogue. New client sign-ups and Staff added within the dates; right now, accounts that **can sign in**, clients, staff, **active this week**, deactivated or archived, and clients with an **unverified e-mail**; the catalogue's active stones, brands and furniture, services offered on Inquire and published showcases; and a **Staff by role** chart. Then everything the owner sees.
- **Service coordinator, a new Insight** (in the sidebar; it still lands on the Backlog): back jobs logged and completed within the dates; right now, **Needs your action**, Open, Scheduling, In progress and projects they coordinate; to-dos for schedules to approve and back jobs to hand to logistics; and the approved back-job visits this week. The admin can open it with View as.
    - `RolePermissionSeeder` gives the role `overview.view`; the migration gives it to the role on a database in use, and nothing else (rolled back, it takes back only that).
- **Tests:** `Overview/OverviewPageTest` (the sales cards per status, revisions in Quoted, only the rep's own; back jobs waiting on a rep; marketing's and the owner's new cards; accounting's fully paid and awaiting; the admin's account and catalogue counts and staff by role; the coordinator's own back jobs, to-dos and visits, and View as), `Overview/OverviewInsightsTest`, `PermissionMatrixTest` (the coordinator's grant and its migration), `RedirectRoutesTest` (the old addresses keep their query), landing and sign-in tests on the new address, `tests/js/overview.test.mjs` (the card rows), `tests/js/back-target.test.mjs`.

# Inquire page: Other Customized Furniture gets a picture card, and a card without one no longer prints its name over the icon

**Deploy, in this order: first upload the new picture to the public bucket** (`AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`; `--dry-run` first lists it), **then run the migration** (`add_other_customized_furniture_picture`, which the deploy does), **and rebuild the front end.** Run the other way round, the card would point at a picture the bucket doesn't have yet and show none.

- **Other Customized Furniture has its own picture card** like the other services (`storage/app/public/services/0f23a091173762b006969e62417f6ca9.jpg`): a pencil-and-ruler icon (the one the Inquire page uses for a custom choice) on a light grey tile, with the name printed in the white band under it, in the same font and size as the other pictures (Hanken Grotesk 500, 46px on 960 × 720). It replaces the plain picture icon, whose name ran over it on a phone.
    - `data/services.php` names it, for a new database. The migration gives it to a database in use only where the service still has no picture, so one uploaded on the Services page stays; rolled back, it takes away only that picture.
- **A picture card without a picture no longer puts the name over the icon** (a service or type added on its admin page, "Not sure yet" on Edge profile): the name sits under the icon, inside the frame, the size the pictures print theirs, and the icon takes the room left (`inquiry-picture-choice`). Before, the name was pinned to the bottom of the frame and covered the icon on a narrow card.
- **Tests:** `Database/ServicePicturesTest` (every service has its own committed picture now; a database in use ends with the seeders' pictures; the migration fills only an empty picture and takes back only its own), `Inquiry/InquiryControllerTest` (Other Customized Furniture's card is its picture).

# Inbox: "Active 3 min ago", and how many of a group are active

No migration. Rebuild the front end.

- **"Active" instead of "Last seen", as Messenger writes it:** the thread header reads **Active now** (seen within the last two minutes), **Active 10 min ago**, **Active today at 3:45 PM**, **Active yesterday at 9:05 AM**, then the date ("Active Nov 28"). Who it is about is unchanged: the other person of a direct thread, the client or the staff member handling a Regray Team thread.
- **A group says how many of the others are active:** **"5 members · 3 active now"**, or, while none is, when the latest of them was ("5 members · Active 3 min ago"); just "5 members" when none has been seen yet. The reader is not counted.
    - `ConversationResource` sends a group's `membersLastSeenAt`: the other members' `last_seen_at`, newest first, leaving out the reader and anyone not seen yet (null for any other thread). The members are already loaded with the row, so no new query. `groupActivityLabel` (`resources/js/lib/last-seen.ts`) writes it.
- **It keeps up while the thread is open:** an open thread asks for its header again each minute while the tab is in view, and once it comes back into view (`use-conversation-thread`), so "Active now" turns into "Active 3 min ago" without reloading. A tab out of view asks nothing, so it does not keep its reader looking active. A message Reverb missed comes in with it too.
    - **The thread now catches up one request at a time:** a catch-up asked for while one is out waits for it and then asks once more, shared by every call made meanwhile. A burst of announcements costs two requests, not one each, and once a 403 comes back (the thread was claimed by someone else) nothing asks again, where two catch-ups at once used to get two 403s.
- **Tests:** `Message/LastSeenTest` (a group's other members' times, newest first, without the reader's own or the never seen; none on a thread that is not a group), `tests/js/last-seen.test.mjs` (the new wording, "3 active now", "1 active now", the latest when none is, nothing when none was seen).
- **E2E message specs brought up to date with the app** (they had fallen behind earlier changes, not this one):
    - `a-access` 4 makes a group the way New group does now: a client's won inquiry, one sales and one technical member. `E2EMessageSeeder` gives Card Client a won inquiry with no group (INQ-E2E-G1) for it.
    - `d-cards` scrolls the cards thread to the top before counting (it holds more messages than the 30 a thread opens on), and counts one visit card per seeded status and booking type, from the fixture, not a fixed 9. A payment badge is expected from won on (not on quoted, which is before the client approves). Visit cards open `/dashboard/schedule` and `/dashboard/profile/schedule`. View PDF is checked by its link (a new tab) and what it serves (the PDF, inline), as headless Chromium never finishes loading a PDF tab.
    - `f-messaging` 31: a removed message's bubble keeps its time after "This message was removed".
    - `h-automation` and `g-resilience`: the inquiry page and its cancel are under `/dashboard/quote/…`. `g-resilience` 38 waits only for the jobs due now: message notifications wait their delay, so earlier scenarios leave some queued.
    - `j-attachments` 43 to 46: picked or dropped files are sent at once, photos several at a time and a PDF or Word file alone; a document dropped with other files is refused and nothing is sent.

# Service coordinators and the Backlog: a closed inquiry's after-sales concerns

**Deploy: run the migrations** (`create_service_coordinator_role`, `add_coordinator_to_inquiries`, `create_back_jobs_tables`, which the deploy does), **create the service coordinator accounts on production straight after** (the Accounts page, role Service Coordinator), **and rebuild the front end.** Until a coordinator account exists, logistics cannot close an inquiry: the close dialog says "There are no service coordinator accounts yet. Ask an admin to create one."

- **A new role, Service Coordinator**, to give from the Accounts page. It looks after a client once their project is closed. It reads the Inquiry list (every closed inquiry, nothing open), the Backlog, Schedule, Inbox and Profile, and lands on the Backlog.
    - The migration makes the role and gives the other roles only their new permissions (`inquiries.coordinator` and the `backlog.*` set, per `RolePermissionSeeder::MATRIX`). It never resets a role's permissions, so anything changed by hand on production stays.
- **Closing an inquiry names its service coordinator.** When logistics moves an inquiry to Completed, the Update Status dialog asks for the coordinator, from the active coordinator accounts; the close is refused without one.
- **An inquiry closed before this** has no coordinator: logistics gives it one from the Inquiry list's **Service coordinator** row action. Once it has one, only the **owner or the admin** can change it (same action).
- **The coordinator joins the inquiry's group chat** as a member who can chat. They are not added to its Assigned staff. A changed coordinator leaves the chat and the new one takes their place. A group chat made after the inquiry closed takes its coordinator too. Other coordinators read the closed inquiry but not its chat.
- **The inquiry's page shows a Service Coordinator card**, to staff and to the client, who reads it as "Your after-sales contact" (the name only). Staff also see each assignment and change in the Activity Log, with who made it.
- **The Backlog** (new page, after Schedule; `backlog.view`): the back jobs, a closed inquiry's after-sales concerns. Columns: the back job (reference and title), its inquiry and client, its status, when it was logged, and the actions. A search and a **Status** filter, as on the Inquiry list: All statuses (the default), **Needs my action** with its count (for the coordinator, sales, accounting and logistics: what waits on them), Open, Scheduling, In progress, Completed, and Cancelled or declined. Open back jobs show how long their status has stood. Each back job has its own page (`/dashboard/backlog/BJ-0001`). A back job is read when its inquiry is: coordinators, logistics, the owner and the inspector read every one, sales the back jobs of the inquiries they handle, and **accounting only the out-of-scope ones** (the only ones with money to collect; an in-scope or undecided one is a 404 for them, and is left out of the inquiry's Back jobs and Activity tabs). Back jobs are staff only: the client never sees one.
- **The in-scope route:**
    1. **Log** (the inquiry's coordinator): a title and what the client reported. Only on a closed inquiry that has a coordinator. Editable until the scope is decided.
    2. **Decide scope** (the inquiry's sales handler, once and final): in scope (covered) or out of scope (to be quoted).
    3. **Give to logistics** (the coordinator): every logistics member is told.
    4. **Propose a visit** (any logistics member): a start in the future, an optional end and note. Whoever proposes the first takes the back job. One proposal waits at a time; a proposal after an approved visit is a reschedule, and the approved visit stands until the new one is approved.
    5. **Approve or reject** (the coordinator): a rejection needs a reason, and logistics proposes again. Approved visits show read-only on the **Schedule** page, with "Open back job".
    6. **Logistics status** (any logistics member, once a visit is approved): in progress, on hold and delayed move freely; completed is final.
    - **Cancel** (the coordinator, with a reason): until logistics works it and while no money is in.
    - **The owner stands in** for the coordinator and the sales handler on every step (and the admin, as everywhere).
- **The out-of-scope route:** after **Decide scope** says out of scope, the back job is quoted to the client first, from the row's **Quotation status** and **Payment status** (the Inquiry list's own Update Status dialog, PDFs only):
    1. **Quoted** (the inquiry's sales handler): the quotation PDF and its total. **Revision** as often as needed, each with a new quotation.
    2. **Won** (the client approved: accounting is told) or **Rejected** (the client declined: the back job ends as **Declined**).
    3. **Awaiting payment** (accounting): the billing statement and the contract total.
    4. **Partially paid** or **Fully paid** (accounting): the receipts, the invoice and the amount received. A partial payment stays under the contract total; the full payment brings the payments exactly to it. Back-job payments are kept apart from the inquiry's (`back_job_payments`), so the Sales and Overview figures never count them.
    5. Once paid (partly or in full) the coordinator gives it to logistics, and it goes on as in scope. It can no longer be cancelled once money is in.
    - The back job's page, and the inquiry's **Documents & payments** tab (after the inquiry's own), show each out-of-scope back job's quoted and contract totals, what is paid, each payment and each document.
- **The inquiry's page** has a **Back jobs** tab (staff who read the Backlog: each back job, its status, scope, visit and people, the steps you may take, and Log back job for its coordinator), and the **Activity** tab adds, after the inquiry's log, a divider and each back job's own log.
- **Notifications:** logged (to the sales handler), scope decided (coordinator), given to logistics (the logistics team), visit proposed (coordinator), visit approved or rejected (who proposed it), on hold, delayed or completed (coordinator), cancelled (sales, or logistics once handed off). Quoted, approved or declined (coordinator; approved also tells accounting), billed and paid (coordinator). Never the one who made the change. Opening one goes straight to the back job.
- **Changing an inquiry's coordinator moves its open back jobs** to the new one (each logs it); finished ones keep who had them.
- **The database guards:** a back job only on a closed inquiry, owned by a service coordinator, taken by logistics; the scope, sales, payment and process columns only in the combinations the route allows; one proposed and one approved visit at a time; a rejection's reason; the log never changed (`create_back_jobs_tables`).
- A coordinator account that holds an inquiry, now or before, cannot be deleted (Accounts says why, as for any staff member with inquiries).
- A coordinator or logistics account named on a back job cannot be deleted either.
- **Demo Backlog** (local and staging; never on production): `BackJobSeeder`, from `database/seeders/data/back_jobs.php`, runs with `migrate:fresh --seed`, or alone on a seeded database with `php artisan db:seed --class=BackJobSeeder` (it adds only what is missing). It gives the three closed demo inquiries a coordinator (`service_coordinator@example.com` holds INQ-1041 and INQ-1042; a new demo coordinator, Carmela Reyes `carmela.reyes@example.com`, holds INQ-1049), who joins their group chats. It then takes 18 back jobs through the real steps, by the person whose step each is, to every status: awaiting scope, for logistics, with logistics, visit proposed, visit rejected, scheduled (tomorrow, on the Schedule page), in progress, on hold, completed, cancelled, for quotation, quoted, revised quote, awaiting payment, partly paid and declined. Visits are dated from the day it runs. **Each demo role account has its own back jobs and some under Needs my action:** `service_coordinator@` (3: two to give to logistics, a visit to approve), `sales@` (2: to quote, and quoted), `accounting@` (1: to collect) and `logistics@` (5: to schedule and work; it proposes and works some visits itself). Sales reads only the back jobs of the inquiries it handles, so the seeder makes `sales@example.com` INQ-1042's sales member (it had none), assigned by the owner: it reads INQ-1042's six, Maria Alvarez INQ-1049's six and Sofia Bianchi INQ-1041's six.
- **Test account:** `service_coordinator@example.com` / `password` on local and staging (`DemoAccountsSeeder`; never on production). `inquiries:seed-test --stages` takes an optional `--coordinator=email`, or uses the first active coordinator, for the inquiries it closes, and logs a back job on each completed one (awaiting scope). `inquiries:clear-test` removes their back jobs and files too.
- **Tests:** `Inquiry/InquiryCoordinatorTest` (new: required on close, active coordinators only, refused when none exist, the group chat join, the Service coordinator row action, owner and admin change it and the chat follows, the activity entries, what the client sees, the database guards, account deletion), `PermissionMatrixTest` (the role, and the migration on a database already in use), `Inquiry/InquiryVisibilityTest` (coordinators read every closed inquiry and nothing open), `WorkspacePagesTest`, `RateLimitsTest`, `Account/AccountListTest`, `Inquiry/InquiryDashboardTest` (closing names a coordinator), and `tests/js/status-rules.test.mjs`. Back jobs: `Database/BackJobSeedTest` (new: the demo coordinators in their chats, a back job at each status, an upcoming visit, run twice adds nothing, refused in production), `Database/InquirySeedConsistencyTest` (a closed inquiry's coordinator in its chat), `BackJob/BackJobModelTest` (new: PHP and SQL statuses agree, what each state allows, the Backlog tabs, the database guards, the immutable log, the coordinator handover, visibility) and `BackJob/BackJobOutOfScopeTest` (new: quote, revise, win, bill, partial and full payment, then logistics; declined; the files and amounts each move needs), `BackJob/BackJobFlowTest` (new: the in-scope route step by step, who may take each step, edit and cancel, the owner standing in, the Backlog's Status filter and page, the Schedule page's visits, the notification link), `Settings/AccountDeletionTest`, `tests/js/back-job-statuses.test.mjs` and `tests/js/schedule.test.mjs` (back-job visits on the calendar).

# Sharper stone photos

**Deploy, in this order: first upload the new photos to the public bucket** (`AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`; `--dry-run` first lists the 75), **then run the migration** (`replace_stone_photos_with_hd_ones`, which the deploy does). Run the other way round, a stone would point at a photo the bucket doesn't have yet and show none. No front-end rebuild.

- **Every stone photo on Regray Stone is replaced by an HD one**, from Regray's enhanced set: 1200 px wide (was about 470, which looked soft on a phone or a sharp laptop screen), JPG at about 120–860 KB, roughly what the old PNGs weighed. Same stones, same framing.
- **New file names** (`storage/app/public/stones/*.jpg`), so the bucket, which never overwrites a file, and browsers, which keep a photo a year, fetch them afresh. The 75 old PNGs are removed from the repository; the bucket keeps them.
- **The seeders name the new photos** (`data/stones.php`, `BrazilStonesSeeder`), so a fresh seed gets them. **On a database in use, the migration** moves each stone, stone type and gallery photo still on a seeded photo to its HD one (`down` moves them back). **A photo uploaded on the Products page stays.** It covers production's Cobblestone stones too (Flamed + Brushed - Black, Flamed - Gray, Warm Beige Granite).
- **Not replaced:** Golden Black Marquina keeps its photo; the set had none for it. Taj Mahal (Polished) and (leather) still share one photo.
- **Tests:** `Database/StonePhotosHdTest` (every seeded stone and type has a committed HD photo but Golden Black Marquina; a database in use moves onto them, gallery photos too, and back; an uploaded photo stays).

# Page titles, descriptions and link previews in the HTML

**Deploy: rebuild the front end.** No migration.

- **Every page now sends its title, a description and link-preview tags in the HTML itself**, before any JavaScript runs. Search engines get a description to show under the title, and a regray.com.ph link shared on Facebook, Viber or Messenger previews with a title, a description and a photo (those apps never run the page, so before this they showed a bare "Regray").
    - **Its own title, description and photo:** the home page, Our brands, Showroom, About, News, Contact, each brand page and company profile (tagline and story, brand photo), each stone (name, type, origin and the type's description, stone photo), each furniture piece and each finished showcase.
    - **Every other page** sends the site name, a general description of Regray and the home page's wall-cladding photo.
    - Also sent: the page's canonical address and `og:url`, `og:site_name`, `og:type` (`product` for a stone or piece) and a large-image Twitter/X card. A description is cut to 160 characters.
- `App\Support\PageMeta` holds a page's title, description and image; a controller passes one with `->withViewData('meta', ...)` and `app.blade.php` writes the tags. The title matches the one the page sets once it loads ("Showroom - Regray"). The showcase page now sets its own title too.
- **Not in this change:** the page body itself is still drawn by JavaScript (a plain page reader still sees no text). Server-side rendering would fix that, but it needs a Node process on the server; left for later.
- **Tests:** `Home/PageMetaTest` (each company page, a stone, a brand and its company profile, a furniture piece, a showcase, the defaults on a page with none, the 160-character cut, quotes in a name escaped).

# Beta feedback (4 Dec): password hints, stone names, footer socials, sign in first

**Deploy: run the migration** (`fix_misspelled_stone_names`, which the deploy does), **and rebuild the front end.**

- **Password hints on Sign up and Set your password.** "Use 12+ characters, mixed case, a number and a symbol." is grey until something is typed, red while the password misses a rule and green once it meets them all. Once it does, the same line reads "Passwords don't match" in red while the confirmation differs: one line, never two. The rules and the hint logic live in `resources/js/lib/password-rules.ts` (`auth-schema.ts` re-exports `passwordStrength`); the hints are `PasswordHints` in `auth-ui.tsx`.
- **Two marbles renamed:** "Carara White" is **Carrara White** and "Cippolino Ondualto II" is **Cipollino Ondulato II**, in the seed (`data/stones.php`, `data/stone_specs.php`) and on live by the migration, which corrects the name and the slug (`carrara-white`, `cipollino-ondulato-ii`). Old links to the misspelt slugs no longer open.
- **The footer has Regray's social accounts:** Instagram, Facebook, Pinterest, YouTube, TikTok and LinkedIn (the Contact page's list), as round icons beside the copyright; under it on a phone.
- **The landing page says to sign in first, on the first screen.** Under the opening headline: "To send us a request, book a visit or chat with our team, create your free account first.", with Create a free account and Log in, so a client sees it without scrolling (computer and phone). Right under the opening, a new "Before you start" section spells it out in three steps (create your account, log in, talk to our team; looking around needs no account), and the opening's arrow leads to it.
- **Tests:** `Database/FixMisspelledStoneNamesTest` (both renamed and back on `down`; left alone when the corrected slug is taken) and `tests/js/password-rules.test.mjs`.

# Best Seller removed, and the stone catalogue seed re-sorted

**Deploy: rebuild the front end.** No migration. **Production's catalogue is not changed:** the stone types and stones there stay as the admins left them (the seeders never run on production).

- **No more Best Seller.** The star beside a type in the Home type filter, the Best Seller mark on a stone's page and the Best Seller tab on the Inquire page (stones step) are gone, with the ranking behind them (`BestSellerService`, `is_best_seller`, `StoneRepository::bestSellerTypeIds`). The Inquire page's stone tabs are All and Saved; an old `stone_tab=bestSellers` link shows All.
- **The seeded stone types, in this order:** Patagonia Quartzite, Quartzite, Marble, Onyx, Travertine, Granite, Monumental (`data/stones.php`; the order of the list is each type's `sort_order`, and the stones are listed type by type in that order).
    - **Crazy Cut and Cobblestone are no longer types.** Their stones move to **Monumental**: the eight crazy-cut stones (still sold as pieces with no set size, 2, 3 and 4 cm, "Diameter 15–40 cm") and Warm Beige Granite (still its two cut sizes). Cobblestone's "Flamed + Brushed - Black" and "Flamed - Gray" were the same stones as Monumental's and are dropped, so Monumental's keep their plain names and slugs (no more "(Monumental)" / `-monumental`). 73 stones, was 75.
    - **Granite is the smooth-surface granite** (Cosmic Black, Golden Fusion): polished or honed. **Monumental** holds the rough-faced granite, the limestones and the crazy-cut pieces beside its polished slabs; its description, origin, finishes (adds Honed, Flamed, Flamed + Brushed, Natural Split), uses and care say so.
    - Fresh local or staging data: `php artisan migrate:fresh --seed` (never on production).
- `resources/js/data/stones.ts`, an old static copy of the catalogue nothing imported, is deleted.
- **Tests:** `Database/StoneCatalogSeedTest` (new: the seven types in order, Granite's two stones, Monumental's stones, no Crazy Cut or Cobblestone), `Inquiry/InquireStonesTest` (an old Best Seller link shows All), `Home/StoneIndexTest` (no best-seller mark on the type filter; counts and first stone for the new seed), `StoneProfileTest`, `Stone/StoneVariantsTest`, `Database/ServiceCatalogSeedTest`, `Home/BrandCatalogueTest`, `Quote/QuoteEditTest` (its unoffered stone is sent with a thickness that stone comes in), and the e2e specs `c-step-rules` (17d now uses Travertine) and `o-stone-options` (65, 66). `Services/BestSellerServiceTest` is deleted.

# Reform is no longer one of our brands

**Deploy: run the migration** (`archive_reform_brand`, which the deploy does), **and rebuild the front end.**

- **Reform is archived**, as Archive on the Brands page does: it is gone from the home page, Our brands, the menus and footer, the sign-in panel, the Brands page and the Inquire page's brand choices. It had no stones or furniture. An inquiry that already chose it still shows it. Archived, not deleted, so it can be brought back if ever needed (the migration's `down`).
- **A fresh install no longer seeds it** (`database/seeders/data/brands.php`), and the Reform-only logo sizes are gone from `auth-brand-panel.tsx`, `home-catalogue.tsx` and `public-links.ts`. Its images stay in storage, since the archived brand still points at them.
- **The brand rows stay centred with five brands.** The landing page's Our Brands logos, the Our brands page's cards and the About page's brand tiles wrap and centre instead of filling a fixed grid: on a computer the five logos are one centred row, and the cards and tiles go three then two in the middle; on a phone the logos go two, two, then one in the middle.
- **Tests:** `Database/ArchiveReformBrandTest` (archived and gone from the home page; back on `down`; an inquiry that chose it still reads it). The tests that used Reform as their sample brand use Faer or Res Italia, and `Database/ReformBrandCopyTest` makes its own Reform.

# Inspector accounts, and the owner and inspector in every new group chat

**Deploy: run the migration** (`create_inspector_role`, which the deploy does), **and rebuild the front end.**

- **A new role, Inspector**, to give from the Accounts page (Add or Edit account). It monitors the work as the owner does, without the commercial side:
    - **Pages:** Overview, Inquiry, Schedule, Inbox and Profile. **No Sales page.** Inquiry and Schedule are view only (no add, edit, status or booking), as for the owner.
    - **Sees every inquiry, visit and group chat**, pending inquiries included, and gets the owner's bells (new inquiries, schedule changes; not every chat message).
    - **Overview:** the Jobs overview logistics has (active jobs, due soon, overdue, completed, the steps, on time), counted over every job: no money figures. The admin's View as lists inspectors too.
    - The migration creates the role with its permissions on live (`RolePermissionSeeder::MATRIX`), so it can be given once deployed.
- **Every new group chat takes every active owner and inspector as a member, who can chat there.** For an inquiry or a walk-in. They are not assigned to the inquiry (they are not on its Assigned staff), and they get no bell for each message, being in every group: unread chats still show in their Inbox. A turned-off or archived account is not added. Group chats made before this are unchanged: owners and inspectors read them from the Inbox but cannot send there.
- **Test account:** `inspector@example.com` / `password` on local and staging (`DemoAccountsSeeder` makes one per role, so a fresh seed has it; never on production).
- **Before, the owner could not send in any chat.** Now the owner and the inspector send in the groups they are members of.
- **Tests:** `PermissionMatrixTest` (the inspector's permissions; the migration makes the role without seeding), `Message/GroupConversationTest` (owners and inspectors join each new group and chat there, inactive and archived ones do not, none assigned; read only in an older group), `Message/GroupVisibilityTest` and `Account/AccountListTest` (updated for the owner chatting where a member, and the new role), `Overview/OverviewPageTest` (the inspector's Jobs overview counts every job, no money). `WorkspacePagesTest` covers the inspector's pages, Sales refused.

# Beta feedback: header buttons, Inbox photos and files, how long a status has stood

**Deploy: rebuild the front end.** No migration.

- **No plus icon on the page header buttons:** Add account, Add brand, Add product, Add service, Add showcase, the catalog lists' Add buttons, Add inquiry and Book an appointment show the words alone (on the empty-list screens too). The form buttons inside the drawers (Add fact, Add a size and thickness) keep theirs.
- **Inbox: the camera button shows on phones and tablets only.** On a computer it opened the ordinary file picker, which takes one file, so testers picking several photos there got one. On a computer, photos go through the photo button, which takes up to 5 at a time.
- **Inbox: a PDF or Word file goes one at a time, on its own.** Photos still go up to 5 together; a document is not sent with other files ("Send a PDF or Word file on its own, one at a time."). The file button picks one file. Checked in the composer (`addAttachments`, also for dropped files) and on the server (`SendMessageRequest::DOCUMENT_ALONE`, `messaging.attachments.document_extensions`).
- **Inquiry details, Activity Log: how long the status has stood.** Beside the Activity Log title, on the right: a clock and "10 min", "3h 12min", "1d 5h" or "7d" ("No change for …" on hover), counted again every minute: grey under a day, amber from a day, red from a week. Staff only (a client never sees it), and only while the inquiry is open (not closed or cancelled). `lib/status-age.ts`.
- **Tests:** `Message/MessageAttachmentsTest` (two PDFs, or a Word file with a photo, are refused; the multi-file cases now use photos), `tests/js/message-attachments.test.mjs` (several photos, a document alone, a document never with other files), `tests/js/status-age.test.mjs` (the wording and the colours).

# Reset a staff account's password, and staged test inquiries

**Deploy: rebuild the front end.** No migration.

- **Accounts → Edit shows the account's password and offers Reset password.** While they are still on the temporary password, the field shows it (`Regray100$`, from `config/accounts.php`); once they have set their own, it shows `********`. **Reset password** asks first, then puts the password back to the temporary one: they must set their own on their next sign-in (`must_change_password`), every session they have open ends (their database sessions and remember token), and an audit row is written (`password_reset`). The open drawer shows the temporary password at once.
    - `POST dashboard/accounts/{user}/reset-password` (`accounts.reset-password`), behind `accounts.update` and the `account-save` throttle; staff accounts only, as for Edit (an admin's or a client's is a 404). No one resets their own here (`AccountService::resetPassword`).
    - Each row now sends `mustChangePassword`, and `resetPassword` among its `actions`.
- **`php artisan inquiries:seed-test --stages`** takes the test inquiries through every stage (pending, lost, negotiation, site visited, on hold, quoted, revision, rejected, awaiting, partial, measure, production, dispatched, completed, for refund), each move made by the person whose move it is, named with `--marketing= --sales= --technical= --accounting= --logistics=`. Marketing (who must hold the client's lead, or claims an unclaimed thread) marks it won or lost and makes the group chat with the sales and technical members; sales quotes and wins it, then adds accounting and logistics; accounting records the payments, logistics moves the order. Being in the group assigns them, so each sees their own inquiries. Moves that need a file get a small generated PDF. Without `--stages` it is unchanged (pending only). `inquiries:clear-test` removes them, group chats included.
- **Tests:** `Account/AccountResetPasswordTest` (reset to the temporary password, signed out, audited, shown as temporary again; never your own; never an admin's or a client's; refused without `accounts.update`), `Account/AccountListTest` (the new row fields).

# Verify your email from any device

**Deploy: rebuild the front end.** No migration.

- **The link in the "Verify your email" email now works on any device.** Signed up on a laptop and opened the link on a phone? It verifies the account and signs them in on the phone, straight to the dashboard. Before, the link needed that device signed in already, so on the phone it only showed Sign in and verified nothing.
- **The laptop moves on by itself.** Its "Verify your email" page checks every few seconds (and at once on coming back to the tab), and goes on to the dashboard once the email is verified. The page now says the link can be opened "here or on your phone".
- **Still safe:** the link is signed, expires after 60 minutes and only works for the email it was sent to. It signs someone in **only the first time**, while the account is still unverified; opened again afterwards, it just goes to Sign in ("Your email is already verified"). A deactivated or archived account is verified but not signed in, and one with two-factor on is asked its code first, as on the Sign In form. Anyone else signed in on that device is signed out first.
- **How:** `VerifyEmailLinkController` on `/email/verify/{id}/{hash}` (`verification.verify`, `signed` and `throttle:6,1`), in place of Fortify's route of the same path and name, which needs the visitor signed in. `usePoll` on `auth/verify-email`.
- **Tests:** `Auth/VerifyEmailLinkTest` (another device signed out, the same device, someone else signed in, already verified, deactivated, two-factor, and an expired, tampered or other-email link).

# Test inquiries on a live account, and ws patched

**Deploy: nothing to run.** The commands are there once the images are rebuilt.

- **`php artisan inquiries:seed-test --client=email`** creates 25 pending test inquiries (`--count=`) on a client account, as if the client had sent each from the Inquire page: the client's own validation, then `CreateInquiryAction`. So each waits for marketing, with its visit, its "New inquiry" card in the client's Regray Team thread and the staff bells a new inquiry rings. The services rotate through every offered one.
    - Every name starts with `[TEST] `, which is how they are found again.
    - The client needs a saved address. They get no emails unless `--with-emails`.
- **`php artisan inquiries:clear-test --client=email`** deletes them and everything added to them while testing: cards, group chats, visits, bells, audit rows and files (rows and files on the disk). It asks first; `--force` skips the question. The client's lead and thread stay.
- **`ws` 8.21.3 → 8.23.1** in `package-lock.json` (via `@laravel/multiplex` → `ink`), for GHSA-37g9-w4hg-h9qr, which failed `npm audit --omit=dev --audit-level=high` in CI.

# Back from a saved stone or piece returns to Saved, and no Message us on Saved

**Deploy: rebuild the front end.**

- **On phones and tablets, Back on a stone's or a piece's page opened from Saved returns to Saved** instead of going up to the brand. Saved's cards carry the page as `?back=` (`withBack`, as in the entry below). Computers are unchanged: they have the breadcrumbs.
- **The floating Message us button is gone from Saved.** Its Ready to source bar already holds Request a quote, so `saved` joins `HIDDEN` in `lib/message-us.ts`, and the raised placement it alone used is removed.
- **Tests:** `tests/js/message-us.test.mjs` (Saved has no Message us).

# Back returns to the page you came from

**Deploy: rebuild the front end.**

- **On phones and tablets, Back on a page opened from another section returns to that page** instead of going up the page's trail. Computers are unchanged: they have the breadcrumbs.
    - **Inquire**, opened by Ask a quote on a brand, a stone, a piece or a brand's company profile, by Saved's Ready to source, by Contact's Request a quotation, or by a lead's Inquiry on Leads (staff). Before, Back went to Quote, or to the Inquiry list for staff.
    - **Book a visit**, opened from a stone, a piece, a brand's company profile, Showroom or Contact. Before, Back went to Schedule. The page's own "Back to schedule" links are unchanged.
    - **An inquiry's page**, opened from its card in an Inbox chat or from a notification, returns to the chat or to the page you were on. Its own "Back to inquiries" button then shows only on a computer.
- **How:** the link carries the page it was on as `?back=` (`withBack` in `lib/back-target.ts`). The workspace's Back uses it when it is a path on this site and not the page itself (`backFromUrl`, `safeBack`), so a pasted link can never lead elsewhere. With no `back`, or after a visit that drops it, Back goes up the trail as before. It survives a refresh. Inbox keeps its own back arrow.
- **Tests:** `tests/js/back-target.test.mjs` (the link keeps its own query, a notification's absolute URL becomes a path, another site's is left alone, and `//host`, `/\host`, `https:` and `javascript:` values and a `back` naming the page itself are refused).

# Seaters with their table size, Leathered only, no Residential or commercial for furniture, and four new service pictures

From Sir Mark's comments of 1 December. **Deploy: upload the four new pictures to the public bucket first** (`aws s3 sync` without `--delete`, or `scripts/upload-catalog-images.sh`), **then run `php artisan migrate`** (four migrations below). Rebuild the front end.

- **Number of seaters says each table's size**, width x length, in place of about how many square metres: **6 – 0.9m x 1.8m**, **8 – 1.0m x 2.2m**, **12 – 1.2m x 2.8m** (Sir Mark's example), and Custom number for any other. The 6 and 8 sizes match the square metres they showed before. Dining Tables now reads **"Dining tables for 6 to 24 seaters"** (was 2 to 12). Seed data (`data/detail_fields.php`, `data/services.php`) and migration `2026_12_01_000001_seaters_give_table_sizes`, which changes only a note or line still as seeded.
- **Leathered only.** Leather and Leathered were the same finish, so **Leather is archived** (seed data no longer has it; migration `2026_12_01_000002_archive_leather_finish`). Inquire no longer offers it; an inquiry that chose it still reads it. The demo inquiries use Leathered.
- **Furniture is not asked "Residential or commercial?"** (Sir Mark: not needed for now). A service setting, `services.asks_property_type` (migration `2026_12_01_000003_add_asks_property_type_to_services`), on for every service and off for Center, Side and Dining Tables and Other Customized Furniture. Its switch, **Asks residential or commercial**, is on the admin's service form, so it can be turned back on. For a service that does not ask it, the page skips the question, Next goes on without it, Review shows no Project type, and the server neither requires nor keeps one (`StoreInquiryRequest`). Choosing a furniture service clears an answer given under another service.
- **New picture cards** for **Natural Stone & Installation** (the service type), **Slab Supply and Installation**, **Installation Only** and **Wall Cladding**, from the team's images, cut to 960 x 720 like the others (about 85 to 160 KB each). They have new file names, so the bucket and browsers fetch them afresh, and the old four files are gone from the repo. Seed data (`data/services.php`) and migration `2026_12_01_000004_replace_four_service_pictures`, which moves only one still on its seeded picture: an admin's upload stays.
- **Tests:** `Database/ServicePicturesTest` (the four replaced only where still seeded, and back), `Inquiry/PropertyTypeTest` (furniture not asked, none kept even if sent; asked again once switched back on), `Database/ServiceCatalogSeedTest` and `Inquiry/InquiryFormRulesTest` (the seater sizes), `tests/js/inquiry-flow.test.mjs` (`serviceAsksPropertyType`). The e2e helper no longer picks Residential for furniture.

# A brand's page: Ask a quote across the foot of the screen

**Deploy: rebuild the front end.**

- **Signed in, a brand's page has an Ask a quote bar the width of the page at the foot of the screen**, like the one on a stone's and a piece's page on phones. It shows at every screen size and leads to Inquire. It stays clear of the sidebar and sits at the bottom of the screen all the way down the page.
- **It takes the place of the floating Message us** on that page (`brand-profile` is in `HIDDEN` in `lib/message-us.ts`). Inbox is still in the sidebar.
- **The section bar's Request a quote is gone.** A guest sees neither: their floating Start your project stays.
- **Tests:** `tests/js/message-us.test.mjs`.

# The Beta tag turns into a circle where it would overlap

**Deploy: rebuild the front end.**

- **The red Beta pill shows only where it fits beside the wordmark.** Where it would run into something, it becomes a small red circle on the logo's top right corner, as on the collapsed sidebar's mark. The top bar on phones shows the pill from 480px wide and the circle below that. The sidebar and the phone menu always show the circle: their wordmark leaves no room for the pill, which used to be cut off there.
- **The wordmark no longer runs into the account, bell and menu buttons on phones.** Under 375px wide the top bar shows REGRAY only (was under 339px). Up to 422px it shows the whole name at the smaller size (was up to 400px). Checked at every width from 320 to 1023px.
- **The expanded sidebar's wordmark is a size smaller** (`text-xs`): at `text-sm` it was wider than the 16rem rail and ended at "Design Gro".
- `Logo`'s `beta` prop now also takes `'pill'`, `'circle'` or `'responsive'` (`true` is the pill). `layouts/workspace-layout.tsx` uses circle in the sidebar and phone menu and responsive in the top bar.

# Inquire: What do you need? asked with picture cards

**Deploy: run `php artisan migrate`** (`2026_11_30_000005_add_pictures_to_service_types_and_services`: adds `thumbnail_path` to `service_types` and `services` and gives each seeded one its picture, by slug, where it has none). **Commit the pictures, then upload them with `scripts/upload-catalog-images.sh`** (new folders `service-types/`, `services/` and `property-types/`; the script uploads only files git tracks). Rebuild the front end.

- **Step 2's four questions are rows of picture cards**, not dropdowns: **Service type**, **Which service?** / **Which furniture?**, **Which application?** and **Residential or commercial?**, one under the other, each waiting for the one before. Each picture has its name printed in, so the card shows the whole picture (4:3) and leaves the name to screen readers. What the service includes is said under its cards. Other Customized Furniture has no picture: an icon, with its name.
- **The pictures:** 2 service types, 3 services, 7 applications and 3 furniture pieces, 960 x 720: the photo above a white band with the name redrawn, in Hanken Grotesk SemiBold (the site's font) at the service type pictures' size, so every card's name is the same size and in the same place (as the edge profiles' and finishes'), committed under `storage/app/public/service-types/` and `services/`; new databases get them from `ServiceTypeSeeder` and `ServiceSeeder` (`image` in data/services.php), and one an admin uploaded is never replaced. Residential and Commercial are fixed, under `storage/app/public/property-types/` (`PropertyType::thumbnailPath()`), and the Inquire and edit pages are sent them with their URLs (`propertyTypes` in `InquiryCatalogResource`), so they come from the bucket like the rest.
- **Admin:** the **Service types** page and the service form (**All services**, under Description) take a **Picture** (optional, PNG, JPG or WebP); a replaced one is deleted once nothing uses it. It is in the audit snapshot. `CatalogImages` now also checks edge profiles, finishes, service types and services before deleting a file.
- **Removed:** `components/service-option-select.tsx`, no longer used.
- **Tests:** `Database/ServicePicturesTest` (each has its own committed picture but Other Customized Furniture, the migration gives a database in use the same, an admin's stays, the property type pictures are committed and in an uploaded folder), `Service/ServiceAdminTest` (service and service type upload, kept, replaced and the old file deleted, refused when not an image), `Inquiry/InquiryControllerTest`. The e2e `pickService` picks cards (an application under Slab Supply and Installation), `chooseCard` picks a card by its exact name; `c-step-rules` 11 rewritten for the cards, `f-draft`, `l-edit`, `p-brands-addresses` and the keyboard test in `i-layout-a11y` updated.

# Inquire: edge profile and finish asked with picture cards

**Deploy: run `php artisan migrate`** (`2026_11_30_000004_add_pictures_to_edge_profiles_and_finishes`: adds `thumbnail_path` to `edge_profiles` and `finishes` and gives each seeded one its picture, by name, where it has none). **Upload the pictures with `scripts/upload-catalog-images.sh`** (new folders `edge-profiles/` and `finishes/`). Rebuild the front end.

- **Each stone row asks Edge profile and Finish with picture cards**, as Table shape is asked, not dropdowns: a row of square cards across the stone row, each showing its whole picture, which has the name printed in (the name is left to screen readers, not repeated under it). "Not sure yet, advise me" has no picture: an icon, with its name where the pictures print theirs. Table shape and base design cards are unchanged. A question is asked with cards once any of its active choices has a picture; with none, it is a dropdown as before.
- **The pictures:** the 7 edge profiles and 10 finishes, whole (800 x 800), the printed name redrawn at the service type pictures' size, committed under `storage/app/public/edge-profiles/` and `finishes/`. New databases get them from `EdgeProfileSeeder` and `StoneSeeder` (`finish_pictures` in data/stones.php); a picture an admin uploaded is never replaced.
- **Admin:** the **Edge profiles** and **Finishes** pages take a **Picture** (optional, PNG, JPG or WebP, up to the thumbnail size limit) and show it in the list, as Choices do. It is in the audit snapshot.
- **Tests:** `Database/EdgeFinishPicturesTest` (every real one has its own committed picture, the advisory ones none, a database in use gets the same by migration), `Catalog/CatalogListTest` (upload, kept when none is sent, replaced, shown, refused when not an image), `Inquiry/InquiryControllerTest`. The e2e `answerStoneRow` helper picks cards (`chooseCard`, `pickedCard`); `c-step-rules`, `o-stone-options` updated.

# Inbox: "Last seen" under the person a thread is with, and Inquire says Slab Supply and Installation covers both

From Sir Mark's comments. **Deploy: run `php artisan migrate`** (`2026_11_30_000003_add_last_seen_at_to_users`: adds `users.last_seen_at`, empty until each user next uses the portal). Rebuild the front end.

- **Last seen, as on Viber and WhatsApp:** the thread header reads **Online** (seen within the last two minutes), **Last seen 10 min ago**, **Last seen today at 3:45 PM**, **Last seen yesterday at 9:05 AM**, then the date ("Last seen Nov 28"), beside "Handled by …". It moves on each minute while the thread is open.
    - **Who it is about:** in a Regray Team thread, staff see the client's and the client sees the staff member handling it (none while it waits in the pool); a direct thread shows the other person's; a group shows none.
    - **Stored as `users.last_seen_at`**, stamped by `TouchLastSeen` (web middleware, after the account checks) on a signed-in request at most once a minute, without changing `updated_at`. `ConversationResource` sends it as `lastSeenAt`; `lastSeenLabel` (`resources/js/lib/last-seen.ts`) writes it in the reader's time zone.
    - It updates when the thread or the page loads again, not live over Reverb.
- **Slab Supply and Installation note:** on Inquire, step 2, the service panel of a service the team supplies the slabs for and installs (Slab Supply and Installation, and its applications) says **"Note: this covers both the slabs and their installation.** We supply the stone and our team installs it on site. Need only one? Choose Slab Supply Only or Installation Only." It follows the service's own settings (installed, with stones).
- **Tests:** `Message/LastSeenTest` (stamped, once a minute, not for a guest, staff see the client's, the client sees their handler's and none while unclaimed, none for a group), `tests/js/last-seen.test.mjs`, e2e `c-step-rules` (the note).

# Inquire: Reception Area, a new application for the natural stone installations

**Deploy: run `php artisan migrate`** (`2026_11_30_000002_add_reception_area`: adds Reception Area to a database already in use; one that already has a Reception Area, by slug or name, is left alone). Rebuild the front end.

- **Reception Area** is offered under **Slab Supply and Installation** and **Installation Only**, after Lavatories: "Natural stone for reception counters, feature walls and lobby floors." It lists Reception counters and desks, Feature walls behind the desk, and Nationwide installation.
- **Its questions:** each stone's **edge profile** and **finish** (required) and the project's **Bookmatch** (not required, as on Wall Cladding), besides what Slab Supply and Installation asks each stone (pieces, slab size, thickness) and **Backlit** for a stone that can glow. Under Installation Only, which takes no stones, only Bookmatch is asked.
- **Its stones:** Wall Cladding's stone types (Crazy Cut, Granite, Marble, Monumental, Onyx, Patagonia Quartzite, Quartzite, Travertine). The admin can change its questions and stone types on the service form, like any other.
- **Tests:** `Database/ReceptionAreaMigrationTest` (added as seeded, only once, left alone when one exists, rolled back), `Database/ServiceCatalogSeedTest`, `Inquiry/InquiryControllerTest`, `Service/ServiceAdminTest`, `Service/ServiceListsTest`, e2e `c-step-rules`.

# Inquire: no No preference for brands, no project area, and staff roles beside names in Inbox

**Deploy: on a database already in use, run `php artisan db:seed --class=InquiryFormSeeder --force`** (takes Project area off every service; the question itself stays, so sent answers still read). Rebuild the front end.

- **No preference is gone from the brand question.** The client picks at least one brand ("Choose at least one brand."); `StoreInquiryRequest` no longer reads `brandNoPreference` and saves it false, so editing an older inquiry asks for a brand. Older inquiries still show "No preference" where they chose it. The stones are always kept to the brands chosen.
- **No service asks Project area (sqm).** Removed from the seed data (`data/services.php`, the seeded inquiries' answers) and taken off every service by `InquiryFormSeeder` (was dining tables and other customized furniture only).
- **Inbox shows the sender's role beside a staff name** ("Mara · Marketing"), from `Role::label()` as on the inquiry page. None for a client or an admin, nor while a client sees "Regray Sales Team" on an unclaimed thread (`MessageResource`, `sender.roleLabel`).
- **Tests:** `Inquiry/InquiryFulfillmentTest`, `Inquiry/StoreInquiryRequestTest`, `Database/ServiceCatalogSeedTest`, `Message/SupportThreadTest`, `tests/js/inquiry-flow.test.mjs`, `inquiry-request.test.mjs`, e2e `p-brands-addresses`, `c-step-rules`, `e-assignment`.

# Inquire asks whether the project is residential or commercial

From Sir Mark's comments. **Deploy: run `php artisan migrate`** (`2026_11_30_000001_add_property_type_to_inquiries`: adds `inquiries.property_type`, empty on the inquiries already sent). Rebuild the front end.

- **Step 2, What do you need?, asks "Residential or commercial?"** (required) for every service, under Service type, the service and, where it asks one, the application. Next stays on the question until it is answered ("Choose residential or commercial."). It is kept with a saved draft, and Add another product starts on the last product's answer.
- **Stored as `inquiries.property_type`** (`PropertyType`: residential or commercial), held to the two by a CHECK. `StoreInquiryRequest` requires it (`projects.*.propertyType`), so a client's inquiry, a lead's, a walk-in's and every edit ask it. It is in the inquiry's audit snapshot.
- **Where it shows:** Review ("Project type"), the inquiry page for the client and staff, the edit form (filled in), and the "inquiry received" email ("Project type: Residential"). An inquiry sent before it was asked shows no line, and its edit asks for it before saving.
- **Seed data:** the cafe, studio, showroom, office and bakeshop projects are commercial (`property_type` in data/inquiries.php); the rest are residential.
- **Tests:** `Inquiry/PropertyTypeTest` (kept for every kind of service, required, refused when it is anything else, on the inquiry page, in the email, on Edit, the CHECK), `tests/js/inquiry-flow.test.mjs`, `inquiry-request.test.mjs`, `inquiry-edit.test.mjs`, `inquiry-draft-storage.test.mjs`. The e2e `pickService` helper picks Residential.

# The Beta tag only inside the portal

From Sir Mark's comments. **Deploy: rebuild the front end.**

- **The landing page and the rest of the public site show the logo without the red Beta tag**, as do Sign in, Sign up and the not-found and forbidden pages. The portal keeps it: the sidebar (a red dot when collapsed), the top bar on phones and the phone menu.
- `Logo` takes a `beta` prop, off unless asked for; only `layouts/workspace-layout.tsx` asks. The logo's label reads "Regray Design Group home" where there is no tag.

# Backlit stones: Inquire asks whether a stone that can glow is backlit

**Deploy: run `php artisan migrate`** (`2026_11_29_000001_add_backlit`: adds the settings, turns them on as below, and adds the answer to each stone row's unique index). Rebuild the front end.

- **A stone type can be backlit** (`stone_types.is_backlit`): its stones can be lit from behind. Onyx and Patagonia Quartzite are; the admin turns it on or off on the **Stone types** page (**Can be backlit**, also listed in the row's summary).
- **A service can offer backlit** (`services.offers_backlit`): every service with stones does, Installation Only (no stones) does not. The admin turns it on or off on the service form under **Stones** (**Offers backlit**, shown only while the service needs stones; a service with none never offers it). Its View drawer says so.
- **Inquire asks "Backlit" (Yes / No)** on each stone row whose stone's type can be backlit, after the service's own stone questions, where the service offers it. Under an application (Wall Cladding…) both the service and the application have to offer it (`Service::asksBacklit()`, `withApplication`). Left unanswered it is No. The same stone backlit and not is two rows.
- **Where it shows:** Review ("Backlit: Yes"), the inquiry page for the client and staff (last of the stone's details), the edit form, and the "inquiry received" email ("Onyx (160 x 320 cm, 20 mm, backlit)"). Stored as `inquiry_stones.is_backlit`, null where it was not asked; a stone whose type cannot be backlit keeps no answer, whatever is sent.
- **Tests:** `Inquiry/BacklitTest` (seeds and the migration, the answer kept, refused or dropped, under an application, on the inquiry page, both admin switches), `tests/js/inquiry-applications.test.mjs`, `inquiry-request.test.mjs`, `inquiry-edit.test.mjs`.

# The three-line menu, a brand's Website button, one Back on Addresses, Inquire's notes, several products in one request, Bookmatch for Wall Cladding, About Us, and fewer Message us buttons

From Sir Mark's comments of 28 November. **Deploy: upload the new Cucine Lube logo to the public bucket, then run `php artisan migrate` (adds the Bookmatch question to Wall Cladding and points Cucine Lube at its new logo). Rebuild the front end.**

- **The three-line menu is back** at the top right of the platform on phones and tablets (`workspace-layout.tsx`), in place of the two-line one.
- **A brand's page has a Website button** beside its Facebook, Instagram and TikTok buttons, opening the brand's own site in a new tab (`websiteUrl` on `BrandProfileResource`, set on the admin's Brands page; none when it has no website). The brand pages no longer keep it hidden. **Company profile** loses its arrow.
- **Inbox's icon** is a speech bubble with three dots (`MessageCircleMore`).
- **One Back on Addresses.** On a phone or tablet the page's Back is the only one, and opened from Inquire it returns to the request (a page's `returnTo` prop now sets where the workspace's Back goes); a laptop shows "Back to your request" instead, as it has no Back. The extra "Back to profile" link is gone.
- **"Start new" and "Continue draft"** sit side by side on every screen, each on one line (`inquiry-draft-prompt.tsx`).
- **Inquire's notes:** above the stones, "Some slab sizes and thicknesses depend on the slabs we have in stock. Our team will confirm them with you." (for a service that asks a slab size or thickness, so it is read before one is picked); once Delivery is picked, "Delivery fee depends on your location." above the service's own delivery line.
- **One quote, several products** (`components/inquiry-one-quote.tsx`): Inquire opens with a **One quote · up to 5 products** section, before any question and on every product: "Ask for several products in one request, like stones, an installation and a table." It lists the products already in the quote, ticked, the one being filled in now, and that the next is added on Review once this one is done. Review's **Add another product** sits first, above the cards, so a phone shows it at once (was a lone "Add another project" under them). An edit of a sent inquiry has no section, as it is one product. Each product is still sent as its own inquiry.
- **Fix: two products with the same brand were refused** ("That brand is already chosen."). `distinct` on `projects.*.brands.*` compared every project's brands together, so a second Regray Stone product failed on Review. Each project is now checked on its own (`StoreInquiryRequest::brandsChosenOnce()`); one product naming a brand twice is still refused. Test: `Inquiry/StoreInquiryRequestTest`.
- **Bookmatch for Wall Cladding.** Wall Cladding asks, under Other details, **Bookmatch** (not required): No bookmatch, Vertical, Horizontal, or Custom layout, which opens "Describe your custom layout". Each says what it is once picked, and the three bookmatched ones add "Depends on matching slabs in stock and on your wall." It is an ordinary question (`bookmatch`, with four library choices), so it shows on Review, on the inquiry for staff, and on the Questions and Choices pages, where the admin can change it. Migration `2026_11_28_000001_add_bookmatch_to_wall_cladding` adds it to a database already in use (a choice already there by slug or name is reused; a database with its own Bookmatch question is left alone); a new one gets it from the seed data.
- **Cucine Lube's red logo has a new file name** (`brands/8702753096d645a22f5832cfb9c887c3.png`, migration `2026_11_28_000002_give_cucine_lube_red_logo_a_new_name`). The red logo had kept the white one's name, so the bucket and visitors' browsers kept showing the white one. **Upload the new file to the public bucket before deploying** (`scripts/upload-catalog-images.sh`). A logo uploaded on the Brands page is left as it is.
- **Discover reads About Us** (was About Regray Design Group), without the "Who we are…" line, on the laptop panel and the phone menu.
- **No Message us** on a stone's or a piece's page, the Quotations page, Inquire (sending or editing a request, where it distracted from the form), or Inbox (`lib/message-us.ts`).
- **Tests:** `Home/BrandFurnitureTest` (the brand page sends its website), `Inquiry/StoreInquiryRequestTest` (a bookmatch is taken, a custom layout has to be described, none is fine), `Database/ServiceCatalogSeedTest` (Wall Cladding asks it), `tests/js/message-us.test.mjs` (the pages without it).

# The Overview: a summary for each staff role, with insights, and Payment on the Profile page

The Overview page was a placeholder; it now shows each staff member a summary of their own work. **Deploy: nothing to migrate** (every figure is read from what the inquiries, leads, visits and payments already hold).

- **Dates**: From and To, by default the first of this month to today (`OverviewRange`). To is never after today and From never after To; a bad date falls back to its default. Each dated figure shows its change against as many days just before (nothing when it was zero both times). Figures as of today (to collect, partially paid, active, due soon, overdue) are tagged **Now** and ignore the dates, as do the pipeline and to-do lists; a line under the dates says so. Technical's overview has none.
- **Sales**: won, value won, lost, closing % (won ÷ (won + lost)), quotations sent, average deal, average days to close, visits attended; their pipeline now; a won/lost trend; to-dos (visits to confirm, visits to mark as attended, quotes unanswered for 7+ days, won without a job order); visits this week.
- **Marketing**: new leads, inquiries received, inquiries they opened, won, lost, closing %, sold by sales (of the leads they won, those sales went on to win, with the value), average time to decide; a new leads/won/lost trend; to-dos (inquiries waiting for their decision, bookings to assign, unclaimed support chats); visits this week.
- **Accounting**: to collect, collected, refunded, partially paid; inquiries by payment status; to-dos (won and awaiting payment, refund requests); the latest payments and refunds.
- **Logistics**: active jobs, due within 7 days, overdue, completed; jobs by step; to-dos (new job orders, overdue, on hold or delayed); deadlines this week.
- **Technical**: their open inquiries with stage and deadline, and the group chats with messages they have not read.
- **Owner**: the studio's won, value, closing %, collected and to collect; one row per marketing user and per sales rep; every inquiry by stage; overdue jobs, pending refunds and inquiries with no movement for 7+ days. **Admin**: the same, plus new client accounts, unclaimed support chats and bookings waiting for a sales member, and **View as** to open any staff member's overview (`?as=`; anyone else is refused). While viewing someone, a bar says whose it is with **Back to mine**, and the sections speak of them ("Ana's sales", "assigned to them").
- **Credit**: a win or loss counts for the sales reps assigned to the inquiry (or the walk-in's owner), whoever clicked, so two reps on one inquiry both count it while the studio's totals count it once; marketing's for whoever holds the lead. A deal's value is its billed contract total, as on the Sales page, so the two agree; a won deal not yet billed is shown beside it ("+ ₱50,000 quoted, not billed yet") and counts in the average deal. An inquiry counts as won (or lost) when sales first marked it so.
- **Insights** (`OverviewInsightsRepository`, `components/overview/insight-panel.tsx`), below each section's figures, each for the work it concerns:
    - **Funnel** (owner, sales, marketing): of the inquiries received within the dates, how many have by now been passed to sales, quoted, won, paid something and completed, with each step's share of the first and of the step before. A sales rep's starts at their own inquiries, with no marketing step.
    - **Delivered on time** (owner, logistics): jobs completed within the dates, on or before the day they were needed by (the inquiry's target date, on the studio's clock); the rate, how many were late and by how many days on average.
    - **Speed** (each in days, against as many days before): to the first quote (owner, sales), from won to completed (owner, logistics), from won to fully paid (owner, accounting).
    - **By service** (owner, sales): won (with value), lost and closing % within the dates per service and application ("Slab Supply and Installation · Flooring").
    - **Where inquiries come from** (owner, marketing): sent by the client online, opened by staff for a client, or walk-in; and the cities they are for.
    - **Quotes on won deals** (owner, sales): quotes per win, how many were won after a revision, and the contract against the last quote sent. Only the latest quote's amount is kept, so the first quote cannot be compared.
    - **Visits** (owner, sales, marketing): showroom visits due within the dates up to today (not installations, deliveries or an inquiry's target date); attended, expired or cancelled, the attended rate, and attended visits whose client went on to win an inquiry.
    - **Owed, by age** (owner, accounting): what is still to collect, by how long ago the deal was won (0–30, 31–60, 61–90, over 90 days). As of today.
    - **Most asked for** (owner, marketing): the stones (with their type) and brands in the inquiries received within the dates, and how many of those were won.
- **Code**: `OverviewService`, `OverviewRepository` (with `OverviewRepositoryInterface`), `OverviewInsightsRepository` (with `OverviewInsightsRepositoryInterface`), `components/overview/figure-card.tsx`, `OverviewRange`, `ConversationRepository::unreadGroupsFor()`; `pages/overview.tsx`, `components/overview/trend-chart.tsx` (validated colours, a readout on hover or focus, and a table view), `lib/overview.ts`, `types/overview.ts`.
- **Profile**: the Transaction History card is now **Payment**: "Payments and refunds on your quotations, with their receipts and status." Still marked Soon.
- **Tests**: `Overview/OverviewPageTest`, `Overview/OverviewInsightsTest` (each insight against a small set of known inquiries, and which role gets which), `tests/js/overview.test.mjs` (the new formats and the funnel's shares).

# Schedule: a client books an installation or a delivery, as well as a showroom visit; Cucine Lube's logo is red again

From Sir Mark's comments. **Deploy, local and production: one migration (`2026_11_27_150122_add_kind_and_order_to_schedules`). Rebuild the front end. Production keeps brand logos on S3, so upload Cucine Lube's logo once on the Brands page (Edit, Replace logo) from `storage/app/public/brands/4e8f2a6c1d9b5f3a7c0e1b8d4f6a9c2e.png`.**

- **What would you like to schedule?** On Book an appointment a client chooses **Showroom visit**, **Installation** or **Delivery** (`components/schedule/schedule-kind-picker.tsx`). A showroom visit works as before, with its purpose. An installation or a delivery asks **Which order?** instead: one of the client's orders **won by sales and paid** (the first payment starts it at Order received, the Quotations page's Accepted tab), until it is closed, that takes it, an installation for a service the team installs, a delivery for one they chose to have delivered (`Inquiry::takes()`, `ScheduleService::ordersToSchedule()`, sent as `orders`). A choice none of their orders can take yet is shown dimmed and says so. The type and the order come before the day, on a phone too.
- **An order's booking goes straight to its sales member**: the first sales member assigned to the order, awaiting their confirmation, with no marketing step (`ScheduleService::createForOrder()`). An order no sales member handles yet waits for marketing to assign it, as a showroom visit does. Declining, confirming, moving and cancelling work as for any appointment. The client is told it was sent, and the sales member asked to confirm it ("… has asked for the installation of INQ-1047 on … Confirm or decline it.").
- **One open installation and one open delivery per order** (a partial unique index, `idx_schedules_order_open`); another can be booked once that one is cancelled, served or expired. The server refuses someone else's order, one not yet won and paid, or already closed, and one that does not take what was asked (`StoreBookingRequest`, `ScheduleService::orderRefusal()`).
- **`schedules.kind`** (`showroom_visit`, `installation`, `delivery`; `App\Enums\ScheduleKind`) and **`schedules.order_id`** (the order). Every appointment already booked is a showroom visit; an inquiry's own target date has no kind. An installation's or a delivery's title is "Installation: {project}", kept when it is updated.
- **The Schedule page** says each booking's **Type** and **Order** in its dialog, and the type in the upcoming list (`kind`, `orderReference` on `ScheduleResource`). A client's page reads "Your showroom visits, installations and deliveries". Staff still book showroom visits only.
- **Cucine Lube's logo is red again**: the original glossy red square, with its white edges now transparent so it sits cleanly on the dark brand strip, at the same size as before (it was made white on 24 November).
- **Tests:** `Schedule/OrderBookingTest` (booking opens only once a won order is paid, an installation to the order's sales member, a delivery with no purpose, an order with no sales member to marketing, the refusals, one open per order, the orders offered, the type and order on the Schedule page), `tests/js/schedule-kinds.test.mjs`.

# Profile photos, the installation cost note, and the Quotations page redesigned

From Sir Mark's comments of 27 November. **Deploy: nothing to migrate** (the photo goes in the existing `user_profiles.avatar_path`). Photos are stored on the public disk (S3 in production) under `avatars/`, as other uploads are.

- **A client's profile photo** (`ProfilePhotoController`, `UpdateClientPhotoAction`, `ProfilePhotoRequest`, `config/profile.php`): on the Profile page the avatar has a camera badge; it opens Add photo (or Change photo and Remove photo). A JPG, PNG or WebP up to 5 MB (`PROFILE_PHOTO_MAX_KB`), read from its bytes and stored under a random name; a new one deletes the one it replaces, and Remove deletes the file. A client with no profile yet gets one with the photo alone, phone and address blank. Staff have no profile to keep one, so they are refused for now (photos for the sales team are a later step).
- **The photo shows across the platform** (`User::avatarUrl()`, shared as `auth.avatar`): the header's avatar and the Profile page; beside the client's messages in a conversation (`sender.avatar`, loaded with the messages); the client's row and chat header in staff's Inbox (`ConversationResource`); and, for staff, a new **Client** card on an inquiry's details with the client's photo, name and the company they gave (`clientAccount` on `InquiryDetailsResource`; not sent to the client, nor on a walk-in's inquiry). The Assigned Staff list gains each person's initials in a circle, ready for staff photos. Initials stand in wherever there is no photo.
- **Installation comes at an extra cost:** on Inquire, under the description of every service the team installs (`fulfillment: installed`: Slab Supply and Installation, Installation Only, Countertop, Wall Cladding, Flooring and the rest), a line says **Installation comes at an extra cost.** Our team will include it in your quotation. It follows each service's own setting, so no wording has to be kept in step.
- **The Quotations page redesigned** (`pages/quote.tsx`) after Sir Mark's design: **Quotations**, "Manage your inquiries and quotations." and **New inquiry**; tabs **All, Pending, Quoted, Accepted** (`App\Enums\QuoteTab`, filtered on the server as `?tab=`: Pending is not quoted yet (pending, negotiation, site visited, on hold), Quoted is quoted or revision, Accepted is the order stages to closed; a cancelled one or one being refunded is under All only); a slim row to search and sort; and cards with the inquiry number and its status in a coloured pill (peach pending, blue quoted, green accepted, grey otherwise; `stage` on `ClientInquiryResource`), the first stone's photo, the title, its stones, its service and the day it was sent, one main button named for where it stands (**View details**, **View quotation**, **View order**, each opening its details) and a **⋯** menu with Update, Cancel (asking first, `CancelInquiryDialog`) and Get invoice as allowed. The floating button reads New inquiry too.
- **Tests:** `Settings/ProfilePhotoTest` (adding, replacing and removing, the types and size, staff refused, the Client card for staff only), `Quote/QuoteListTest` (the tabs and each card's tab), `WorkspacePagesTest` (the photo routes), and in `tests/js` the tab in the URL and the main button's name.

# Regray Design Group labels, dark blue footer, message times, stone toolbar spacing, the platform's header and menu icons, Message us everywhere, Start your project

From Sir Mark's comments of 27 November. Nothing to deploy.

- **Regray Design Group:** the landing hero's label (was "The Regray Group"), a brand page's **More from Regray Design Group** (was "More from the Regray Group"), and the footer's heading over the showroom's address (was "Regray Stone & Furniture"). The Google Maps link keeps the showroom's own place name.
- **The footer is dark blue** (`bg-navy`, the brand page band's colour), with a faint rule on top to keep it apart from a navy band just above it.
- **A message's time inside its bubble**, bottom right, as Viber shows it ("8:07 PM", in the reader's time zone), with Edited beside it when edited (`conversations/message-bubble.tsx`). The full date and time still show on hover, or on holding the message on a phone. A message still sending says so under it instead.
- **Inquire's stone toolbar spacing** (search, All / Saved / Best Seller, the brand and type lists): on a phone and a tablet alike, stacked: the search, the three tabs as equal square boxes (they were rounded pills on a phone), the brand list across the width, then the types as a row of pills that scrolls sideways. On a tablet the search no longer shrank to its icon nor did the type list run off the edge. From a laptop (1024px), one row that wraps rather than squeezes, the search taking the room left, all one height.
- **The platform's header**, as in Sir Mark's design: the chevron beside the avatar on a phone too, and a two-line menu button (the lower line shorter) instead of ☰. The bell's red count is unchanged.
- **Menu icons:** Saved a bookmark (was a heart), Quote a page with two lines (was a handshake; `QuotePage`, drawn with `createLucideIcon`), Profile a person (was a circled person); Home and Inbox as they were.
- **Message us on every platform page for a client** but Inbox (`lib/message-us.ts`, drawn by `workspace-layout.tsx`; it was on Home alone). Staff do not get it, as they work in Inbox. On a page that pins its own bar to the bottom it sits higher, so it never covers it: Saved's Ready to source bar, Inquire's Next, Quote's Inquire, and a stone's or piece's bar on a phone or tablet.
- **The public pages' floating button invites a guest to the platform:** **Start your project**, opening Sign up (was Message us, which sent a guest to log in). Someone signed in on a public page still gets Message us.
- **Tests:** `tests/js/message-us.test.mjs` (where Message us shows, and where it sits higher).

# Two new stones from Brazil, and each project lists the stones it used

Regray Stone's catalogue gains **Warrior**, a Patagonia Quartzite, and **Green Crystal**, a Marble, both from Brazil. **Deploy, production: commit the two thumbnails, send them to the bucket (`AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`; `--dry-run` first lists them), then `php artisan db:seed --class=BrazilStonesSeeder --force`. Locally: `php artisan db:seed --class=BrazilStonesSeeder`.** A fresh `migrate:fresh --seed` gets them from DatabaseSeeder.

- **`BrazilStonesSeeder`** adds each stone once, listed after every stone already there: Warrior in 160 x 320 cm and 200 x 320 cm, each in 20 mm and 30 mm; Green Crystal in 120 x 240 cm and 160 x 320 cm, each in 18 mm and 20 mm. A stone already there is left alone, so an edit on its Products page stays.
- **Like the rest of its type**: its applications, finishes and care tips are its type's, and the Inquire page offers it under its type's services.
- **Thumbnails** (`storage/app/public/stones/b4da4b80ebb8a8e30fccce7564dbfa1f.png`, Warrior; `cb4097f6ca038f2ca2751c277fd7e51b.png`, Green Crystal) are the supplied photos cut to the catalogue's 470 x 765 PNG, with random names like the others.
- **Projects list the stones they used**: Belo Medical Group, Star White (marble) and Royal White III (onyx); Ayala Land, Avocado Green III (quartzite); Recidencia Del Hamor, Green Crystal (marble); Lazy Suzy Restaurant, Royal White III (onyx); Ginza One, Warrior (Patagonia quartzite); Restaurant Idalia, Pardo Brown I (onyx). `ShowcaseStonesSeeder` sets them exactly as data/showcases.php lists them, so a stone listed before comes off, and corrects the three overviews that named the wrong stone types if they are still as first seeded. ShowcaseSeeder runs it; on production run `php artisan db:seed --class=ShowcaseStonesSeeder --force` (it runs BrazilStonesSeeder first).
- **Tests**: `Database/BrazilStonesSeedTest`; `Home/ShowcaseShowTest` checks each project's stones and the correction of a database in use.

# Inquire: Natural Stone's three services with an application, up to five projects, thickness from the list, navy brand cards

**Natural Stone & Installation** (renamed from Natural Stone & Applications) offers three services: **Slab Supply Only**, **Slab Supply and Installation** and **Installation Only**. The two with an installation then ask **Which application?**: Countertop and Backsplash, Wall Cladding, Flooring, Staircase, Kitchen Islands or Lavatories. **Deploy, local and production: three migrations (`2026_11_27_000002_make_thickness_select_only`, `2026_11_27_000003_add_service_applications`, `2026_11_27_000004_delivery_note_says_how_long`). Rebuild the front end.** Nothing to seed: the migrations make the change on a database in use, and a fresh `migrate:fresh --seed` gets it from the usual seeders.

- **Applications** stay service rows (`services.is_application`), each with its own questions and stone types; a service that asks one has `services.has_applications`. A project with one keeps it in `inquiries.application_id`. Each stone is asked what the service asks (pieces, slab size, thickness, edge, finish), and the project what the application asks (area, fascia, waterfall sides). The stones are the application's own types. Installation Only asks no stones, only the application's questions. The server requires an application where the service asks one, refuses one where it does not, and refuses an application sent as the service.
- **Sent inquiries** for one of the six become Slab Supply and Installation for that application; their answers are kept. Everywhere a project's service is shown (Quote cards, the details page, the thread's inquiry card, the new-inquiry email, the sales report), it reads **Slab Supply and Installation · Flooring**. The details page lists the Application under the Service.
- **The service form** (Services → a service → Applications) has **Asks the application** and **Is an application**.
- **Up to five projects** in one sending (`config('inquiry.limits.projects')`, `MAX_PROJECTS`), each still its own inquiry and quote. Review lists them as Project 1, Project 2…, with **Add another project** under the cards (it keeps the brand choice and starts at the service) and **Remove** on each, which asks first. The result dialog lists every reference. Editing a sent inquiry stays one project.
- **Thickness is picked from the list**: the stone's own thicknesses, with no Custom thickness. A stone with none listed offers **To be advised by Regray**, saved as no thickness and shown as that line. The server refuses a thickness the stone does not come in ("Choose the thickness from the list.").
- **The brand cards** are navy again, the selected frame and tick as before.
- **The delivery line** (under How would you like to get it?) says how long a delivery takes, and shows **only once Delivery is picked**, never for a pickup: for the furniture services, "Ready-made pieces are delivered within 5 to 7 days. Custom designs take longer; we will confirm the timeline in your quotation.", which no longer also sits under the date. The Metro Manila fee line is gone, so Slab Supply Only shows none. On a database in use the migration changes only a line still as seeded; one rewritten on the service form stays.
- **Tests**: `Inquiry/StoreInquiryRequestTest` (five projects and not six, applications saved and required, refused where not asked, thickness from the list and the advice), `Inquiry/InquiryControllerTest` (the catalogue lists the three services with their applications), `tests/js/inquiry-applications.test.mjs`, and the edit and flow JS tests for the new shape. The test helper `inquiryProjectInput(['serviceId' => 'flooring'])` sends an application under Slab Supply and Installation (`underService` for another).

# Inquire: seaters with table sizes, no Table base, a service's date and delivery lines, Custom size; the Regray Sales Team

Center and side tables now ask **Number of seaters**, required, after their size. **Its list is 6, 8 and 12 for now**, each naming the table top it needs ("6 – approx. 1.6 sqm", "8 – approx. 2.2 sqm", "12 – approx. 3.3 sqm"); the answer stays the number, and any other is entered through Custom number. On a database in use, `InquiryFormSeeder` switches the other suggestions off (a sent answer keeps reading). **Dining tables and Other Customized Furniture no longer ask Project area (sqm).** **Tables no longer ask Table base** (the base's material: Wood, Steel, Same as stone): a table asks its shape, then its base design, a plain list of every base it may have. **Deploy, local and production: upload the new table shape pictures (`AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`, production only; locally they are already in storage), one migration (`2026_11_27_000001_add_inquiry_form_notes`), then `php artisan db:seed --class=InquiryFormSeeder --force`. Rebuild the front end.** The seeder fills in only what is empty and takes Table base off the tables, so nothing else an admin has changed is touched; a fresh `migrate:fresh --seed` gets all of it from the usual seeders.

- **No Table base**: center, side and dining tables are asked Table shape, their base design, then the rest; the base design lists every base for that table, with Custom Design and Not sure yet, advise me. On a database in use, `InquiryFormSeeder` takes Table base off the three services and archives it, and archives its Wood and Steel choices once no live question lists them, so a sent inquiry that answered it still reads its answer. `TableQuestionsSeeder` no longer asks it. A new database has none of the three. "Same as stone" stays in the library, listed by no question.
- **The date** says what the service's admin wrote under it: for furniture, "Ready-made pieces are delivered within 5 to 7 days. Custom designs take longer; we will confirm the timeline in your quotation." A service can hold its date to **at least so many days from today** (`services.lead_days`; 5 for the furniture services, none for the rest): the calendar starts there, and an earlier date is refused ("Choose a date at least 5 days from today."), on the page and on the server, in the showroom's time zone. A date more than **two years** ahead is refused as a typo. An edit keeps the date it already has, however soon.
- **The delivery method** says what the service's admin wrote under it: "Delivery within Metro Manila is charged at a standard flat rate. For addresses outside Metro Manila, the fee depends on the location and is included in your quotation." **No amounts were given: add them on each service's form** (Services → a service → How it reaches the client → Delivery line).
- **The service form** has a **Delivery line** (for a delivered or picked-up service), a **Date line** and **Fewest days ahead** (`delivery_note`, `schedule_note`, `lead_days`).
- **Other is named by its question** (`detail_fields.custom_label`, `custom_hint`): a free entry's list now reads **Custom size** for Slab size and Furniture size, Custom thickness, Custom area and Custom number (seaters), with a line under the box it opens ("Enter your desired size."). The Questions page edits both (**Own answer reads**, **Line under the own answer**), and **Suggested answers** for a written or number question, a note after a bar ("4 | approx. 1.0 sqm"). A stone question's sizes stay its stone's own.
- **New table shape pictures**: Rectangular, Round, Oval, Square, Rounded Rectangle and Organic / Freeform show Regray's new wood-top photos (`storage/app/public/question-choices/`, random names, 1200 x 900, widened to the cards' 4:3 with their own background so no card crops the table; the old six are removed from the repository). **Send them to the bucket with `AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`** (`--dry-run` first lists the six). On a database in use, `InquiryFormSeeder` moves a shape still on its old picture to the new one; a picture uploaded on the Choices page stays.
- **Monumental is no longer offered for the furniture services** (center, side and dining tables, other customized furniture); it stays for the slab, surface and installed services. The seeded dining-table inquiry that had a Monumental row now has marble.
- **Sent**: the dialog reads **We've received your order**, "Thank you. Our team will get back to you about … within 1 to 3 days, or sooner.", with the reference.
- **No icons on the inquiry flow's buttons**: Back, Message us, Try again, Back to review, Help me choose, Add it again with another finish, Remove, Edit on Review, Manage addresses, the staff Inquire dialog's two choices and their lists, and a file's Preview and Download (which now always show their words). Buttons that are only an icon (the piece count's − and +, clear search, the scroll arrows) keep it.
- **The client's global chat is the Regray Sales Team**: its name in the inbox, the thread's title, a reply from the team before anyone has taken it, and "Message the Regray Sales Team any time." (`SUPPORT_NAME`, `SUPPORT_TEAM_NAME`).
- **Tests**: `Inquiry/InquiryFormRulesTest` (the date's fewest days and two years, no Table base, a free entry's own answer and notes), `Service/InquiryFormAdminTest` (the service form's lines, suggested answers and own answer), `Database/ServiceCatalogSeedTest` (the new order; `InquiryFormSeeder` on an older database, Table base archived), `tests/js/inquiry-form-rules.test.mjs`, and `Message/SupportThreadTest` and the e2e specs for the new wording, the own answers' names (Custom size, Custom thickness, Custom area, Custom number), no furniture area and no Table base. `Quote/QuoteEditTest` dates now fall next year, within the two years.

# A client can give their company name on Edit profile

So the team can see which company a client buys for. Optional. Nothing to deploy: the column (`user_profiles.company`, 150 characters, nullable) was already there, and the Profile hub already showed it under the phone; nothing could fill it in yet.

- **Company name** on Edit profile (Account & Security, `pages/profile/account-security.tsx`), under Name and Email, marked Optional, for clients only (`company.editable`): staff have no profile to keep one.
- **Saved** by `UpdateClientCompanyAction` from `ProfileController::update()` (`ProfileUpdateRequest`: `nullable|string|max:150`, "A company name can be 150 characters at most."): on the client's profile; a client with none yet gets one with the company alone, its phone and address blank, as `LeadService::updateClientPhone()` opens one with a phone alone. A blank company clears it and opens no profile. A staff member's save keeps none.
- **Tests:** `Settings/ProfileCompanyTest` (saved and shown on the Profile hub, changed and cleared keeping the phone, a blank one opens no profile, the length, the field for clients only, nothing kept for staff).

# Discover shows About, Showroom and Careers; a project page has no Materials section; Back on phones and tablets

From Sir Mark's comments. Nothing to deploy.

- **Discover** (`menuItems()` in `components/public/public-links.ts`, on a laptop and in the phone menu) shows only **About Regray Design Group**, **Showroom** and **Careers**. Our story, Mission & vision, The Regray Group and Partnerships are kept in the menu's data, marked `hidden`, and left out by `menuRows()`; the About page's sections are unchanged. The links lose their → arrows; Showroom alone carries an icon, the menu's own chevron (`chevron` on `MenuLink`, drawn by `LinkMark` in `public-header.tsx`). A link to another site would still show ↗.
- **A project's page** (`pages/showcase-profile.tsx`, opened from News, Home or a saved stone) no longer ends with the Materials section of stone cards. The Materials line among its facts (beside Location and Year) stays.
- **Back on phones and tablets, signed in** (`workspace-layout.tsx`, below 1024px, where the header has no breadcrumbs): every page opens with **‹ Back**, to the page one level up (`lib/back-target.ts`): the nearest earlier crumb with a link (a stone goes to its brand, a brand or its Company profile to Home or the brand), or the landing page (`/dashboard`, which sends each role to its own) when there is none, as on Saved, Quote or Profile. It goes up the trail rather than back through the browser's history, which could lead out of Regray when a page was opened from a link. It is not shown on the landing pages (Home, Overview) or on pages with their own way back: a project's Return, an inquiry's Back to inquiries, and Inbox.
- **One way back on a brand's page, signed in:** the "← Brands / Regray Stone" trail on the brand's photo, and "← Regray Stone / Company profile" on its Company profile, are gone for anyone signed in, as Back (on a phone or tablet) and the header's trail (on a laptop) already lead back. Guests keep them ("← Our brands"), as they have no Back.
- **Tests:** `tests/js/back-target.test.mjs` (where Back goes, and where it is not shown).

# Regray Stone has a Company profile page

From Sir Mark's comment on Regray Stone's page. Nothing to deploy.

- **A Company profile button** in About Regray Stone, under its description and before the collection, opens the page (`/brands/regray-stone/company-profile`, and `/dashboard/brands/regray-stone/company-profile` signed in, behind `home.view` like the brand page). Only a brand listed in `Brand::COMPANY_PROFILES` has the page and the button (`hasCompanyProfile` on `BrandProfileResource`); any other brand's address is not found. At the moment that is Regray Stone alone, as only its story and mission are written.
- **The page** (`pages/brand-company-profile.tsx`, `BrandController::companyProfile()`): the brand's photo with its logo, "Company profile" and its tagline; Who we are (its description and its facts from the admin's Brands page); its figures (1,000+ spaces installed, established 2022, then its active stones and furniture and its finished projects, counted, each left out at zero); Our story; What we do (sourcing, fabrication, installation, and what it makes from the Brands page); its mission and vision; Our work (its six latest published showcases made with its stones, each opening its page, and See all on News); and Visit us (the showroom's address, hours, phones and email, its social links, Book a visit, Request a quote and See the collection). Signed in, the header reads Regray / Dashboard / Home / Regray Stone / Company profile.
- **Regray Stone's words are written once** (`components/public/regray-stone-story.ts`): the story, the mission and vision, the year and the spaces installed, read by the About page and the Company profile.
- **Tests:** `Brand/BrandCompanyProfileTest` (the counts and the projects, both doors, not found for another brand, the button only on Regray Stone), `WorkspacePagesTest` (the two routes and their permission), and the breadcrumb in `tests/js/brand-collection.test.mjs`.

# Services: a library of choices, picked by questions, and forms that add what they need

Admins now build a service's questions from the bottom up without leaving the form they are in: **choices** first, then a **question** picks its choices, then a **service** picks its questions. **Deploy, local and production: one migration (`2026_11_26_000001_create_choice_library`), before `TableQuestionsSeeder`; nothing else to seed. Rebuild the front end.**

- **One library of choices** (Services → Choices, `Choice`, table `choices`): each choice is written once, with its name (unique, ignoring case), description, picture, kind (a choice, custom, Not sure yet, or Same as stone), how a table shape asks the size, and the services it is offered for, and is listed by as many questions as need it. "Not sure yet, advise me" is one choice listed by Table shape and the three base design questions; "Custom Design" one listed by the three base design questions. The page lists each choice's picture, kind, services and order, and a choice no longer needs a question to be added. A change shows on every question listing it; switching one off or archiving it takes it off all of them, and past answers keep it.
- **The Questions page picks a question's choices from the library**, in order (a searchable list, reordered by its chips), with one custom and one Not sure yet at most. A choice taken off a question keeps its place for the answers that chose it and comes back as the same option if it is put back.
- **"Add a new choice" and "Add a new question"** (`lib/admin-handoff.ts`): under a question's Choices, and under a service's "Ask another question", a link opens the Choices or Questions page with its Add drawer open. Saving there brings the admin back to the form exactly as they left it, adding or editing, with the new choice or question already picked; closing the drawer brings them back without one. The chain works end to end: a service's form → a new question → a new choice → back to the question → back to the service. The half-filled form is kept in the browser tab (sessionStorage), and the server only goes back to an address on the dashboard (`back`, `picked`).
- **How it is stored**: a question's options are its listings of library choices (`detail_field_options.choice_id`). Each keeps its own slug, order and answers, and mirrors its choice's name, description, picture, kind and services (`Choice::mirror()`), so the Inquire page, furniture pages, validation and sent inquiries read options exactly as before. `choice_service` holds the services a choice is offered for. The migration puts every existing choice into the library (options of one name become one choice) and marks a choice only switched off on its question as taken off it.
- **Seed data**: `data/choices.php` is the library; a question in `data/detail_fields.php` lists choice slugs (`choices`). `ChoiceSeeder` seeds the library and offers choices for their services. `TableQuestionsSeeder` adds any library choice the table questions need, and archives the old shared base question's choices that no other question lists.
- **Tests**: `Service/ServiceListsTest` (the library; a question picking from it, with its limits; a change, switch-off and archive reaching every question; going back with the new item picked, and only to the dashboard), `Service/ServiceAdminTest` (choices, then a question, then a service, then a client's answer), `Database/ServiceCatalogSeedTest` (one seeded library shared by the table questions).

# Inquire: a table's shape and base design, picked by picture; descriptions under edge profiles and finishes

Center, side and dining tables on the Inquire page now ask two more questions, both required, each answered by tapping a picture card: **Table shape** (Rectangular, Round, Oval, Square, Rounded Rectangle, Organic / Freeform, Custom Shape, Not sure yet, advise me) and their own table's base design. Each table service has its own base design question listing only the bases made for it: **Center table base design** (Sphere Accent Pedestal, U-Base, Half Moon), **Side table base design** (C-Legs V1 and V2, Cylindrical Pedestal, Hourglass V2) and **Dining table base design** (Diamond, Close Cage, Tubular V1 and V2, X-Base V1 and V2, Clover V1 and V2, Y-Base, Hourglass V1). Each also has Custom Design and Not sure yet. **The Pedestal service is removed** from Custom Stone Furniture (its seeded demo inquiries are now Other Customized Furniture; on a database in use it is switched off, so its past inquiries keep it). The Pedestal furniture type on the Products page stays. **Table base** (Wood, Steel, Same as stone), the base's material, which only dining tables asked, is now asked of center and side tables too, required. A table's questions now start with what it picks by picture, then the list, then the rest: center and side tables ask Table shape, their base design, Table base, Size; dining tables Table shape, Dining table base design, Table base, Project area, Number of seaters (then the edge profile and finish on each stone). **Deploy: upload the new pictures (`AWS_PUBLIC_BUCKET=… bash scripts/upload-catalog-images.sh`, from a checkout with AWS credentials; `--dry-run` first lists what it would send), then one migration, then `php artisan db:seed --class=TableQuestionsSeeder --force` (production and local alike; locally the pictures are already in storage). It adds Table shape and the three base design questions with their choices, asks each table service the shape, its own base design and Table base, first and in that order (the rest keep theirs), archives a single Table base design question shared by the three if an earlier run added one (a piece that had one of its bases loses it, then gets its seeded one back), switches off the Pedestal service, fills in edge and finish descriptions that are empty, and gives the six seeded tables their shape and base where they have none, without touching anything an admin changed; run again, it does nothing. Rebuild the front end.** A fresh `migrate:fresh --seed` gets all of it from the usual seeders.

- **Picture cards** (`components/inquiry-picture-choice.tsx`): a row that scrolls sideways like the stones (two to a view on a phone, three from a tablet, snapping into place, a round arrow at either end while there is more that way; the row's sizes and arrows are shared with the stones in `lib/scroll-row.ts`). A choice already picked (a restored draft, an edit, a furniture piece's) is scrolled into view when the question opens. They are radio buttons underneath, so arrow keys and screen readers work, and the row follows the focus. The picked card's description shows under the row, as a service's does. A question is asked with pictures once any of its choices has one (`pictures`).
- **Custom**: picking Custom Shape or Custom Design opens a box to describe it, and the inquiry can't be sent without it. The description is kept beside the choice (`inquiry_detail_answers.text_value`) and reads "Custom Shape: …" on the review step, the inquiry details page, notifications and an edit.
- **Size follows the shape** where a service asks both (center and side tables): a round table is asked its diameter ("Ø 120 cm"); a rectangular, square, oval or rounded one width x length; an organic, custom or not-sure one in the client's own words. Changing to a shape that asks the size another way clears the size. The server checks the same (`App\Data\FurnitureSize`).
- **Edge profile and finish descriptions**: a stone row's edge profile or finish says what it is under its dropdown once picked. Every seeded edge and finish has one; the Edge profiles and Finishes pages have a **Description** field.
- **The Choices page** (Services → Choices, `ChoiceList`) maintains every list question's choices: picture, description, kind (a choice, custom, or Not sure yet; one of each at most per question), how a table shape asks the size, and the services it is offered for (none listed: every service that asks its question). Archiving a choice stops offering it; past inquiries keep it. The Questions page still adds and orders choices by name, and now takes up to 20.
- **Furniture pages** list a piece's shapes and base designs with its other options, only those its service offers, without Custom or Not sure yet.
- **A table's own shape and base design**: the Products page's furniture drawer has **Table shape** and **Table base design** (optional) for a center, side or dining table, listing what its services offer. The base list is every base its services' base design questions offer. Its page's Inquire button opens the Inquire page with the piece's brand, its service (a center or side table: the one whose base design question lists its base, the first with none) and those two answers already picked, unless the client is part way through a project of their own. The six seeded tables have theirs (Alora: rounded rectangle on a sphere accent pedestal; Arte Di Casa: oval on X-Base V1; Calma: square on Half Moon; Casa: rounded rectangle on Diamond; Linea: rectangular on Close Cage; Morena: rounded rectangle on Clover V2).
- **Staff inquiry details** show a picture choice's picture beside its answer.
- **Pictures**: every table shape and base design is Regray's own photo (listed in `docs/sample-pictures.md`), scaled to at most 1200 px and with its metadata stripped. All are kept like the catalogue photographs: committed under `storage/app/public/question-choices/` with random names (the folder the Choices page uploads to), named by `data/detail_fields.php`.
- **Images to AWS** (`scripts/upload-catalog-images.sh`): the seeded images are never in the Docker images, and until now went to the public bucket by hand. The script uploads every committed image under `storage/app/public/` (the folders its `.gitignore` commits: stones, projects, brands, furniture and now question-choices) that the bucket doesn't have yet, at the same path, with a year's cache. It sends only files git tracks, never overwrites or deletes anything in the bucket, and has `--dry-run`. A test keeps every seeded choice picture in storage, under a random name, in a folder the script sends.
- **Database** (`2026_11_25_000001_add_picture_choices_and_descriptions`): `detail_field_options` gains `description`, `thumbnail_path`, `is_custom`, `is_advisory`, `size_kind` and `archived_at`; `detail_field_option_service` links a choice to its services; `edge_profiles` and `finishes` gain `description`; `furniture` gains `table_shape_option_id` and `table_base_design_option_id`; `inquiry_detail_answers` lets a custom choice keep its description beside the option.
- **Tests**: `Inquiry/StoreInquiryRequestTest` (the questions are required, custom needs a description, size by shape, a base not offered for the service is refused, Not sure yet), `Service/ServiceListsTest` (the Choices page), `Quote/QuoteEditTest` (an edit brings back a custom description and an archived choice), `Product/FurnitureWriteTest` (a table's shape and base), `Inquiry/InquiryControllerTest` (the furniture prefill), `Database/ServiceCatalogSeedTest` (`TableQuestionsSeeder` on an older database), and the seed and payload tests updated.

# Saved: no Explore by category; Ready to source sits below the pieces and sticks to the bottom

From Sir Mark's comments on the Saved page. Nothing to deploy.

- **Explore by category is gone** (Natural Stone, Furniture, Kitchens and Wardrobes). The page opens with Your Saved Collection and its Explore collections link, then the saved pieces. The server no longer sends `categories`: `ListSavedCategoriesAction` and its test `Home/SavedCategoriesTest` are removed, and `SavedStoneController::index()` sends only the saved stones and furniture.
- **Ready to source these pieces? is below the products**, as asked, and is a bar that sticks to the bottom of the screen while the list runs past it, so Request a quote is in reach without scrolling to the end of a long list; at the end it settles under the last piece. On a phone it is compact: the title and the button on one line. From a tablet it also says how many pieces are saved ("Inquire about your 3 saved pieces and our team will get back to you with a quote."). A reader who cannot inquire sees it without a button and not stuck.
- **Tests:** `Home/SavedFurnitureTest` checks the page sends no `categories`.

# A brand's page has no What we offer section

From Sir Mark's comment on the brand pages. Every brand's page (guest and signed in) now goes from Overview straight to its Collection, and the section bar reads Overview, Collection. Nothing to deploy.

- **Gone from `pages/brand-profile.tsx`:** the type tiles (each stone or furniture type with its photo and count, opening the collection filtered to it) and, for a brand with no products online yet, the "What it makes" list with Book a visit and Request a quote. The bar's Request a quote stays. The "What it makes" tags are still set and shown on the admin's Brands page, but no longer on the public page.
- **The server sends only the counts** for the "In our catalog" line: `offer` is `{stones, furniture}`, from `BrandService::productCounts()` and `BrandRepositoryInterface::activeProductCounts()`, which replace `offerings()` and `activeProductsWithTypes()`.
- **"← Brands" works for clients:** signed in, a brand page's breadcrumb went to the admin's Brands page (`dashboard.brands.index`, behind `brands.view`), so a client got "You don't have access to this page". It now goes back to the Our Brands section on Home (`home.index#brands`), where signed-in readers open the brands. Guests still go to Our brands.
- **More from the Regray Group centres a short last row:** the other brands' logos wrap in a centred row (two to a row on a phone, three on a tablet, five on a laptop) instead of a grid, so a last row of one or two logos sits in the middle rather than at the left.
- **Tests:** `Home/BrandDetailTest` and `Home/CollectionFilterTest` check the counts, that no type tiles are sent, and the furniture filter's options in place of the tiles.

# Inquire's brand question: black logos, Unavailable brands, No preference across the row; no icons on Message us and Inquire

From Sir Mark's comments on the Inquire page's "Which brands would you like?", the signed-in Home page and the Quote page. Nothing to deploy.

- **Logos on black** (`components/inquiry-brand-question.tsx`), every panel alike, so they compare evenly; the six brands sit three to a row (two on a phone).
- **Unavailable brands:** a brand with no active stone or piece of furniture yet says **Unavailable** beside its name, its logo dimmed on the black, and cannot be picked; at the moment that is every brand but Regray Stone. The server decides it (`BrandRepositoryInterface::activeForInquiry()`, sent as `available` by `InquiryBrandResource`), so a brand is offered the day it has an active product. A pick a saved draft or an edited inquiry already holds can still be taken off, not picked again. The server still accepts any active brand.
- **No preference spans the row** under the brands, with a lower panel, instead of sitting alone at the left.
- **Message us** on the signed-in Home page loses its speech-bubble icon, and **Inquire** on the Quote page (the button and the floating one) loses its plus.
- **Tests:** `Inquiry/InquiryControllerTest` (a brand with only an inactive stone is unavailable, one with active furniture is available, and one becomes available once it has an active stone).

# Contact is one button

From Sir Mark's comment on the menu's Contact. It is now a plain link to the Contact page (`kind: 'page'` in `menuItems()`), like Our brands and News: no panel and no ⌄ on a laptop, no › on a phone, underlined while on it. Its panel's links (Contact us, General inquiries, Sales & quotations, Architect & designer partnerships, Supplier & business inquiries, Contact information) are gone; the Contact page holds all of them. The menu reads Our brands, Discover (the only panel), News, Contact. Nothing to deploy.

# News is one button, and its page is clean and minimal

From Sir Mark's comment on the menu's News. Nothing to deploy.

- **The menu's News is a plain link** to the News page (`kind: 'page'` in `menuItems()`), like Our brands: no panel and no ⌄ on a laptop, no › on a phone, underlined while on it. Its panel's links (Latest showcases, Regray Journal, Instagram, Facebook) are gone. Discover and Contact keep their panels.
- **The News page** (`pages/company/news.tsx`) is a title, one line ("Homes and spaces we have recently finished across the Philippines.") and the latest finished projects, two to a row from a tablet (one on a phone), each a photo, the year and place in small capitals, and its name, opening its page; "No news yet." when there is none. The More from Regray block (the Regray Journal button and the social links, both Regray Stone's) is gone. The card moves from the landing page into the News page (`NewsItem`; `StoryCard` and `JOURNAL` are removed, as nothing else used them).

# Discover: Our story, Mission & vision and The Regray Group sit inside About Regray Design Group

From Sir Mark's comment on the menu's Discover. Its list now opens with **About Regray Design Group** (the About page), with **Our story**, **Mission & vision** and **The Regray Group** (its sections) indented under it, then **Showroom**, **Partnerships** and **Careers** as before. It replaces the panel's old "About Regray" main link, so the About page is listed once. Nothing to deploy.

- **A link can hold links** (`MenuLink.children`, drawn one level in by `menuRows()` in `components/public/public-links.ts`), on a laptop and in the phone menu, where a group's links share one line under the last of them. A panel's main link (`cta`) is now optional.

# Our brands is one page that introduces every brand

From two of Sir Mark's comments: the pre-sign-up pages should only introduce the brands, and Our brands should follow the concept (not the look) of Haworth Lifestyle's Companies page, one page for every company. Nothing to deploy.

- **The menu's Our brands is a plain link** to the Our brands page (`menuItems()` in `components/public/public-links.ts`, `kind: 'page'`): no panel and no ⌄ on a laptop, no › on a phone, underlined while on it. Its panel's category links (Stone & Surfaces, Kitchens, Wardrobes & Doors, Furniture & Interiors) are gone. Discover, News and Contact keep their panels.
- **The Our brands page** (`pages/company/brands.tsx`) is one grid of the brands, each once, in the order the admin sets on the Brands page: its photo with its logo, its line, and Discover. Three across on a desktop, two on a tablet, one on a phone. It is no longer grouped by what they make, so Regray Stone and Faer Ambienti no longer show twice; `BRAND_CATEGORIES` and the category anchors are removed.
- **The phone menu shows each section's main link as on a laptop:** an underlined link under its line (About Regray, All news, Contact us), and its list holds only its links, where before the main link was the list's first row.

# Services: a page for each of its lists, as Products has

Services opens in the sidebar as an accordion, as Products does: **All services** (now a table, as Products is), **Service types** and **Questions**, each its own page. The two lists are on the one list page Products' lists use (`catalog-list`, `CatalogListController`), under `/dashboard/services/{list}` with services' permissions. **Deploy, local and production: one migration (`detail_fields.archived_at`), nothing to seed. Rebuild the front end.**

- **All services is a table like Products'** (`ViewController::services()`, `ServiceListRequest`, `ServiceRepository::paginateForAdmin()`): every service but the archived, by its type's display order then its own, 10 a page, searched by name or description and filtered by service type and by Visible or Hidden, on the server. Each row has its type, its questions, lines and inquiries, a **Not offered** mark (with why) when it is visible but the Inquire page leaves it out, its switch, and View, Edit and Archive. The switch is new: `PATCH dashboard/services/{id}/status` (`dashboard.services.status`, Services: Update, `throttle:service-save`), audited as a status change. The cards grouped under each type, the per-type Add service and `AdminServiceTypeResource` are gone; `serviceTypes` is now a plain list for the form and the filter. Add service starts under the type filtered to.
- **Service types** (`ServiceTypeList`): the list, searched and filtered by Visible or Hidden, with each type's services and display order. Add, edit, show or hide it from its switch, and archive it once none of its services is left. This replaces the Service types drawer on the Services page (gone, with `SaveServiceTypeRequest` and the `dashboard.service-types.*` routes, now `dashboard.services.lists.*`). A service saved under a type archived by then is refused.
- **Questions** (`QuestionList`): every question a service can ask, with what kind of answer it takes, whether it is asked once for the project or on each stone, and how many services ask it.
    - Add one: its wording, its kind of answer, and for a list, its choices (at least two). It is a project question, as one written on a service's form is.
    - Edit one: its wording, and a list's choices (`DetailField::writeChoices()`): a choice kept by name, ignoring case, keeps its row, so past answers keep it; a choice taken off is switched off, not deleted. Its kind of answer stays once added. The edge profile and finish questions' choices are those lists', so their edit offers the wording alone.
    - Archive one no service asks: it leaves the page and the service form can no longer choose it. A stone question is never archived. A service save holds its questions, so one can't be archived under it.
- **A service's questions are chosen, not written, on its form.** The service drawer's "New question" is gone: it chooses from the Questions page's list, and links there for one that isn't on it. The save takes a question by id alone (`questions.*` is `{id, required}`); `ServiceAdminService` no longer adds questions.
- **The list page** learned what Services needed: a list's section and permissions (`CatalogList::section()`, `permission()`), a list with its own archive mark rather than the soft delete (`live()`, `archiveItem()`), its own words for the switch, the Archive question and the empty list, a tags field, a field shown only beside another's value (`showWhen`), and fields an item's edit doesn't offer (`fixed`). Products' lists read as before.
- **Seeded stone types match how each stone is used** (`data/stones.php`, `ServiceStoneTypeSeeder`): Cobblestone and Crazy Cut leave Slab Supply and Installation (laid through Flooring and Wall Cladding) and Cobblestone leaves Staircase; Granite gains Other Customized Furniture; Monumental gains Wall Cladding, Pedestal and Other Customized Furniture; Quartzite gains Staircase; Travertine gains Lavatories and Center, Side and Dining Tables. Re-run `ServiceStoneTypeSeeder` to apply them to an existing database (it replaces each type's links).
- **Seeded services read and ask what fits them** (`data/services.php`): Dining Tables lists only dining-table points (it named Center and Side Tables, now services of their own); both Slab Supply services say "Every stone type Regray carries" instead of naming five; Center Tables, Side Tables and Pedestal no longer ask "Project area (sqm)", only their size; Staircase asks the edge profile (a step's nosing); Slab Supply Only's edge profile is optional, as slabs supplied alone may come uncut. Three demo inquiries follow (`data/inquiries.php`: INQ-1049 and INQ-1059 drop their area, INQ-1054's staircase is granite). Re-run `ServiceSeeder` to apply them to an existing database (it replaces each service's lines and questions). Tests: `ServiceCatalogSeedTest`, `StoreInquiryRequestTest`, `InquiryControllerTest`, `QuoteEditTest`, and e2e scenarios 13 and 60.
- **Shared:** `Slugs::unique()` makes a slug from a name for services, service types and questions. `CatalogLocks::hold()` takes the table's archive column.
- **Tests:** `Service/ServiceListsTest` (both pages, the section's permissions, the switch, archiving, choices kept and switched off, the edge profiles' question, the archived question refused on a service), `Service/ServiceAdminTest` (the table, its search, filters and Not offered mark, the switch; a question added on the Questions page, chosen and answered; a written one refused) and `Catalog/CatalogListTest` on the new routes, `RateLimitsTest`, `WorkspacePagesTest`.

# Products and catalog maintenance: the gaps closed

A review of the Products pages, their lists and what they touch found places where a maintenance change could be refused wrongly, allowed wrongly, or quietly break something elsewhere. Each is closed here. **Deploy, local and production: nothing to migrate or seed. Rebuild the front end** (changed page files).

- **Archiving a list item counts everything that uses it.**
    - A stone type is used by a stone as its own type _or_ as one it is also listed under (`stone_stone_type`, the brand page's filters), and by a service made from it (`service_stone_type`, the Inquire page). Archiving it is refused while any of those holds, saying which.
    - An archived brand's products are history: the Products page already left them out, and now so do the lists' counts and archive checks (`Stone::ofLiveBrand()`, `Furniture::ofLiveBrand()`), so a type, size or thickness only they use can be archived. `Stone::type()` reads an archived type, as `Furniture::furnitureType()` did.
    - The race between archiving and a save is closed: a product, stone type or service save holds the rows it points at `FOR SHARE` (`CatalogLocks`), so an archive either waits for it and counts it, or wins and the save is refused on its field.
- **Names the database refuses are refused on the form first.** Finishes and edge profiles are unique ignoring case, archived ones included; stone types ignoring case among those not archived, as their indexes are. "Honed" after "honed" is a field error, not a 500.
- **An "advise me" switch can't trap a stone type.** A finish or edge profile a stone type lists can't become an "advise me" choice. One that already did is left off the Stone types form, so the next save drops it instead of failing on an unlabeled chip.
- **Display order:** the hint now says what happens: left empty, a new item goes last and one already listed keeps its place.
- **Furniture types:** the slug of a type whose pieces' made-to-order choices are found by it (`FurnitureCustomizationService::SERVICES_BY_TYPE`) can't be changed. The brand page's furniture filter now goes by the type's slug, as the stone type filter does, so renaming a type keeps its links. A type switched off loses its tile and filter, while its pieces stay listed and counted, as a stone type's stones do.
- **Products:** a stone or piece of an archived brand is a 404 to change, as it is to list. "No set size" needs its size note, on the form and on the server. The form also checks the most sizes a stone can list. A file that can't be deleted after a save has committed is reported and left, rather than turning the save into an error.
- **Editing a sent inquiry keeps what it already has**, as it already kept its service and address (`UpdateInquiryRequest`): its stones while it keeps its service (switched off, archived, of an archived brand, or of a type the service no longer takes), its brands, and its edge profiles, finishes and answers taken off their lists since. The edit page lists them beside what is offered (`heldChoices`, `heldBrands` on `InquiryEditResource`) and no longer drops the inquiry's own stones on opening. Changing the service holds no stones.
- **Inquire:** a stone type switched off is off the Inquire page, its stones and filter with it, as its hint said. Stone types, edge profiles and finishes come in their admin order everywhere (display order, then name).
- **Public pages:** a showcase no longer lists stones of an archived brand. A saved card of an archived brand's product no longer links to its gone page (`brand.archived` on the card).
- **Addresses:** the public catch-all's reserved-slug exclusion works (its lookahead was anchored to the path, not the slug), so `/home`, `/overview`, `/products` and the other old addresses redirect again rather than 404. `/dashboard/home-stone/{stone}` redirects to `/dashboard/home/stones/{stone}`.
- **Seeders:** `EdgeProfileSeeder` gives stone types their edge profiles only on a new database, so a type emptied on purpose stays empty. `StoneSeeder` writes a seeded type's finishes, applications and care tips exactly as its data lists them. Alora and Calma, center tables, are seeded as Center & Side Tables.
- **Shared parts:** a select with two options of the same label tells them apart (`distinctLabels`), so typing or choosing one never picks the other. A multi-select's chips can move one place earlier, so an ordered list (a stone type's finishes) is reordered in place. A list's search box follows a search changed from outside. List pages show 10 rows, as every DataTable does. The front end's permission list mirrors every server permission, checked by `PermissionMirrorTest`.
- **Tests:** `Catalog/CatalogListTest` (every archive refusal, archived brands, case-insensitive names, the advisory guard, the furniture slug lock, the lock), `Product/StoneWriteTest` and `FurnitureWriteTest` (archived brands, the size note, update and archive audits, a failed upload's files), `Quote/QuoteEditTest` (each held stone, brand and answer), `Database/EdgeProfileBackfillTest`, `RedirectRoutesTest`, `Home/CollectionFilterTest`, `Home/ShowcaseShowTest`, `Brand/BrandArchiveTest`, `WorkspacePagesTest`, `Unit/PermissionMirrorTest`, and `tests/js/distinct-labels.test.mjs` and `inquiry-edit.test.mjs`.

# The footer speaks for the whole group

From Sir Mark's comment that the footer's Regraystone.com link and social accounts are Regray Stone's alone, while the site promotes the whole group of brands. The public footer (`components/public/public-footer.tsx`) no longer links to regraystone.com, and its row of social accounts (Instagram, Facebook, Pinterest, YouTube, TikTok, LinkedIn) is gone; the copyright keeps the ruled line along the foot to itself. The footer keeps the wordmark, the group's pages (The group, Our brands, Showroom, News, Contact, Client login) and the showroom's address, hours, numbers and email. The Contact page still lists the social accounts. Nothing to deploy.

# The Contact page is arranged like regraystone.com's

From Sir Mark's comment to follow regraystone.com/contact's arrangement for the contact details, since the other brands are reached through the one Regray team for now. The page (`pages/company/contact.tsx`) now runs, top to bottom: Nothing to deploy.

- **A photo with "Contact us"** over it (the lounge Regray finished, `/images/regray-lounge.jpg`, as on the landing page's Contact).
- **Speak with our team** (`#info`), on a light band: one line, then a tile for each phone number and the email, each with its icon, that calls or writes when tapped. Four across on a laptop, two on a tablet, one on a phone.
- **Follow us and discover the beauty of natural stone**, over the backlit onyx wall: a grid of outlined buttons, two across, one for each of Regray's six accounts with its network's mark. YouTube, Pinterest and LinkedIn marks are added to `components/social-icon.tsx` (`SocialMark`), and each of `SOCIALS` names its mark (`icon`).
- **Visit our showroom** (`#showroom`): the map, one line, the hours, the address, **Get directions** and **Book a visit**.
- **How can we help?**: the four kinds of question stay below the details, unchanged (General inquiries, Sales & quotations, Architect & designer partnerships, Supplier & business inquiries), with their anchors (`#general`, `#sales`, `#trade`, `#business`), so the menu's Contact links still land on them.

# The menu: Showroom moves into Discover, and the phone menu moves like Poliform's

From Sir Mark's comments on the public header. Nothing to deploy.

- **Showroom is a link under Discover, not a tab** (`menuItems` in `components/public/public-links.ts`). Its own tab had four links (overview, gallery, location and directions, booking a visit) to what is one page, so Discover now holds a single **Showroom** link to that page, and its line reads "Who we are, our showroom in Makati, and how to work with us." The tabs are Our brands, Discover, News and Contact, on a laptop and a phone alike.
- **The phone menu moves the way Poliform's does** (`components/public/public-header.tsx`, below 1180px): the ☰ button's three lines turn into ✕ (the middle one shrinks away to the right while the top and bottom turn, 0.3s); the menu slides down over the page on a phone and in from the right on a tablet (0.6s), and back out when closed. Each section shows a **›**: tapping it nudges the arrow on and wipes that section's description and links in over the menu from the right (0.4s), with a **‹** to go back and the section's name sliding in beside it from behind the arrow. Going back wipes them away again. The sections were expanding accordions before.
- **Keyboard and screen readers:** opening a section moves the focus to its back arrow ("Back to the menu: Discover"), going back returns it to the section's row, Escape closes the menu, and whatever is hidden (the closed menu, the menu under an open section) is out of reach. Anyone who prefers reduced motion gets no movement.
- The desktop header is unchanged apart from Showroom moving into Discover.

# The landing page's Contact is a photo, one line and a button

From Sir Mark's comment that the home page doesn't need the contact details. The landing page's **Contact** section (06) no longer lists the four kinds of question (general, sales and quotations, architects and designers, suppliers); the Contact page still holds them, with the showroom's address, hours and numbers. It is now a photo, the title, one plain line ("Have a question about a stone, a project or a visit? Our team is happy to help.") and a **Contact us** button to the Contact page. Nothing to deploy.

- **Layout:** it mirrors News above it (the text first and the photo second from a tablet, the photo on top on a phone), so the two read as a pair.
- **The photo** is a lounge Regray finished, a curved sofa and a travertine table before a backlit stone shelf: a place to sit and talk (`/images/regray-lounge.jpg`, a 375 KB JPG of the "BELO 1 (5)" PNG supplied, 1086 by 1448). A portrait photo in a landscape frame, so it is cropped (`object-[center_65%]`) to keep the shelf, the sofa and the table on a laptop and a phone.

# The landing page opens on Regray's own wall-cladding project

From Sir Mark's comment to use an actual wall-cladding project, where the text doesn't blend into the background, and to avoid AI-generated photos. The landing page's opening photo (01) is now the backlit stone wall either side of a travertine fireplace (`public/images/regray-wall-cladding.jpg`, 1448 by 1086, a JPG of the PNG supplied, 2.6 MB down to 340 KB). Nothing to deploy: it ships with the site, like the landing page's other photos.

- **The headline stays readable:** the floor and sofa under it are light, so the shade behind it is deeper than before (to 72% black at the foot, from 30% of the height, and a light shade from the left).
- **Still on `regray-hero.jpg`** (the marble living room): the signed-in Home page, the Discover menu's panel and the Saved page. Only the landing page's opening was asked for.

# The landing page's "How it works" is one poster for Regray Online

From Sir Mark's comment to remove the How it works section (three steps, each with a photo) and promote the online platform with a simple poster and simple text instead. Section 03 is now one card: a navy panel beside a photo of a finished stone kitchen (`/images/regray-stone-kitchen.jpg`, free now that the steps are gone), the photo on top on a phone. Nothing to deploy.

- **Written for Regray's clients, many of them older and not used to websites:** everyday words, short sentences, no technical terms. "Regray Online", then **See our stones from home**, then "Look at our stones, kitchens and furniture on your phone or computer. When you find something you like, send us a request and our team will help you with the rest."
- **Two big buttons** (56px tall, 17px text): **Sign up for free** (the sign-up page) and **See our stones** (Regray Stone's stones, as the old section's first button). The old section's Request a quotation button goes: a request starts from the stones, and Contact, further down, still links to sales and quotations.
- **Layout:** the card sits on white between the navy brand wall and the Showroom photo, so it reads as a poster, not a third banner. `LandingOnline` in `components/landing/landing-sections.tsx`; the three steps (`ONLINE_STEPS`) are removed.

# The landing page's News is one general photo

From Sir Mark's comment that three news cards looked uneven and messy: their photos differ in light and their titles in length, so the row never lines up. The landing page's **News** section (05) is now one general photo beside the section title, one line ("Homes and spaces we have recently finished across the Philippines.", as the News page puts it) and an **All news** button. The News page still tells each finished showcase. Nothing to deploy.

- **The photo** is three marble tiles floating on grey (`/images/regray-marble-tiles.jpg`, a 155 KB JPG of the "Floating Marble Tile Collection" PNG supplied, 1024 by 1536). It is a portrait photo in a landscape frame, so it is cropped around the tiles (`object-[center_60%]`): all three show whole, with their shadow, on a laptop, a tablet and a phone. Changing it is one line in `LandingNews` (`components/landing/landing-sections.tsx`).
- **Layout:** side by side from a tablet (the photo 7 parts to the text's 5, 5:4), the photo on top and the text centred on a phone. Not a second full-width banner, since Showroom, right above, already is one.
- **Server:** the landing page no longer reads the three latest showcases (`LandingController` drops `showcases` and its `ShowcaseService`); `LandingPageTest` now checks it sends none.

# Cucine Lube's logo in white, and re/form reads "Engineered Stone"

From Sir Mark's comments on the landing page's brands. Only the two logo images change; nothing in the code does. **Deploy: production keeps its logos on S3, so upload both once on the Brands page (Edit, Replace logo), from the files below.**

- **Cucine Lube** (`storage/app/public/brands/4e8f2a6c1d9b5f3a7c0e1b8d4f6a9c2e.png`) was the only logo in colour, a glossy red square. It is now white like the others: a white square with CUCINE LUBE cut out of it, the way Res Italia's bird is, made from the original at the same size, so it lines up as before on the landing wall, the login pages' strip, Our brands and its own page.
- **re/form** (`storage/app/public/brands/fa06348dbb0ab7454f4180f30881956c.png`) now reads ENGINEERED STONE under the name instead of SINTERED STONE (the comment's "Refrom Engendered Stone"), redrawn in the same thin spaced capitals, at the same height and centre; the name above it is untouched. The brand's tagline, description and Material fact still say sintered stone: the admin can change them on the Brands page.

# Regray Design Group: the new name, without the Beta tag

The wordmark is now **REGRAY Design Group**, set in one family the way "HAWORTH Lifestyle" is: REGRAY in medium Lexend capitals spaced wide, then "Design Group" in light mixed-case Lexend, on one baseline with the same cap height, so the two parts read as one name. It is type, no longer the `regray_logo.png` image (the collapsed sidebar keeps its round `regray_icon.png` mark). One component draws it everywhere (`components/wordmark.tsx`): the public header, the footer, the login and sign-up pages, the 404 and 403 pages, and the dashboard's sidebar, top bar and phone drawer. The red **Beta** tag is gone from all of them (`components/beta-badge.tsx` is deleted). **Deploy: production picks up the new tab title from `.env.example` when it builds; set `MAIL_FROM_NAME="Regray Design Group"` in the server's `.env.production` for the email sender name. Locally, set `VITE_APP_NAME` and `MAIL_FROM_NAME` the same in `.env`.**

- **Sizing:** the wordmark takes the font size it is given (its capitals are about 1em tall). The public header draws it at 20px from a tablet up, 17px on a phone and 15px under 360px; the sidebar and drawer at 14px, so "Design Group" fits the 256px sidebar. The dashboard's phone top bar draws it at 11px, and under 340px shows REGRAY alone, beside the account, bell and menu. Nothing scrolls sideways at 320, 360 or 390px.
- **Public header:** the desktop tabs and Login / Sign up stay. On a phone, the "Menu" / "Close" words are now a ☰ button that turns to ✕ ("Open menu" / "Close menu" for a screen reader).
- **The name elsewhere:** the footer reads "© Regray Design Group 2026" and links "Regray Design Group home"; `.env.example` sets `VITE_APP_NAME` (the browser tab's title) and `MAIL_FROM_NAME` to "Regray Design Group". **`APP_NAME` stays "Regray"**: the session cookie and the cache, Redis and Horizon prefixes are made from it, so changing it would sign everyone out and leave the queues' and cache's keys behind.

# Sales: what has been won, collected and is still owed

The **Sales** page (`/dashboard/sales`), until now an empty placeholder, shows the money side of the inquiries the reader may see, read from what they already hold: the contract total sales sets when it wins one, the quoted total, and the payments and refunds accounting records. It is read only; nothing about recording a status or a payment changes. The admin and the owner see every inquiry; **accounting sees the inquiries assigned to it** (`Inquiry::visibleTo()`), so its figures are its own, and the page says so. Nothing to deploy.

- **Period** (`?period=`, `SalesPeriod`): This month, Last 3 months, This year (the default), All time, in one row above everything; an unknown value is This year. Spans run on the studio's clock (`config('schedule.timezone')`).
- **Figures:** Contracts won (contract value and count, dated by when sales **first** marked the inquiry won, from its status history), Cash collected (payments less refunds, by the day each was received), Refunds, Win rate (won out of won and rejected in the span; "—" when neither), and, as of today whatever the span, **Still to collect** (won inquiries' contract totals less what has been paid and not refunded) and **Open quotes** (quoted inquiries sales has not won or rejected yet).
- **Cash by month** (`components/sales/cash-by-month-chart.tsx`): payments and refunds each month, always the last 12 months, as grouped columns with a legend and a readout on hover or keyboard focus (each month is a stop, read out whole). Payments and refunds are categorical slots 1 and 2 (blue, orange), checked together with the dataviz palette validator on the white surface. On a phone every other month is labelled.
- **By payment status:** every payment status with how many inquiries have it today and their contract value. **Contracts won by service:** contract value won in the span, largest first, as bars.
- **Balances to collect:** the 10 won inquiries that owe the most (inquiry, client, contract, paid, balance, payment status, last payment), each opening the inquiry; a list on a phone. **Recent payments and refunds:** the latest 8, with who recorded them.
- **Server:** `SalesReportService` builds the page from `SalesReportRepository` (`SalesReportRepositoryInterface`), whose sums come back as decimal strings ("0.00" when empty), never floats; `SalesReportRequest` reads the period.
- **Tests:** `tests/Feature/Sales/SalesReportTest.php` (each span's figures on known inquiries, the 12 months, the owing list and its order, contract value by service, a payment counted in Manila's month, accounting's own figures, an unknown period, and who may open it) and `tests/js/sales-report.test.mjs`.

# Services: the admin manages what the Inquire page offers

The admin's **Services** page (`/dashboard/services`), until now an empty placeholder, manages the service types and services clients choose from on the Inquire page, and what each service includes, is made from and asks. Everything on it is what the Inquire page already reads; nothing about how an inquiry is sent changes. **Deploy, local and production: `php artisan migrate`** (one new migration) **and `php artisan db:seed --class=RolePermissionSeeder`** (three new permissions).

- **The page** (`pages/services.tsx`): each service type is a heading (its name, Visible / Hidden, how many services, and **Add service** under it) over its services as cards two to a row (one on a phone), by display order then name, hidden ones too. A card (the shared `AdminCard`, which now takes no cover) is the name, the description, Visible / Hidden and "5 questions · 4 included · 2 inquiries", with View, Edit and Archive as the server allows. Search narrows by name or description, on the page (there are few enough to send whole). A hidden type says none of its services is offered.
- **View:** the description and badge; why a visible service is still not on the Inquire page, when it isn't (its type is hidden, or it needs stones and has no stone type); What it includes; the Questions in order, each Required or Optional with what it takes ("For the project · One of: Wood, Steel, Same as stone"); Details (type, how it reaches the client, stone types, inquiries, link name, display order, added, last updated).
- **Add and Edit** (`components/services/service-form.tsx`, `react-hook-form` and `zod`): **Service** (name, service type, description shown on the Inquire page, up to 500), **What it includes** (up to 8 lines, added, removed and moved up or down), **Stones** (Needs stones, and the stone types it is made from, required while it needs stones), **How it reaches the client** (Delivered or picked up / Installed on site), **Questions** (in order, each required or not; a stone question only for a service that needs stones), **Display** (Visible on Inquire, display order).
- **Ask another question** (`components/services/question-adder.tsx`) is **From the list** (the questions already there) or **New question**: the question, the answer it takes (Written answer, Number, Yes or no, Choose from a list) and, for a list, its choices (2 to 10). A new one shows "New" until the service is saved, when `ServiceAdminService` adds it to the list (`detail_fields`, its choices as closed `detail_field_options`) as a **project** question, audited, and other services can then choose it too. A written or number answer takes what the client types; a list takes only its choices. Stone questions stay the seeded five, since each is a column of its own. A new question may not repeat one on the list ("That question already exists. Choose it from the list."), checked on the form and on the server. The Inquire page asks it and the inquiry keeps the answer with no change to either, since both go by the question's answer type.
- **Slugs never change:** a new service's or type's slug is made from its name, numbered when taken (archived ones included), and is not on the form, because code reaches some by slug (`FurnitureCustomizationService`, the Inquire page's furniture type).
- **Service types** (`components/services/service-types-drawer.tsx`): the list, Add, Edit (name, Visible on Inquire, display order) and Archive, in one drawer. A type is archived only once none of its services is left: "Move or archive its 5 services first."
- **Archive** asks first ("It leaves this page and the Inquire page. Its 2 inquiries keep it."). It sets the new `archived_at` on `services` or `service_types` and turns `is_active` off, so everything that offers services (`Service::isOffered()`, `EloquentInquiryCatalogRepository`, `FurnitureCustomizationService`) leaves it out unchanged. The row stays; sent inquiries keep their service.
- **Routes and permissions:** `dashboard.services.store` / `update` / `archive` and `dashboard.service-types.store` / `update` / `archive`, each behind `services.view` and its own new permission (`services.create`, `services.update`, `services.archive`, the admin's), throttled by the new `service-save` limiter (20 a minute). `{id}` is a plain id looked up after the permission (`ServiceAdminController::findService()`, `findServiceType()`); an archived one is a 404. `ServiceAdminService` writes and audits each change (created, updated, archived, with the lines, stone types and questions); `ServiceRepository` reads the page; `AdminServiceResource` and `AdminServiceTypeResource` shape it.
- **Tests:** `tests/Feature/Service/ServiceAdminTest.php` (the page, permissions, adding with lines, stone types and questions in order, a new question written on the form and a client answering it, slugs, every validation rule, editing, archiving a service and a type, a hidden type, and what the Inquire page offers after each), `WorkspacePagesTest` and `RateLimitsTest` for the new routes, and `tests/js/service-admin.test.mjs`.

# Brands no longer link to their own websites

Clients buy through Regray, so the pages they see no longer send them to a brand's own site. The brand page drops its **Visit website** button and the website under "About {brand}", and **Our brands** drops each brand's **Official website ↗**. The social links stay. The website is no longer sent to those pages at all (`BrandProfileResource`, `LandingBrandResource`, and `BrandRepository::active()` no longer selects it). The admin's Brands page keeps the Website field, for staff only.

- **Tests:** `BrandFurnitureTest`, `CompanyPagesTest` and `LandingPageTest` now check the website is not sent.

# The Docker build retries `composer install` when GitHub has a bad minute

A build failed when GitHub answered a few package downloads with HTTP 504. Composer 2.10 no longer falls back to a git clone (that option is off for security and goes away in 2.11), so one bad response stopped the whole image. Nothing to do on deploy.

- **Dockerfile:** `composer install` runs up to three times, waiting 20 s and then 40 s between tries. The Composer cache mount keeps every package that already arrived, so a retry fetches only what failed. A real error, such as a lock file that can't be installed, fails all three tries and stops the build as before.

# A stone's page lists the edge profiles its type is cut with

A stone's page now shows **Edge profiles** under Finishes, chips like the finishes: its stone type's, in their order. They are set per stone type on the Stone types page, next to its finishes, applications and care tips. A piece of furniture still shows only the choices its own Inquire service asks for (a dining table its edge, finish, seats and base; "other customized furniture" only a finish), so it is unchanged. **Deploy, local and production: `php artisan migrate`** (one new migration). Nothing to reseed.

- **Database** (`2026_11_22_000009_create_edge_profile_stone_type_table`): `edge_profile_stone_type`, built like `finish_stone_type` (the type, the edge profile, the order). The migration gives every stone type every edge profile but the "advise me" one, in the list's order, so no stone page starts empty; narrow them per type on the Stone types page. `EdgeProfileSeeder` does the same for a type that has none.
- **Stone types page:** a new Edge profiles field. The Finishes and Edge profiles fields no longer offer the "advise me" choices, which a stone's page never shows, and the server refuses them there.
- **Edge profiles page:** it shows how many stone types list each one, and an edge profile a stone type lists can't be archived, as a finish can't.
- **Stone page:** `StoneRepository` loads the type's active edge profiles (not the "advise me" one), and `StoneProfileResource` sends them as `edgeProfiles`.
- **Tests:** `StoneProfileTest` and `Catalog/CatalogListTest` cover the list on the page, its order, what is left out, setting them on a stone type, and the archive refusal.

# Products: add, edit and archive stones and furniture, and the lists they are built from

The admin's **Products** page (`/dashboard/products`) is no longer a placeholder. It lists every stone and piece of furniture in one table, 10 a page: by name, searched by name, and filtered by kind, brand and status, all in the URL. The admin adds a product, edits one (its thumbnail, other photos and a stone's sizes included), turns it on or off, and archives it. The lists products are built from each have a page under Products too: stone types, sizes, thicknesses, finishes, edge profiles, furniture types, applications and care tips. In the sidebar, Products opens as an accordion of these pages. **Deploy, local and production: `php artisan migrate`** (two new migrations) **and `php artisan db:seed --class=RolePermissionSeeder`** (three new permissions). **Rebuild the front end** (new page files).

- **Permissions:** `products.create`, `products.update` and `products.archive` are new and given to the admin. Every page needs `products.view`, and each write also needs its own permission. The list pages use the same permissions as products. Writes are throttled by the new `product-save` limiter (30 a minute, `RATE_LIMIT_PRODUCT_SAVE`).
- **The table** (`pages/products.tsx`):
    - Columns: the product (its thumbnail, or a placeholder, with its name and slug), its kind, brand and type, its details (a stone's sizes, a piece's photos), a status switch, and its actions (View page while it is shown, Edit, Archive).
    - The Kind and Brand filters go into the new `extraFilters` slot of `DataTable`, before Status.
    - The list is a `UNION ALL` of stones and furniture (`ProductAdminRepository`), so one page holds both. It runs a fixed number of queries however many products there are. Archived products, and those of an archived brand, are left out.
- **Add and Edit** (one form in the large drawer, `react-hook-form` and `zod`). **Add product** first asks the kind, from a menu as wide as the button.
    - **A stone:** brand, name, slug (follows the name while adding), type, the other types it is also listed under, origin, thumbnail (required), other photos, and its **sizes**. Each size is a sub-item of one size (or "No set size") and one thickness, one of its variants, so a size cut in two thicknesses is two rows. A pair is listed once. When "No set size" is used, a size note says how big the pieces run.
    - **A piece of furniture:** brand, name, slug, furniture type, description, thumbnail (optional), other photos.
    - Its dropdowns are the new `components/choice-select.tsx`, the same height and text size as the text fields. A list of more than 8 options (brands, sizes, thicknesses as they grow) is a search field over the list instead.
    - Edit is a POST with `_method=put`. A saved photo is sent by its id, a new one as a file, and server errors show on their fields.
- **Rules** (`StoneValidationRules`, `FurnitureValidationRules`, `ProductImageRules`):
    - **Slug:** lower-case words and single hyphens, none of `ReservedSlugs`, and unique among every product of its kind, archived ones included. A stone's slug can't be a showcase's either.
    - **Name:** a stone's is unique, ignoring case.
    - **Brand and lists:** the brand can't be archived. The type must be active (or the product's own), and nothing chosen can be archived.
    - **Images:** PNG, JPG or WebP, up to 5 MB, and 12 other photos at most (`config/products.php`).
- **Writes** (`StoneAdminService`, `FurnitureAdminService`, `ProductGallery`, `PublicImageStore`) run in one transaction, and each is audited (created, updated, status changed, archived).
    - Images go under `stones/` or `furniture/` with a random name. A file a failed save stored is deleted again.
    - A replaced thumbnail or a photo taken off is deleted once the save has committed, unless some row of the catalog still uses it (`CatalogImages`).
    - A new product goes last in its brand.
    - Archiving is the soft delete: the product's page goes offline, and past inquiries keep it.
- **The list pages** (`pages/catalog-list.tsx`, one page for all eight; `CatalogList` and one definition per list in `app/Catalog/Lists`; `CatalogListController`, `CatalogListService`). Each list has a table searched by name, with what uses each item, and a drawer built from the list's fields.
    - Stone types: name, slug, description, thumbnail, and the finishes, applications and care tips its stones' pages list, in order. A brand's page now shows each stone type's tile with the type's own thumbnail, rather than the brand's first stone of that type (`BrandService::offerings()`; a furniture type has no thumbnail, so its tile keeps the first piece's photo).
    - Sizes: width × length and a unit. Thicknesses: a value and a unit. A size or thickness comes once, archived ones included.
    - Finishes and edge profiles: name, whether it is an "advise me" choice, order, and whether it is offered.
    - Furniture types: name, slug, order, and whether it is offered.
    - Applications: a name. Care tips: the tip.
    - An item can be archived only once no product or stone type uses it; the server says what does. Past inquiries keep an archived finish or edge profile.
- **Database** (`2026_11_22_000008_add_archiving_to_catalog`):
    - `deleted_at` on furniture and the seven lists that had none (stones and stone types already had it).
    - A stone's thumbnail is no longer also its first gallery photo: the copies are removed, and the rest renumbered from 0.
- **Sidebar** (`workspace-layout.tsx`): Products opens as an accordion of All products and the eight lists. It opens by itself on any of them and lights the page shown. With the sidebar folded to icons, Products links to All products. The breadcrumbs name each list.
- **Tests:**
    - `Product/ProductListTest`, `StoneWriteTest` and `FurnitureWriteTest` cover the table, its filters, every write, the rules, the files, the audit and the permissions.
    - `Catalog/CatalogListTest` covers every list's page, adding (each list), changing, the switch, duplicates, archiving and its refusal while in use, an archived finish on a past inquiry, and the permissions.
    - `WorkspacePagesTest` lists the new routes' guards.

# A piece of furniture has a gallery, and its page shows photos as a stone's does

A piece of furniture can have photos besides its thumbnail now, as a stone does, and both pages show them the same way. The thumbnail sticks beside the details from a tablet up, and opens larger on a click. With other photos, all of them show in a row below it, thumbnail first, and a click on one makes it the large one. With only the thumbnail, there is no row. **Deploy, local and production: `php artisan migrate`** (one new migration). Nothing to reseed.

- **Database** (`2026_11_22_000007_create_furniture_images_table`): a new `furniture_images` table, built like `stone_images`, with the piece, path, alt text and order (unique within a piece).
- **Model and page data:** `FurnitureImage`, and `Furniture::images()` in order. `FurnitureRepository::findActiveBySlug()` loads them, and `FurnitureProfileResource` sends them as `gallery` (`{src, name}`, the caption or the piece's name), as `StoneProfileResource` does. The gallery is the photos besides the thumbnail.
- **Seeders:** neither `StoneSeeder` nor `FurnitureSeeder` writes the thumbnail as a gallery photo any more. An optional `images` list of paths in `data/furniture.php` adds photos, and a run removes photos the data no longer lists. No piece has other photos today, so each page shows its thumbnail alone until some are added on the Products page.
- **Front end:** the new `components/product-photos.tsx` (`ProductPhotos`, and `productPhotos()`, which puts the thumbnail first and lists each photo once) is the stone page's photo column, moved out so both pages share it. It also holds the lightbox, and it starts each product on its first photo.
    - `stone-profile.tsx` looks as before.
    - `furniture-profile.tsx` now has the stone page's layout: the photo column sticks, rather than the details, at the same widths, with the photo kept square. A piece with no photo shows the chair placeholder.
- **Tests:** `FurnitureDetailTest` covers a seeded piece (its thumbnail, no other photos), photos in order with their captions or the piece's name, and the seeder removing a photo its data no longer lists. `StoneProfileTest` checks that a stone's thumbnail isn't repeated in its gallery.

# No JSON in the database: audit values and quotation cards are normalized

Regray's own tables keep no JSON now. Laravel's sessions, cache and jobs tables still store serialized data, as the framework writes them. The two places that used JSON are now plain columns and rows, with what was already stored copied across. **Deploy, local and production: `php artisan migrate`** (two new migrations). Nothing to reseed.

- **Quotation cards** (`2026_11_22_000005_store_quotation_card_snapshot_in_columns`): `messages.card_snapshot` (JSON) becomes typed columns, as a schedule card's snapshot already was:
    - the document as it was posted: `card_file_name`, `card_stored_name`, `card_size_bytes`, `card_revision`;
    - the inquiry as it was: `card_material_count`, `card_inquiry_name`, `card_reference`.

    The type CHECK requires every column but the revision on a quotation card, and none on any other message. A new `chk_messages_card_counts` keeps the size and count at 0 or more and the revision at 1 or more. `QuotationCardSnapshot::columns()` writes the snapshot, and `Message`'s `card_snapshot` attribute reads the columns back in the same shape, so the cards, the inbox preview and their resources are unchanged.

- **Audit log** (`2026_11_22_000006_store_audit_values_in_rows`): `audit_logs.old_values` and `new_values` (JSON) become rows in a new `audit_log_values` table: one row per value, with its entry, its side (`old` or `new`), its path, its type and its value as text.
    - A nested value is one row per leaf, e.g. `gallery.1` or `answers.0.value`.
    - The type (`string`, `integer`, `float`, `boolean`, `null`, or `array` for an empty list) means it reads back exactly as written.
    - CHECKs keep the side and type to those, and only a string, number or boolean carries a value. A path is unique within an entry's side.
    - `EloquentAuditLogRepository::record()` writes the entry and its rows in one transaction. `AuditLog`'s `old_values` and `new_values` rebuild the arrays from the rows, which load with the entry, so nothing that reads an audit changes. `AuditLogValue` holds the conversion both ways.
- **Both migrations** copy what is there and can be undone: `down()` rebuilds the JSON from the columns and rows.
- **Tests:** `Database/NormalizedValuesTest` checks that no JSON column is left in Regray's own tables, that an audit's values (text, numbers, flags, nulls, lists, nesting, empty lists, an enum) read back as written, and that the audit migration goes down and up without loss. `QuotationCardTest` does the same for a card's snapshot. `SchemaTest` uses the new columns and checks their constraints.

# CI fixes: import order and a type in the brand-facts migration

`composer ci:check` failed on the branch as pushed. Pint found imports out of order in 11 files the Showcase rename touched, now sorted. PHPStan found that `2026_11_22_000004_move_brand_overview_rows_into_facts` passed its facts as an array it could not prove was a list, now wrapped in `array_values()`. No behaviour changes.

# A brand's Overview is all set on the Brands page

A brand page's Overview used to add two rows of its own, **Category** (from a list in `public-links.ts`) and **See it at** ("Regray showroom, Makati City"), which the admin couldn't change. Both are now ordinary facts, set like any other on the Brands page. Regray Stone's **Based in** and **Installed** facts are removed. The one line still built by the page is **In our catalog**, a live count of the brand's active stones and furniture; the Brands drawer shows the same count. **Deploy, local and production: `php artisan migrate`** (one new migration).

- **Seed data** (`data/brands.php`): each brand's facts end with Category and See it at. Regray Stone's are Services, Category and See it at. Cucine Lube is now at the six-fact limit.
- **Migration** (`2026_11_22_000004_move_brand_overview_rows_into_facts`): brings an existing database to the same facts. It only touches these rows: a Category or See it at already there under that label is kept, a reworded Based in or Installed is left alone, and a brand with six facts gets nothing more. Running it twice changes nothing; `down()` puts the old facts back.
- **Brand page** (`pages/brand-profile.tsx`): the Overview is the brand's facts plus In our catalog, and no longer reads `BRAND_CATEGORIES`. The Our brands page still groups by those categories.
- **Tests:** `Database/BrandOverviewFactsTest` covers the fresh seed, the migration up, twice and down, and the admin's own facts being kept. `BrandFactsTest` has the new fact counts.

# Projects are now Showcases, everywhere

The admin's **Projects** page is now **Showcase** (`/dashboard/showcases`), since what it holds feeds the News page, the landing page's news and the showroom's gallery. The name changes everywhere: labels, code, routes, permissions and the database. The inquiry's own "project" (the client's job on the Inquire page) keeps its name. **Deploy, local and production: `php artisan migrate`** (one new migration; it renames in place and keeps every row, role and audit entry). **Rebuild the front end** (new page files). Nothing to reseed.

- **Labels:** the sidebar item and page title are "Showcase"; the page's buttons, empty states, drawers, form and messages say "showcase" ("Add showcase", "No showcases yet", "Showcase name", "Archive this showcase?"). On the public site the menu link and the News page's list say "Latest showcases", and About's fact says "Featured showcases".
- **Database** (`2026_11_22_000003_rename_projects_to_showcases`): `projects`, `project_images`, `project_stone`, `project_categories` and `category_project` become `showcases`, `showcase_images`, `showcase_stone`, `showcase_categories` and `category_showcase`. `project_id` becomes `showcase_id`, and `project_category_id` becomes `showcase_category_id`. Each index, constraint and id sequence is renamed to match; the names are read from Postgres, not listed by hand. Audit entries naming `App\Models\Project` (or its image or category) now name the Showcase class. `down()` undoes all of it. **The images stay under `projects/`** on the public disk, new uploads included, so every showcase image is in one folder and no stored path changes.
- **Permissions:** `projects.view/create/update/archive`, `home-projects.view` and `saved-projects.view` become `showcases.*`, `home-showcases.view` and `saved-showcases.view`. The migration renames the rows, so every role keeps what it had, and it clears the permission cache. `RolePermissionSeeder` and the `Permission` enum (`ShowcasesView`, `HomeShowcasesView`, …) match.
- **Routes:** `showcases.index` (`/dashboard/showcases`), `dashboard.showcases.store/update/archive` and `saved.showcase` (`/dashboard/saved/{stone}/{showcase}`). `/projects` and `/dashboard/projects` redirect (301) to `/dashboard/showcases`, as does `/showcases`. A showcase's own page is still `/{slug}`. `showcases` joins `ReservedSlugs`; `projects` stays reserved.
- **Code:** the models `Showcase`, `ShowcaseImage` and `ShowcaseCategory`. Each controller, request, resource, repository, service, action and validation concern is renamed the same way, e.g. `ShowcaseAdminController`, `ShowcaseCardResource`, `ShowcaseService`, `ShowShowcaseAction`, `ShowcaseValidationRules`. Also `config/showcases.php` (env `SHOWCASES_THUMBNAIL_MAX_KB`, `SHOWCASES_PHOTO_MAX_KB`), the `showcase-save` rate limiter (env `RATE_LIMIT_SHOWCASE_SAVE`), and the `ShowcaseSeeder`, `ShowcaseCategorySeeder` and `data/showcases.php` seed files. The Inertia pages are `showcases` and `showcase-profile`, and the props are `showcases` and `showcase`. On the front end: `components/showcase-card.tsx`, `lib/showcase-admin.ts`, `types/showcase-admin.ts`, `data/showcases.ts`, and the `LandingShowcase` and `ShowcaseProfile` types.
- **Tests:** `tests/Feature/Showcase/`, `Home/ShowcaseShowTest`, the `makeShowcase()` and `makeShowcaseCategory()` helpers, `tests/js/showcase-admin.test.mjs`, and every test that read the old names. `BrandFurnitureTest` now checks that a brand's page lists no showcases (it still expected projects after the change below).

# The footer spreads out on a tablet and a desktop

The phone keeps the centred single column. From a tablet up (`md`), the wordmark and the showroom's address and contact sit on the left, and the pages sit in two columns on the right. On a desktop (`lg`), the showroom takes a third column. The social accounts and the copyright run along the foot, on a thin rule, with the copyright on the right. The footer keeps its tall bottom padding at every width, so the floating "Message us" button no longer covers the copyright. Its type is a step smaller, to match the header: the page links and social accounts are 0.9375rem (the header menu's size, medium weight), as are the showroom's name and address. The copyright is 0.875rem. The wordmark is smaller too, close to the header's: 20px tall on a phone and 24px from a tablet up (it was up to 40px).

# The favicon is Regray's, not Laravel's

`public/favicon.ico` and `public/apple-touch-icon.png` were still Laravel's defaults, and browsers took the `.ico` over the Regray PNG the layout also lists. Both are now made from `images/regray_icon.png`: the `.ico` at 16, 32, 48 and 64px, and the Apple icon at 180px with its corners filled black, so a phone's home screen shows a black tile. Laravel's unused `public/favicon.svg` is removed. Each icon's URL in `app.blade.php` now carries its file's modified time (`/favicon.ico?v=…`). Safari keeps favicons in a cache of its own that a hard refresh doesn't clear, so a changed icon gets a new URL and is fetched again.

# A brand's page lists no projects, and a project no longer has a brand

A brand's page drops its **Projects** section (and its tab in the page's section menu), and its **Visit** section (the showroom photo with "Book a visit") goes too. The page is now the brand's intro, its offer, its collection and the group's other brands. A project is no longer tied to a brand: the admin's Projects form loses its optional **Brand** field, View loses its "Brand" line, and the Brands drawer loses its project count. **Deploy, local and production: `php artisan migrate`** (one new migration, which drops `projects.brand_id`; the link is lost).

- **Database:** `2026_11_22_000002_drop_brand_from_projects` drops `projects.brand_id` and its foreign key. `down()` adds it back as a nullable foreign key, empty.
- **Backend:** `Brand::projects()`, `Project::brand()`, `BrandRepository::publishedProjects()` and `BrandService::publishedProjects()` go. `BrandController` no longer sends `projects`, and `BrandProfileResource` no longer has them. `AdminBrandResource` loses `projectsCount`, `AdminProjectResource` loses `brand`, and the Projects page loses `brandOptions`. `ProjectValidationRules` and `ProjectAdminService` no longer take or audit `brand_id`.
- **Seeders:** `ProjectSeeder` and `data/projects.php` no longer set a brand (`brand_slug` is gone).
- **Front end:** in `pages/brand-profile.tsx`, `ProjectCard` and the Projects and Visit sections are removed. The `projects` prop leaves `BrandPageProps`, `brand` and `brandOptions` leave the project admin types, and `projectsCount` leaves `BrandRow`.
- **Tests:** `BrandDetailTest` checks that a brand's page sends no projects, even ones made with its stones. `BrandListTest`, `ProjectListTest` and `ProjectWriteTest` check that no brand is sent or saved. `ProjectArchiveTest` no longer checks the brand's page, and `makeProject()` sets no brand.

# "Is typing…" shows only who is really typing, and only someone who may write there

"{name} is typing…" was a whisper: the browser sent its own user id and name straight to the others on the channel, and the server never saw it. Anyone holding a thread's channel could show any name, and a support pool member looking at a Regray Team thread nobody had claimed showed their name to the client before anyone was handling it. Now the server announces typing, from the signed-in account, under the same rules as sending a message. **Deploy, local and production: restart Reverb** (`php artisan reverb:restart`), so it takes the new `accept_client_events_from`.

- **Announced by the server:** new `POST /dashboard/inbox/{conversation}/typing` (`inbox.typing`, `can:send,conversation`, the new `message-typing` limiter, 60 a minute) answers 204 and broadcasts `UserTyping` (`typing`, `{userId, name}`) to the others in the thread (`toOthers()`, by `X-Socket-ID`). The id and name are the account's own; anything the browser sends is ignored.
- **Only someone who may write now** (`MessageService::signalTyping()`): the policy's `send` (a member, not a viewer, of a group; in an inquiry's group chat, one who also reads the inquiry; never the owner), then `SupportConversationService::assertCanSend()`. On a Regray Team thread nobody has claimed, a staff member is refused (409), so no staff name reaches the client before the thread is someone's; once claimed, only the assignee is announced. A turned-off account is signed out (401).
- **No whispers on the socket:** `config/reverb.php` sets `accept_client_events_from` to `none` (it was `members`), so Reverb refuses a client event ("The app does not have client messaging enabled.") instead of relaying it. Nothing else in the app whispered.
- **The page** (`use-conversation-thread.ts`, `message-api.ts`): `signalTyping()` posts to `inbox.typing` at most every 1.5 s, as before, and ignores a refusal; the thread listens for `.typing` instead of `.client-typing`. The browser sends no name, so `Thread` no longer takes `currentUserName`.
- **Tests:** `tests/Feature/Message/TypingIndicatorTest.php` (a spoofed name is ignored, the pool before and after a claim, a non-member, a viewer, the owner and another client refused, a turned-off account, the typist's own socket left out, Reverb refusing whispers); `RateLimitsTest` for the new limit. The E2E typing test (`f-messaging` 27) passes unchanged.

# The fonts ship with the app, so a build no longer downloads them

A Docker build failed whenever `fonts.bunny.net` was down (a 504 on 2026-11-20), because the build fetched Hanken Grotesk and Lexend from it each time. The two fonts are now files in the repo: `resources/fonts/` (weights 300 to 700, Latin, `.woff2`, the same files Bunny served), loaded by `resources/css/fonts.css`, which `app.css` imports. `vite.config.ts` no longer lists them, and the layout drops `@fonts`. Nothing changes on screen.

# Projects: the admin adds, edits and archives the projects

The admin's **Projects** page (`/dashboard/projects`) is built like Brands: every project but the archived, drafts too, as cards two to a row (one on a phone), newest completed first then by name, ten a page, searched by project name, all in the URL. The admin adds a project, edits one (its thumbnail, gallery, stones and categories included) and archives one. An archived project's page goes offline everywhere; a saved stone's projects keep showing it. The Brands card and its drawer parts are now shared. **Deploy, local and production: `php artisan migrate`** (one new migration) **and `php artisan db:seed --class=RolePermissionSeeder`** (three new permissions).

- **The page** (`pages/projects.tsx`): each card (`AdminCard`, `testId="project-card"`) is the project's thumbnail (or its initials), the name, "Makati City · 2026" ("No location yet" when empty), a Published / Draft badge, its count ("2 stones · 3 photos", "No stones yet"), and View, Edit and Archive as the server allows. Skeleton cards while it reloads; "No projects yet" (with Add project) and "No projects match that search". There is no status filter.
- **Add and Edit** (one form in the large drawer, `react-hook-form` and `zod`): **Identity** (name; a slug that follows the name while adding until it is typed by hand, with the public link it makes and, on Edit, a warning that changing it changes the link), **Details** (location, the year it was completed, 1900 to 2100, an overview, and an optional brand, "No brand"), **Images** (the thumbnail, required on Add; the gallery, up to 20 photos in order, added several at a time, removed and moved up or down), **Stones** (at least one, from the active stones, shown as "Name · Brand"), **Categories** (optional), **Display** (Published on Regray). Stones and categories are picked in the new `components/multi-select.tsx` (chips over a search, on the existing Combobox). Edit is a POST with `_method=put`. A saved photo is sent by its id, a new one as a file. Server errors show on their fields, a photo's on its own row.
- **View:** the cover, name, location and year, and the badge; the Overview as paragraphs; the Gallery as thumbnails; Stones and Categories as chips (left out when empty); Details (public page, slug, brand, each image's own name and size, published on, added, last updated); Open project page (while published, in a new tab) and Edit.
- **Archive** asks first: "Archive {name}?", "It leaves this list and its page goes offline. Saved projects keep it.", "Archive project" / "Keep project".
- **Routes and permissions:** `dashboard.projects.store` (POST), `dashboard.projects.update` (PUT), `dashboard.projects.archive` (POST), each behind `projects.view` and its own new permission (`projects.create`, `projects.update`, `projects.archive`, the admin's), throttled by the new `project-save` limiter (20 a minute). `{id}` is a plain id looked up after the permission (`ProjectAdminController::find()`); an archived project is a 404. `ProjectAdminService` writes and audits each change (created, updated, archived; the audit records its stones, categories and gallery too); `AdminProjectResource` is a card. The list sends the active brands, stones and categories for the form, in a fixed number of queries however many projects there are.
- **Validation** (`ProjectValidationRules`, shared by `StoreProjectRequest` and `UpdateProjectRequest`): the columns' limits; a slug of lower-case words and single hyphens, none of `ReservedSlugs`, **no stone's** (the public catch-all `/{slug}` finds a stone first, so the project's link would open the stone), and unique among every project, archived ones included (the form says which). A brand must be active, the stones active and of a brand not archived, the categories active. A saved photo must be one of this project's own. The thumbnail and photos are **PNG, JPG or WebP, not SVG** (unlike brand images: these are photos, and an SVG can carry script), read from the bytes, up to 5 MB each (`config/projects.php`, with the gallery's 20 photos and 10,000 for the overview).
- **A photo's alt text is its file's own name**, without the extension (`kitchen-island.jpg` reads "Ginza One - kitchen-island"), on the project's public page and in View (`ProjectImage::label()`); the form asks for no description, and `project_images.alt_text`, never filled, is dropped. A seeded photo, with no file name, is numbered ("Image 2") as before.
- **Images**, by the upload rule: stored under `projects/` with a random name (`StoredFileName`), keeping the uploader's name, type and size (`projects.thumbnail_original_name`, `thumbnail_mime_type`, `thumbnail_size_bytes`; `project_images.original_name`, `mime_type`, `size_bytes`; null for the seeded projects). A new thumbnail deletes the old file first, once validation has passed; a photo taken off the gallery has its row deleted in the save and its file once the save has committed; whatever a failed write stored is deleted again (`WrittenFiles`). Archiving keeps the files.
- **Stones, categories and the gallery order** change in the project's own transaction. `project_images` holds `(project_id, sort_order)` unique, so the kept photos move to negative places first and then to their new ones.
- **Published once:** `published_at` is set the first time a project is published and kept when it goes back to a draft.
- **An archived project is gone everywhere:** archiving is the soft delete the project readers already leave out, so its page (`/{slug}`, `/dashboard/home/{slug}`) is a 404 and it leaves the landing page, its brand's page and its stones' pages. A saved stone's project page (`saved/{stone}/{project}`) still shows it, as history (`ShowProjectAction` takes `withArchived`). **Its slug stays taken:** the slug index is now a plain unique index (`idx_projects_slug`) instead of one on the projects not deleted.
- **Shared with Brands:** `components/brand-admin-card.tsx` is now `components/admin-card.tsx` (`AdminCard`, `AdminCardCover`, `AdminCardSkeleton`, with a `testId`; Brands passes `brand-card`, so its test ids are unchanged). `Detail` and `Section` move to `components/admin-drawer-parts.tsx`; `initials()` to `lib/initials.ts`; `slugify` and `SLUG_PATTERN` to `lib/slug.ts`; the image types, hints, zod rule and file line to `lib/image-upload.ts`.
- **Tests:** `tests/Feature/Project/` (the list, its order, search and paging, what a card sends, the form's options, no N+1, `actions` per permission; adding and editing, every validation rule, images stored, replaced and kept, the gallery reordered, added to and taken from, nothing left after a failed write, the first publish date; archiving and every reader it leaves, the saved stone's project keeping it), `WorkspacePagesTest` and `RateLimitsTest` for the new routes, and `tests/js/project-admin.test.mjs`. New test helpers `makeProject()` and `makeProjectCategory()` in `tests/Pest.php`.

# Brands: the admin adds, edits and archives the brands, and a brand's facts and social links live in the database

The admin's **Brands** page (`/dashboard/brands`) is built: every brand but the archived, hidden ones too, as cards two to a row (one on a phone), by display order then name, ten a page, searched by brand name, all in the URL. The admin adds a brand, edits one (its logo and thumbnail included) and archives one. An archived brand drops out everywhere a brand is read, and its stones and furniture with it. A brand's facts, what it makes and its social links move from the front end into tables of their own. Every upload in Regray is now named by one shared helper. **Deploy, local and production: `php artisan migrate`** (two new migrations; the second copies the six brands' facts, what they make and their social links) **and `php artisan db:seed --class=RolePermissionSeeder`** (three new permissions).

- **The page** (`pages/brands.tsx`, `components/brand-admin-card.tsx`): each card is the brand's thumbnail with its logo centered on it, without a chip (or, with no thumbnail, the logo, else its initials, on a muted ground), the name and tagline ("No tagline yet" when empty), a Visible / Hidden badge, its catalogue ("75 stones · 6 furniture", "No products yet"), and View, Edit and Archive as the server allows. The name, and the cover with the mouse, opens View. Skeleton cards while it reloads; "No brands yet" (with Add brand) and "No brands match that search". Search, paging and `useDataTableQuery` are the shared list parts; there is no status filter.
- **Add and Edit** (one form in the large drawer, `react-hook-form` and `zod`): **Identity** (name; a slug that follows the name while adding until it is typed by hand, with the public link it makes and, on Edit, a warning that changing it changes the link; a tagline with a live count), **Images** (`components/image-field.tsx`: pick or drop, a preview from an object URL revoked on change and unmount, Replace, Remove; the logo required on Add, the thumbnail optional and removable), **About** (description, website), **Brand facts** (up to 6 label / value pairs, added, removed and moved up or down; up to 8 "What it makes" tags in `components/tag-input.tsx`, Enter or a comma to add), **Social media** (one link per network, chosen from Facebook, Twitter, X, Instagram and TikTok; a network already used is greyed out in the others' menus, and Add link is hidden once all five have one), **Display** (Visible on Regray, display order). Edit is sent as a POST with `_method=put`, since a PUT can't carry files, and `remove_thumbnail` takes the thumbnail off. Server errors show on their fields, a fact's on its own row.
- **View**: the cover (the logo centered on the thumbnail, as on the card), name, tagline and badge; About as paragraphs; Facts and What it makes (left out when there are none); Details (public page, slug, website as its domain, its social links as their icons, display order, catalogue and project counts, each image's own name and size, added, last updated); Open brand page (while it is visible) and Edit.
- **Archive** asks first, saying what goes with it from the brand's counts ("Its 75 stones and 6 pieces of furniture are hidden from the catalogue too. Saved items and past inquiries keep them."): "Archive brand" / "Keep brand".
- **Routes and permissions:** `dashboard.brands.store` (POST), `dashboard.brands.update` (PUT), `dashboard.brands.archive` (POST), each behind `brands.view` and its own new permission (`brands.create`, `brands.update`, `brands.archive`, the admin's), throttled by the new `brand-save` limiter (20 a minute). `{id}` is a plain id looked up after the permission (`BrandAdminController::find()`), not the slug binding, which finds only a visible brand; an archived brand is a 404. `BrandAdminService` writes and audits each change (new `AuditEvent` use: created, updated, archived); `AdminBrandResource` is a card.
- **Validation** (`BrandValidationRules`, shared by `StoreBrandRequest` and `UpdateBrandRequest`): the columns' limits; a slug of lower-case words and single hyphens, unique among every brand, archived ones included (an archived brand's slug can't be reused, and the form says so), and none of the names Regray keeps for its own pages, now one list in `App\Support\ReservedSlugs` that the public catch-all route reads too; a logo and thumbnail as PNG, JPG, WebP or SVG, read from the bytes, up to 2 MB and 5 MB (`config/brands.php`); a website gets `https://` when it is left off; up to 6 facts (label 40, value 120) and 8 tags (40 each, no repeats). The database refuses more than 6 facts or 8 tags too.
- **Every upload:** `App\Support\StoredFileName::for()` names each stored file by a UUID and the extension read from its bytes, never the uploader's own name. It replaces `InquiryFile::storedNameFor()` and the message attachments' own copy, so inquiry files, status-update files, message attachments and brand images all use it. A brand image keeps its uploader's name, type and size on the row (`logo_original_name`, `logo_mime_type`, `logo_size_bytes`, and the same for the thumbnail; null for the six seeded brands). Replacing an image deletes the old file first and then stores the new one, once validation has passed; removing the thumbnail deletes its file; an edit without a new image leaves it alone; and whatever a failed write stored is deleted again (`WrittenFiles`). Archiving keeps the files.
- **Facts, what it makes and social links, as rows (no JSON):** three tables, one row per item, in the page's order (`sort_order` from 0): `brand_facts` (label, value), `brand_makes` (name) and `brand_socials` (platform, url), with models `BrandFact`, `BrandMake` and `BrandSocial` and `Brand::facts()`, `makes()` and `socials()`. The database holds the limits too: `sort_order` is unique per brand and below the limit (6 facts, 8 tags, 5 links), a tag is unique per brand whatever its case, a network is unique per brand, and `platform` is one of the five. A save swaps a brand's rows for the form's, in the brand's own transaction (`Brand::replaceDetails()`, which `BrandSeeder` uses too); deleting a brand deletes them. `Brand::details()` gives them as lists to the pages and the audit log. The facts and tags were `BRAND_DETAILS` in `public-links.ts`; they are now in `database/seeders/data/brands.php`, which the migration copied into the six brands. `BrandProfileResource` sends them and `pages/brand-profile.tsx` reads them, and `BRAND_DETAILS` is gone.
- **Social links:** the networks are `App\Enums\SocialPlatform` (Facebook, Twitter, X, Instagram, TikTok) and nothing else. Each link must be on its network's own site, subdomains included (`facebook.com` or `fb.com`; `twitter.com` or `x.com` for either Twitter or X; `instagram.com`; `tiktok.com`), checked in the form (`isSocialLinkFor`) and on the server (`SocialPlatform::owns()`), and it gets `https://` when that is left off. A brand's page shows its own links, each with its network's icon (`components/social-icon.tsx`, which has all five), labelled "{Brand} on {Network}", and shows none when it has none. Every brand's page used to show Regray's own Facebook, Instagram and TikTok, so the six seeded brands start with those; change each brand's on the Brands page.
- **An archived brand is gone everywhere** (`brands.archived_at`, indexed with the display order for the list): `Brand::active()` now leaves archived brands out, which takes them off the brand pages (404 through `Brand::resolveRouteBinding`), the landing page, Our brands, the public header and footer, the home page, the Inquire brand question and its stone filter, "More from the Regray Group" and the company facts. `Stone::active()`, `Stone::offeredFor()` and `Furniture::active()` leave out an archived brand's products, which takes them off the catalogue, search, the product pages (404), their old addresses and the Inquire flow; `StoreInquiryRequest` refuses them too. **Saved items and past inquiries keep showing them:** the saved lists read a product's own flag only (`SavedStoneRepository`, `SavedFurnitureRepository`), and an inquiry reads its own stones. A hidden brand is as before: its products stay, it has no page.
- **Tests:** `tests/Feature/Brand/` (the list, its order, search and paging, `actions` per permission; adding and editing, every validation rule, images stored, replaced, removed and kept, nothing left after a failed write, an SVG; archiving and every reader it leaves, saved items and past inquiries keeping them; the six brands' facts and social links on their pages; every limit the database holds; `StoredFileName` reading the bytes), `WorkspacePagesTest` and `RateLimitsTest` for the new routes, and `tests/js/brand-admin.test.mjs` for the slug, tag, social link and wording helpers.

# Real-time chat only reaches those who may read the conversation now

A chat channel is authorized once, when it is joined (and again on a reconnect), never in between, so a connection opened before someone lost access (an inquiry no longer theirs, a Regray Team thread claimed by someone else, an account turned off) kept receiving every message broadcast after. Now the channels carry no message content, and access is checked every time content is fetched.

- **Ids only** (`MessageCreated`, `MessageUpdated`): `message.created` sends `{messageId, needsFetch: true}` for every kind of message (text and system ones used to travel whole), and `message.updated` / `message.removed` send `{messageId}`. No body, sender or attachment is on the channel.
- **Fetched under the policy:** the open thread (`use-conversation-thread.ts`) fetches what is new (`inbox.thread`, `after`) and an edited or removed message by id (new `GET /dashboard/inbox/{conversation}/messages/{message}`, `inbox.message`, `can:view,conversation`; a removed message comes back as its tombstone, one of another conversation is a 404). The incoming-message notice and clearing the sender's typing still happen, once per message. A 403 leaves the thread with a notice: who is handling it now for a Regray Team thread, otherwise "You no longer have access to that conversation."
- **Channels** (`routes/channels.php`): each rule also requires an account that may still sign in (`canSignIn()`), besides `EnsureAccountActive`, which signs a turned-off account out before `/broadcasting/auth` runs. A reconnect joins the channels again, so it is authorized again, and catches up over HTTP.
- **Attachments:** still served only through the download route, which asks the conversation's policy each time (S3 links expire after 5 minutes); now `Cache-Control: private, no-store`, so the browser keeps no copy to show without asking.
- Still on a thread's channel, as before: read receipts (`pointer.moved`: a name and message ids), claims (`support.claimed`: the assignee's name, already told to the pool) and the typing whisper (a name).
- **Tests:** `tests/Feature/Message/RealtimeAccessTest.php`; `MessageAttachmentsTest` checks `no-store`.

# Deleting an account with records says why, instead of a server error

Deleting one's own account (Account & Security) used to sign the reader out and then hit a 500 when the database refused, because an inquiry, booking or lead still pointed to the account. Now the account is kept, the reader stays signed in, and they are told why in plain words; nothing technical is shown.

- **The rule** (`AccountDeletionService`): an account can be deleted only when none of the records the database protects (its RESTRICT foreign keys to `users`) point to it: as a client, their inquiries, bookings (schedules), leads and client record; as staff, the inquiries they handle or own and the leads they hold (`UserRepository::deletionBlockers()`). The data and its restrictions are unchanged.
- **The message:** a client is told "Account deletion is currently unavailable because your account has existing inquiries or bookings associated with it. Please contact our support team for assistance."; staff, that their account is linked to inquiries or leads they handle, and to ask an administrator.
- **Up front** (`components/delete-user.tsx`): when the account cannot be deleted, the Delete account panel says so instead of offering the button: the message, what holds it ("5 inquiries · 5 bookings · 1 lead"), that these have to be resolved under the account deletion policy, and, for a client, **Contact support** (their Regray Team inbox, or the support email without one). Account & Security sends it as `accountDeletion`.
- **Deleting** (`ProfileController::destroy()`): the password is checked first, as before; then the rule; then the account is deleted, and only then signed out (`logoutCurrentDevice()`, since `logout()` would save the deleted user back while renewing its remember token). Should the database still refuse (a record made since the page opened), the refusal is reported to the log and the reader gets the same message on the form (`account`).
- **Tests:** `tests/Feature/Settings/AccountDeletionTest.php`.

# The Inquire page takes the new design

The Inquire page (`/dashboard/quote/inquire`, `/dashboard/inquiry/inquire`, and editing a request) is restyled after the Inquire design. Only the look changes: every question, rule, button name, saved draft and request is as before.

- **Top** (`pages/inquire.tsx`): the title in the heading face over its line, and "Answers saved" while a new request's questions are open (the draft is kept as it is answered). **Progress** (`inquiry-stepper.tsx`): the two steps side by side, each over a rule that turns black once reached, with a circle (a tick once passed), "Step N" and its name; phones keep the one line "Step 1 of 2 · Your request".
- **Questions** (`inquiry-question.tsx`): the number in a white circle while open, a black circle with a tick once answered, the title in the heading face, and more room around each. The bar at the bottom has square buttons.
- **Brands** (`inquiry-brand-question.tsx`): each card is the brand's logo on navy with its name under it, and a tick in the corner, filled once picked (No preference shows a shuffle icon).
- **What you need** (`inquiry-service-question.tsx`): what the service includes sits beside the dropdowns from tablets up, in a grey panel with a black left edge, the service's name over it and its points as dashes.
- **Stones:** "Not sure which stone yet?" in a dashed box (Help me choose shows a tick once pressed), the filter tabs as bordered buttons, and each stone card (`stone-card.tsx`) with a tick circle in its picture's corner.
- **Review** (`inquiry-review.tsx`): square cards, the project's name in the heading face, black section labels with square Edit buttons, and each answer as a two-column row.
- Left out of the design, as features rather than looks: its side summary with a second Send button, the Best seller tag (the stones on this page carry none), and a fixed grid of stones (the row still scrolls and loads more).

# Accounts: the admin manages who can sign in, and every list page shares its parts

The admin's **Accounts** page (`/dashboard/accounts`) is built: the **staff** accounts the admin manages (never an admin or a client), without the archived, newest first, ten a page, searched by name or email and filtered by Active / Inactive, all in the URL. The admin adds **staff** accounts (never an admin or a client) on a temporary password set only on the server, which the new staff member must replace on their first sign-in; edits a name, email or a staff account's role; turns an account on or off; and archives one. A deactivated or archived account can't sign in, by password or Google, and is signed out on its next request. Along the way the list-page parts are pulled into shared components, and every DataTable shows a fixed 10 rows. **Deploy, local and production: `php artisan migrate`** (one new migration) **and `php artisan db:seed --class=RolePermissionSeeder`** (three new permissions).

- **The page** (`pages/accounts.tsx`): Full name (initials avatar), Email, Role (short names: "Sales", "Technical"), a Status switch, and View / Edit / Archive, packed a little tighter. Add, Edit and View open in a right-side drawer; View has an Edit button that switches the same drawer over; Archive asks first ("Archive {name}?", "Archive account" / "Keep account"). The Add drawer shows the default password read-only, with a hint to share it; the form never sends it. Empty states: "No accounts yet", and "No accounts match that search" while a search or filter is on. Server errors show on their fields; a refusal (yourself, the last admin) is a toast, and the switch flips back.
- **Shared components:** `PageHeader` (`default` and `action` variants; `PageHeading` is now a thin wrapper around it, and Accounts, Leads and Inquiry use `PageHeader`); `DataTableToolbar`, `DataTableSearch` (300 ms debounce), `DataTableFilter` and `DataTablePagination`, which `DataTable` is now built from with its props unchanged; `useDataTableQuery`, the one query helper for search, filters and paging (it keeps the other query values and resets to page 1), so Leads and Inquiry drop their own status-filter reloads; `RowActions` gains `archive` and `maxInline` (default 2; Accounts passes 3); `StatusToggle` on a new `ui/switch` (`@radix-ui/react-switch`), whose off state is a grey track with a grey knob on the left and which writes "Active" or "Inactive" beside it; `ui/sheet` (a right-side drawer on Radix Dialog) and `FormDrawer`, which can't be closed while saving and opens on its first field; `StatusBadge`.
- **Paging:** `pageNumbers` shows the first two, the last two, and the current page with a neighbour each side (plus the third from an end near it), and a single skipped page instead of an ellipsis: `1 2 3 … 9 10`, `1 2 … 5 6 7 8 9 10`. Every DataTable is a fixed 10 rows a page, front end (`DEFAULT_PAGE_SIZE`) and back end (`DataTableRequest::perPage()`); `?perPage=` is ignored.
- **Routes and permissions:** `accounts.store` (POST), `accounts.update` (PUT), `accounts.status` (PATCH), `accounts.archive` (POST), each behind `accounts.view` and its own new permission (`accounts.create`, `accounts.update`, `accounts.archive`, the admin's), throttled by the new `account-save` limiter (20 a minute). `{user}` is a plain id looked up after the permission; an admin's, a client's or an archived account is a 404, since the page only manages staff. `password.change` / `password.change.update` (GET / PUT `/dashboard/password/change`), behind `auth` only.
- **Roles:** `Role::staffRoles()` (every role but admin and client) is what the role field validates against and what the page offers (`assignableRoles`). Each new account gets exactly one Spatie role (`assignRole`) and a role change `syncRoles`, so permissions always come from the role's bundle in `RolePermissionSeeder`. **A profile is a client's own:** staff have no phone, company or address, so no `user_profiles` row is made for them, and `UserProfile` refuses to be created for anyone but a client, wherever from.
- **The temporary password:** `config/accounts.php` → `default_password` (`ACCOUNTS_DEFAULT_PASSWORD`, `Regray100$` by default). `AccountService::create()` sets it and `must_change_password`; nothing in the request can. The new account gets the normal verification email.
- **First sign-in:** `EnsurePasswordChanged` sends a user with `must_change_password` to **Set your password** (`pages/auth/change-password.tsx`) from every page: a redirect (303 for a non-GET), or a 403 for JSON. Log out, email verification and the two-factor challenge still work. The new password can't be the temporary one. Setting it, changing it from Account & Security, or a Forgot password reset clears the flag and sets `password_changed_at` (`User::markPasswordChanged()`).
- **Database** (`2026_11_20_000001_add_account_state_to_users`): `users.is_active` (default true), `deactivated_at`, `archived_at`, `must_change_password` (default false), `password_changed_at`, and an index for the list. An archived account keeps its email, which stays unique, so **an archived email can't be reused** by a new account; the form says so.
- **Signing in:** `Fortify::authenticateUsing` refuses a deactivated or archived account with "This account has been deactivated." once its password is right; `SocialSignInService::assertCanSignIn()` does the same for Google; `EnsureAccountActive` signs out a signed-in account that is turned off, on its next request (401 for JSON).
- **Guards** (`AccountService`, since the admin's `Gate::before()` passes every policy): no one turns off or archives their own account or the last active admin. The page never reaches an admin's account, so these hold behind it. `AccountResource` sends each row's `actions` and `canToggleStatus` from the permissions and these guards.
- **Audit:** create, update, status change and archive are written to `audit_logs` (new `AuditEvent::Archived`), with who did it, the before and after, IP and user agent.
- **"Walk-in" is now "Direct", and "Regray account" is "Platform"**, wherever a person reads it: the booking picker on Schedule (**Platform / Direct**), the appointment details, the Inquire modal ("Direct", "Direct · Owner: …"), the inquiry card ("Direct client"), New group ("For a direct inquiry"), the staff notifications ("a direct client") and the error messages. URLs, route names and test ids keep `walk-in`.
- **Local Docker image:** GD (JPEG, PNG, WebP, FreeType) in the local image only, behind the `COMPOSER_DEV` build arg `docker-compose.override.yml` already sets, for the tests' `UploadedFile::fake()->image()`. The production image is unchanged. Rebuild locally with `docker compose --env-file .env.docker up -d --build`.
- **Tests:** `tests/Feature/Account/` (list, create, update, status and archive, guards, access, sign-in, first password, client-only profiles), Google cases in `GoogleSignInTest`, `WorkspacePagesTest` and `RateLimitsTest` for the new routes, `LeadsPageTest` now expects 10 rows whatever `perPage` asks, `InquiryDashboardTest` adds accounting and logistics only once sales has won (as `inquiry_handlers_guard()` requires; the file had stopped running at all without GD, which hid it), and `tests/js/dashboard.test.mjs` for `pageNumbers`, `splitRowActions` with a threshold and `nextQuery`.

# The Profile page is redesigned

The Profile hub (`/dashboard/profile`) is redesigned after Sir Mark's reference, in the app's own style, with only what the system holds.

- **Header** (`pages/profile/index.tsx`): "My Profile", then who is signed in: their initials, name, email (with a mark when verified), the phone and company they gave and, for staff, their role, with **Edit profile** opening Account & Security. Beside it, **Loyalty & Rewards**, coming soon.
- **Account:** Profile Details, opening Account & Security.
- **Activity**, three cards in this order: **Quotations** with how many are open ("5 Active": under the Quote list's Pending or In progress tabs) and View quotations, for those with the Quote list; **Transaction History** and **Warranties**, both Soon.
- **Schedule & Locations:** Schedule, and Delivery Addresses with "★ Default" when the reader has a default address. **Saved & Preferences:** Saved Items (with what is saved) and Settings. **Feedback:** Report a Bug, Soon. Each door shows only for those who may open it, as before.
- **Data** (`ProfileSummaryAction`, sent as `summary`): `phone` and `company` from the user's profile; `openQuotations` (`InquiryRepository::countOpenForClient()`) and `hasDefaultAddress`, each null for a reader without that page.
- **Soon** doors still only say "coming soon"; Points is now the Loyalty & Rewards card. Help & Support and Switch account on Settings carry the same Soon tag.
- **The hub rows** (`components/hub-rows.tsx`), shared by Profile, Settings and Account & Security, sit in bordered boxes with each icon in a grey circle, take an optional `tag`, and a section may set its rows side by side (`grid`).
- **Tests:** `tests/Feature/Settings/ProfileHubTest.php`.

# Every brand's page is redesigned

A brand's page (`/brands/{brand}` and its `/dashboard` twin) is rebuilt after the Brand Detail design, for all six brands, with only what the system holds: no invented catalogs, PDFs or products.

- **Layout** (`pages/brand-profile.tsx`): the brand's photo with a breadcrumb back to the brands, its logo, tagline, Visit website (when it has one) and Regray's Facebook, Instagram and TikTok; a sticky bar of the page's sections (it marks the one being read) with Request a quote; **About** (its description and website) beside its facts; **What we offer**; **Our Collection**; **Projects**; **See {brand} in person** (the showroom's address and hours, Book a visit and Request a quotation); and **More from the Regray Group**, the other brands' logos. A section with nothing to show, and its place in the bar, is left out. A guest's Book a visit opens the Showroom page and Request a quote goes through Login.
- **Facts** (`BRAND_DETAILS` in `public-links.ts`): where it is made, founded and so on, each restating the brand's own description, then its categories (as Our brands groups it), what it has in the catalog (counted: "75 stones · 6 pieces of furniture", or "Coming online soon") and where to see it.
- **What we offer** (`BrandService::offerings()`, sent as `offer`): each stone and furniture type the brand's active products come in, with how many and a photo of one of them; a card opens the collection filtered to that type. A brand with no products online yet lists what it makes instead (from `BRAND_DETAILS`), with Book a visit and Request a quote.
- **Projects** (`projects`): up to four published projects of the brand or made with its stones, latest first (`BrandRepository::publishedProjects()`).
- **Our Collection** loads its next page on **Show more** instead of on scroll, so the sections under it stay in reach; its search, filters and saving are unchanged. Brands with no products online skip it.
- The brand logos' sizes are shared by the landing page's brand wall and the brand page (`BRAND_LOGO_HEIGHT`).
- **Tests:** `tests/Feature/Home/BrandDetailTest.php`.

# Walk-in inquiries are owned, and only their own people read them

A walk-in's inquiry (a `direct` client record, no account, no lead) now has **one owner**, a sales user (`inquiries.owner_user_id`), and is read only by its owner, its handlers, the marketing member who opened it, the admin and the owner role. Everyone else gets a 404 by reference. Two inquiries on one walk-in may have different owners. **Deploy, local and production: `php artisan migrate:fresh --seed`** (the original migrations were edited; no backfill).

- **Opening one:** sales owns what it opens and is its sales handler from the start. Anyone else (marketing) names the sales owner on the Inquire page after taking the walk-in down (`ownerId`; the page lists the sales members as `walkInOwners`), and keeps access through `created_by`. Sales starts at negotiation, as before.
- **A walk-in on file:** when the phone or email is already a walk-in's, `POST /dashboard/inquiry/direct-clients` returns that record (`id`, `name`, `fullName`, `company`, `kind`; `company` is always null, as client records keep none) with `existing: true`, and the new inquiry goes ahead on it. Any staff member who may open an inquiry may open one on any walk-in record; its staff read the record's name, phone and email, never its other inquiries. A record id that does not exist, or is an account's, is 404.
- **Assigning** (`POST /dashboard/inquiries/{reference}/handlers`, `WalkInInquiryService`, `InquiryPolicy::assign()`): only adds, never moves or removes. Technical: by the owner or the marketing member who opened it, any number. Accounting and logistics: by the owner, one of each, once sales is won. The details page shows a **Walk-in client** card (name, phone, email, owner) with an Assign control for each role the reader may add from now, and nothing where they may not. The person assigned is notified.
- **Marketing's decision** (`POST /dashboard/inquiries/{reference}/decision`): `InquiryStatusService::decide()` takes a walk-in's inquiry from the marketing member who opened it: won is recorded; lost cancels it and its visits, as on a lead. Shown on the same card. An inquiry on a lead is decided from the Leads page, as before.
- **Visibility:** `StaffVisibility::$ownedInquiries` (sales, `Role::seesOwnedInquiries()`), in `Inquiry::scopeVisibleTo()` and `isVisibleTo()` alike, beside the existing clauses. Edit, status, job order, files, group chat and assignment all look the inquiry up through that scope and InquiryPolicy.
- **Notifications:** a walk-in's inquiry is told only to its owner, handlers, the marketing member who opened it, the admin and the owner role, assigned or not; it never falls back to every marketing and sales user. The owner is told when someone else opened it for them.
- **Walk-in group chat:** Inbox → New group asks **From a lead** (as before) or **For a walk-in inquiry**: one the creator reads, won by sales, with no group yet, whose walk-in has made a Regray account with the same phone (profile phone, compared as contacts are stored) or email. The client member is that account, found by the server; the sales member is the owner; the creator picks technical. The inquiry stays the walk-in record's (`client_id` stays NULL). `GET /dashboard/inbox/walk-in-inquiries`, `POST /dashboard/inbox/groups/walk-in`.
- **Database rules:** `owner_user_id` is a nullable FK (restrict on delete); `chk_inquiries_owner_walk_in` allows it only on a walk-in (a client record, no account, no lead); the `trg_inquiries_owner` trigger holds it to a sales user and refuses to change it once set. `trg_inquiry_handlers_guard` refuses, on every inquiry: a handler who holds none of sales, technical, accounting or logistics; on a walk-in, a sales handler other than its owner; accounting or logistics before sales is won (or `for_refund`, which only follows won); a second accounting or logistics handler; moving a handler row. A group's sales member adding accounting and logistics before won is now refused with a message, as the trigger would.
- **Seed:** the walk-in inquiry INQ-1062 is owned by Maria (sales), who opened it.
- **Tests:** `tests/Feature/Inquiry/WalkInOwnershipTest.php`.

# The stone page puts the photo beside its details

A stone's page (`/brands/{brand}/stones/{stone}`, its `/dashboard` twin, and its Saved and old flat doors) drops the full-width photo banner for the furniture page's layout, with only what the catalog holds.

- **Layout** (`pages/stone-profile.tsx`): a breadcrumb (brand, stone type, the stone) with the previous and next stones of its brand and type; the photo at its own portrait shape (no wider than 32rem on large screens, click to see it large, and any other photos as thumbnails under it) beside its type and brand, its name, Best Seller, the type's description, stone type and origin, the available slabs (each size with its thicknesses) and the finishes; **Ask a quote** and **Save** together, and "Prefer to see the slabs in person? Book a showroom visit". Below: **Applications** and **Care & maintenance** side by side, **Used in** (the published projects the stone was in, up to three) and **More {type}** (up to four others of the type) with View all. On phones a bar at the bottom keeps Ask a quote and Save in reach; a guest's go through Login.
- **Data:** every door renders through `RendersStoneProfile` (`app/Concerns`), which adds `previous`, `next`, `related` and `projects` (`StoneService::surroundings()`, `StoneRepository`).
- **The furniture page's choices are shorter:** each row of **Made to your choice** shows its first two choices and "+N more", which shows the rest ("Show less" folds them again). A row that would hide only one choice shows them all.
- **The floating heart and Ask a Quote are gone:** both profiles draw their own Save and Ask a quote, so the workspace's floating heart and `components/ask-quote-button.tsx` are removed, with `components/profile-facts.tsx`, which nothing uses any more.

# The furniture page shows what a client may choose

A piece of furniture's page (`/brands/{brand}/furniture/{furniture}`, and its `/dashboard` twin) is redesigned after the Furniture Detail design, kept minimal: only what the catalog really holds, with no invented specifications, gallery, care notes or PDFs.

- **Layout** (`pages/furniture-profile.tsx`): a breadcrumb (brand, furniture, the piece) with the brand's previous and next pieces; the photo, square, beside its type and brand, its name and description; **Made to your choice**; **Ask a quote** and **Save** together, and "Made to order. Prefer to see the slabs first? Book a showroom visit"; then **More {type}**, up to four other pieces of the same brand and type, and View all. On phones and tablets a bar at the bottom keeps Ask a quote and Save in reach. A guest's Ask a quote and Save go through Login, and Book a showroom visit opens the Showroom page.
- **Made to your choice** (`FurnitureCustomizationService`): what the Inquire page's service for the piece's type offers: its stone types (and Browse the stones), and its piece questions with their answers: table base, edge profile and finish (their active, non-advisory ones), and seats as a range ("2 to 12"). The project area is left out. A furniture type and its services are linked by slug (`SERVICES_BY_TYPE`), as the schema has no link between the two.
- **Neighbours and related** (`FurnitureService::neighbours()`, `related()`, `FurnitureRepository`): the brand's active pieces in catalog order, and others of the same type.
- **Save:** the page draws its own Save, so the workspace's floating heart is now a stone profile's only.

# Saving and unsaving a stone works again

With the routes cached (`artisan optimize`, as the containers and production run), saving or unsaving a stone did nothing: the stone profile's old address, `Route::redirect('saved/{stone}', …)`, answers every method, so it took the `PUT` and `DELETE` on the same address and answered them with a 301. Uncached (tests, `artisan serve`) the later routes replaced it, which is why the tests passed. The redirect is now GET only, and goes to `/dashboard/saved/stones/{stone}` (it pointed at a relative `saved/stones/…`, one level too deep). `RedirectRoutesTest` fails any redirect that shares its address with another route. Furniture was not affected. **No migration.**

# Brands first, delivery by service, an address book with a map, and staff address entry

The Inquire flow now opens on **Which brands would you like?**, asks how the work is got by what the service is, and takes every address as real Philippine places (PSGC codes) instead of a free-text location. Clients keep an **address book**; staff type the address with the same picker. **Deploy, local and production: `php artisan migrate:fresh --seed`** (the migrations and seeders were edited in place, and the PSGC tables are seeded), then set the Mapbox token below and **rebuild the images** (the token is baked into the frontend build).

- **Brand question** (first, before What do you need?): a card for each active brand (logo and name, in the home page's order) and **No preference**, which excludes the brands. Required; it never limits the services. Stored in `inquiry_brands` (pivot) and `inquiries.brand_no_preference`. Shown in drafts, edit mode, Review, and the client and staff inquiry details. The stepper still has two steps. Staff are asked it too.
- **Brand filter on the stones:** follows the brand question. It offers only the brands the project chose (every active brand with No preference), any number, starting at all of them ("All chosen brands"); the stones are asked for those brands even with none picked. Changing the answer trims the filter, reloads the stones and takes off picked stones of a brand no longer chosen, saying which on the stones question. A chosen brand with no stones for the service says so ("No stones from the brands you chose"), pointing to Help me choose. The server refuses a stone outside the chosen brands ("That stone isn't from the brands you chose."). The tabs read All, Saved, Best Seller, All first. Filtered on the server and kept across pages; ANDs with the tabs, the type and the search; its own empty state. The query parameter is **`stone_brands[]`**, not the `brands[]` the spec named, to sit with the page's other stone filters (`stone_tab`, `stone_type`, `stone_search`).
- **`services.fulfillment`:** `delivery_or_pickup` asks **Delivery or Pickup**; Delivery needs a **Delivery address**, Pickup hides it and sends none. `installed` (slab supply and installation, installation only, countertop and backsplash, wall cladding, flooring, staircase, kitchen islands, lavatories) asks no method and needs an **Installation address**; `delivery_method` stays NULL and a method sent for it is refused. The server reads the fulfillment from the service, never the request. Changing the service clears a method that no longer applies. Pages and emails say "Pickup", "Delivery to {address}" or "Installation at {address}".
- **PSGC data:** `ph_regions`, `ph_provinces`, `ph_cities`, `ph_barangays`, `ph_postal_codes`, seeded from `database/seeders/data/psgc/*.csv` (`PhAddressSeeder`, right after `RolePermissionSeeder`; sources, licence and refresh steps in the folder's README). `config('inquiry.locations')` is gone. Searches under `/api/ph/{regions,provinces,cities,barangays,postal-codes}` (signed-in users, `throttle:ph-address-search`, 120/min); a fully typed "City", "City of" or "Barangay" no longer stops a match.
- **Address picker** (`components/address/address-picker.tsx`): ARIA comboboxes for Region → Province (skipped where the region has none) → City/Municipality → Barangay → Postal code (picked when the city has one). Changing a level clears those under it; only PSGC codes are sent, and the server takes the names from its own tables. Before the fields (on their left from `lg`, above them below it), a **Mapbox GL** map kept to the Philippines with a draggable pin, a search box (Geocoding v6, `country=PH`) and **Use my current location** (with a message when it is refused or outside the country); the pin and the fields follow each other, and the pin's lat/lng is stored. Mapbox never names a PSGC region (its "region" is the province, or the city itself in Metro Manila), so a point on the map is read on the server (`GET /api/ph/resolve`, `ResolveMapPlaceAction`): the city first, by name in any region, telling cities of one name apart by the postal code and then the province; the region and province are the city's, then the barangay is matched within it. A level that matches nothing is flagged for the reader to pick, and a failed lookup says so instead of leaving the fields blank. The map is lazy-loaded in its own chunk; with no token or no WebGL the comboboxes work alone.
- **Mapbox token:** `MAPBOX_PUBLIC_TOKEN` (a public `pk.` token, restricted to the site's URLs in Mapbox) and `VITE_MAPBOX_PUBLIC_TOKEN="${MAPBOX_PUBLIC_TOKEN}"` in `.env.example` and `.env.docker.example`; Compose passes it to the image build as `VITE_MAPBOX_PUBLIC_TOKEN`.
- **Addresses page** replaces Client Information (`/dashboard/profile/addresses`, `profile.addresses.*`, permission `profile-addresses.view`, writes throttled by `address-book-save`, 20/min): up to **5** addresses, exactly one default (the first added; deleting the default makes the most recently changed one the default), add and edit in a dialog (full screen on mobile) with Home, Office and Site quick picks, delete after a confirmation. Another client's address is a 404. Table `client_addresses`. The `client_information` and `client_information_snapshots` tables, their pages, routes and permission are removed.
- **Client inquiry:** each project's address is picked from the book, the default already picked; adding or changing one happens on the Addresses page (**Manage addresses** saves the draft first and the page links back to the request, where it is restored). With none saved: "Add an address to continue". The inquiry keeps its own copy (`inquiries.address_*`), so changing the book later never changes a sent inquiry; editing a sent inquiry keeps that copy unless another saved address is picked.
- **Staff:** always enter the address with the picker, and never see a client's book. The **Direct client** form (also Book an appointment → Walk-in) asks only Full name, Phone and Email (optional); company, address and extra contacts are gone, and the duplicate check stays (by phone or email).
- **Database rules:** an inquiry holds a whole address or none, and has none exactly when it is a pickup (`chk_inquiries_address_whole`, `chk_inquiries_delivery_address`).
- **Draft storage** moves to `regray.inquiry-draft.v10`; older drafts are dropped.
- **Tests:** feature tests for the PSGC endpoints, the address book, brands, fulfillment, the client and staff address sources, the stones brand filter and the walk-in form; JS tests for the brand and fulfillment rules, `nextQuestion`, PSGC name matching, clearing lower levels and address formatting. The Pest helpers seed a few real places (`seedTestPlaces()`) and post an address the way each flow does (`clientInquiryInput()` swaps in the client's default saved address; `clientEditInput()` keeps the held one on an edit).
- **Browser tests:** `tests/e2e/inquiry/p-brands-addresses.spec.ts` covers the brand question, the Brand filter, fulfillment by service, the empty address book and the address dialog at 375, 768 and 1280px. Every context answers Mapbox in the browser (`support/mapbox-mock.ts`: a blank style, Geocoding always finding Bel-Air, telemetry dropped), so no test reaches Mapbox, and the geolocation is set per test. A new `noAddresses` sign-in (E2EInquirySeeder) is the client with an empty book. `openInquire()` answers the brand question with No preference; `chooseLocation()` picks Delivery and a saved address.

# Saved opens with "Your Saved Collection" and a category section

The client's Saved page (`/dashboard/saved`) opens the way Sir Mark asked, in his words: a heart, **Your Saved Collection**, "A personal selection of materials, furniture, and designs for your next project." and **Explore collections** (the Home catalogue).

- **Explore by category** (`components/saved/saved-collection-intro.tsx`): four rounded photo cards, four to a row on desktop and two on phones, each saying what it holds from the active catalog:
    - **Natural Stone:** Regray Stone's stones ("75 stones · Regray Stone"), opening its page on its stones.
    - **Furniture:** Regray Stone's furniture ("6 pieces · Regray Stone"), opening its page on its furniture.
    - **Kitchens:** Cucine Lube, with its photo, opening its page.
    - **Wardrobes:** Faer Ambienti, with its photo, opening its page.

    A brand that is not active leaves its card out.

- **Your saved pieces**, with how many, then the saved stones and furniture as before: Request a quote, the heart to remove, each opening its page. Nothing saved shows the same note under the same heading.
- **Data:** the Saved page also gets `categories`, Regray Stone's active stone and furniture counts and the Kitchens and Wardrobes brands (`ListSavedCategoriesAction`, `BrandCardResource`).

# The landing page follows the agreed homepage layout, and a News page

The landing page (`/`, guests only) is rebuilt from the v6 design in the agreed homepage layout: 01 Hero and Discover, 02 Our brands, 03 Regray Online, 04 Showroom, 05 News, 06 Contact, then the footer. Every word is true to the system: nothing the design invented (its sample news headlines, a virtual tour) is shown.

- **01 Hero and Discover:** the photo with "The Regray Group, Architecture of living, in stone, kitchens and interiors." over it; then Discover Regray, the group in a paragraph, and Our story (About).
- **02 Our brands:** every active brand's logo on navy (the new `navy` token), six to a row from 1280px, three on tablets, two on phones, each opening its brand page; and All brands.
- **03 Regray Online:** the platform in three steps, Explore, Request a quotation, Track your project, beside a photo, with Explore materials (Regray Stone's stones) and Request a quotation (the Inquire page).
- **04 Showroom:** a full-height photo of the showroom opening its page, then the address and hours, Book a visit, Gallery and Get directions.
- **05 News:** the three latest published projects told as stories (`LandingController` now sends 3), each opening its page, and All news.
- **06 Contact:** general, sales, architect and designer, and supplier and business inquiries.
- The v5 sections (each brand's photo and story, premium slabs, featured projects, For clients, the catalogs row) are gone.
- **News page** (`/news`, `company.news`): the 12 latest published projects as stories, then the Regray Journal and the social accounts. The system holds no other news.
- **Navigation:** every tab still opens its panel; News's now leads to the News page (All news, Latest projects) beside the journal and social accounts. `menuItems` in `public-links.ts` also allows a tab to be a plain link to its page (`kind: 'page'`). The footer adds News.

# Quotation cards in the thread, and a new inquiry card

Every quotation Sales sends, and every revision of it, now posts a **Quotation** card of its own into the thread, right after the inquiry card that announces it ("Quotation sent", "Quotation revised"). The inquiry card itself has a new layout. **Deploy, local and production: `php artisan migrate`.** Locally, `php artisan migrate:fresh --seed` also posts the seeded quotations' cards.

- **Schema** (`2026_11_19_000001_add_quotation_cards_to_messages`): `messages.inquiry_file_id` (the quotation, restrict on delete) and `messages.card_snapshot` (jsonb). A new type, `quotation_card`, in `chk_messages_type`, which requires both and the inquiry; every other type keeps them NULL. `idx_messages_quotation_card_once` allows one card per conversation and document.
- **Posting:** storing a quotation in Update Status dispatches `QuotationSent` once the move commits, after the move's `InquiryStatusChanged`. `PostQuotationCard`, a queued listener, posts the card to the thread inquiry cards go to (`SupportConversationService::cardThreadFor()`): the inquiry's group chat, otherwise the client's Regray Team thread. It posts nothing for a walk-in with no group chat. A revision is a new document, so it posts a second card; an earlier card is never edited. A retried job posts nothing new.
- **Snapshot** (`QuotationCardSnapshot`): the uploaded file name, its stored name, size and revision, the inquiry's name and reference, and its material count (its stones, each once, as the inquiry card counts them). Renaming the inquiry later does not change an old card.
- **Quotation card:** a "QUOTATION" label with the time; a PDF icon tile (never a picture of the document); the file name (truncated, in full on hover); "3 materials · Kitchen renovation" (just the name for a service-only inquiry); the size ("2.8 MB"). Exactly two actions: **View PDF** opens the file route in a new tab, **Download** is the same route with `?download=1`. Who may open the file is still the route's (`InquiryFileVisibility`): a client opening a revision a later one replaced, or a thread member who may not read the inquiry, gets a 404. The list previews it as "Quotation · {file name}".
- **Inquiry card:** the same frame as the quotation card, up to `max-w-2xl`: stacked in a narrow thread, one wide row once the card itself is 512px wide (a container query, `@lg`, so a tablet's thread pane beside the list stays stacked). On the left, up to three stone pictures with "+N" for the rest; "Stone to be recommended" when the client asked Regray to choose; for a service-only inquiry, the service. On the right, an "INQUIRY" label with the reference, the inquiry's name as the heading, a **Materials** row ("3 items", only when it has stones) and a **Service** row (only when it has one), then the badges and View as before. Every inquiry card is one fixed height (296px stacked, 176px as a row), whichever rows it shows. `InquiryCardResource` sends `service: {id, name} | null` and up to three pictures (`HERO_STONES`, was 2).
- **Seeders:** `InquirySeeder` posts each seeded quotation's card after its inquiry card. `E2EMessageSeeder` adds two quotation cards with real PDFs (one with a long file name) and a service-only inquiry card to "E2E Cards".

# A mega-menu header, and company pages for the brands, showroom, about and contact

The public site's navigation is revised after Sir Mark's layout (the v5 design): a mega-menu header, and the pages its links open, filled with Regray's own content (regraystone.com's About and Contact pages, and the catalog).

- **Header** (`components/public/public-header.tsx`): five tabs, Our brands, Showroom, Discover, News and Contact. From 1180px each opens a panel under the header on hover, focus or click (what the tab holds, its main link, its links and a photo) over a dimmed page; leaving the header, Escape or the dimmed page close it. Below 1180px a full-screen menu with each tab as an accordion. Login and Sign up for a guest (the design's "Sign in" button opens registration, so it reads Sign up), Dashboard for anyone signed in. The menu's words and links are in `components/public/public-links.ts`, with the showroom, phones, email, journal and social accounts as regraystone.com gives them.
- **Frame:** `layouts/public-layout.tsx` (header, page, the black footer and Message us) now holds the landing page, the company pages and, for guests, the brand, project, stone and furniture pages (`GuestLayout`). The footer gains a Regray column (About, Showroom, Contact, Journal), All brands, and the email and phone numbers.
- **Company pages** (`CompanyPageController`, routes `company.*`, open to everyone; the `/{slug}` catch-all now leaves their addresses alone):
    - **Our brands** (`/our-brands`): the brands by what they make, Stone & Surfaces, Kitchens, Wardrobes & Doors, Furniture & Interiors (a brand may sit in two), each with its photo, logo, description, page and official website.
    - **Showroom** (`/showroom`): an overview, a gallery of the latest published projects, the location (address, hours, phones, an embedded Google map and directions) and Book a visit. The design's virtual tour is left out, as there is none.
    - **About** (`/about`): the story, mission and vision in regraystone.com's words, figures (1,000+ spaces installed, and the brands, stones and projects counted from the catalog by `CompanyFactsAction`), the Regray Group, Partnerships and Careers (an email to the team).
    - **Contact** (`/contact`): phones, email, the showroom and social accounts; then general, sales (an inquiry), architect and designer, and supplier and business inquiries, each by email with its subject filled in.
    - **News** has no page: the system holds no news, so the tab opens the Regray Journal on regraystone.com, the featured projects and the social accounts.
- **Brands for every public page:** the shared prop `authBrands` becomes `siteBrands`, sent to guests, on the auth pages and on the company pages; null in the workspace. `LandingBrandResource` adds `websiteUrl`.
- **Reform:** its words described the Copenhagen kitchen maker. Regray's Reform is re/form, the sintered stone brand, and its tagline and description now say so, in the seed data and through a data migration that replaces only the old seeded words. **Deploy: `php artisan migrate`.**

# Client Information in Profile, prefilled on new quotation requests

A client-only **Client Information** row on the Profile hub opens `/dashboard/profile/client-information` (`profile.client-information.edit`). Its only answers are **How would you like to get it?** and, when delivery is chosen, **Location**; a pickup saves no site. It saves with PUT (`profile.client-information.update`, rate-limited to 10 per minute). The values live in two new tables, `client_information` (one row per account, cascading with the user) and `client_information_snapshots` (one row per client-submitted inquiry), with CHECK constraints on both. The audit log records only that a save happened, with `null` old and new values — never the answers.

On a new quotation request, the saved delivery choice is only the starting answer: a restored draft wins, including a deliberately blank site, and typed answers are never reapplied or overwritten on an Inertia refresh. A stale or no-longer-offered location is ignored silently. Review summarises the project's answer with **Edit**, **Reset to my saved information** and a default-unchecked **Save this information to my profile** choice, which is hidden again when the answer matches the saved row. Ticking it saves the Profile row in the same transaction as the inquiry; every client inquiry keeps a read-only snapshot of what was sent. Staff flows send no `clientInformation` prop or payload, ask for no new field and read the snapshot without being able to change it. The request-only payload is never put in a draft, URL, query string, shared prop, log or browser storage.

**Deploy, local and production: `php artisan migrate && php artisan db:seed --class=RolePermissionSeeder --force`.** The migration adds the two tables; the `profile-client-information.view` permission is declared for clients and the super-admin and synced by the seeder.

# Profile hub placeholder rows

Five new UI placeholders on the Profile page (`/dashboard/profile`), all showing a "Coming Soon!" toast when clicked. **No migration.**

- **Activity section:** Payments, Quotations, Warranties, Points (replace the old Transaction history row)
- **Feedback section:** Report a Bug
- **Settings placeholders:** Help & Support and Switch account now use the shared `comingSoon()` helper for consistent messages

# Only sales marks how an appointment went

**Mark as attended** and **Did not attend** are now the sales member's alone (and the admin's): marketing loses `schedule.attend`, so it no longer sees either button and the server refuses it (403). Marketing still books, updates, cancels and assigns. **Deploy, local and production: `php artisan db:seed --class=RolePermissionSeeder --force`**, which syncs each role's grants; no migration.

# Account options move to Settings

The account-level options leave the Profile page for one **Settings** page under it, in three groups. **No migration.**

- **Profile** (`/dashboard/profile`): Schedule (as before, for those who have it), Transaction history (still coming soon) and **Settings**. Account & Security, Help and the Session block move to Settings.
- **Settings** (`/dashboard/profile/settings`, `profile.settings`, `profile.view`; every role): **Account** (Account & Security), **Support** (Help & Support, a "coming soon" toast for now) and **Session** (Switch account, a "coming soon" toast for now; Log out, which asks first as before).
- **Account & Security** keeps its URL. Its mobile back link reads "Back to settings", and **Security options** (password and two-factor) now lead the page, linking to the Security page.
- **Header menu:** the dead Help item is now **Settings**.
- **Breadcrumbs** (`lib/profile-breadcrumbs.ts`): Regray / Dashboard / Profile / Settings, then Account & Security under Settings, and Security under that; every ancestor links. Schedule is unchanged.

# Regray's own fonts, and a corporate landing page for the platform

The whole system takes the Regray Stone look, in free fonts: **Hanken Grotesk** for text (standing in for Neue Montreal) and **Lexend** for headings (standing in for Garet), both from Bunny Fonts (`vite.config.ts`). `font-sans` is Hanken Grotesk, the new `font-display` is Lexend, and every `h1`, `h2` and `h3` uses it (`app.css`). Instrument Sans is gone.

The landing page (`/`, guests only) is rebuilt from the CEO's brief and the v5 design: Regray introduced as a platform, the group of brands it brings together, then what a client does on it and where to find it. White and corporate, with photos framed in a white margin and centred stories under them.

- **Header:** sticky and white: Stones and Furniture (Regray Stone's public page, filtered to each), Brands, Projects, Catalogs, Showroom, Login and Inquire; a full-screen menu below 1180px.
- **Sections:** the framed hero; **The Regray group, "Every brand. One platform."**, its count of brands taken from the database; **Regray Stone** first, then every other active brand, each its own photo across the full width (cropped to the screen's height when taller, never letterboxed) with its logo over it, its database description (or tagline) and a link to its page; **Premium slabs collection** over a wall of book-matched quartzite (`public/images/regray-slabs.jpg`, from the Recidencia Del Hamor gallery); **Featured projects**, the 4 latest published projects as square tiles; **For clients**, the four steps and Send an inquiry / Create an account; **Catalogs**, the title in a left column beside a row of tall cards, every active brand's collection with what it holds ("Cucine Lube kitchens", "Ascale sintered stone", …), which runs off the page's right edge and scrolls sideways (trackpad, touch, keyboard, or the previous and next arrows a card at a time); each opens its brand's page (there is no catalogs page yet); **Showroom**, its photo (`public/images/regray-showroom.jpg`, from regraystone.com) with the address and hours as regraystone.com gives them and Get directions on Google Maps.
- **Footer:** black: collections, every brand, the platform's actions, Regray's six social accounts and the showroom's address and hours.
- **Not built:** the design's newsletter form (nothing stores sign-ups yet) and its Terms and Privacy links (no such pages).
- **Data:** `LandingController` sends `brands` through the new `LandingBrandResource` (with the description) and `projects` capped at 4; the services list and its `LandingServiceTypeResource` are removed.

# Home, Saved and Profile breadcrumbs name the Dashboard

The workspace header's trail on Home, Saved and Profile, and on every page under them, now reads **Regray / Dashboard / {page}**, like the rest of the workspace, instead of Regray / {page}. **No migration.**

- **Home:** Regray / Dashboard / Home, and its project and stone pages after it. The brand, stone and furniture pages (`catalogueCrumbs`) read Regray / Dashboard / Home / Brand / Product.
- **Saved:** Regray / Dashboard / Saved, and a saved stone or furniture piece after it.
- **Profile:** Regray / Dashboard / Profile, and Account & Security, Security, Schedule and Book after it.

# Marketing books appointments, sales confirms them

Only marketing (and the admin) books an appointment for a client now, and every appointment is confirmed by the sales member it is assigned to. Sales no longer books, updates or cancels; it confirms, declines and marks how a visit went. **Deploy, local and production: `php artisan migrate:fresh --seed`.** The seeded appointments are rebuilt: some assigned to sales, some not, one declined.

- **Schema** (`2026_11_16_000001_add_sales_assignment_to_schedules`): `schedules.assigned_to`, `assigned_by`, `declined_by` (users, null on delete), `assigned_at`, `declined_at`, `decline_reason`, `sales_reminded_at`, `marketing_reminded_at`; `client_record_id` (clients, restrict on delete) for a walk-in's appointment; a new status **`awaiting_sales`** in `chk_schedules_status`; `chk_schedules_declined` keeps the decline time and reason set together; `chk_schedules_client` requires an inquiry, a client account or a client record.
- **Status:** `pending` is waiting for marketing to assign it, `awaiting_sales` for its sales member to confirm. A client only ever sees **pending** for either (`ScheduleStatus::forClient()`, `for($viewer)`, used by the page, the edit page and the chat cards). Both expire when their time passes (`schedules:expire`).
- **Booking:**
    - **A client** books as before: pending, in marketing's queue.
    - **Marketing** chooses the client and a **sales member** (required; the picker shows each one's upcoming appointments, `schedule.sales`). It is saved as awaiting sales, and the client is told nothing until it is confirmed.
    - **Walk-ins:** the client picker has a **Regray account / Walk-in** switch. Walk-in takes the client down with the same form as Inquire's Direct branch (offering the record already on file instead of a duplicate) and books with `directClientId`. A walk-in has no account, so gets no chat card or notification; staff are notified as usual, by the walk-in's name. Staff reading the appointment (marketing, its sales member, the admin and the owner) see the walk-in's phone, Viber, WhatsApp and email, company and address under **Reach them** (`walkIn` on the schedule), to tell them themselves; confirming one says so.
- **Overlap warning:** the sales picker, given the time being booked (`date`, `time`) or the appointment being assigned (`scheduleId`), marks a sales member who already has an appointment less than `schedule.visit_minutes` (60) away: one assigned to them (awaiting them or confirmed), or a confirmed visit of an inquiry they handle or opened. "Already has “Slab viewing” at 10:30 AM". A warning only; they can still be chosen. The sales member confirming an appointment is warned the same way in the Confirm dialog (`schedule.clash`), and may still confirm.
- **Reminders** (`schedules:remind`, hourly), once each, in the app, never within the hour:
    - **Sales:** a sales member who has not confirmed or declined an appointment, `schedule.sales_reminder_hours` (24) after it was assigned or that long before its time, whichever comes first. Only they are told. Assigning it again, or a reschedule sending it back to them, counts anew.
    - **Marketing:** an appointment still pending with no sales member (a client's booking, or one a sales member declined), `schedule.marketing_reminder_hours` (24) after it was booked or declined, or that long before its time. The marketers handling it are told: whoever booked or last assigned it, and a client's booking's queue. Not the admins or the owner. A decline counts anew.
- **Assign** (marketing, admin): a pending appointment, one a sales member declined, or one still awaiting a sales member who has not answered (**Reassign**). Not a confirmed one.
- **Confirm / Decline** (only the sales member it is assigned to, and the admin): confirming makes it confirmed, with them as its approver. Declining asks for a reason (3 to 255 characters), puts it back to pending with nobody assigned, and shows marketing who declined it and why until it is assigned again.
- **Update / Cancel:** the client on their own, marketing, the admin. A confirmed appointment that moves, or that the client changes, goes back to its sales member to confirm again.
- **Mark as attended / Did not attend:** marketing and the sales member, once sales has confirmed it and its time has come.
- **Who reads which appointment** (`Schedule::scopeVisibleTo()`): the admin and the owner, every one. Marketing reads what it booked or assigned, and a client's own booking in its queue: the client's lead holder, else the holder of their Regray Team thread, else every marketer. Sales reads only the appointments assigned to it. An inquiry's visit is still read by whoever reads its inquiry, and is read-only; technical, accounting and logistics see only those. Accounting gets the Schedule page (`schedule.view`).
- **Permissions:** `schedule.approve` is replaced by `schedule.assign` (marketing), `schedule.confirm` (sales: confirm and decline) and `schedule.attend` (marketing and sales: served and did not attend). Sales loses `schedule.create`, `schedule.update` and `schedule.cancel`, so its Schedule page has no Book button and the booking client picker is closed to it.
- **Routes:** `schedule.approve` is gone; new `schedule.assign`, `schedule.confirm`, `schedule.decline` (POST), `schedule.sales` and `schedule.clash` (GET).
- **Notifications** (only to those who read the appointment): a client's booking tells marketing in its queue and the admins; assigning asks the sales member to confirm or decline; confirming tells the client and marketing; declining tells marketing, with the reason; a change to a marketing booking reaches the client only once it has been confirmed. Sales members it is not assigned to hear nothing.
- **Chat cards:** assigning and declining post no card. A marketing booking posts its first card when it is confirmed. An expired appointment the client never heard of posts none.
- **Pages:** the appointment dialog and the upcoming list offer **Assign to sales** / **Reassign**, **Confirm** and **Decline**; staff see the assigned sales member and the decline reason. Book an appointment has the sales picker for marketing.
- **Sales opens inquiries only for walk-ins:** a new permission `inquiries.create.platform` (admin, marketing) guards the Platform branch (`inquiry.inquire.accounts`, `leads.inquiries.store`). Sales goes straight to the walk-in form on Inquire. It can no longer open an inquiry under a lead, a returning customer's won lead included: marketing opens those, and assigns the inquiry's members as for any other.
- **Not changed:** an inquiry's visit is still created confirmed and follows its inquiry; it does not go through sales. Sales still reads the inquiries it created as well as those assigned to it. A booking from a client with an account still goes to the lead holder, else the Regray Team thread's holder, else every marketer.

# Staff find only the clients they are authorized for

The Inbox's client search no longer lists every client. **No migration.**

- **One rule** (`User::scopeClientsVisibleTo()`), applied before the search term and the limit. The admin and the owner find every client. Anyone else finds a client when they hold the client's lead (`leads.marketing_user_id`), read one of the client's inquiries (`Inquiry::visibleTo()`), have been assigned the client's Regray Team thread, or the thread is unassigned and they are in the support pool (`support.claim`: marketing and admin). A thread another marketer has claimed gives nothing.
- **Inbox, New group:** the people search (`inbox.people`) lists only those clients, and making a group (`GroupConversationService::create()`) refuses any other with "Choose one client.". A client outside the scope gets no inquiries in the search either; the inquiries listed for a client in scope are still only those `Inquiry::visibleTo()` allows, so a client found through the pool does not widen them.
- **Labels:** each client result carries a server-computed `label`, the client's full name, or their email when the search contains "@" and the email matches it (`User::searchLabel()`). The New group dialog shows it. An email search for a client outside the scope finds nothing.
- **Inquire and Book an appointment pickers** (`inquiry.inquire.accounts`, `schedule.book.accounts`, `ClientService::searchAccounts()`) use the same rule and return the same `label`. Sales no longer uses either picker (see above).
- **E2E:** `E2EMessageSeeder` gives Marketing A Card Client's lead, which `message/a-access` searches for.

# The sign-in and sign-up pages are redesigned

Every auth page (Sign In, Sign Up, Forgot and Reset Password, Verify Email, the two-factor challenge, and finishing or connecting a Google sign-up) moves to one new layout from the design, in the landing page's warm palette. The font stays Instrument Sans. What the pages do is unchanged: validation, server and rate-limit messages, Remember me, Google sign-in, the Terms & Conditions dialog, the optional email box, two-factor recovery codes, tab order, and the `#email`, `#password` and `data-test` hooks the end-to-end tests use.

- **Layout** (`layouts/auth/auth-brand-layout.tsx`, replacing `auth-sheet-layout.tsx` and `auth-split-layout.tsx`; `auth-layout.tsx`, which the two-factor page gets, now uses it too): from 900px the brands' photos fill the left 56% and stay put while the form scrolls; below it the photo panel sits on top of the page. The form column opens with a small uppercase line (the new `eyebrow` layout prop), the title and a line on what the page is for. Phones still scroll the submit button above the on-screen keyboard.
- **Brand panel** (`components/auth/auth-brand-panel.tsx`): each active brand's photo in turn, fading with a slow zoom every 6 seconds (not for anyone who prefers reduced motion), under the wordmark and Back to site; below, the tagline on screens tall enough for it, and the row of brand logos, each showing its photo when clicked. The brands come from the new shared prop `authBrands` (`HandleInertiaRequests`, `BrandCardResource`), sent once on the auth pages' routes and null everywhere else.
- **Form parts:** `Field` and `PasswordField` take `variant="line"`, a single underline with Show and Hide in words; the default boxed look the workspace uses is untouched. `components/auth/auth-ui.tsx` holds the square buttons, the "or" divider, the notices (green for a link sent or a password reset) and the links; `GoogleButton` and `ConsentFields` take the same look.
- **Copy:** each page has its own line and intro, after the design ("Welcome back / Sign in", "Join Regray / Sign up", …); Verify Email and the Google pages show the address in question.

# The landing page is redesigned

The public landing page (`/`, guests only) is rebuilt from the new design, filled with Regray's own content instead of placeholders. The font stays Instrument Sans; signed-in users' Home page, the brand and project pages and the guest layout elsewhere are unchanged.

- **Header** (`components/landing/landing-header.tsx`): see-through over the hero, solid once the page scrolls; links to the page's sections, Login and Send an inquiry; below `lg` a full-screen menu (Escape closes it). The landing no longer uses the guest layout's header (`SiteLayout`).
- **Hero:** a slideshow of the studio's photo and the Ascale and Cucine Lube brand photos (the largest the site has), fading with a slow zoom every 6.5 seconds; it does not turn on its own for anyone who prefers reduced motion, and bars pick a slide by hand.
- **Sections:** an intro; **Our brands** (each brand's photo, name, tagline and its page); **Projects**, the six latest published projects with their photos, location and year, each opening its public profile; **Services**, the services the Inquire page offers, grouped by service type and numbered; **How it works**, the four steps from inquiry to installation; **Site visit**, booking a visit or messaging the team; a footer with the brands and the ways in; and the Message us button.
- **Data:** `LandingController` now also sends `projects` (`ProjectService::latestPublished()`, `LandingProjectResource`) and `serviceTypes` (`InquiryCatalogService::serviceTypes()`, the Inquire page's own list, `LandingServiceTypeResource`), so the landing never lists a project that is unpublished or a service a client cannot ask for.
- **Guests and the workspace:** sending an inquiry, booking a visit and Messages need an account, so their links take a guest to Login first and on to that page once signed in.
- **Colours:** the landing's warm palette is a set of tokens in `app.css` (`paper`, `paper-deep`, `ink`, `ink-soft`, `ink-muted`, `line`, `night`, `night-text`, `night-line`).

# Stone slabs: sizes and thicknesses, with units, by combination

A stone now comes in slabs, each a size at a thickness, instead of one size string and one thickness in millimetres; the Inquire page asks the thickness of the slab services, lists each stone's own sizes and the thicknesses its chosen size is cut in, and stores both as numbers and a unit. Fascia and the project area are asked where they belong. **Deploy, local and production: `php artisan migrate:fresh --seed`.** This wipes all data, which is intended: nothing is carried over.

- **Schema** (new alter migrations; the create migrations are untouched):
    - `thicknesses` (`value` decimal 6,2, `unit` mm/cm/in) and `sizes` (`width`, `length` decimal 8,2, `unit` cm/m/in/ft), each unique with its unit, CHECK numbers `> 0` and the unit in its enum (`ThicknessUnit`, `SizeUnit`), with a `sort_order`.
    - `stone_variants` (`stone_id` cascade, `size_id` nullable and restrict, `thickness_id` restrict, `sort_order`), unique `(stone_id, size_id, thickness_id)` `NULLS NOT DISTINCT`: one row per slab a stone comes in. A NULL size is a stone sold without set sizes, and the new `stones.size_note` says how big its pieces run. It replaces the short-lived `stone_thickness` and `size_stone` pivots (dropped in the same deploy; `down()` refills them from the variants).
    - `stones.size` and `stones.thickness_mm` are dropped, with their CHECKs and indexes.
    - `inquiry_stones.slab_size` is replaced by `slab_width`, `slab_length`, `slab_unit`, `thickness` and `thickness_unit`, each set all or nothing, numbers `> 0`, units in their enums; the unique row (`idx_inquiry_stones_unique`) now tells rows apart by them.
- **Models:** `Size`, `Thickness` (a `label` such as "160 x 320 cm" or "0.75 in", and a URL `key` such as "160x320-cm"), `StoneVariant` ("3.15 x 1.98 m · 20 mm"); `Stone::variants()`, and `Stone::sizes()` / `thicknesses()` through the variants, each row once. Parsing and labels are `SizeMeasurement` / `ThicknessMeasurement` (`app/Data`), shared by the request, the seeders and every page. `StoneFactory` makes one 60 x 120 cm slab at 20 mm; `withVariants([[size|null, thickness], ...])` replaces it.
- **Seed data:** each type's pool of sizes and thicknesses (`data/stones.php`), mostly mm/cm with a few imperial and metre sizes so every unit is used. StoneSeeder gives each stone a deterministic share and pairs sizes and thicknesses partially, so stones share options without matching. Regray's measured slab sizes (`data/stone_specs.php`, height x length in metres) are added first, in all of a stone's thicknesses; a size measured on two stones is one row. Crazy Cut is sold as pieces (no size, 2, 3 and 4 cm, "Diameter 15–40 cm"); Cobblestone's Warm Beige Granite comes in 43 x 43 cm and 10 x 10 cm at 2 cm. A spec naming no stone stops the seeder.
- **Questions** (`data/detail_fields.php`, `data/services.php`):
    - **Thickness** (stone, required) after the slab size, on Slab Supply Only and Slab Supply and Installation. Neither has suggestions of its own any more: a row lists its stone's sizes, and the thicknesses its chosen size is cut in (all of them while no size is chosen, for a size of one's own, or for a stone with no set sizes).
    - **Other** on a slab size or thickness opens a measurement of one's own: Width, Length and a unit, or a value and a unit; the page writes the one string the server reads ("150 x 300 cm", "0.75 in"), and fills the parts back in when it is reopened.
    - Changing a row's size clears a listed thickness that size is not cut in, so it is asked again; one of the reader's own is kept.
    - The server takes any well-formed size or thickness (Other is allowed): `MeasurementRule`, case and spacing free, with "Enter the thickness as a number and a unit, like 20 mm." and its siblings, mirrored by `inquiry-schema.ts`.
    - **Fascia** (project, yes or no, required) on Countertop and Backsplash, after the finish.
    - **Project area (sqm)**, renamed from "Area to cover (sq m)", is now asked first by all five Custom Stone Furniture services too.
    - `config('inquiry.limits.slab_size')` is gone.
- **"Apply to all stones" is removed.** "Add it again with another finish" keeps the slab size and thickness.
- **Pages:** Review, the inquiry page and the edit page show the slab size and thickness as labels; the inquiry page marks each row **Standard slab** or **Custom size/thickness** (`isStandardSlab`). The stone profile's Size and Thickness rows are now **Available Slabs**, one row per size with the thicknesses it is cut in ("3.15 x 1.98 m | 20 mm · 30 mm"), a size note where there is no set size. The confirmation email lists each stone with its size and thickness, and the project's answers ("Project area (sqm): 3.75", "Fascia: Yes").
- **Brand collection filters:** `size` and `thickness` are option keys ("160x320-cm", "20-mm") of slabs some active stone comes in, read from `stone_variants`; with both, a stone matches only when one slab has both. A bad key is still dropped from the URL. The page itself still shows no size or thickness dropdown.
- **Draft:** a stone row saved before thickness was asked reads back with it unanswered.

# A client is emailed when their inquiry's status changes

- **Whenever the bell tells a client their inquiry moved** ("Your inquiry {ref} is now {status}."), they are also emailed (`InquiryStatusUpdatedNotification`, queued): the same moves, so never one that leaves the status they see unchanged (sales won still reads quoted), and never one they made themselves. It says what the status means and what happens next, in the card's groups: **under review** (negotiation, site visited), **approved** (quoted, awaiting payment), **action needed** (on hold, revision, delayed), **processing** (order received through installation, one email per step), payments (partially or fully paid, refunds), **cancelled** and **completed** (closed). Each has a **View your inquiry** button to its Quote page.
- **Cancelled** says no more work will be done on it, that the team will contact them about any refund, and offers **Send a new inquiry** (the Inquire page). The client's own cancel is emailed too ("You cancelled inquiry {ref}"), beside the bell's "You have successfully cancelled inquiry {ref}.".
- **Always sent** to a verified address, whatever the email box says, like the confirmation; Account & Security's Email preferences says so. Walk-ins, with no account, are not emailed. Received is the confirmation email below.

# A client's inquiry is confirmed by email

- **When a client sends an inquiry**, they are emailed a confirmation (`InquiryReceivedNotification`, queued) as well as the bell's "You have successfully submitted inquiry {ref}.". Subject **We received your inquiry {ref}**; it gives the reference, the project, the service, the stones (or that they asked us to recommend one), delivery to the location or pickup, and the needed-by date, then says where to follow it (the Quote page, the bell, Messages), with a **View your inquiry** button to its Quote page.
- **Always sent**, to a verified address, whatever the email box says: it is a receipt for something the client did, like a password reset. Account & Security's Email preferences says so.
- **Only for the client's own inquiry:** one staff open for a client, and a walk-in's, are not emailed. Several projects sent together are several inquiries, each with its own email.

# Sign in and sign up with Google

- **Continue with Google**, on Sign In and Sign Up, goes to Google's account chooser and back to `/auth/google/callback` (`GoogleController`, Laravel Socialite). A Google account already connected signs in. Otherwise an account whose email Google has **verified** is recognised, but not signed in to: **Connect your Google account** (`auth/google-confirm`) asks for that account's password once (6 tries a minute), then connects Google, counts the email as verified and signs in. Owning the email at Google is not enough, since somebody may have registered with an address that is not theirs; its owner can use **Forgot password** there instead. An email Google has not verified is never matched. Someone with two-factor authentication on is still asked for their code. Cancelling on Google, an expired request, an unverified email and Google not being set up each come back to Sign In with a message saying so (`socialNotice`).
- **Signing up with Google:** someone new is shown **Finish signing up** (`auth/google-finish`): their name from Google (theirs to change), their Google email, and the same two boxes as Sign Up (`ConsentFields`). The account is only made once they agree to the terms: a verified client, with a Regray thread and consent records like any sign-up (`ClientRegistrationService`, now shared with Sign Up). It has no password of its own; **Forgot password** sets one. The step expires after 15 minutes.
- **Connected accounts**, on Account & Security, connects Google to the signed-in account or disconnects it. A Google account connected to another Regray account is refused.
- **Schema:** new `social_accounts` table (`SocialAccount`: user, `provider`, `provider_user_id`, `email`), one per Google account and one Google account per user. Run `php artisan migrate`.
- **Setup:** `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and `GOOGLE_REDIRECT_URI` (`config/services.php`), from an OAuth client in Google Cloud Console whose authorised redirect URI is `{APP_URL}/auth/google/callback`. Without them the buttons say Google sign-in is not set up yet.
- **Rate limit:** the Google routes share the new `social-login` limiter, 10 a minute (`RATE_LIMIT_SOCIAL_LOGIN`).

# The email box decides message emails; staff start with it on

- **The box** under the terms is now **Email me about new messages and updates (optional)**, and Account & Security's toggle reads **Email me about new messages and updates**. It now covers message notification emails as well as updates and announcements.
- **Message emails** (`MessageWaitingNotification`) go only to someone who wants emails (`User::receivesMessageEmails()`): a verified address and the box on. With it off, the bell notification still arrives; only the email is skipped. Emails about the account itself (verifying the address, resetting the password) are always sent.
- **Clients** are off unless they tick it, at sign-up or in their settings, as before. **Staff** never see the sign-up form, so they are on until they turn it off in Account & Security: a staff member with no email row in `user_consents` is emailed (`User::wantsMarketingEmails()`). This covers existing staff with no data change.
- **The terms box** starts unticked, and sign-up is still refused without it.

# Sign-up asks for the terms; promotional emails are opt-in

- **Sign Up** has two boxes under the password: **I agree to the Terms & Conditions**, which is required (the server refuses an account without it: "Agree to the Terms & Conditions to create an account."), and **Send me promotional emails and announcements (optional)**, off unless ticked. "Terms & Conditions" opens them in a dialog over the form (`TermsDialog`), so nothing typed is lost; its **I agree** button ticks the box. The wording is a placeholder, to be replaced with the studio's own before launch (`terms-dialog.tsx`).
- **Consent records:** each agreement or withdrawal is a row in the new `user_consents` table (`UserConsent`: type `terms` or `marketing_emails`, granted or not, the terms' version, source `registration` or `settings`, IP address, user agent, `created_at`). Rows are never changed or deleted, so the table says what a user had agreed to on any date. Where a user stands now is on `users`: `terms_accepted_at`, `terms_version` and `marketing_emails_opted_in_at` (null means no promotional emails). `ConsentService` writes both in one transaction.
- **Terms version** is `TERMS_VERSION` (`config/legal.php`, default `2026-11-13`). Shown in the dialog; change it whenever the terms' wording changes.
- **Account & Security** has an **Email preferences** card to turn promotional emails on or off (`email-preferences.update`, `profile.view`), and says when the user agreed to the terms, with the same dialog to read them again. Saving an unchanged choice records nothing. Emails about the user's account, inquiries and visits are not affected.
- **Existing accounts**, and accounts staff create (walk-in clients, staff), have no terms agreement and no promotional emails. Nobody is asked to agree again. New migrations: run `php artisan migrate`.

# Each service asks its own questions; new services and furniture types

What a project is asked besides its stones now depends on its service, and is data rather than code. The schema changes are in the create migrations and the seed data changed, so an existing database needs `migrate:fresh --seed`.

- **Services** (ServiceSeeder, `data/services.php`): Natural Stone & Applications is Slab Supply Only, Slab Supply and Installation, Installation Only, Countertop and Backsplash, Wall Cladding, Flooring, Staircase, Kitchen Islands and Lavatories; Custom Stone Furniture is Center Tables, Side Tables, Dining Tables, Pedestal and Other Customized Furniture. `other-applications`, `seating` and `storage` are retired (made inactive where they exist). Old slugs: `installation` → `installation-only`, `countertop` → `countertop-backsplash`, `tables` → `dining-tables`, `decorative-furniture` → `pedestal`.
- **Questions** (`detail_fields`, DetailFieldSeeder): how many pieces, slab size, edge profile and finish are asked on each stone row (how many pieces only by the two slab services; `inquiry_stones.quantity` is NULL for the rest, whose amount is the area or the furniture's own questions); area to cover (sq m), furniture size, number of seaters, table base and waterfall effect once for the project. `service_detail_fields` says which each service asks, in order, all required for now. Edge profile and finish list their own tables; table base lists Wood, Steel and Same as stone (`detail_field_options`, `links_to_stone`); slab size, size, area and seaters list suggestions beside an Other entry of one's own (`is_suggestion`, never checked against).
- **Schema:** `services.features` (JSON) is now `service_features`; `services.requires_stones` (false for Installation Only, which is offered with no stone type); `inquiry_stones.edge_profile_id`, `finish_id` and `slab_size` are nullable, holding only what the service asks (the unique index is `NULLS NOT DISTINCT`); project answers are `inquiry_detail_answers`, one column per answer type (a CHECK holds it to one). `inquiries.landmark` and `inquiries.area_sqm` are gone: landmark is no longer asked, and area is the `area_sqm` answer of the services that ask it.
- **Validation** (`StoreInquiryRequest`, mirrored by `inquiry-schema.ts`): each stone row answers only its service's stone questions and must leave out the rest; project answers come as `answers.{slug}`, checked by type and required flag, a closed list against its options; Same as stone needs a stone row; Installation Only takes no stones and no Help me choose. Messages are worded from the question ("Enter the area to cover (sq m).", "Choose the table base from the list.").
- **Inquire page:** stone rows and Other details are drawn from the service's `fields` (`InquiryDetailFieldResource`); Installation Only skips the stones question. Other details asks, in order, the service's required questions, when it is needed, how it is got and where; under them, always on show (no "Add more details" button), any optional question, the files and the notes. The draft is version 9: older drafts are dropped.
- **Review, Edit, the inquiry page:** stone tiles show only what the service asks, labelled; a Details block lists the project answers ("Same as stone" reads as the first stone); landmark and approximate area are gone; Installation Only has no Stones section.
- **Furniture types** (FurnitureTypeSeeder): Center & Side Tables, Dining Tables, Pedestal, Other Customized Furniture; others are made inactive. The seeded furniture is Dining Tables.
- **Stone types per service** (`data/stones.php`): Tables' types go to Center Tables, Side Tables and Dining Tables, Decorative Furniture's to Pedestal and Other Customized Furniture, Countertop's to Countertop and Backsplash, Kitchen Islands and Lavatories, and Slab Supply and Installation takes Slab Supply Only's.

# Logging out forgets the browser's storage

- **On logout**, once it has gone through, `localStorage` and `sessionStorage` are cleared in that browser (`forgetBrowserStorage()`, from `LogoutDialog`): the inquiry draft is gone, and the dismissed "Request a quotation" pill shows again. The next person on the browser starts clean.
- It runs after the page swap, so the inquiry stepper's save on unmount cannot put the draft back. A logout that fails clears nothing.

# A group chat waits for the inquiry to be won

- **New permission, `InquiryPolicy::createGroup()`:** making an inquiry's group chat needs `conversations.create`, an inquiry the user reads, and marketing's decision on it to be **won**. An inquiry still waiting for marketing, or lost, has no group chat.
- **The server enforces it** for everyone, the admin included: `GroupConversationService::create()` refuses one that is not won ("INQ-1001 is not won yet. Mark it won before making its group chat."). The seeders refuse it too.
- **The Leads page** shows the Create group chat icon only on an inquiry the reader may make one for (`canCreateGroup` on each of a lead's inquiries): won, and with no group yet. **The New group dialog** lists a client's other inquiries greyed out, "(not won yet)" (`isWon` on `inbox.people`'s inquiries).

# Notifications: the workspace bell, message notifications and emails

**The bell** sits in the workspace header, before the account menu (not on the guest landing). Its red badge counts unread notifications, shows **9+** above nine and hides at none. Opening the list reads nothing: the badge clears only when every notification is read, one by one or with **Mark all as read**. The list is newest first, 10 at a time, loading more as it scrolls; an unread line is bold with a dot, and each says how long ago ("5 min ago"). Opening one reads it and goes to what it is about: a message to its thread, an inquiry to its details page (the client's Quote page, the staff Inquiry page), an appointment to `/profile/schedule` for a client or `/schedule` for staff. Where it leads is worked out when it is opened, against what the reader may open by then; one they no longer can stays in the list and says **"This item is no longer available"**. Marketing opening an inquiry nobody has claimed yet is taken to the client's Regray thread, where its card is.

- **Storage and delivery:** every notification is a row in the new `notifications` table (`UserNotification`: recipient, `type` message, inquiry or schedule, `body`, `target_id`, `read_at`, `created_at`), pushed to its recipient over their `user.{id}` channel (`.notification.created`, with their unread count). `NotificationService` writes and reads them; `NotificationController` serves the bell (`notifications.index`, `notifications.open`, `notifications.read-all`, behind the new `notifications` limiter, 120 a minute); the badge's first count is the shared `unreadNotificationCount` prop. Rows older than 30 days are pruned daily (`model:prune`).
- **In-app only** for now: no browser push and no sound. Schedule and inquiry emails come later.

**Message notifications and their emails** (`MessageNotificationService`) go together after a delay: **3 minutes for staff, 1 hour for clients**, from the first message the recipient has not seen (`messaging.notifications.*_delay_minutes`).

| Thread                             | Message from | Who is told                                                             | Line                                             |
| ---------------------------------- | ------------ | ----------------------------------------------------------------------- | ------------------------------------------------ |
| Regray Team, nobody claimed it     | the client   | every marketing user                                                    | {client} sent a new message.                     |
| Regray Team, claimed               | the client   | the marketer who claimed it                                             | {client} sent a new message.                     |
| An inquiry's group                 | the client   | the staff assigned on the inquiry (`inquiry_handlers`); never marketing | {client} sent a new message in {group}.          |
| Any                                | staff        | the client; in a group, no other staff                                  | {sender} sent you a new message.                 |
| Direct, or a group with no inquiry | anyone       | the other members                                                       | {sender} sent you a new message. / … in {group}. |

- **One per thread:** a recipient has at most one open timer per thread (`pending_notifications`, one open row per recipient and thread). Later messages add nothing until they open the thread, which cancels a timer still running; the next message after that starts a new one. A cancelled one is never sent.
- **Delayed and idempotent:** a queued `DeliverMessageNotification` sends it at the due time, and `notifications:deliver-due` runs every minute for any the queue missed (or ran early, as the `sync` driver does). Delivery locks the row and sends nothing that is not due, already went or was cancelled, and cancels one whose recipient no longer qualifies (they lost the assignment, someone else claimed the thread, they can no longer read it). The queue is whatever `QUEUE_CONNECTION` says: set it to `redis` in production for Horizon.
- **Never** the sender, a member who muted the thread, the owner or the admin.
- **Replaces the reminder emails:** `messages:send-reminders` and its three emails are gone; the email is `MessageWaitingNotification`, with the bell's line as its subject and a link to the thread, never the message text. The old marker columns (`conversation_members.last_notified_message_id`, `conversations.pool_notified_message_id`) are no longer used.

**Appointment notifications** (`ScheduleNotificationService`, on `ScheduleBooked` and `ScheduleChanged`, which now carries who made the change). "The team" is every marketing and sales user, with the owner and the admin.

Every line is a short sentence: "you" to whoever it is about, a name to everyone else. Dates read "Oct 16, 2026 at 10:00 AM", in the studio's zone.

- **A client books, updates or cancels:** the client is sent a confirmation ("Your appointment request for {date} has been sent.", "You have successfully updated/cancelled your appointment on {date}."), and the team is told ("{client} has booked an appointment for {date}.", "{client} has updated/cancelled their appointment on {date}.").
- **Staff book for a client:** the booker gets "You have successfully booked an appointment with {client} for {date}.", the client "An appointment has been booked for you on {date}.", and the team, the booker included, "{booker} has booked an appointment with {client} for {date}."
- **Staff update or cancel:** the staff member gets "You have successfully updated/cancelled the appointment with {client}."; the client "Your appointment on {date} has been updated/cancelled."; the team, that staff member included, "{staff} has updated/cancelled the appointment with {client} on {date}."
- **Approved** ("Your appointment on {date} has been confirmed." to the client, "{staff} has approved the appointment with {client} on {date}." to the team), **served** ("… has been marked as served.") and **expired** ("Your appointment request for {date} has expired.", "The appointment with {client} on {date} has expired.") go to the client and the team, never to whoever did it. **Did not attend** is announced as a cancel.

**Inquiry notifications** (`InquiryNotificationService`, on the new `InquirySubmitted` and `InquiryChangedByClient` events and on `InquiryStatusChanged`, which now carries marketing's decision and whether the move came with opening the inquiry). The owner and the admin hear about every one, in the staff's words. An inquiry's **assigned staff** are the marketer holding its lead and its handlers, as they stand when the notification is sent: someone who lost the assignment hears nothing new, and keeps what they had.

- **The client sends, updates or cancels one:** "You have successfully submitted/updated/cancelled inquiry {ref}." to the client; the assigned staff are told ("{client} has submitted/updated/cancelled inquiry {ref}."), or, while nobody has claimed it, every marketing and sales user.
- **Staff open one:** "You have successfully created inquiry {ref} for {client}." to them ("{staff} has created inquiry {ref} for {client}." to the owner and the admin), and "Inquiry {ref} has been created for you." to the client when it is for a client account; nothing to anyone as a client for a walk-in.
- **A status moves:** the assigned staff get the raw status, with whose it is ("{staff} has moved inquiry {ref} to on hold (logistics).", "… to won (marketing)."); the client "Your inquiry {ref} is now {status}." The client gets the status they see (`InquiryStatusCalculator`, the badge's words), only when the move changed it: marketing won shows as Negotiation, sales won as Quoted, logistics only once the job order is in, completed as Closed, lost, rejected and refunded as Cancelled. A payment move always reaches the client, in the payment's words ("Your inquiry {ref} is now partially paid.", "… awaiting payment."). Never whoever moved it; the client's own cancel is announced as a cancel.

**Regray Team claims are for good.** Release and the admin's Reassign are gone (`inbox.release`, `inbox.reassign`, their dialog and menu, `SupportThreadReleased`, the `staff` list of `inbox.people`). Only the staff assigned on an inquiry are reassigned. Older threads keep their released and reassigned lines.

**The owner writes in no conversation.** `ConversationPolicy::send` refuses the owner everywhere; the admin still sends. An open thread now says whether the reader may write (`conversation.canSend`), and a reader who may not, the owner or staff reading an inquiry's group they are not in, sees the composer disabled with "You can read this conversation but not reply."

Two new tables (`notifications`, `pending_notifications`) in their own create migrations: run `php artisan migrate`. Production needs the scheduler and a queue worker running, as before.

# Who sees which inquiries, visits and group chats

Staff no longer see every inquiry, visit and group chat their permission allows: each reads only those they are part of. Clients are unchanged: their own inquiries, visits and chats. Visibility is a filter on top of the existing rules, so the per-role status filters on the Inquiry list (pending hidden from technical, accounting and logistics; accounting's won ones; logistics once a payment started it) still apply.

**Inquiries** (`Inquiry::scopeVisibleTo()`, `Inquiry::isVisibleTo()` for one loaded row; the clauses per role are on `Role`, combined by `App\Data\StaffVisibility`):

| Role                             | Reads                                                                                |
| -------------------------------- | ------------------------------------------------------------------------------------ |
| Admin                            | every inquiry                                                                        |
| Owner                            | every inquiry, read-only                                                             |
| Marketing                        | the inquiries of the leads it holds (`leads.marketing_user_id`), and those it opened |
| Sales                            | the inquiries it opened, and those it is assigned to (`inquiry_handlers`)            |
| Technical, accounting, logistics | the inquiries they are assigned to                                                   |

A user with several roles reads what any of them would. A staff user with none of these roles reads nothing.

- **Who opened it:** `inquiries.created_by` (in the create migration), set by `InquiryService::createOne()` to the staff member who opens an inquiry for a client; NULL when the client sends their own. The seeders record it for the walk-in clients' inquiries.
- **Everywhere staff read or write one:** the Inquiry list, the details page, the staff edit page and its save, Update Status and the job order upload. One a user does not read is a **404**, the same as a reference that does not exist. `InquiryPolicy` (`view`, `update`, `uploadJobOrder`, `updateStatus`) also asks for it, and keeps a client's own `view`.
- **Visits** (`Schedule::scopeVisibleTo()`): an inquiry's visit follows its inquiry. A visit booked outside an inquiry is read by every marketing and sales user, and by the admin and the owner; technical, accounting and logistics do not see one. The Schedule page and its Upcoming panel list only these, and updating, cancelling, approving, served and did not attend (and the update page) are a 404 for any other visit (`SchedulePolicy` answers "not found").

**Group chats, and who is assigned:**

- **Being in an inquiry's group assigns staff to the inquiry.** `GroupConversationService::assign()` writes the membership rows and the `inquiry_handlers` rows together, in one transaction, so a later reassignment can change both in one place. Reassigning a group's staff is not part of this change.
- **Making a group** takes **exactly one sales and one technical member**, refused otherwise ("Choose one sales member and one technical member."), and only an inquiry the creator reads: the inquiry list of the dialog (`inbox.people`) shows only those. The two are assigned by the creator. Every group is bound to an inquiry when it is made.
- **Adding later**, by a sales member of the group who reads its inquiry, takes **exactly one accounting and one logistics member, in one request** (`accountingId`, `logisticsId`), refused otherwise, and refused once the group has someone from accounting or from logistics. The two are assigned by that sales member.
- **Owners are never members and never assigned.** The step that added every owner to a new group is gone, and so is the owners list of `inbox.people`. An owner reads every group and **sends in none**, even in a group made before this change that still lists them. Marketing is not assigned either: it reads the inquiry through its lead.
- **Reading an inquiry's group:** whoever reads its inquiry, in its member list or not; the admin and the owner read every one. **Sending** needs a member who is not a viewer and reads the inquiry; the admin sends in any group. A group bound to no inquiry (made before the binding) keeps the membership rule. The Inbox list follows the same rule (`Conversation::scopeVisibleToStaff()`), and a group the user only reads, not being in it, adds nothing to their unread badge. "Message the team" on the details page shows for whoever may open the group.

**Assignment counts in the pickers:** wherever staff are listed for a group, each person shows how many **active inquiries** they are assigned to: those not closed or cancelled (`InquiryStatusRules::isOpen()`), counted in the database with the display-status SQL (`User::scopeWithActiveInquiryCount()`), as `activeInquiryCount` ("2 active inquiries"). The New group dialog now has a Sales and a Technical picker; the Add accounting and logistics dialog an Accounting and a Logistics picker (`StaffPicker`). The counts only inform the choice: the server enforces the one-per-role limits. `inbox.people` returns `sales`, `technical`, `clients` and `inquiries`; `inbox.members.index` returns `accounting` and `logistics`.

The new column is in the create migration and the seed data changed (group staff are assigned, no owners in groups), so an existing database needs `migrate:fresh --seed`.

# Staff booking, and updating, cancelling and approving appointments

**Who may do what** (the server enforces every row; the super-admin passes every check, but is still held to the status rules):

|                                                       | Client                   | Marketing                         | Sales                    | Owner, accounting, technical, logistics |
| ----------------------------------------------------- | ------------------------ | --------------------------------- | ------------------------ | --------------------------------------- |
| Book                                                  | for themselves (pending) | for a client (confirmed)          | for a client (confirmed) | no (they view the schedule only)        |
| Update (`schedule.update`)                            | own bookings only        | any                               | any                      | no                                      |
| Cancel (`schedule.cancel`)                            | own bookings only        | any                               | any                      | no                                      |
| Approve (`schedule.approve`)                          | no                       | pending only                      | pending only             | no                                      |
| Mark as attended / Did not attend (`schedule.update`) | no                       | confirmed, once its time has come | same                     | no                                      |

- **Staff booking:** on Book an appointment, staff first choose the client account (searched by name or email). The booking is the client's, booked by the staff member, and **confirmed at once** with that staff member as its approver. A client's own booking stays **pending** until marketing or sales approve it.
- **Update** opens the Book an appointment page filled in with the appointment (`schedule/{id}/edit`, or `profile/schedule/{id}/edit` for a client), where the day, time, purpose and notes change under the same rules as booking (a client from tomorrow on, staff from today on), and a **Reason for change** is required (3 to 255 characters). A client who moves a confirmed appointment sends it back to **pending**; a staff update keeps it confirmed.
- **Cancel** needs a reason. **Approve** needs none. Neither works once the appointment's time has passed.
- **Mark as attended** turns a confirmed appointment whose time has come into **served** (the status formerly called `completed`, renamed everywhere a schedule uses it). **Did not attend** cancels it with the reason "Did not attend".
- **Expired:** an appointment still pending when its time passes becomes **expired**, by `schedules:expire` every five minutes.
- **Inquiry visits** are confirmed from the start and follow their inquiry: none of these actions apply to them, they post no schedule cards, and their date can be changed from the inquiry until the client approves the quotation (a confirmed visit no longer locks it).
- **Cards:** booking, updating, cancelling, approving, served and expired each post a card in the client's Regray chat ("Appointment rescheduled", "Booking cancelled" with its reason, and so on). Each card keeps the time and reason of its own change (`messages.schedule_revision`, `announced_arrival_at`, `announced_reason`), so an older card does not move when the appointment does.
- **Every change** is in the audit log with the actor, the values before and after, and the reason. The appointment keeps the latest reason for change (`schedules.change_reason`).
- **The Schedule page** offers each reader only the buttons that would succeed (`can` on each visit), shows the reasons, and shows staff whose appointment it is.

The schema changes are in the create migrations, and the seed data changed, so an existing database needs `migrate:fresh --seed`.

# Stones follow the service, and the questions appear one by one

- **Stone types are linked to services** in a new table, `service_stone_type` (`Service::stoneTypes()`, `StoneType::services()`), separate from `stone_stone_type`, which still holds the collection filters. Each stone type in `database/seeders/data/stones.php` lists the services it is offered for, and `ServiceStoneTypeSeeder` links them after `ServiceSeeder` and `StoneSeeder`. A stone fits a service when its **primary** type (`stones.stone_type_id`) is linked to it (`Stone::offeredFor()`).
- **A service made from no stone type is not offered**: `Service::isOffered()` needs a linked type, step 1 leaves it out, and the request refuses it.
- **Which stones?** lists only the stones offered for the chosen service (`stone_service`, a service slug; with none, no stones). The stone type filter, the dropdown from `md` up and the pills below it, lists only the service's types that have a stone for it. `stoneTypes` is no longer an `Inertia::once` prop: a once prop is left out of later full visits, so the page would show the previous service's types. It is reloaded with the stones. Saved and Best Seller stay within the service. A restored draft's `pickedStones` and an edit's stones are checked against the same service.
- **Changing the service** starts the search and the type again, and takes off the picked stones the new service does not offer, saying which on step 2 ("Removed Carrara for this service; it is not offered for Countertop."). A restored draft, and an edit whose stones no longer fit, are treated the same way.
- **The request refuses a stone its service does not offer**, on that stone's row (`projects.{i}.stones.{j}.stoneId`, "That stone is not offered for this service."). An edit is held to the same rule, for the inquiry's own stones too, whether the service changed or not.
- **Other details, with no stone picked**, says "Choose the stones you want in step 2 first. Their edge, finish and slab size will show here." with a button that scrolls back up to the stones, and step 2 says "Choose what you need first" until a service is chosen. With Help me choose that area is empty. The rest of the details stay as they are.
- **The questions appear one by one.** On first open only **1. What do you need?** is shown, with **Next** in the footer. Next checks that question alone ("Choose what you need." inline) and shows **2. Which stones?** under it; its Next, once a stone is picked, shows **3. Other details**, whose footer keeps **Continue to review**. **Help me choose** shows Other details at once. Every question shown stays open with all its fields, with no summaries and no Change button, so an earlier answer is changed where it was given. A restored draft shows every question its answers reach, and an edit or a project reopened from Review shows all three.
- Stored drafts keep version 8: their shape did not change.

The table is a new create migration and the seed data changed (three seeded inquiries now use stones their service offers), so an existing database needs `migrate:fresh --seed`.

# The first step is one page, with slab sizes and Installation

_Its first point is superseded by "Stones follow the service, and the questions appear one by one" above: the questions now appear one at a time with Next, and stay open once shown._

- **Step 1 shows every question at once:** What do you need, Which stones and Other details are all open, with no Next or Change buttons. The one way forward is **Continue to review**, which points at whichever question still needs an answer. The stone count and Clear sit above the grid.
- **The stones are one row that scrolls sideways** (swipe, or the previous and next arrows on every screen, each hidden at its end), two cards to a view on a phone and three from `md`, all as tall as the tallest. The next page loads as the row reaches its end, so the details under it never move.
- **Other details** has no headings. Slab size, edge profile and finish show on each stone's row; landmark, area, files and notes stay behind **Add more details**. Nothing is labelled "optional".
- **Slab size:** each stone row has a required free-text size (`inquiry_stones.slab_size`, not null), shown on Review and the inquiry page. The same stone, edge and finish can be asked for in two sizes. "Add it again with another finish" keeps the size, and "Apply to all stones" copies it with the edge and finish. It is in the create migration, so an existing database needs `migrate:fresh --seed`; the seeders give every row `120 x 60 cm`.
- **Required fields** Service type, Which application/furniture and Slab size are marked with `*`. The service, edge profile and finish dropdowns are the same height as "How would you like to get it?".
- **Installation** is a new service under Natural Stone & Applications.

# Frequently Asked Questions, and quicker message reminders

- **Frequently Asked Questions:** a client's composer has an icon beside the upload icons, which opens three questions above the input, each sent by its own button. Scrolling or swiping down over them, or pressing outside them, hides them. The list is `COMMON_QUESTIONS` in `resources/js/lib/common-questions.ts`. Staff never see it.
- **Staff message reminders** now go out after 3 minutes instead of 30 (`MESSAGE_REMINDER_AFTER_MINUTES`), and `messages:send-reminders` runs every minute instead of every five, so the delay holds. This covers the support pool, the staff member handling a thread and staff in group chats.
- **Clients** are emailed "waiting for your reply" (`AwaitingReplyNotification`) when they have not replied after 30 minutes (`MESSAGE_REMINDER_CLIENT_AFTER_MINUTES`), whether or not they have read the message. It replaces their unread reminder, and goes out once per batch of messages.

# Inquire asks what you need first

_Partly superseded by "Stones follow the service, and the questions appear one by one" above: the stones and the type filter follow the service, and `stoneTypes` is no longer a once prop._

The steps are now **1. What do you need?**, **2. Which stones?**, **3. Other details** and **4. Review and send**. An inquiry asks for one service, chosen from two dropdowns, rather than a service per stone.

- **Stone type replaces the old stone grouping's name everywhere**: model `StoneType`, table `stone_types`, column `stones.stone_type_id`, the `*_stone_type` pivots, the `type` field on stone payloads, and the brand page's `type` query param. Project categories and furniture types keep their names. `specifications.stoneType` is gone: read `type.name`.
- **`service_types` and `services`**: ten services under Natural Stone & Applications and Custom Stone Furniture, each with a description and features. `inquiries.service_id` holds the choice, and the per-stone work table is gone. `furniture_types` is down to Tables, Seating, Storage and Decorative Furniture, with no link to services.
- **The request** requires `projects[i][serviceId]`, refused when the service or its type is no longer offered, unless an edit already has it. Help me choose still needs a service. A row repeating a stone, edge and finish is added to the first, up to the quantity limit, rather than refused; the page still points the repeat out before it is sent.
- **Editing**: nobody may edit an approved inquiry, the super-admin included. Staff can change the service, and still never the client's files.
- **The stone grid** uses `StoneCard` (picture, name, type; no save or view control) and `StoneTypeSelect` from `md` up or `StoneTypePills` below it. The type combines with the tab and the search.
- **The stones come from the server a page at a time** as the reader scrolls, 16 on a phone and 24 from a tablet up, like Our Collection. The tab, stone type and search are server filters (`stone_tab`, `stone_type`, `stone_search`), so the page no longer holds the whole catalogue. Whether a picked stone is still on offer is the request's to say; a restored draft asks for its own stones by slug (`pickedStones`), and an edit is sent its own (`heldStones`).
- **The result of sending is a dialog**, `ResultDialog`, over the page rather than in place of it, so the stepper no longer counts it as a step. Booking an appointment uses the same one.
- **Stored drafts** moved to version 8, so a draft from the old order is discarded.

These edits are in the create migrations, so an existing database needs `migrate:fresh --seed`.

# Confirmation popups

`ConfirmDialog` is the app's one way to ask before doing something. Cancelling an inquiry (it was the browser's `confirm()`), logging out and removing a message all use it.

# A simpler inquiry: two steps, one project

The stepper is now **1. Your request** and **2. Review and send**. The first step is four questions on one page, one open at a time; an answered question closes to a line with a Change button.

- **One project per inquiry.** "Add another project" is gone, and the server refuses a second (`config/inquiry.php`, `MAX_PROJECTS`). Visits skip the stone and "where it is used" questions.
- **Edge and finish** start as "Not sure yet, advise me" and fold away behind "Choose edge and finish (optional)". Landmark, area, files and notes fold away behind "Add more details (optional)".
- **The project name is automatic** ("Kitchen Islands - Natural Stone Supply") and can be changed on Review. A name the reader gave is kept on later edits.
- **Help me choose** sends an inquiry with no stone. New column `inquiries.stone_advice_requested`, added to the create migration, so an existing database needs `migrate:fresh --seed`. Staff and clients see "Stone to be recommended by Regray" on the inquiry page and the chat card.

# Request a quotation from the Regray Team thread

A client with no inquiry going sees a floating "Request a quotation" button in their Regray Team thread, which opens the stepper. It reads "Continue your request" when this browser holds their draft.

- **`canRequestQuote`** on the thread response (`ThreadController::messages`) is decided by the server: the viewer's own support thread, `inquiries.create`, and no active inquiry. Only `sales_status = rejected` or `process_status = completed` ends an inquiry; `marketing_status = lost` and payment do not.
- **The ×** hides it for this browser tab, under `quote-prompt-dismissed` in `sessionStorage`. Nothing is stored on the server.

# Best seller is a stone category

A category is a best seller, not a single stone. The top three active categories by completed inquiries count, ties included (`BestSellerService::BEST_SELLER_COUNT`), and each stone takes it from its primary category.

- **Product cards** no longer show the Best Seller tag, and their payloads no longer carry `bestSeller`.
- **The brand page's Natural Stones filter** stars the best-selling categories (`filterOptions.categories.*.bestSeller`).
- **The stone page** shows its Best Seller badge when the stone's category is one. The Inquire page's Best Sellers filter follows the same rule.

# Products belong to brands, and each brand page has the collection

Every stone and furniture piece now has one brand. The collection moved from Home and the landing page onto each brand's page, under "Our Collection". Product URLs and breadcrumbs are brand-scoped. Projects are unchanged.

## What changed

### Database

- **`brands`** moved into its own migration (`2026_09_29_000003`), so it runs before `stones` (`000004`) and `furniture` (`000015`).
- **`stones.brand_id`, `furniture.brand_id`**: required, indexed, FK to `brands`, `RESTRICT`. Slugs stay globally unique. These edits are in the create migrations, so an existing database needs `migrate:fresh --seed`.

### Seeders

- **`DatabaseSeeder`** calls `BrandSeeder` before `StoneSeeder`. `StoneSeeder` and `FurnitureSeeder` attach everything to `regray-stone`, and call `BrandSeeder` themselves so they still work alone. The other brands have no products.

### Routes

- **Guest**: `/brands/{brand}`, `/brands/{brand}/stones/{stone}`, `/brands/{brand}/furniture/{furniture}`. **Signed in**: the same under `/dashboard`, with the existing permissions. A signed-in user on a guest URL gets a 301 to the dashboard form, marked `no-store`.
- A product resolves only under its own active brand and while active (`Brand::resolveRouteBinding`, `resolveChildRouteBinding`).
- **Old URLs 301**: `/{slug}` for a stone, `/furniture/{slug}`, `/dashboard/home/stones/{stone}`, `/dashboard/home/furniture/{furniture}`, `/dashboard/home/brand/{brand}`, and `/dashboard/home/{slug}` for a stone. `/{slug}` and `/dashboard/home/{slug}` still show projects.

### Brand page

- **`BrandController`** lists the brand's products through one union query (`BrandRepository::paginateProducts`), so All Categories has one search and one pagination, ordered by name case-insensitively. A single kind keeps its `sort_order`.
- **Query**: `collection=all|stones|furniture`, with `category` (and `size`, `thickness`) for stones or `furniture_type` for furniture. A param from another collection is ignored.
- **Page size**: 16 at a time on phones, 24 from tablet up, from the `grid_page_size` cookie the browser sets, so `per_page` is gone from the URL.
- **`brand-collection.tsx`** holds the grid and filters, moved out of `home-catalogue.tsx`. The second select is hidden under All Categories. A brand with no active products shows "Products coming soon" and no filters.
- **Home and landing** keep the hero and the brand tiles. The `collection` param is gone from both controllers.

### Breadcrumbs

- `catalogueCrumbs` builds Regray / Home / Brand / Product from the payloads, which now carry `brand { slug, name }`. The workspace header shows it; guests see no breadcrumbs. The Saved doors keep their Saved trail.

# Brands and furniture on Home, brand and furniture pages, and no stone project types

Home now has one heading, "Our Collection", over the brands and the products. The brands come from the database, one full-width tile per row with a tagline, each linking to its own page. The second collection is Furniture, not projects. The stone profile drops Project Highlights and gets an "Ask a Quote" button. Stones no longer have project types. Run `php artisan migrate:fresh --seed`.

## What changed

### Database

- **`brands`** (in the projects migration, above `projects`): slug (unique), name, logo_path, thumbnail_path, tagline (120), description, website_url, is_active, sort_order. **`projects.brand_id`**: nullable FK to `brands`, `SET NULL` on delete.
- **`furniture`** (in the project categories migration): slug (unique), name, description, thumbnail_path, `project_category_id` (FK, `RESTRICT`), is_active, sort_order.
- **`saved_furniture`** (same migration): user_id and furniture_id (both FK, `CASCADE`), created_at; primary key on the pair, like `saved_stones`.
- **`project_category_stone` is gone**: its migration is deleted. Stones no longer filter by project type. `category_project` stays: projects still have types.

### Seeders

- **`BrandSeeder`** (before `ProjectSeeder`): the six brands in their old order. Each logo is copied from `database/seeders/data/brands/` to the public disk (`config('filesystems.public_disk')`) as `brands/<random>.webp`; seeding again keeps a logo that is already there. Descriptions are written from each brand's own site (taglines are ours, to replace with approved copy); websites are set where the brand's own site was confirmed.
- **`ProjectSeeder`**: a project's `brand_slug` sets its brand; Recidencia Del Hamor and Belo Medical Group are Regray Stone's. Stone project types are no longer attached.
- **`FurnitureSeeder`** (after `ProjectSeeder`): six sample pieces, Rounded Table among them, with no photos.
- The logos moved out of `public/images/brands/`, so they are served only from the disk.

### Backend

- **Home** (`Home\StoneController`): `?collection=furniture` lists furniture (`search`, `project_category`, `page`, `per_page`), anything else lists stones. The projects branch and the classes only it used are gone: `ListProjectsAction`, `ProjectFilterData`, `ProjectIndexRequest`, `ProjectService::listPublishedProjects`, `ProjectRepository::paginatePublished` and `::filterOptions`. `filterOptions.projectCategories` is now `filterOptions.projectTypes`, for the furniture select. `brands` (active, by sort order) and `filterOptions` are sent once (`Inertia::once`).
- **New pages**: `GET brands/{brand}` (`brands.show`, `BrandController`, `BrandProfileResource`) and `GET furniture/{furniture}` (`furniture.show`, `FurnitureController`, `FurnitureProfileResource`), both guarded by `home.view`. An unknown, inactive or malformed slug is a 404.
- **Saved furniture**: `PUT`/`DELETE saved/furniture/{furniture}` (`saved.furniture.store`/`.destroy`, `SavedFurnitureController`), guarded and throttled like saved stones. `savedFurnitureSlugs` is shared next to `savedStoneSlugs`, and the Saved page also gets `savedFurniture`.
- **Stone profile**: the payload no longer has `projects`.

### Frontend

- **Home**: the hero's "Discover Brands" button is gone. The brand tiles are as tall as the hero (now taller), link to their pages, and size each logo so the brand names read at one height (through a slug-keyed map); each brand's description sits inside its tile, right beside the logo in the bottom left (under it on phones). Stone and furniture cards are one `ProductCard` (was `StoneCard`), and the second select reads "All Product Types" under Furniture. The selects are Collection (Natural Stone, Furniture) and then the categories or project types for it. Changing the collection resets the second select and reloads.
- **Brand page** (`brand-profile`): hero, logo, name, tagline, description, a website button, and a "Coming soon" Collection section (the payload still carries the brand's projects). **Furniture page** (`furniture-profile`): a sample layout. Both are kept plain, for a redesign.
- **Stone profile**: Project Highlights is gone. "Ask a Quote" opens the inquiry stepper, for whoever may send one, and the save heart moves up above it.
- **Saving furniture**: furniture cards on Home and the furniture page have the same save heart as stones, and the furniture page has the same "Ask a Quote" button (`AskQuoteButton`, shared with the stone page). The Saved page lists furniture in its own section, and the sidebar's Saved count includes it. `useSavedStones` now sits on a generic `useSavedItems`, with `useSavedFurniture` beside it.
- Product grids use `gap-3.5 md:gap-4.5`.

# Inquiry and Leads tables, Update Status by role, and Manila time

The Inquiry page is now one table for every staff role, with the actions each role has on a row: View, Edit, the status of the track it owns, and Upload job order.

Logistics' first status is renamed **`order_received`** (was `received`), everywhere: enum, CHECKs, display value, seeds and labels ("Order received"). Each status move goes through one **Update Status** dialog, with a required note and the files and amount its target needs, and the server checks all of it again. The Leads page uses the same table. Files are grouped per status update, and the client sees them that way. The app now runs on Manila time. Run `npm install` (a new Radix package) and `php artisan migrate:fresh --seed`.

## What changed

### Database

- **`inquiry_files`:** `document_type` adds `billing_statement` and `invoice`; new `status_history_id` (FK `inquiry_status_history`, `RESTRICT`, indexed): the status update a file came with, so each update's files are one group.
- **`lead_status_history`:** new `note` (500), why a lead was won or lost.
- Both edits are in the tables' create migrations.

### The flow (ERD section 4)

- **Sales** moves to any value but its current one once started; `rejected` is final. **Quoted** is the client's verbal approval in the group chat and needs the quotation (client-visible) and the quoted total; the job order is optional there. Each quote is a new `quote_revision`. Quoting no longer starts payment.
- **Job order:** with the quote, or later from its own row action (`POST inquiries/{reference}/job-order`, sales, once). It starts logistics at `order_received`; until then the inquiry shows `quoted`.
- **Payment** starts NULL and only once quoted, forward only: `awaiting` with the billing statement, then `partial` or `fully_paid` with receipts, an invoice and the amount received (a `payment_transactions` row). A partial payment must leave a balance; `fully_paid` must bring the payments to exactly the quoted total.
- **Logistics** moves to any value but its current one once the job order has started it; `completed` is final. No files.

### Backend

- **Permissions:** `leads.update` (marketing), `inquiries.edit` (marketing, sales), `inquiries.status.sales` (sales), `inquiries.status.payment` (accounting), `inquiries.status.process` (logistics); the admin holds all. Technical and owner only read.
- **Endpoints:** `POST inquiries/{reference}/status` (track, to, note, `files[type][]`, `quotedTotal` or `amountReceived`; `InquiryPolicy::updateStatus` then `InquiryStatusUpdateService`, in one transaction); `POST leads/{reference}/status` (to, note; was a PATCH without a note); `GET inquiry/{reference}/edit` and `PATCH inquiry/{reference}` (staff Edit: the project only, never the client, a status or the client's files).
- **Rules:** `InquiryStatusRules` (allowed targets, required files, extra field), mirrored by `resources/js/lib/status-rules.ts`. `InquiryStatusService::transition()` takes a note and returns its history row.
- **Uploads:** `InquiryFileUploads` follows the track's permission instead of the role, so the admin may upload too: quotation and job order with `inquiries.status.sales`; billing statement, receipt and invoice with `inquiries.status.payment`.
- **Lists:** `ViewController::inquiry` and `::leads` send `{ data, meta }` and `filters` (`DataTableRequest`: search, page, perPage of 10, 25, 50 or 100). Each row's `actions` are the `Gate::allows` checks its routes make, plus whether the inquiry's state still allows them. Contact is the phone number; the Leads list also sends the email.
- **Details:** staff open any inquiry on `inquiry.show` (the list's View); a client still only their own. Documents come grouped per update, headed by its status and date; the job order is never sent, to anyone.
- **Timezone:** `app.timezone` is `Asia/Manila`, and the database session reads in the same zone. Eloquent converts every date to the app's zone before writing it, so a stored instant never moves; only display changes.

### Frontend

- New `ui/table`, `ui/pagination`, `ui/radio-group` (with `@radix-ui/react-radio-group`), `DataTable` (debounced search, page size, pager, skeleton rows, EmptyState; server-side through partial reloads), `RowActions` (one icon button per task, each with a tooltip and label), `StatusUpdateDialog`, `formatDate` ("June 22, 2020", in Manila).
- **Inquiry page:** Date, Inquiry No., Client, Contact (phone), Status (the inquiry status, and the payment status beside it once started), Actions; Add (marketing, sales, admin) opens the Platform or Direct modal.
- **Status colours:** every inquiry and payment status has its own colour (`statusTone()` in `lib/inquiry-statuses.ts`), the same on every page and for every role. The payment badge reads "Awaiting", not "Awaiting payment".
- **Sidebar:** Leads sits above Inquiry.
- **Direct (walk-in) client:** the phone number is required (the form's first contact, and the server refuses a client without one); Viber, WhatsApp and email are optional.
- The Update Status dialog is wider, with a group's files side by side. A slot that takes one file (quotation, job order, billing statement, invoice) says so and refuses a second; `FileUpload` has a `maxFiles` prop for it.
- **Leads page:** Date, Client, Contact (phone), Email, Actions (View; Won and Lost while idle, each with a note). View shows the lead, its history with notes and its inquiries, with Create inquiry and a group chat per inquiry.
- Staff edit on the Inquire page in edit mode, without attachments, back to the Inquiry list.

### Tests

- New `tests/Feature/Inquiry/InquiryDashboardTest.php`: the role-to-action matrix (admin included), quoting with its grouped files, quoting without the job order and uploading it later (once), the status endpoint refusing the current status, a missing note, quotation or quoted total, and a payment that does not add up; payment starting NULL and needing a billing statement; a job order never on the details page; a booking's stored instant unchanged and shown in Manila.
- New `tests/js/dashboard.test.mjs`: `formatDate`, status options, required file groups, page sizes and clamping, the pagination range text.
- Updated: `InquirySeedConsistencyTest` (payment and process no longer start together; each update's files grouped), `LeadStatusTest`, `LeadsPageTest`, `QuoteDetailsTest`, `InquiryFileUploadsTest`, `SchemaTest`, `WorkspacePagesTest`, and the schedule tests that read times (now Manila).

# Staff ask Platform or Direct before opening an inquiry; walk-in clients without an account

When marketing or sales press **Inquire**, a modal asks first whether the client has a Regray account. **Platform** ("The client has a Regray account.") finds the account and then one of its leads, as before. **Direct (walk-in)** ("The client has no account.") takes the client down, checks for a duplicate contact, and opens the inquiry with no lead and sales at `negotiation` straight away. Every client now has a record in a new `clients` table, `platform` or `direct`; there is no `walk_in` kind. The client's own Inquire flow is unchanged. Run `php artisan migrate:fresh --seed`.

The walk-in and direct clients prompt and the assign-to-account addendum this builds on were not available; the `clients` and `client_contacts` design below is drawn from this addendum alone.

## What changed

### Database

- **New `clients`** (`2026_09_29_000018_create_clients_table`): `kind` (CHECK `platform`, `direct`), `user_id` (nullable, unique, `RESTRICT`), `full_name`, `company`, `address`, `created_by`. `platform` if and only if `user_id` is set is the app's rule. An account has one record at most; records are never merged.
- **New `client_contacts`** (`2026_09_29_000035`): `kind` (CHECK `phone`, `viber`, `whatsapp`, `email`) and a normalised `value`, unique per kind and value across all clients (`idx_client_contacts_once`), which is what the duplicate check finds.
- **`inquiries`:** `client_record_id` (FK `clients`, `RESTRICT`, indexed) is the inquiry's client; `client_id` (the account) is nullable, NULL for a direct client.
- **`schedules`:** `client_id` is nullable, NULL only for a direct client's inquiry visit.

### Backend

- `ClientKind` and `ContactKind` enums; `Client` and `ClientContact` models; `ClientRepositoryInterface`; `ClientService` (`findOrCreateForUser()`, `createDirect()` with the duplicate check, `searchAccounts()`).
- Every inquiry is filed under a client record: an account's is made the first time it is needed (by the client's own inquiry or by staff on the Platform branch).
- New staff routes, guarded like the staff stepper (`inquiries.view` and `inquiries.create`): `GET inquiry/inquire/accounts` (client accounts by name or email), `POST inquiry/direct-clients` (201 created, or 200 with `existing: true` and the matched contact when the client is already on file; nothing is created then), `POST inquiry/direct-clients/{client}/inquiries` (a direct client only; a platform record is a 404 there).
- `InquiryService::createForDirectClient()`: no account, no lead, sales `negotiation` with its history row by the staff member, the visit booked by them. `SupportConversationService::cardThreadFor()` returns null for a direct client's inquiry with no group chat, so it posts no card.
- Lead options sent to the Inquire page carry `clientId`, so the Platform branch shows only the chosen account's leads that this role may use.

### Seeders

- `InquirySeeder` files every seeded inquiry under a client record (a platform record per account) and adds one direct client, Carmela Reyes of Reyes Bakeshop (phone, Viber, email), with INQ-1062 at `negotiation`: no lead, no card, its visit with no account.

### Frontend

- `StaffInquireDialog` (Platform or Direct) opens from the staff Inquire button (`useInquiryEntry`), and on the staff stepper URL when no branch is chosen. The branch and the lead are kept in the URL (`?kind=`, `?lead=`).
- `StaffInquireStart`: the Platform account search and lead step, and the Direct form (full name, company, address, contact rows) with the "already on file" offer. The stepper shows who it is for ("For Carmela Reyes · Direct (walk-in)") with "Change client", and takes no attachments.
- `lib/staff-inquire.ts` (the two options and the contact kinds) and `lib/staff-clients-api.ts`.

### Tests

- New `tests/Feature/Inquiry/StaffInquireTest.php`: account search for staff only, lead options with their client, a platform record made once, a direct client taken down and normalised, the duplicate offer, validation, a direct inquiry with no lead and sales at `negotiation`, the direct route refusing a platform record, and no `walk_in` value in the schema or anywhere in `app`, `database`, `resources/js` and `routes`.
- `SchemaTest`: client kinds, one record per account, unique contacts, a direct client's inquiry and visit with no account. `InquirySeedConsistencyTest`: every inquiry has a client record, direct ones with no lead and no card.
- `tests/js/staff-inquire.test.mjs`: exactly two options. e2e: `m-staff-modal.spec.ts` (the modal, the client never seeing it, the duplicate offer), and the staff stepper specs now enter past the modal.

# Marketing works leads; group chats belong to an inquiry

_Its group chat rules are superseded by "Who sees which inquiries, visits and group chats" above: owners are no longer added, a group takes exactly one sales and one technical member and later one accounting and one logistics member, and being in the group assigns them to the inquiry._

Marketing's status moves off the inquiry onto a **lead**: marketing's record of one client, created when a marketing user is given the client's Regray Team thread, with its own status (`idle`, `won`, `lost`). Every inquiry points to its client's lead. A won lead starts sales on its inquiries; a lost lead shows them cancelled. Marketing gets a **Leads** page, staff open inquiries for a lead's client, and a group chat is now made for one client's inquiry, with its status cards posted there. Clients see only the inquiry status and the payment status. Run `php artisan migrate:fresh --seed`.

## What changed

### Database

- **New `leads`** (`2026_09_29_000018`): `reference` (`LEAD-0001`, from `lead_reference_seq`), `client_id` and `marketing_user_id` (both `RESTRICT`), `status` (default `idle`, CHECK `idle`, `won`, `lost`), `status_changed_at`. Indexes on `status`, `marketing_user_id` and `client_id`, and a partial unique `idx_leads_client_open` on `client_id` where the status is `idle` or `won`: a client has one open lead at a time.
- **New `lead_status_history`** (`2026_09_29_000034`): `from_status`, `to_status` (CHECKed), `changed_by` (set null), `changed_at`; index `(lead_id, changed_at)`. Append only.
- **`inquiries`:** `marketing_status`, `marketing_status_changed_at`, their CHECK and their index are gone. `lead_id` is added (nullable, `RESTRICT`, indexed): NULL until the client's thread is claimed.
- **`inquiry_status_history`:** the `track` CHECK is `sales`, `payment`, `process`; `pending`, `won` and `lost` are gone from the status CHECKs.
- **`conversations`:** `inquiry_id` is `RESTRICT` (was set null), and unique only among groups (`idx_conversations_inquiry_group`, `WHERE type = 'group'`): an inquiry has one group chat at most.
- **`messages`:** `announced_marketing_status` is gone, with its CHECK and its place in `idx_messages_inquiry_card_once`. An inquiry card needs only `inquiry_id` and `announced_status`.
- Every change is in the table's create migration; the two new tables have their own.

### Backend

- **Enums:** new `LeadStatus`. `MarketingStatus` and `InquiryStatusTrack::Marketing` are gone. New permission `leads.view`, granted to marketing alone; `inquiries.create` is now also granted to sales.
- **`InquiryStatusCalculator`:** takes `?LeadStatus` instead of marketing. Rule 1 is cancelled when the lead is lost or sales is rejected; in SQL, an `EXISTS` on `leads`. `Inquiry::leadStatus()` reads it from a selected `lead_status` (`withLeadStatus` scope), the loaded lead or the database.
- **`LeadService`:** `assign()` (claim and reassign: creates the client's idle lead, moves an idle lead to the new holder, links unlinked inquiries), `leadForNewInquiry()` (the open lead, or a new idle lead for the thread's holder after a lost one) and `transition()` (status, history row and `LeadStatusChanged` in one transaction). The listener `ApplyLeadStatusCascade` starts sales at `negotiation` on won (through `InquiryStatusService::transition()`), and on lost cancels open visits and posts a card for each inquiry whose display status changed. The claim action runs `assign()` in the claim's transaction.
- **Creating:** a new inquiry has no role status and no history row; it links to the client's open lead, and starts sales at once on a won lead. Staff open one for a lead's client with `POST leads/{reference}/inquiries` (`inquiries.view` and `inquiries.create`, then `LeadPolicy::createInquiry`: marketing its own idle or won leads, sales won leads). Staff send no attachments; the visit is booked by the staff member. The staff `POST inquiry/inquire`, which filed the inquiry under the staff member as the client, is gone.
- **Cancelling:** unchanged for the client (only before approval). Sales started: sales `rejected`. Not started: the lead becomes `lost` (cancelling every inquiry on it). No lead yet: sales `rejected` from NULL.
- **Leads page:** `GET leads` (`leads.view`), `ViewController::leads`: tabs Idle, Won, Lost with counts; the marketing user's own leads (every lead for the admin). `PATCH leads/{reference}/status` marks an idle lead won or lost (`LeadPolicy::update`: its marketing user).
- **Group chats:** `GroupConversationService::create()` takes a client and one of that client's inquiries, which the group is bound to. Marketing picks staff from sales and technical only; every owner is always added; the creator is its admin. A sales member of an inquiry's group may add accounting and logistics users and nobody else (`GET`/`POST message/{conversation}/members`, `ConversationPolicy::addMembers`). The `TODO(inquiry-binding)` notes are resolved: cards go to the inquiry's group chat once it has one.
- **Resources:** `InquiryDetailsResource` drops `marketingStatus` and the marketing history; an inquiry cancelled by its lost lead ends its activity log with `inquiry` `cancelled`. Staff are also sent `lead` (reference, status); a client never is. Cards drop `announcedMarketingStatus`. `ConversationResource` has `canAddMembers`.

### Seeders

- **`InquirySeeder`** writes eight leads with their history (won where sales started, lost where cancelled before sales, idle otherwise), each held by `marketing@example.com`, who is given the client's Regray Team thread when the lead was created. INQ-1050 and INQ-1054 moved to Lucas Moreau, whose first lead was lost and whose next inquiry opened a new idle lead; every inquiry still shows the status it did. Three inquiries (INQ-1044, INQ-1046, INQ-1049) have a group chat staffed by the rules above, with accounting and logistics added later on the two approved ones; their cards go to the group from when it was made.
- `E2EMessageSeeder` and `ConversationSeeder` no longer write marketing status; `ConversationSeeder` leaves a thread InquirySeeder already assigned as it is.

### Frontend

- **`pages/leads.tsx`:** tabs with counts; each row has the reference, client, linked inquiries, lead badge and updated date, and Mark won, Mark lost (with a confirmation), Create inquiry and a group chat per inquiry without one. **Leads** is in the sidebar for `leads.view`.
- **Staff Inquire:** picks the lead first (`?lead=` in the URL), then the usual steps, without attachments, sent under the lead.
- **Group form:** client, then one of the client's inquiries (those with a group are disabled), then staff; owners are listed as always included. Sales members of an inquiry's group get an "Add accounting or logistics" control in the thread header.
- `lib/lead-statuses.ts` and `LeadStatusBadge`; marketing is gone from `lib/inquiry-statuses.ts`, the badge, the types and the mock data.

### Tests

- New `tests/Feature/Lead/LeadStatusTest.php` and `LeadsPageTest.php`: lead on claim and on reassignment, won starting sales, lost cancelling inquiries and visits, client cancel before sales marking the lead lost, a new lead after a lost one, page access by role, and staff inquiry creation by role.
- `GroupConversationTest`: sales and technical only for marketing, owners always added, inquiry of the chosen client, one group per inquiry, cards into the group, later additions by sales.
- `InquiryStatusCalculatorTest` covers lead NULL, idle, won and lost, PHP against SQL on all 576 combinations. `SchemaTest`, `InquirySeedConsistencyTest`, the card, Quote, service and repository tests, `tests/js/inquiry-statuses.test.mjs` and the e2e staff Inquire specs follow the new rules.

# A role's status exists only once its stage has started

Sales, payment and logistics are no longer set from the moment an inquiry is created. Each is NULL until its stage starts, and nothing is shown for it until then. Marketing starts at creation (`pending`). Sales starts when marketing is won (`negotiation`). Accounting and logistics start together when the client approves the quotation, which sets sales to `quoted`: payment at `awaiting`, process at `received`. Until approval an inquiry shows only marketing and sales. The flow that starts the stages is written down (`docs/database/regray-erd.md`, section 4) but not built. Run `php artisan migrate:fresh --seed`.

## What changed

### Database

- **`inquiries`:** `sales_status`, `payment_status` and `process_status` are nullable with no default, and so are their `*_changed_at`. Their value CHECKs stay and pass a NULL. `marketing_status` is unchanged: `NOT NULL`, default `pending`. No CHECK ties payment and process together; the app sets them together.
- **`inquiry_status_history`:** an inquiry's first entry is marketing `pending` only. Sales, payment and process begin, from NULL, when their stage starts.
- **`messages`:** an `inquiry_card` needs `inquiry_id`, `announced_status` and `announced_marketing_status`; the sales, payment and process snapshot columns are NULL until their stage started. `idx_messages_inquiry_card_once` reads those three through `COALESCE(column, '')`, so a snapshot with NULLs is still posted once.

### Backend

- **`InquiryStatusCalculator`:** takes a nullable sales and process status. The logistics status shows once the job order is in and process is set; the sales status shows once sales is set (no longer "once marketing is won"). The SQL `CASE` treats NULL the same way.
- **Creating:** a new inquiry sets marketing only, with one history row.
- **Cancelling:** the client can cancel only before approving the quotation. It marks sales `rejected` once sales has started, and marketing `lost` before it has; open schedules are cancelled either way. From sales `quoted` on, the client's Cancel is shown locked ("You approved the quotation, so only the team can cancel now. Message the team.", `InquiryActions::CANCEL_LOCKED_WHEN_QUOTED`) and the endpoint refuses it with the same sentence: only sales can cancel then, by rejecting, which shows the inquiry as cancelled. The sales reject action itself is not built.
- **Resources:** the details page and the thread card send `null` for a stage not started, never a placeholder. The Quote card sends `paymentStatus` as stored, which is null until approval. `InquiryDetailsResource` sends the client's activity log (sales, payment and logistics changes, a stage starting included; marketing left out except a cancel) and `documents`: the quotations (with their revision) and payment receipts the team has shared, oldest first, without paths. The job order is internal and never sent.
- `createInquiryCardOnce()` and `PostInquiryStatusCard` take and post NULL snapshot columns.

### Seeders

- **`InquirySeeder`** sets each role status only when its stage starts, in history, inquiry and cards alike, and refuses a sales event before sales has started. Every reference and every display status is unchanged; only the NULLs are new (see the inquiry list in the report).
- `E2EMessageSeeder` writes NULL for stages not started in its card snapshots and inquiries.

### Frontend

- `StatusBadge` takes `null` and renders nothing. The group is named in its tooltip.
- `lib/inquiry-statuses.ts`: `startedStatuses()` leaves out every stage not started.
- **Details page:** two badges at most: the inquiry status, and the payment status once it is set. The aside has the **Activity Log** in the client's words ("Inquiry sent", "In discussion", "Quote approved", "Awaiting payment", "Partially paid", "In production"…), newest first, with the date always on the right, and below it **Documents**: each quotation ("Quotation · Rev 2") and payment receipt, with its file name, size and date. The wording is `activityLabel()` and `documentLabel()` in `lib/inquiry-statuses.ts`.
- **Quote list and thread card:** the inquiry status, then the payment badge only when payment is set.

### Tests

- `InquiryStatusCalculatorTest`: the NULL cases, and PHP and SQL agreeing on all 432 combinations, NULL included.
- `SchemaTest`: NULL accepted for sales, payment and process; invalid values still refused; marketing defaults to `pending`; an inquiry card needs its marketing status; a snapshot with NULLs is posted once.
- `InquirySeedConsistencyTest`: no role status before its stage started, payment and process both NULL or both set, each history track starting with its stage and ending on its current value, no duplicate snapshots.
- `tests/js/inquiry-statuses.test.mjs`: a null payment, sales or logistics status gives no badge.
- Cancel, card, details and creation tests follow the new rules.

# One inquiry is one project, with four role statuses and one display status

An inquiry is now one project: the project level (`inquiry_projects`) is gone and its columns are on `inquiries`. A client who wants another project opens another inquiry, and the Inquire page opens one inquiry per project it sends. Each inquiry has four role statuses (marketing, sales, accounting's payment, logistics' process), all set from the moment it is created, and one display status, the inquiry status, which is the single status shown for it everywhere. Sales uploads quotations and the job order, accounting uploads receipts. The Quote list and the details page are reworked. The flow between the statuses is written down (`docs/database/regray-erd.md`, section 4) but not built: only the client's cancel moves a status. Run `php artisan migrate:fresh --seed`.

## What changed

### Database

- **`inquiries`** loses `status` and `status_changed_at` and gains the project's `name`, `location`, `landmark`, `area_sqm` and `notes`; `marketing_status` (default `pending`), `sales_status` (default `negotiation`), `payment_status` (default `awaiting`) and `process_status` (default `received`), each `NOT NULL` with its own value CHECK and `*_changed_at`; and `quoted_total` (`> 0`) and `quote_revision` (`>= 1`). Indexes on `client_id` and each status.
- **Renamed and re-keyed on `inquiry_id`:** `inquiry_services`, `inquiry_categories`, `inquiry_stones` (still unique on stone, edge and finish). `inquiry_files` is re-keyed too and gains `document_type` (`client_attachment`, `quotation`, `receipt`, `job_order`) and `revision` (`>= 1`).
- **`inquiry_status_history`** gains `track` (`marketing`, `sales`, `payment`, `process`). `to_status` and `from_status` take any role value, with no link to the track; `draft` is gone. Each inquiry's first four entries are the defaults, from nothing.
- **`schedules`:** partial unique `inquiry_id WHERE inquiry_id IS NOT NULL`, one deadline visit per inquiry.
- **`messages`:** the `project_card` type and `inquiry_project_id` are gone. An `inquiry_card` carries `announced_status` (a display status) and `announced_marketing_status`, `announced_sales_status`, `announced_payment_status`, `announced_process_status`, each with a value CHECK; every other type leaves them NULL. `idx_messages_inquiry_card_once` is unique on the whole snapshot.
- **Removed:** the `inquiry_projects`, `quotations`, `job_orders` and `payments` create migrations. `payment_transactions` is recreated as `2026_09_29_000033`, keyed on `inquiry_id`.
- Only single-column value and range CHECKs were added; nothing ties one status to another. Every change is in the original create migration of its table.

### Backend

- **Enums:** `InquiryStatus` is the display status (16 values) with `group()` for the Quote tabs (`InquiryStatusGroup`: pending, in progress, closed, cancelled). New `MarketingStatus`, `SalesStatus`, `PaymentStatus` (without `refunded`), `ProcessStatus`, `InquiryStatusTrack` and `DocumentType`. `InquiryProjectStatus`, `QuotationStatus`, `JobOrderStatus` and `MessageType::ProjectCard` are gone.
- **`InquiryStatusCalculator`:** the display rule in PHP (`calculate()`) and as a SQL `CASE` (`sql()`). `Inquiry` reads it as `$inquiry->status` and has `withDisplayStatus`, `whereDisplayStatus`, `inStatusGroup` and `withJobOrderFlag` scopes. A removed job order file does not count.
- **Models:** `Inquiry` holds the project's relations (`services`, `categories`, `stones`, `files`, `schedule`, `paymentTransactions`). `InquiryProject`, `Quotation`, `JobOrder` and `Payment` are gone; `InquiryProjectStone` is `InquiryStone`.
- **`InquiryFileUploads`:** who uploads which document (the inquiry's client, sales, accounting). The client's own uploads go through it.
- **`InquiryStatusService::transition()`** takes a track, and `InquiryStatusChanged` carries it. A client's cancel sets sales to `rejected` and cancels the open schedule.
- **`InquiryActions`** reads the inquiry: Update is open until the client approves the quotation (sales quoted), the invoice from approval on, Cancel until closed or cancelled. `UPDATE_LOCKED_WHEN_ONGOING` is `UPDATE_LOCKED_WHEN_QUOTED` again and `UPDATE_LOCKED_WHEN_LOST` is `UPDATE_LOCKED_WHEN_CANCELLED`; their wording is unchanged.
- **Creating and editing:** `InquiryService::create()` returns one inquiry per project sent, and the success flash names every reference. Update on a Quote card opens the inquiry's project at the first step (Services) with every answer filled in, instead of on Review; Review is still where Save changes is. The edit still sends one project, which must be this inquiry, and only ever keeps or drops client attachments. `ScheduleService::createForInquiryProject` is `createForInquiry`.
- **Cards:** `EloquentMessageRepository::createInquiryCardOnce()` takes the snapshot (and an optional time) and inserts it once. `PostInquiryStatusCard` posts the inquiry as it is. `InquiryCardResource` sends the project name and location, the announced snapshot and the current display status.
- **Resources:** the Quote card sends `status` and `paymentStatus`, which is null until the client has approved the quotation (sales quoted). `InquiryDetailsResource` sends one flat `project`, `status`, `marketingStatus`, `salesStatus`, `paymentStatus` and `processStatus`, and `history`: every role status change (track, status, time), oldest first, without the four starting defaults and without who made it. `statusHistory` is no longer sent.

### Seeders

- **`InquirySeeder`** throws in production. It replays each inquiry's events against the flow before writing (a step out of order, payments that do not add up, or an inquiry not ending at the status its data says it shows stops it), then writes the inquiry, handlers, schedule, marketing and sales history, quotation files, the approval, the job order, payments with receipts, and logistics history, every file through `InquiryFileUploads`. One inquiry card per distinct snapshot goes into the client's Regray Team thread, each client's in time order.
- **`data/inquiries.php`:** 21 inquiries. Every existing reference, client, handler and attachment is kept; the second projects of INQ-1048, INQ-1041 and INQ-1046 are now INQ-1049, INQ-1042 and INQ-1047, and INQ-1050 to INQ-1061 are new. Between them every display status and every payment status is shown. `inquiry_reference_seq` is set past the seeded references.
- `E2EMessageSeeder` writes one card per display status with a matching snapshot. `ConversationSeeder` no longer writes inquiry cards.

### Frontend

- `lib/inquiry-statuses.ts` (new, import-free): the status types, a label map for every display, marketing, sales, payment and logistics value, and the badge treatment (solid for reached states, outline for open ones, secondary for stopped ones).
- `components/inquiry-status-badge.tsx`: one `StatusBadge` read in its group (`inquiry`, `marketing`, `sales`, `payment`, `process`).
- **Quote list:** each card shows the inquiry status, and the payment status beside it once the client has approved the quotation (sales quoted). The tabs are All, Pending, In progress, Closed, Cancelled (`QUOTE_STATUS_TABS` in `lib/quote-filters.ts`).
- **Details page:** the Status card, the collapsing, "Project N" and the "N projects" line are gone. The header has the reference, the inquiry status badge and, once sales is quoted, the payment status badge, with no captions. The project's name heads its section. The side column is an **Activity Log**: every marketing, sales, payment and logistics change ("Sales · Site visited"), newest first, ending on "Inquiry sent".
- **Thread card:** the sub-line is the project name and the status row is two badges, the announced display status and payment status. The project card is gone.
- `data/inquiries.ts`, `types/quote.ts`, `types/message.ts`, `lib/thread-cards.ts` and `lib/message-grouping.ts` use the new shape.

### Tests

- `SchemaTest`: every value CHECK and unique index refuses a bad row, no CHECK ties statuses together, and each `messages` type rule still holds.
- `InquiryStatusCalculatorTest`: every precedence case, and PHP and SQL agreeing on all 330 combinations. `InquiryFileUploadsTest`: quotations and job orders by sales only, receipts by accounting only.
- `InquirySeedConsistencyTest`: display statuses, PHP and SQL alike; payments against the payment status; each history track; documents and their uploaders in flow order; one card per snapshot; the coverage list; and the production guards.
- Existing tests, `tests/js` and the Playwright specs use the new statuses and the single project. `ProjectCardTest` is folded into `InquiryStatusCardTest`.

# Inquiries broken down into projects: quotations, job orders and payments

An inquiry's projects (`inquiry_projects`) now each have a status, quotations (one row per revision), job orders and a payment with its transactions. The inquiry's status is read from its projects'. The seeded demo inquiries carry realistic data for all of it, and a project card shows a project's snapshot in the thread. The rules that move statuses along are written down (`docs/database/regray-erd.md`, section 4) but not built: nothing changes a status by them yet. Run `php artisan migrate:fresh --seed`.

## What changed

### Database

- **Statuses:** `inquiries.status` is `pending`, `ongoing`, `closed` or `lost`. `completed` became `closed` and `cancelled` became `lost`; `quoted` and `paid` are gone. `inquiry_status_history` has a CHECK on the same list plus `draft`, which stays history-only.
- **`inquiry_projects`:** `status` (`pending`, `ongoing`, `closed`, `cancelled`), `status_changed_at`, and an index on `(inquiry_id, status)`. A new project starts `pending`.
- **New tables**, one create migration each (`2026_09_29_000033` to `000036`):
    - `quotations`: unique `(inquiry_project_id, revision_no)`, and one live quotation (pending, closeable or closed) per project (`idx_quotations_one_live`).
    - `job_orders`: the reference comes from `job_order_reference_seq`, like inquiry references.
    - `payments`: one per quotation, and the status has to agree with the amounts (awaiting has nothing paid, partial some, fully paid all of it).
    - `payment_transactions`: the deposits and refunds behind a payment. `amount_paid` is the sum of its `payment` rows.
- **`messages`:** `type = 'project_card'` with `inquiry_project_id`, `announced_status` (the project's), `announced_quotation_status` and `announced_payment_status`. Every other type has to leave the three new columns NULL. `idx_messages_project_card_once` keeps a snapshot to one card per conversation and project.
- Every change is in the original create migration of its table.

### Backend

- **Enums:** `InquiryStatus` is `Pending`, `Ongoing`, `Closed`, `Lost` plus `Draft`. New `InquiryProjectStatus`, `QuotationStatus`, `JobOrderStatus`, `PaymentStatus`, and `MessageType::ProjectCard`.
- **Models:** `Quotation`, `JobOrder`, `Payment`, `PaymentTransaction`. `InquiryProject` has a status cast and `quotations()`, `jobOrders()` and `payments()`; `Message` has `inquiryProject()`.
- **Renames, not redesigns:** `InquiryActions` and `InquiryStatusService` read the new names. A client's cancel makes the inquiry `lost`. Ongoing takes the place of both quoted and paid, so it keeps quoted's locked Update and Cancel and paid's invoice. `UPDATE_LOCKED_WHEN_QUOTED` is now `UPDATE_LOCKED_WHEN_ONGOING`, and `UPDATE_LOCKED_WHEN_CANCELLED` is now `UPDATE_LOCKED_WHEN_LOST`; their wording is unchanged. The cancel refusal now reads "Only pending or ongoing inquiries can be cancelled."
- **Project card:** `EloquentMessageRepository::createProjectCardOnce()` posts a snapshot once (`insertOrIgnore`, like `createInquiryCardOnce`), at an optional time. `Message\ProjectCardResource` sends the inquiry reference, project name and location, and the three statuses; `MessageResource` sends it as `projectCard`. `ConversationResource` previews it as "Project {name} · {Status}". The project and its inquiry are eager-loaded wherever cards are loaded. No listener posts project cards yet; that comes with the status flow.

### Seeders

- **`InquirySeeder`** throws in production, like `DemoSeeder`. It writes, per inquiry, the inquiry, handlers, projects (booked through `ScheduleService`), quotations, job orders and payments with their transactions, the status history, then the project cards into the client's Regray Team thread (`SupportConversationService::cardThreadFor`), oldest first.
- **`data/inquiries.php`** keeps every reference, client, handler and attachment, and adds INQ-1046 for the one demo client without an inquiry. It covers a pending project, a project on a second revision, a closeable quotation with a partial payment and a job order for install, a job order on hold, projects cancelled by a rejected quotation, a refunded payment and a cancelled job order, closed projects, and a lost, a closed and an ongoing inquiry.
- The inquiry id sequence is reset as before, and `job_order_reference_seq` is set past the seeded references.
- `ConversationSeeder` gives Rafael's thread its sample conversation when it has no text yet. The project cards are already there.

### Frontend

- `components/conversations/project-card.tsx`: the inquiry card's layout, with the project name over the strip, "INQ-… · location" under it, a project status badge, and the quotation and payment statuses.
- `thread.tsx`, `lib/message-grouping.ts` and `types/message.ts` handle `project_card`. `lib/thread-cards.ts` has `projectHeadline()` ("Project ongoing"), `quotationStatusText()` and `paymentStatusText()`.

### Tests

- `tests/Feature/Database/SchemaTest.php`: every new CHECK and unique index refuses a bad row.
- `tests/Feature/Database/InquirySeedConsistencyTest.php`: after `DatabaseSeeder`, every stored status matches the status derived from the rules, payments add up, histories end on the inquiry's status, job orders and payments sit on a closeable or closed quotation, timestamps run in order, and no project card snapshot repeats. The production guards are tested as well.
- `tests/Feature/Message/ProjectCardTest.php`: posted once, shown to the client and staff, previewed in the list. `tests/js/thread-cards.test.mjs` covers the new helpers.
- Existing tests use the new names.

# Book an appointment: bookings are saved and announced

A client picks a day and a slot, enters a purpose and submits. A pending appointment is saved under the purpose, shows on their Schedule page and in Upcoming, and a "Booking pending" card is posted to their Regray Team thread. "Book a visit" is now "Book an appointment" in the booking flow.

## What changed

### Backend

- **Route:** `POST schedule/book` (`schedule.book.store`), guarded by `schedule.create`. Both Book an appointment pages (under Schedule and under Profile) post here. `BookingController::store` follows `InquiryController::store`: it flashes `booking.status` (`success`, or `error` with a message after the failure is reported) and redirects back.
- **`StoreBookingRequest`:** `date` (`Y-m-d`, not before today in Manila), `arrivalTime` (`H:i`, one of the 30-minute slots from 10:00 to 18:00, `StoreBookingRequest::slots()`), and the arrival must still be ahead of now. `purpose` is required, trimmed, at most 80 characters; `notes` is optional, trimmed, at most 500. Any client or user id in the payload is ignored.
- **`ScheduleService::createForBooking()`:** `client_id` and `booked_by` are the signed-in client, `booked_by_type` is `client`, there is no inquiry, the status is `pending`, the purpose is the title, and the Manila arrival is stored in the app's zone (UTC).
- **Schedule card:** `BookScheduleAction` saves the booking and dispatches `ScheduleBooked` (after commit). The queued `PostScheduleCard` listener posts a `schedule_card` with `announced_status = pending` through `EloquentMessageRepository::createScheduleCardOnce()`, then touches the conversation, broadcasts `MessageCreated` and announces the activity. The thread is picked in one place, `SupportConversationService::scheduleCardThreadFor()`: the client's Regray Team thread, created if missing. The group-chat rule goes there later. The listener's `post()` takes the status to announce, so status-change cards can reuse it.
- **Index:** `idx_messages_schedule_card_once`, unique on `(conversation_id, schedule_id, announced_status) WHERE type = 'schedule_card'`. It is in the original `create_messages_table` migration, next to the inquiry-card one, to keep one migration per table. Run `php artisan migrate:fresh --seed`.
- `ViewController::scheduleBook` passes `studioNow` (Manila's date and time), so the page decides which days and slots are past by the studio's clock.
- **Staff booking is deferred:** the controller's staff branch, the page's client picker and the staff tests are commented out under `TODO(staff-booking)`. A staff post saves nothing for now.

### Frontend

- `pages/schedule-book.tsx` submits with `router.post` and maps the 422 errors onto the fields. A server failure opens the existing error dialog, and Try again resends. The fake `submitBooking()`, its timer and the `simulate=error` hook are gone.
- **`lib/booking-slots.ts`** (new, import-free): `bookingSlots()` gives `HH:mm` values, `slotLabel()` shows them as 12-hour times, and `openSlotsOn(day, studioNow)` gives the slots still ahead. `lib/booking-schema.ts` keeps only the form schema.
- **Wording:** the page title, heading and button, the success and error dialogs, the Schedule header button and description, the Profile row, and the schedule card headlines ("Appointment completed", "Appointment booked", fallback "Appointment") in `ConversationResource` and `lib/thread-cards.ts`.

### Tests

- `tests/Feature/Schedule/BookingStoreTest.php`: the saved row and the ignored client id, UTC storage, the schedule and Upcoming, the card posted once, every rejection, a failed write, and guests.
- `tests/js/booking-slots.test.mjs`. `tests/js/thread-cards.test.mjs` and `tests/e2e/message/d-cards.spec.ts` use the new headlines.

The `TODO(booking)` markers are removed.

# Services: selection groups

Each service now has a `selection_group` (string, in the original `create_services_table` migration). Services can share a project only when they share a group. The groups live in `database/seeders/data/services.php`: Stone Relocation, Dismantling & Reinstallation is in `stone-relocation`, and every other service is in `stone-work`. To change which services combine, edit the group there (or in the database). No code change is needed.

- **Backend:** `InquiryServiceResource` sends `group`. `StoreInquiryRequest` (and so `UpdateInquiryRequest`) refuses a project whose services span more than one group, at `projects.N.serviceIds`: "These services cannot be in the same project."
- **Frontend:** `canPickService()` in `lib/inquiry-catalog.ts`. On the Services step, a service from another group than the ones picked is disabled, with a note: "Some services can't share a project with the ones you picked. Add them as another project." Unpicking everything frees all services again.
- **Tests:** `StoreInquiryRequestTest` (mixed groups refused, same group accepted), `InquiryControllerTest` (the payload has `group`), `tests/js/service-groups.test.mjs`.

Run `php artisan migrate:fresh --seed`.

# Services: Site Ocular and Post-Installation Quality Care removed

Site Ocular & Technical Assessment and Post-Installation Quality Care are no longer offered. They are taken out of the service catalogue (`database/seeders/data/services.php`, `resources/js/data/services.ts`) and out of the seeded and mock inquiries that listed them. Stone Relocation, Dismantling & Reinstallation is now the only standalone service, so it is the one that asks for a needed-by time. Run `php artisan migrate:fresh --seed` to pick it up. Tests that used Site Ocular as their visit now use Stone Relocation, and e2e test 19 adds three named stone projects instead of three different visits.

# Quote "Update": edit a sent inquiry from the Review step

Update on a Quote card now opens the Inquire page at Review with that inquiry's projects. The client opens a project with Edit, changes it, comes back to Review and presses Save changes, which updates the same inquiry. No schema change.

## What changed

### Backend

- **Routes** (client-only, guarded by `quotations.view` and `inquiries.create`, registered above `quote/{reference}`):
    - `GET quote/{reference}/edit` (`quote.edit`) renders `inquire` with `mode: 'edit'`, `reference`, `projects` (`InquiryEditResource`) and the same catalogue as the Inquire page (`InquiryCatalogResource`, now shared with `ViewController::inquire`).
    - `PATCH quote/{reference}` (`quote.update`).
- **`InquiryEditController`**: `edit` → `ShowInquiryEditAction` (scoped through `InquiryDetailsService::forClient`, so another client's reference is a 404). When the status may not be updated, it redirects to `quote/{reference}` with an error toast carrying the reason.
- **`InquiryActions::updateRefusal()`** gives the reason, with `UPDATE_NOT_AVAILABLE` ("This inquiry can no longer be changed.") for paid and completed, where the button is hidden and so has no reason of its own.
- **`InquiryEditResource`**: real ids for projects and files, service and application slugs, stones as `{stoneId (slug), quantity, edge, finish}`, the site answers, `neededBy`/`neededByTime` from the schedule in Manila time (time only for visits), `deadlineLocked`/`deadlineLockedReason`, and `attachments` with `status: 'saved'`.
- **`UpdateInquiryRequest`** extends `StoreInquiryRequest`, so every create rule applies, and adds `projects.*.id` and `projects.*.keepFileIds` (kept plus new files may not exceed the per-project limit).
- **`UpdateInquiryAction` → `InquiryService::update()`**, in one transaction:
    - locks the inquiry row and asks `updateRefusal()` again at write time (a status that changed since the page loaded is refused as a `status` error);
    - the projects sent must be exactly the inquiry's projects, by id (anything else is refused as a `projects` error);
    - updates each project's fields and syncs its services, applications and stones;
    - moves the project's visit through `ScheduleService::updateForInquiryProject` (title, notes, arrival), and books one if an older project had none;
    - deletes the file rows not kept and stores new uploads with the `WrittenFiles` cleanup; the removed files are deleted from their disk only after the commit;
    - writes one `AuditEvent::Updated` row (new `AuditLogRepositoryInterface`), with each project's editable fields before and after. The status and the status history are untouched.
- **`ScheduleService`**: `arrivalForInquiryProject()` (a visit's own time, otherwise the time of day the schedule already has), `deadlineLockedReason()` (null only while the visit is `pending`) and `updateForInquiryProject()`.

### Frontend

- `pages/quote.tsx`: Update links to `quote.edit`; View details still goes to the details page.
- `pages/inquire.tsx` takes `mode`. In edit mode it:
    - starts on Review, with the form filled by `toEditFormProjects()`;
    - is titled "Update {reference}", with "Back to Quote" in the header, which returns to the Quote list;
    - hides Add and Remove and labels the send "Save changes" ("Nothing is saved until you save changes"), from `reviewActions()`;
    - saves with `sendInquiryRequest(url, values, 'patch')`, a POST with `_method=PATCH` carrying `projects[i][id]` and `projects[i][keepFileIds][k]`; errors go back on their projects through `mapInquiryErrors`, and success lands on the details page with the server's toast;
    - shows a locked deadline read-only with its reason in the requirements step;
    - refuses a commit that would split the project into several (picking a site visit beside a stone, or two visits).
- **Attachments** are now a union: an upload (`File`, `uploading`/`done`) or a stored file (`status: 'saved'`, `fileId`, name, size, type). `attachmentMeta()` reads either; the uploader, the review sheet, the schema and `buildInquiryFormData` handle both.

## Decisions

- **Drafts are off in edit mode.** No `edit:{reference}` key: the edit never reads, writes or clears the new-inquiry draft (`isRestored` stays false, so the autosave is inert). A refresh starts the edit over from the server.
- **Add and Remove stay out.** Editing changes existing projects only, and a commit that would add projects is refused in the browser and on the server. Adding or removing projects on a sent inquiry could come back later; it needs its own rules for schedules and history.
- **Locked deadline:** once a project's visit is no longer `pending` (the prompt said `requested`, which is now `pending`), its date and time are shown read-only with the reason, and the server refuses a change but accepts the same value back, so the rest of the project can still be edited.
- **Unchanged deadlines are still checked.** A deadline already in the past fails the "not in the past" rule on save, as it does for a new inquiry, so the client has to pick a new date. A locked deadline that is already in the past therefore cannot be saved; in practice the inquiry is quoted by then.
- **A project that is not a visit** keeps its schedule's time of day when only the date changes.

## Tests

- **Pest, `Quote/QuoteEditTest`:** the edit page for a client's own pending inquiry with real ids; quoted, paid, completed and cancelled redirect with the reason; another client's inquiry is a 404; Sales and Marketing get 403 on both routes; a save changes fields, replaces stones and services, moves the visit, writes an audit row and no status history; a confirmed visit cannot move but the rest saves; a project id from another inquiry is refused; removed files are deleted and new ones stored; a failure partway leaves nothing changed and no new files; a status quoted after the page loaded is refused.
- **node:test, `tests/js/inquiry-edit.test.mjs`:** `toEditFormProjects`, `deadlineLocks`, `reviewActions` in both modes, and `buildInquiryFormData` with ids and kept files.
- **Playwright, `inquiry/l-edit.spec.ts` (42):** Update → Review lists the project with no Add or Remove → Edit → rename → Back to Review → Save changes → the details page shows the new name.

# Schedule page on real data, and inquiry schedules

Branch `dev`. The Schedule page reads real schedules, and sending an inquiry books one schedule per project.

## What changed

### Data (migrations consolidated)

Still in development, so the migrations were rewritten rather than added to. Run `migrate:fresh --seed`.

- **One migration per table, and no altering migrations.** Every column, index, check constraint and foreign key of a table is in its create migration:
    - `users` has the two-factor columns (was `2025_08_14_…_add_two_factor_columns_to_users_table`).
    - `conversations` has `support_client_id`, `assigned_to`, `assigned_at` (with their checks and the `assigned_at` trigger) and `pool_notified_message_id`.
    - `messages` has `reply_to_id`, `client_key`, `system_event`, `system_user_id`, the `system` type check, the inquiry-card-once index and the `schedule_id` foreign key.
    - `conversation_members` has `role` and the read, delivered and notified message pointers with their foreign keys.
    - `stone_sizes`, `stone_thicknesses`, `stone_stone_category`, `stone_stone_size` and `stone_stone_thickness` each have their own file (was `create_stone_filter_tables`). The default sizes and thicknesses are still inserted; the backfill from existing stones is dropped, as a fresh database has none.
    - Removed: `000034_add_last_read_message_fk_to_conversation_members`, `000035_add_schedule_id_fk_to_messages`, the three `2026_10_20_…` migrations and `2026_10_21_…_add_reminder_markers_to_conversations_and_members`.
- **Renumbered so each table comes after the tables it points at:** `schedules` is now `000022` (before `inquiry_projects`, `000023`, which constrains `schedule_id` directly), and `messages` (`000030`) comes before `conversation_members` (`000031`). The tables in between moved up by one.
- **The one exception:** `conversations` and `messages` point at each other, so `conversations.pool_notified_message_id`'s foreign key is added at the end of the messages migration, once both tables exist.
- **Left grouped:** the files Laravel and Spatie ship (`users` with `password_reset_tokens` and `sessions`, `cache`, `jobs`, and the permission tables).
- `inquiry_projects` has no `deadline_date` or `deadline_time`; it has `schedule_id` (nullable, unique, `nullOnDelete`).
- `config/database.php`: the `pgsql` connection now sets the session `timezone` (`DB_TIMEZONE`, default `UTC`). Eloquent writes timestamps without an offset in the app's zone, so a Postgres server in another zone (the local one runs `Asia/Shanghai`) stored every timestamp 8 hours off. Production's Postgres image already runs in UTC.

### Backend

- **Schedule page:** `ScheduleIndexRequest` → `ListSchedulesAction` → `ScheduleService` → `ScheduleRepositoryInterface` / `EloquentScheduleRepository` (bound in `AppServiceProvider`) → `ScheduleResource` (`id`, `title`, `arrivalAt`, `status`, `notes`, `inquiryReference`; nothing about the client).
    - `ViewController::schedule()` serves `/schedule` and `/profile/schedule` with two lazy props: `schedules` (every status, `arrival_at` in `[from, to)`, by arrival) and `upcoming`.
    - `from`/`to` are ISO dates or datetimes; a value without an offset is read in Manila. Both or neither; `to` after `from`; at most 62 days (`schedule.max_range_days`). Without them the range is the six weeks the mini calendar shows for this month.
    - Visibility comes from the signed-in user: `isClient()` filters to `client_id = user`; every staff role sees all. A `client_id` in the URL is ignored.
    - **Upcoming:** the next three (`ListSchedulesAction::UPCOMING_LIMIT`) `pending` or `confirmed` visits with `arrival_at >= now - schedule.ongoing_minutes` (default 60), soonest first. Empty when there are none.
    - New `config/schedule.php`: `timezone` (Asia/Manila), `ongoing_minutes` (`SCHEDULE_ONGOING_MINUTES`) and `max_range_days`.
- **Inquiries:**
    - `InquiryService::addProject()` books the project's schedule through `ScheduleService::createForInquiryProject()` (client as `client_id` and `booked_by`, `inquiry_id`, `pending`, title = project name, notes "Inquiry {reference} · {project name} · {location}", so a visit says which of the inquiry's projects it is for), then writes the project with `schedule_id`. Both are inside `CreateInquiryAction`'s transaction.
    - `InquiryStatusService::transition()` to `cancelled` cancels the inquiry's pending and confirmed schedules in the same transaction (`cancelled_at` now, reason "Inquiry cancelled"). Completed ones are left alone.
    - `InquiryDetailsResource` reads `neededBy` and `neededByTime` ("Target deadline") from the linked schedule in Manila time.
    - `StoreInquiryRequest`: `neededBy` (the date) is required for every project. `neededByTime` is asked and required only when every service on the project is standalone (Site Ocular & Technical Assessment; Stone Relocation, Dismantling & Reinstallation; Post-Installation Quality Care), and must still be ahead in Manila time. Any other project's time is dropped and its schedule is booked for 10:00, the showroom's opening hour (`ScheduleService::DEFAULT_ARRIVAL_TIME`).
    - `InquiryDetailsResource` returns `neededByTime` only for those visit projects, so the details page never shows the default 10:00.
    - **Inquiry card in a thread:** the bold heading is the inquiry reference instead of the first project's name, and the line under it is the project count only ("2 projects"). `InquiryCardResource` no longer sends `title`.

### Frontend

- `pages/schedule.tsx` draws the `schedules` and `upcoming` props. Previous, Next, Today, the mini calendar's day and month, and the mobile day step call `router.get` with `only: ['schedules']`, `preserveState`, `preserveScroll` and `replace`, passing one range that covers the grid and the mini calendar's six weeks. When the two drift further apart than 62 days, the side that did not move follows the one that did. The grid dims and is `aria-busy` while loading.
- `components/schedule/upcoming-list.tsx` is one flat list of the `upcoming` prop, with no day headings ("Today", "Tomorrow"). Each row has a month-and-day tile, the title, the weekday and time, the status and the actions menu.
- **Week grid hours:** the grid shows 10:00–18:00 and widens to take in any visit on show outside those hours (`gridHours()` in `lib/schedule.ts`). Before, such a visit was silently left off the grid, which is why a project booked for the old 09:00 default did not appear.
- The event dialog shows the inquiry reference when there is one.
- The mock `data/schedule.ts` is removed. The types and the pure helpers (`toScheduleItem`, `rangeCovering`, `fitsRange`, `rangeQuery`, `gridHours`) are in `lib/schedule.ts`.
- **Inquire page:** every project asks for a date ("Target deadline"), required. Only a visit also asks for the time ("… at …"). `lib/inquiry-schema.ts` mirrors the PHP rule.
- `components/conversations/inquiry-card.tsx` shows the reference as the heading and `projectCountText()` (`lib/thread-cards.ts`, replacing `inquirySubline`) under it.
- `pages/schedule-book.tsx`: comment only (see TODO). Booking is unchanged.

### Seeders

- `InquirySeeder` books each project through `ScheduleService::createForInquiryProject()` and cancels a cancelled inquiry's schedules through `ScheduleService::cancelForInquiry()`. Every project in `seeders/data/inquiries.php` now has a date and a time.
- `ScheduleSeeder` no longer maps `apt-03`, `apt-04` and `apt-06` to inquiries. Its booking rows keep `inquiry_id` NULL and are looked up with it, so they never match an inquiry's schedule.

## Decisions

- **Date required for every project, time only for visits:** `arrival_at` is NOT NULL and every project becomes a schedule, so every project needs a date. A project that is not a visit is booked for 10:00 Manila (opening time) on that date. Changed in `StoreInquiryRequest` and `lib/inquiry-schema.ts` together.
- **Schedule status `requested` renamed to `pending`:** a schedule waits as `pending` until Marketing or Sales approve it. Statuses are `pending`, `confirmed`, `completed`, `cancelled`; the chat card reads "Booking pending". The approval step itself is not built yet.
- **"Now" window:** a visit counts as happening now for 60 minutes after its arrival (`schedule.ongoing_minutes`).
- **Cancelling an inquiry cancels its schedules** (pending and confirmed only), in the same transaction. `InquirySeeder` applies the same rule to seeded cancelled inquiries.
- **Range rule on the page:** one request covers the visible days and the mini calendar's six weeks, capped at 62 days.

## TODO list

- **`TODO(booking)`:** unchanged, plus: a booking creates a schedule with `client_id` = the client, `booked_by` = the client, `booked_by_type` = client, `inquiry_id` = NULL, status `pending`, and is never linked to an inquiry project. Marked in `Schedule` and `pages/schedule-book.tsx`.
- There are still two `schedule-status-badge.tsx` files (`components/` and `components/schedule/`). Not merged here.

## Tests

- **Pest:**
    - `Schedule/SchedulePageTest`: client scoping (a URL `client_id` is ignored), staff (sales, owner, admin) see all, the range filter (every status, `to` excluded, the default six weeks), the 62-day limit, upcoming (the next three open visits from an hour ago, soonest first; empty) and the resource shape for a booking and an inquiry visit.
    - `Inquiry/InquirySchedulesTest`: a sent inquiry shows as a card in the client's Regray Team chat and as a visit on the Schedule page (client and staff, in `schedules` and `upcoming`); one schedule per project on send (client, `inquiry_id`, `pending`, Manila arrival, `schedule_id`), and cancelling cancels open schedules.
    - Updated for the new columns and rules: `CreateInquiryActionTest` (a failed inquiry also leaves no schedule), `CreateInquiryEndToEndTest`, `StoreInquiryRequestTest` (a date required for every project, no time needed outside a visit), `QuoteDetailsTest` ("Target deadline" read from the schedule; a time only for a visit), `InquiryStatusCardTest` (the card sends no project name), `EloquentInquiryRepositoryTest`, `InquiryServiceTest`.
- `Home/CollectionFilterTest`: the stone filter backfill test now checks `Stone::attachPrimaryFilterOptions()`, which fills the same tables, since the backfill migration is gone.
- **node:test:** `tests/js/schedule.test.mjs`.
- **Playwright (not run):** the inquiry helpers fill a date for material projects (and the time only when the field is shown). The card specs in `message/d-cards.spec.ts` expect the reference as the heading and "N projects" under it.
- **Checks run:** `php artisan test` (828 tests), PHPStan, Pint, `npm run types:check`, `npm run check`, `npm test` (153 tests), and `migrate:fresh --seed` on the test database.

# Message page: revision 2

Branch `feat/messaging`. The Message page now runs on real data and updates live through Reverb.

## What changed

### Data (new migrations only)

These migrations were later folded into the create migrations (see the top section).

- `2026_10_20_000001_add_support_and_assignment_to_conversations`:
    - Adds the `support` conversation type, with `support_client_id` (unique: one Regray Team thread per client), `assigned_to` and `assigned_at`.
    - Check constraints tie them together.
    - A trigger clears `assigned_at` when deleting the assignee's account nulls `assigned_to`.
- `2026_10_20_000002_add_role_and_delivery_to_conversation_members`: adds a member `role` (`member`, `admin`, `viewer`) and `last_delivered_message_id`.
- `2026_10_20_000003_add_replies_keys_and_system_events_to_messages`:
    - Adds `reply_to_id`, `client_key` (unique per conversation, which dedupes retried sends) and the `system` message type with `system_event` and `system_user_id`.
    - Adds a partial unique index so that one inquiry status change posts one card.
- Composite-key `conversation_members` rows are written only through the query builder in `EloquentConversationMemberRepository`, never with `->save()`. The read and delivered pointers only move forward.

### Backend

- **Enums:**
    - `ConversationType::Support`, `MessageType::System`, `ConversationMemberRole` and `SystemEvent`.
    - The permissions `conversations.create` and `support.claim`, granted to Marketing (and listed on Admin).
- **Layering:** FormRequests → `app/Actions/Message` → `app/Services/Message` → repository interfaces → Eloquent repositories. The repositories are bound in `AppServiceProvider`.
- **`ConversationPolicy`** decides `view`, `send`, `claim`, `release` and `reassign`. The routes (`can:` middleware) and the broadcast channels both use it.
- **Endpoints** (all under `messages.view`):
    - `GET /message` (Inertia, with infinite scroll).
    - `GET /message/{id}/messages` (cursor paging with `before`/`after`, `hasMore`, pointers and the staff-only `assignment`).
    - Send (throttled to 60 a minute) and edit/remove.
    - Read and delivered pointers.
    - Claim, release and reassign.
    - People search and group creation (`conversations.create`).
- **Regray Team:**
    - Registration creates the client's thread (`CreateNewUser`). It is also created on first list load.
    - The thread is visible to the client, the assignee and, while unassigned, the whole pool.
    - Claims take a row lock and run a conditional update, so the second claim gets 409 with the winner's name.
    - Release and reassign write `system` rows.
- **Inquiry status cards:**
    - `InquiryStatusService::transition()` writes the status and history and dispatches `InquiryStatusChanged` after commit.
    - Sending an inquiry dispatches it too (from nothing to `pending`), so every inquiry posts a "New inquiry" card.
    - `PostInquiryStatusCard` (queued) posts one card per status: into the inquiry's group chat when it has one, otherwise into the client's Regray Team thread (created if missing). Until groups are bound (TODO(inquiry-binding)), every card goes to the Regray Team thread.
- **Realtime (Reverb):**
    - The private channels are `user.{id}`, `support.pool` and `conversation.{id}`.
    - `MessageCreated`, `MessageUpdated`, `PointerMoved`, `ConversationActivity`, `SupportThreadClaimed`, `SupportThreadReleased` and `GroupCreated`.
    - Typing uses client whispers.
    - The client's Reverb config is shared at runtime as the Inertia prop `realtime`, because Docker images bake in `.env.example`'s `VITE_*` values.
    - `docker-compose.yml` has a `reverb` service, and `docker/Caddyfile` proxies `/app/*` to it.
- **Privacy:**
    - Clients never get the `assignment` payload, the support client block, pool viewers' receipts or other clients' visit cards.
    - While a Regray Team thread is unassigned, staff senders are shown to the client as "Regray Team".
    - `ScheduleCardResource` names staff only on staff bookings, and sends the cancel reason only on cancelled cards.

### Frontend

- `pages/message.tsx` was rewritten on `components/conversations/*`:
    - The list, rows, thread, header, bubbles, composer, assignment card, typing indicator, receipts, date separators and the inquiry, schedule and system cards.
    - The new-group and reassign dialogs.
- `hooks/use-conversation-thread.ts` handles paging, optimistic sends with `clientKey`, live events and catch-up after a reconnect.
- The logic lives in pure libs, tested under `tests/js`:
    - `conversation-skeleton`, `thread-scroll`, `long-press`, `message-grouping`, `receipts`, `assignment` and `thread-cards`.
- The old mock data and components were removed (`data/conversations.ts`, `chat-panel`, `conversation-list`, …).
- Other pages:
    - "Message us" (inquiry result) opens the Regray Team thread.
    - "Message the team" (inquiry details) shows only when the inquiry has a group.

### Seeders

- `ConversationSeeder`:
    - Gives every client a Regray Team thread.
    - Leaves `client@example.com` with two unassigned messages, and gives a second client a thread claimed by `marketing@example.com` (with its system row).
    - Adds the admin to the sample groups so the admin sees them.
- `RolePermissionSeeder` grants Marketing the two new permissions, and lists them on Admin too, as the matrix lists every permission there.

### Dependencies

- Added `laravel/reverb ^1.12`, `laravel-echo` and `pusher-js`.
- Reverb needs Guzzle 7, so `guzzlehttp/guzzle`, `promises` and `psr7` were downgraded from 8 to 7 (`composer require -W --minimal-changes`). No other package moved.

### Follow-up: reminders, limits and attachments

- **Unread reminders (email):** `messages:send-reminders` runs every five minutes on the scheduler. A message waiting unread past `messaging.reminders.after_minutes` (`MESSAGE_REMINDER_AFTER_MINUTES`, default 30) sends an email. Who gets it:
    - **A member** (a client, the staff member handling a thread, a group member) gets `UnreadMessagesNotification`, about messages someone else sent them.
    - **The support pool** (everyone with `support.claim`) gets `ClientsWaitingNotification`, about clients waiting in Regray Team threads nobody has claimed.

    The rules:
    - Only people's text messages count. Cards, system lines, the reader's own messages and removed ones do not.
    - Each message is emailed about once. `conversation_members.last_notified_message_id` and `conversations.pool_notified_message_id` (new migration) record how far the emails have got.
    - The emails name the conversation and count the messages, never quote them.
    - Only verified addresses get them.
    - They are queued. The scheduler (`php artisan schedule:work` locally) and a queue worker must both run.

- **Rate limits** (per user, per minute):
    - send: 60;
    - read/delivered receipts: 120 (`message-receipts`);
    - claim, release and reassign: 10 (`message-assignment`);
    - people search: 60 (`message-people`);
    - opening an attachment: 300 (`message-attachments`).
- **Attachments:** the paperclip sends photos (JPG, PNG, WebP), PDFs and Word documents (DOCX), up to 5 files, 10 MB each and 19 MB together (`messaging.attachments`, mirrored in `lib/message-attachments.ts`). A message may be files alone; its body is then empty, and the list reads "Sent a photo" or "Sent 3 files".
    - **Storage:** `s3-private` (the private bucket) when `APP_ENV=production`, Laravel's own storage (`storage/app/private`) otherwise. This does not follow `FILESYSTEM_PRIVATE_DISK`, so a production server missing that line still cannot keep files inside a container the next deploy replaces. `MESSAGE_ATTACHMENT_DISK` overrides it. They are stored as `messages/{conversation id}/{uuid}.{ext}`, and the sender's file name is kept only in the row.
    - **Serving:** `GET /message/attachments/{id}` is the only way to a file. It asks `ConversationPolicy::view`, the same as the thread. On S3 it redirects to a presigned link that expires after 5 minutes; locally it streams the file with `nosniff`.
    - **Removed messages:** a removed message's files stay on the disk, like its row, but are no longer listed or served (404).

## Decisions (revision 2)

- **Pool:** the Regray Team pool is everyone with `support.claim`, which is Marketing. Sales and Owner are not in it. Adding them is a one-line change to the matrix in `RolePermissionSeeder`.
- **Release:** the assignee and the admin can release a thread. Only the admin can reassign one.
- **What the client sees:** the client sees the assignee's name ("Handled by …") and the claim and release system messages.
- Staff see a Regray Team thread under the client's name, with the client's initials as its picture; the client sees it as "Regray Team" with the Regray logo. Staff cannot write in it until they claim it (409 "Assign this conversation to yourself first.").
- **Retention:** a removed message is soft-deleted and kept for good, shown as "Message removed". Nothing prunes these rows (see `Message`).
- The admin passes every policy ability through `Gate::before`, so the admin lists every Regray Team thread and can claim, release and reassign any of them. The admin still gets 409 when sending on a thread someone else handles.
- When a claim takes a thread, the rest of the pool loses it right away: reading it gets 403 and the thread leaves their lists live, over `support.pool`. A pool member who still tries to send gets 409 "{name} is handling this conversation." (changed after the E2E run; see `tests/e2e/message/REPORT.md`, "Fixes").

## TODO list

- ~~**`TODO(inquiry-binding)`:** groups are not bound to inquiries yet.~~ Done: every new group is bound to an inquiry when it is made, and membership in it is what assigns staff to that inquiry (see "Who sees which inquiries, visits and group chats" above). Only groups made before the binding have no inquiry; they keep the membership rule.
- **`TODO(booking)`:** post a `schedule_card` when a client books and on every later status change. It goes where inquiry cards go: the inquiry's group chat when there is one, otherwise the client's Regray Team thread. The card's rendering is already built. Marked in `Schedule`, `PostInquiryStatusCard` and `pages/schedule-book.tsx`.
- ~~**`TODO(staff-inquiry-scope)`:** the inquiry details page only finds the viewer's own inquiries.~~ Done: staff open the details of every inquiry they read (`InquiryDetailsService::forStaff()`, `Inquiry::scopeVisibleTo()`), so an inquiry card in a group chat they read opens; one they do not read is a 404. See "Who sees which inquiries, visits and group chats" above.

## Tests

- **Pest, `tests/Feature/Message`:**
    - `ConversationPolicyTest`: the full role matrix.
    - `SupportThreadTest`: registration, idempotent creation, claim and the 409 for a second claim, visibility after a claim, the send 409s, release, reassign, `assignment` privacy, name masking, and the FK trigger.
    - `ThreadMessagesTest`: paging, `client_key` dedupe, edit and remove, and pointers.
    - `GroupConversationTest`.
    - `InquiryStatusCardTest`.
    - `BroadcastChannelsTest`.
    - `ScheduleCardTest`.
- **node:test, `tests/js`:** one file per pure lib listed above.
- **Checks run:** Pint, PHPStan, `php artisan test` (761 tests), `npm run check`, `npm run types:check`, `npm run test` (134 tests) and `migrate:fresh --seed`.

## Not verified

- **Truly simultaneous claims:** the race test sends its two claims one after the other. One winner is guaranteed by the `SELECT … FOR UPDATE` lock plus the `UPDATE … WHERE assigned_to IS NULL`, not by a parallel test.
- **"A non-assignee gets 409":** now tested with both the admin and another pool member (`SupportThreadTest`).
- **Docker:** the `reverb` service and the Caddy `/app/*` proxy were not run under Docker. Realtime was tested locally with `php artisan reverb:start`.
- **Manual browser checks:** claim, the live list update, "Handled by", typing, live delivery, the name label and "Seen" were all checked with two browsers (client and marketing). Not yet checked by hand:
    - release, reassign, edit, remove and reply in the browser (covered by the HTTP tests);
    - long-press on a phone emulator (the reducer is unit tested);
    - reconnect catch-up after restarting Reverb;
    - card sizes at 320, 390 and 1280 px.

    The Playwright end-to-end suite that follows covers these.

## Out-of-scope observations

- `composer test` takes longer than Composer's default 300 s process timeout on this machine, so it stops partway. `php artisan test` runs the suite without that limit. Not changed.
