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
