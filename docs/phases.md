# Phases

| Phase | Scope | Status |
|---|---|---|
| 1 | Project foundation and database architecture | Done |
| 2 | Authentication and role permissions | Done |
| 3 | Shop management and QR generation | Next |
| 4 | Customer upload portal | |
| 5 | Document preview and printing | |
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
