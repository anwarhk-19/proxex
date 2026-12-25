# Phases

| Phase | Scope | Status |
|---|---|---|
| 1 | Project foundation and database architecture | Done |
| 2 | Authentication and role permissions | Done |
| 3 | Shop management and QR generation | Done |
| 4 | Customer upload portal | Done |
| 5 | Document preview and printing | Done |
| 6 | Shop dashboard and real-time notifications | Done |
| 7 | Privacy and automatic deletion engine | Done |
| 8 | Master Admin dashboard | Done |
| 9 | Payments and reports | In progress: counter payments done |
| 10 | Security testing and deployment | |

## Phase 1

Delivered:

- Laravel 12, Inertia, Vue 3, TypeScript and Tailwind, with a start page and error pages
- All 17 required tables, plus `print_order_items`, `print_prices`, `plans` and `payment_refunds`
- Shop isolation in the context, the models and the database
- The retention policy row and its allowed values
- Private documents disk, security headers and a content security policy
- Audit logger that refuses private details
- Tests, static analysis and CI

Decisions:

- **`print_order_items` is separate from `print_files`.** File rows are blanked and pruned; order history needs the page count and options to survive.
- **An order begins as `uploaded`** with the first file and becomes `pending` when the customer submits it.
- **The default policy is 1 minute after printing and 30 minutes unprinted.** The Master Admin can change it once Phase 8 adds the screen.
- **Reverb is installed but not configured.** Phase 6 sets it up with private channels.
- **Tests run on MySQL, not SQLite,** because they check foreign keys and CHECK constraints.

## Phase 2

Delivered:

- Sign-in, sign-out, password reset, and an account page
- `proxex:create-admin` for the first Master Admin
- Separate areas for the Master Admin (`/admin`) and each shop (`/shops/{shop}`)
- Employee invitations, permissions, branch limits, and removing or restoring access
- Policies for orders and documents, ready for the pages in later phases
- Audit entries for sign-ins, failed sign-ins, password changes and employee changes

Decisions:

- **There is no public sign-up for staff.** The Master Admin will add owners (Phase 3), and owners invite employees.
- **Viewing, previewing and printing come with being an employee.** Everything else is a permission the owner grants.
- **A manager cannot grant what they do not hold,** cannot edit themselves, and cannot appoint another manager. Only the owner can.
- **An email address belongs to one account.** A person who works for two unrelated shops needs two addresses for now.
- **The Master Admin cannot open a shop or preview documents.** Running the platform does not require seeing customer files.

## Phase 3

Delivered:

- Master Admin: list, search, create, edit, activate, suspend and restore shops, and manage their branches
- Owner accounts created with the shop and invited by email
- Shop profile and logo, edited by the shop's owner
- QR codes for the whole shop and for each branch: preview, PNG and SVG download, poster, replace and turn off
- The public page behind each QR code (`/p/{token}`)

Decisions:

- **A new shop starts as pending.** Its owner can sign in and prepare, but customers see it as closed until it is activated.
- **Branches are managed by the Master Admin only,** as the specification lists them. They are closed, never deleted, because orders refer to them.
- **Replacing a code turns the old one off at once.** Wrong, replaced and turned-off codes all give the same "not found" page.
- **Scans store a count and a time only.** No address, device or location is kept.
- **Logos are redrawn as new PNG files.** The uploaded file is never stored, and SVG is refused because it can carry scripts.
- **The temporary customer session starts in Phase 4,** together with uploading. Until then the public page says uploading is not available.

## Phase 4

Delivered:

- A temporary private session for each customer who scans a code, with no registration
- Uploads of PDF, JPG and PNG, checked by their contents and stored encrypted
- Print options and a price that the server calculates
- Preview, order submission, order status, and "delete everything and leave"
- Immediate deletion by the customer, and a sweep every minute that deletes files past their deadline and retries failed deletions
- A Pricing page for shops, moved here from Phase 6 because nobody can order from a shop without prices

Decisions:

- **A shop is open only when it has at least one price.** Otherwise its code shows a closed page.
- **All files in an order share the earliest deadline.** Sending an order can shorten a file's life and never extends it.
- **The customer sends the total they saw.** If prices changed meanwhile, nothing is sent and the new total is shown.
- **Options are fixed once an order is sent.** The customer can still delete files, and the price goes down. Deleting the last file cancels the order.
- **A small order is raised to the shop's minimum** through the service fee.
- **Images are saved again on arrival,** which removes hidden data such as location. PDFs are kept exactly as uploaded, including their metadata.
- **When a shop closes or is suspended,** customers can still see and delete the files they already sent.

Left for Phase 7: the countdown after printing, alerts on repeated failures, deletion to the second and not the minute, and clearing old rows.

## Phase 5

Delivered:

- An Orders page with everything waiting to be printed, and a page for each order
- Previews for shop staff, checked on every request and recorded in the audit log
- Printing through the browser's dialog on the ordered paper size, orientation and pages
- "Print completed" and "Printing failed", recorded with who did it and when
- The deletion countdown, which starts when the operator confirms that printing is complete

Decisions:

- **Nothing is assumed about paper.** Closing the print dialog changes nothing. Only the operator's answer does.
- **Printing never extends a deadline.** Confirming sets it to 1 or 2 minutes from now, unless it was already sooner. If time runs out during printing, the files go and the result can still be recorded.
- **A failed attempt keeps the original deadline,** and can be tried again until then. The countdown starts only after a success.
- **Failure reasons come from a fixed list,** so no customer details end up in a permanent record.
- **Pages are printed as pictures at 300 dots per inch.** The browser's PDF viewer would print sharper vector text, but it has a download button.
- **Black and white orders are sent without colour,** whatever the operator chooses. Copies, sides and colour still have to be set in the dialog, because a web page cannot set them.
- **Documents over 40 pages print in parts,** to limit memory use.
- **Any employee of the order's branch can finish a print someone else started,** so an order is never stuck with one person.
- **New files start in the document's own orientation.** The customer can change it.

Left for Phase 6: accepting and cancelling orders, search, the other order lists, statistics and live alerts. Until then the pages refresh themselves every few seconds.

## Phase 6

Delivered:

- An overview with work waiting, the next orders to print, today's numbers and revenue
- Order lists (New, Pending, Printing, Completed, Cancelled), with counts, search by order number and history
- Accepting and cancelling orders
- A printer list, a suggested printer for each order, and a record of which one was used
- Live updates for staff and customers through Reverb, with a new order alert, an optional sound and a counter

Decisions:

- **Pending means accepted but not printed yet,** plus failed prints that can still be tried again. Orders nobody has accepted are New.
- **Accepting is optional.** Staff can start printing a new order directly.
- **Cancelling never deletes files,** because a shop may not delete a customer's files. It closes them to the shop at once. The customer can still delete them, and otherwise they go at their normal deadline.
- **Revenue is the total of printed orders.** It becomes money actually received when Phase 9 adds payments. Only staff who may view reports see it.
- **Days and months follow the shop's time zone** in the statistics.
- **Printers are a list for people.** A browser cannot see or choose real printers, so staff still pick one in the print dialog.
- **Live messages contain an order's id, number and status only.** Pages fetch everything else through a normal, checked request.
- **Removing an employee stops new connections, not one that is already open.** Until their page closes, they could still receive those three values, but every request the page makes is refused.

Left for Phase 9: payment status on orders and the Reports section.

## Phase 7

Delivered:

- Retention settings for the Master Admin, checked by the server and the database, with every change in the audit log
- Deletion at the deadline itself, through a queue of its own
- A sweep every minute that retries failures and deletes files itself when the queue does not
- A check every 10 minutes that compares the whole disk with the database and removes leftovers
- An email to every Master Admin after three failed attempts, when a file is five minutes late, or when the queue stalls. It repeats every hour until solved.
- A page with problems, a retry button and the record of every deletion
- `/up/deletions` for an outside uptime service
- Removal of blanked file rows and customer sessions after 24 hours

Decisions:

- **A new retention time applies to new deadlines only.** Customers have already been shown a time, so files that have one keep it. That is at most 60 minutes.
- **The Master Admin can retry a deletion but not delete a file early,** and sees no file names.
- **Deletion does not depend on Redis.** If the queue is down, the scheduler does the work up to about three minutes late. Access still ends at the deadline.
- **Proof of deletion is kept permanently.** It holds the shop, order number, reason and times.

## Phase 8

Delivered:

- An overview with shop and order numbers, orders per day, the value printed per month, ad views, the busiest shops, and links to anything that needs attention
- Plans with a price and limits on branches, employees and monthly orders
- Each shop's subscription: start with or without a trial, change plan, renew and cancel
- An audit log with a search by shop, person, kind of action and date
- Platform settings: support contact, time zone, currency, trial and grace days, whether shops need a subscription, and a switch that pauses new orders everywhere

Decisions:

- **Limits stop new things only.** A shop that goes over a limit keeps its branches and employees, can print the orders it has, and its customers can still delete their files.
- **Shops without a subscription work with no limits** until the Master Admin requires one in the settings. Turning that on stops shops without one from taking orders at once.
- **Dates decide, not the scheduler.** A subscription stops counting when its grace days are over, even if the hourly job has not marked it.
- **A shop keeps the price it agreed to.** A plan's new price reaches a shop only when its plan is changed. New limits reach every shop on the plan at once.
- **Renewing is done by hand** once the shop has paid. Nothing records the payment itself until Phase 9.
- **Revenue is not payments yet.** The overview shows what printed orders were worth, and the Subscriptions page what paying shops are worth per month. Amounts in other currencies are left out, never added together.
- **Order limits can be passed by a few orders** when customers send at the same moment.
- **Upload limits stay in the server's configuration,** because PHP and Nginx must be changed with them.

### Ads

Ads are the platform's main income, and subscriptions are optional. There are three kinds:

- **Your own banners,** with a link, dates, chosen shops, and counts of views and clicks. The image is redrawn and hosted here, so no outside company is involved.
- **Code from an ad network,** in a sealed frame. It can't read the page, our cookies or any file, and can't move the visitor elsewhere. The network does receive the visitor's IP address and browser type.
- **Google AdSense,** on the home page and the page after a customer finishes. Google forbids frames, so its code can't be sealed off. It is never loaded on a page with documents, for someone signed in, or in a browser that has used a print session in the last 12 hours, unless they chose to delete everything and leave.

Decisions:

- **One small ad per page, below everything the customer needs.** Its space is reserved, so nothing jumps. Nothing here opens pop-ups or sticks to the screen, though an ad network controls what its own ad contains.
- **Ads are picked by shop and date only,** never by a customer or their files. Views and clicks are stored as daily totals.
- **Google is asked for ads that aren't personalised.** Visitors from the EEA, the UK and Switzerland still need a consent message, which is set up in AdSense under Privacy & messaging.
- **`/privacy` describes the settings in force.** Have it checked by someone who knows your local law before opening.
- **`/ads.txt`** is made from the settings.

Left for Phase 9: recorded payments, refunds, ad income and reports.

## Phase 9

Built one part at a time.

### Counter payments (done)

- Staff record that an order was paid in cash or by UPI, and refunds in full or in part
- Orders show whether they are paid, to staff and to the customer, live
- Needs the permission "Record payments and refunds", which owners always have. Every entry is in the audit log.

Decisions:

- **An order is paid in full or not at all,** and always for its own total. Staff can't type an amount.
- **The platform does not check UPI payments.** Staff confirm that they saw the money in their own app.
- **A refund is a record.** Staff give the money back themselves.
- **Mistakes are corrected with a refund,** never by editing or deleting. After a full refund the order can be paid again.
- **Refund reasons are a fixed list,** so no customer details end up in a permanent record.
- **Payment and printing are separate.** An unpaid order can be printed, and a paid one can be cancelled, with a reminder to refund it.
