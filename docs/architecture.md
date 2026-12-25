# Architecture

One Laravel 12 application serves the customer pages and the shop's pages through Inertia and Vue 3. MySQL or MariaDB holds business records, sessions, cache and queues, and a private disk holds documents while they exist.

## Shop isolation

The app runs one shop, but every record still belongs to a shop and every query is limited to it. That keeps a mistake from exposing files. There are three layers. Each one is tested.

1. **Context.** `ShopContext` holds the shop being served. It is reset between requests and between queued jobs.
2. **Models.** `BelongsToShop` limits every read to the current shop and refuses writes to another. With no context it throws, so forgetting it causes an error and never a leak.
3. **Database.** Links between shop-owned tables use composite `(shop_id, id)` foreign keys. MySQL rejects an order that points at another shop's file even when a query bypasses the models.

`ShopContext::runPlatformWide()` lifts the limit. Use it only for system jobs and for finding out which shop a token or login belongs to.

Context decides *which shop*; it does not decide *who may act*. Every controller still needs an authorization check.

## Who may act

- One account owns the shop (`shops.owner_id`). `php artisan proxex:setup` creates it, and no web page can.
- The `shop` middleware (`EnterShop`) opens the signed-in person's own shop before any order or file in the URL is looked up. The URL never names a shop.
- Orders and files are checked again by their policies.
- `PrintFilePolicy` refuses download, delete and retention changes for every user, with no conditions.
- Changing a password signs out all other sessions. Password reset links work once.

## Customer sessions

Scanning a code creates a `print_sessions` row and a cookie holding its token. The URL holds only the session's public id, which grants nothing by itself. `EnterPrintSession` checks the cookie on every request, enters the shop, and the routes then look files up inside that session only. A session ends 2 hours after its last use and never lasts more than 12 hours.

## A document's life

1. `DocumentInspector` decides what the file is from its contents. The server never opens a PDF: the customer's browser counts its pages and refuses damaged or protected ones, and the server only checks that the file is a PDF. A false page count spoils nothing but that customer's own order. Images are decoded and saved again.
2. `AddDocument` writes the database row, with its deadline, before the file. A crash can therefore never leave a file that nothing knows about.
3. `DocumentVault` encrypts it with its own key. It is the only class that touches the disk.
4. `DocumentResponse` sends it back decrypted. The customer's address for it is signed, lasts 2 minutes, and also needs the session cookie and a file that is still accessible.
   Staff get the same kind of address, which needs their sign-in and `PrintFilePolicy` in place of the cookie.
5. `DocumentEraser` is the only way it is deleted: revoke access, delete, check the disk again, then erase the name and keys. Anything derived from a document must be kept in its directory so that it goes too.

Access does not wait for any of this: `PrintFile::isAccessible()` compares the deadline on every request. The file itself goes in one of these ways:

| What | When | Purpose |
|---|---|---|
| `EraseDocument` job | At the deadline | The normal way |
| `proxex:erase-expired` | Every minute | Queues what was missed or failed. Deletes a file itself once it is two minutes late. |
| `proxex:verify-deletions` | Every 10 minutes | Removes documents on the disk that no row knows |
| `proxex:prune-metadata` | Hourly | Removes blanked rows and ended sessions after 24 hours |

`DeletionMonitor` decides what counts as a problem, for the alert email, the warning on the shop's pages and `/up/deletions`.

## Printing an order

`pending` → `printing` → `completed`. `PrintOrders` makes every change and locks the order first, so nothing can happen twice. Printing again before confirming is allowed and never extends a deadline. `resources/js/printing.ts` draws the pages and opens the dialog.

`PrintOrders::finish()` is the only code that changes a deadline after an order is sent, and it can only bring it forward.

Pages fetch their own data again every few seconds (`resources/js/refresh.ts`), so there is no live server to run.

## Where data lives

| Data | Place | Lifetime |
|---|---|---|
| Document contents and every derivative | `documents` disk, one directory per file | Until the file's deadline |
| File name, storage key, encryption key | `print_files`, name and key encrypted | Blanked on deletion |
| Page count, copies, paper, colour | `print_order_items` | Permanent |
| Order reference, status, times | `print_orders` | Permanent |
| Proof of deletion | `deletion_logs` | Permanent, no file name or path |

`DOCUMENTS_PATH` should point at a volume that no backup includes. Database backups can still contain encrypted file names and wrapped keys for files that existed when the backup ran, so exclude the `print_files` table's data from backups too.

## Rules the database enforces

- A file cannot be stored without an `expires_at` deadline.
- Deletion cannot start until access is revoked.
- A file cannot be marked `deleted` while its name, storage key or encryption key remains.
- Retention can only be 1 or 2 minutes after printing, and 15, 30 or 60 minutes when unprinted. There is exactly one policy row.
- An account has one shop, and a shop has one working QR code.

## Fixed privacy rules

Customers can always delete their files. Shops can never download or delete them. These are constants on `PrivacySetting`, not stored settings, so nothing can switch them.

## Identifiers

- Public URLs use ULIDs. Numeric ids are hidden from output.
- A QR token has 128 random bits and is stored readable, because it is printed on posters.
- A customer session token has 256 random bits, and only its SHA-256 hash is stored.
- Token columns compare case-sensitively. MySQL's default does not, which would weaken them.
- References such as `PX-7KQ2M9XD` are labels for people. They never grant access.

## Ads

`AdPicker` chooses one ad for a page. Network code is only ever served by `AdController::frame`, whose `sandbox` policy gives it an origin of its own.

Google's code runs in the page itself. The `google-ads` middleware decides whether it may, and `SecurityHeaders` loosens the content policy for that response only. **Never add `google-ads` to a route that shows anything private.** These pages are always loaded from scratch and left with a full page load, so the code cannot stay behind in the next page.

## Limits to be honest about

- Deleting a file through the application does not prove that an SSD physically erased it. Each file is encrypted with its own key, so destroying the key makes leftover blocks unreadable.
- Browsers cannot prevent screenshots, and they cannot confirm that paper came out of a printer. "Completed" means the operator said so.
- To print, the browser must receive the document. Withholding a download button deters copying but cannot make it impossible. In particular, the browser's print dialog offers "Save as PDF". The README explains how to avoid the dialog on a counter computer.
- `audit_logs` is append-only in the application. In production, also deny the application's database user `UPDATE` and `DELETE` on that table.
