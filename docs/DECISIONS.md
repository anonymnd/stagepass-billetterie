# Decision log

Dated log of design decisions and assumptions. Newest entries at the bottom.
Identifiers (BR, FR, AD) refer to the specification in [`docs/spec/StagePass-Specification.pdf`](spec/StagePass-Specification.pdf).

## 2026-11-30 — Subject and scope

- **Subject chosen:** 1, theatre ticketing.
  Why: the hardest rule (a seat sold once, even under concurrent purchases) is a real backend problem, and it can be proven with tests.
- **Payment is simulated** behind a `PaymentGateway` interface (AD-04). A real provider can replace it without touching business code.

## 2026-11-30 — Answers to the open questions (« Questions à trancher »)

| Question | Decision | Rationale |
|---|---|---|
| Does a sold ticket's price change if the tariff is modified later? | No. Price and tariff label are copied onto the ticket at sale time (BR-06). | A sale is a contract; refunds and accounting use the amount actually paid. |
| Can a performance use a different venue configuration (standing pit)? | Yes. Each performance references a seating layout; a layout may contain STANDING zones with a capacity. | Layouts are reusable across events; the physical seats never change. |
| What happens to a seat whose payment fails? | Released immediately. If the buyer leaves, the hold expires after 10 minutes (BR-03). | Seats must never stay blocked; a scheduler releases them even without user action. |
| What happens to sold tickets if a performance is cancelled? | All paid tickets are refunded in full and buyers are emailed (BR-13). | Protects customers and the venue's reputation; no manual handling. |
| Who may sell at which tariff? | Full and reduced: everyone, all channels. Group (10+ tickets): box office. Invitation (free): administrators only (BR-08, BR-09). | Restricted tariffs carry a financial risk and need control and traceability. |

## 2026-11-30 — Architecture

- **AD-01** One inventory row per seat and per performance (`PerformanceSeat`), locked with `SELECT … FOR UPDATE`, plus a unique key `(performance_id, seat_id)`.
- **AD-02** Holds live in MySQL, not in the session: they must be shared by the online site and the box office.
- **AD-03** Google Sheets sync goes through a transactional outbox and Symfony Messenger, so a Google outage never blocks a sale.
- **AD-05** Server-rendered Twig + Stimulus instead of a SPA: less code to deliver in three days.

## 2026-12-01 — Tooling

- Symfony **7.4 LTS** on PHP 8.2+ (CI runs PHP 8.3). Composer platform pinned to PHP 8.2 so the lock file installs on both.
- MySQL 8.0 in Docker, exposed on host port **3307** so it does not clash with a local MySQL/XAMPP on 3306.
- Quality gates on every push: PHP-CS-Fixer (`@Symfony` + strict types), PHPStan level 6 with the Symfony and Doctrine extensions, PHPUnit split into `unit`, `integration` and `functional` suites.
- Line endings normalised to LF (`.gitattributes`) because the code runs in Linux containers.

## 2026-12-01 — Domain model (level 1)

- **Amounts are integer centimes** (`amountInCents`, MAD), not `DECIMAL`. Integer arithmetic has no rounding errors and
  needs no BCMath; formatting to "150,00 MAD" happens only in the views. This refines the data dictionary of the specification.
- **Venue capacity is derived** from its seats instead of being stored, so it can never disagree with them.
- **Rich entities:** invariants live in the entities (constructors and state-changing methods throw `DomainException`),
  not in controllers. Examples: a ticket copies its price (BR-06), a refund cannot exceed the payment (BR-12),
  a used ticket cannot be refunded (BR-11), a performance needs a price for every zone before publishing (BR-15).
- **Clock passed as a parameter:** time-dependent methods take `DateTimeImmutable $now` instead of calling `new DateTime()`,
  so rules such as hold expiry are tested deterministically.
- The `order` table is named `customer_order` because `ORDER` is a reserved SQL word; the user table is `app_user` for the same reason.
- **Sales window (BR-07):** a performance is on sale when its status is `ON_SALE` or `SOLD_OUT` and
  `salesOpenAt <= now < salesCloseAt`. `SOLD_OUT` stays open because a refund or an expired hold can free a seat;
  seat availability itself is checked on the inventory rows.

## 2026-12-01 — Seat holds (level 2)

- **Pessimistic locking for holds.** `SeatHoldService` locks the requested `performance_seat` rows with
  `SELECT ... FOR UPDATE`, always in ascending id order (no deadlock between two overlapping baskets).
  The unique key `(performance_id, seat_id)` and the `version` column stay as second and third lines of defence.
  Proven by `ConcurrentHoldTest`: a seat locked by another transaction is never sold twice (AC-01).
- **All or nothing.** Every rule (sales window, quantity, tariffs, availability, standing capacity) is checked
  before anything is modified. A refusal leaves no partial hold.
- **Explicit transactions instead of `wrapInTransaction()`**, which closes the EntityManager on any exception,
  including expected refusals. Lock timeouts and deadlocks are retried once, then reported as `SeatsBusyException`.
- **Standing zones** have no rows to lock: the hold locks the performance row to serialise capacity checks (BR-05).
- **Expired holds** are treated as available as soon as they expire (lazy check), and `app:holds:release`
  cleans them up every minute so the seat map and statistics stay accurate (BR-03).
- **Order references** are random (`SP-2026-7KQ4XM`) instead of sequential: no counter row to lock under
  concurrent sales, no leak of sales volume, no ambiguous characters (0/O, 1/I/L).
- **One time zone for every process** (`App\Kernel::TIMEZONE = Africa/Casablanca`). DATETIME columns have no zone;
  a PHP/clock mismatch made held seats look expired. Found by the integration tests.
- `seat.accessible` became `seat.is_accessible`: `ACCESSIBLE` is a reserved word in MySQL.
- While Docker is unavailable on the development machine, tests run locally on XAMPP's MariaDB 10.4
  (git-ignored `.env.local`). CI and the delivered stack use MySQL 8.0.

## 2026-12-01 — Payment, cancellation, refunds (level 2)

- **Payment behind a port.** `PaymentGatewayInterface` with a `SimulatedPaymentGateway` driven by test tokens
  (`tok_declined`, `tok_insufficient_funds`), like real providers' test cards. No card data reaches the application.
  Cash and card-terminal payments are recorded at the counter without calling the gateway; invitations use `FREE`.
- **The order row is locked during payment**, so the expiry job and a double click on "Pay" cannot interfere.
  An expired order is released before any charge is attempted.
- **A refused payment cancels the order and frees its seats immediately**; the failed attempt stays recorded.
- **Cancellation policy (BR-10):** customers cancel up to 48 h before the show and get 100 % of the price paid.
  Administrators may override the deadline (FR-51). Used tickets are never refunded (BR-11).
- **Invitations** (price 0) are cancelled (`CANCELLED`) without a refund record, since nothing was paid.
- **Cancelling a performance** stops sales first, then refunds each order in its own transaction: one failure
  never blocks the others, and running the cancellation again only retries what is left. It runs synchronously
  for now (a few hundred tickets at most); it can move to Messenger with the e-mail notifications.

## 2026-12-01 — Accounts and back office (levels 1 and 3)

- **EasyAdmin for the back office** rather than hand-written CRUD screens: standard, secure, quick to deliver.
  It never bypasses the domain. Performances are **published** and **cancelled** through actions that call
  `PerformancePublisher` (inventory generation) and `PerformanceCancellationService` (mass refund).
  Orders, tariffs, the venue and layouts are **read-only**: they change only through business services.
  Users are never deleted, so their orders stay traceable.
- **Registration uses a DTO** (`Form\Model\Registration`): the plain password never touches the entity.
  Passwords need 10+ characters and are checked against known breaches (`NotCompromisedPassword`, which sends
  only the first 5 characters of the SHA-1 hash, k-anonymity; disabled in tests).
- **Login:** CSRF token, 5 attempts per minute (RateLimiter), access rules by path *and* `#[IsGranted]` on the
  back office (defence in depth).
- **Front end without a build step:** AssetMapper and plain CSS with design tokens, mobile first, visible focus,
  skip link. The interface is in French; code, commits and documentation in English.

## 2026-12-01 — Seat map and online checkout (level 3)

- **Seat map as HTML buttons** absolutely positioned from each seat's coordinates (not a canvas): every seat is
  focusable, has an accessible name ("Place E-7, Orchestre, indisponible") and native keyboard support.
  Only the map scrolls horizontally on phones, never the page.
- **Read model for the map** (`SeatMapBuilder` → `SeatMap`): availability (an expired hold is free again) and
  tariff filtering are computed once, unit-tested, and the template only displays.
- **Progressive enhancement:** a small ES module (no framework) handles selection, total and the 10-ticket limit;
  the server re-checks everything through `SeatHoldService`.
- **Full price is pre-selected**; reduced tariffs are a deliberate choice (proof checked at the door).
- **Simulated card payment:** the buyer picks the outcome to simulate (accepted, declined, insufficient funds),
  which maps to the gateway's test tokens.
- **`OrderVoter`:** an order is visible to its buyer, the selling cashier or an administrator, and payable only
  by its buyer (online) or its seller (box office). Order URLs use the random reference, never the numeric id.

## 2026-12-01 — Tickets and customer area (level 3)

- **One PDF per order, one ticket per page** (A5 landscape), rendered by dompdf from a Twig template.
  Only valid tickets are printed; refunded ones disappear from the PDF.
- **The QR code holds only the ticket's random UUID**: no name, no price, nothing guessable. Door control looks the
  code up in the database, so a copied ticket is refused after its first scan (BR-14).
- **SVG QR codes** (endroid/qr-code): no GD extension needed in the container. dompdf runs with remote resources
  disabled, so a template can never make the server fetch a URL.
- **Downloads are private:** voter-protected, `Content-Disposition: attachment`, `Cache-Control: private, no-store`.
- **Self-service cancellation** in "Mes commandes": the form lists only tickets still cancellable under the 48 h rule;
  the server re-checks the policy anyway.
- Symfony 7.4 uses **stateless CSRF tokens** validated against the `Origin` header for login; browsers send it
  automatically, scripts must send it explicitly.

## 2026-12-01 — Box office, door control, dashboard (level 3)

- **The box office reuses the online services** (`SeatHoldService` then `CheckoutService`): one inventory, one set of
  rules (BR-01). A counter sale is held and paid in the same request; it can be linked to a customer account so the
  tickets also appear in "Mes commandes". Free orders (invitations) are settled as `FREE`.
- **Door control locks the ticket row** while checking it: two scanners reading the same copied ticket at the same
  instant cannot both accept it (BR-14). A refused check never consumes the ticket. Doors open 2 hours before the show.
- **A QR scanner acts as a keyboard**: the control page is a single autofocused field, no camera library needed.
- **Dashboard figures count only VALID or USED tickets of paid orders**, so revenue is net of refunds and pending
  baskets never inflate occupancy. Aggregates run in SQL (`GROUP BY`), not PHP loops.
- **Charts are plain CSS bars** with a text percentage next to each, readable by screen readers, no chart library.

## 2026-12-01 — Google Sheets synchronisation (level 4)

- **Messenger's Doctrine transport is the transactional outbox.** The sync message is inserted on the sale's own
  connection, inside its transaction: it exists if and only if the sale is committed. This replaces the separate
  `SyncOutbox` entity of the specification; retries and the `failed` queue come from Messenger.
- **One row per ticket, keyed by ticket code**: replays and refunds update rows in place (FR-81).
- **Plain REST instead of `google/apiclient`** (about 300 MB of generated code for every Google API): a signed JWT
  (RS256, `openssl_sign`) obtains a service-account token, cached for its lifetime; Sheets calls go through Symfony
  HttpClient. Fewer dependencies, fully testable with `MockHttpClient`.
- **Off by default.** Without a Google project the application works and only logs the rows; the key file is read
  only when the integration is enabled. The key lives outside the repository (`GOOGLE_APPLICATION_CREDENTIALS`).
- **A single worker** consumes the queue, so two appends of the same new ticket cannot race.
- The worker needs `SKIP LOCKED` (MySQL 8 / MariaDB 10.6+): it cannot run on the XAMPP MariaDB 10.4 used locally while
  Docker is down. Dispatch inside the transaction was verified end to end locally (a web purchase queues exactly one
  message); the handler and the Google adapter are covered by integration and contract tests.

## 2026-12-01 — Delivery with Docker (level 5)

- **One Dockerfile, two targets**: `app` (PHP 8.3-FPM with the application baked in, OPcache without timestamp
  checks) and `web` (nginx with only `public/`). The same `app` image runs the web app, the init job, the Messenger
  worker and the scheduler.
- **A one-shot `init` service** runs the migrations, then loads the demo data only when the database is empty;
  every other service waits for it with `service_completed_successfully`. Restarting the stack never reloads or
  duplicates data.
- **Containers run as `www-data`**, the same user as PHP-FPM, so cache files written by CLI commands stay readable.
- **Prod mode in the containers**, with dev dependencies installed only so the init job can load the fixtures.
- **The scheduler is a small shell loop** (`app:holds:release` every minute) rather than cron inside a container:
  one process per container, logs on stdout.
- **CI builds and smoke-tests the whole stack** on every push, which is the "clean machine" test of INSTALL.md.
  Verified locally as well from a fresh `git clone` into an empty folder with an empty volume.
