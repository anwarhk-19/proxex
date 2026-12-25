# Phases

| Phase | Scope | Status |
|---|---|---|
| 1 | Project foundation and database architecture | Done |
| 2 | Authentication and role permissions | Done |
| 3 | Shop management and QR generation | Done |
| 4 | Customer upload portal | Done |
| 5 | Document preview and printing | Next |
| 6 | Shop dashboard and real-time notifications | |
| 7 | Privacy and automatic deletion engine | |
| 8 | Master Admin dashboard | |
| 9 | Payments and reports | |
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
