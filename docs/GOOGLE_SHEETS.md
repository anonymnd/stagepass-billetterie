# Connecting the Google Sheets synchronisation (level 4)

StagePass writes every sale and every refund to a Google spreadsheet shared with the direction, one row per ticket,
within a minute, without any manual action. The integration is **off by default** (`GOOGLE_SHEETS_ENABLED=false`):
sales are then only logged, and nothing is sent to Google.

## How it works

1. When an order is paid or refunded, a `SyncOrderToSpreadsheet` message is written to the `messenger_messages`
   table **in the same transaction** as the sale. If the sale is rolled back, the message disappears with it.
2. The worker (`php bin/console messenger:consume async`) reads the message, loads the order and **upserts** one row
   per ticket, keyed by ticket code: a refund updates the existing row instead of adding a new one.
3. If Google is slow or down, the buyer never notices: the worker retries after 1, 5 and 25 minutes, then parks the
   message in the `failed` queue (`php bin/console messenger:failed:show`, `messenger:failed:retry`).
4. `php bin/console app:sheets:resync` rewrites the whole sheet from the database (idempotent).

## Setup (about 10 minutes, free)

1. In the [Google Cloud console](https://console.cloud.google.com/), create a project, then enable the
   **Google Sheets API** (APIs & Services → Library).
2. APIs & Services → Credentials → **Create credentials → Service account**. No role is needed.
3. Open the service account → **Keys → Add key → JSON**. A file is downloaded.
4. Move the file **outside the Git repository**, or into `var/google-service-account.json` (the `var/` folder is
   git-ignored). Never commit it: it is a secret.
5. Create a Google spreadsheet, rename its first tab **`Ventes`**, and **share** it with the service account's
   e-mail (`…@….iam.gserviceaccount.com`) as **Editor**.
6. Copy the spreadsheet id from its URL: `https://docs.google.com/spreadsheets/d/<SPREADSHEET_ID>/edit`.
7. In `.env.local` (never committed):

   ```dotenv
   GOOGLE_SHEETS_ENABLED=true
   GOOGLE_SHEETS_SPREADSHEET_ID=<SPREADSHEET_ID>
   GOOGLE_SHEETS_SHEET_NAME=Ventes
   GOOGLE_APPLICATION_CREDENTIALS=/absolute/path/to/service-account.json
   ```

8. Fill the sheet with the existing sales, then keep the worker running:

   ```bash
   php bin/console app:sheets:resync
   php bin/console messenger:consume async -vv
   ```

## Columns (tab `Ventes`)

| Column | Content |
|---|---|
| A | Order reference |
| B | Ticket code (row key) |
| C | Event |
| D | Performance date and time |
| E | Zone / row / seat |
| F | Tariff |
| G | Price paid (MAD) |
| H | Channel (En ligne / Guichet) |
| I | Status (Payé, Utilisé, Remboursé, Annulé) |
| J | Sold at |
| K | Refunded amount (MAD) |

## Database requirement

The Doctrine transport uses `SELECT … FOR UPDATE SKIP LOCKED`, available in MySQL 8.0 (the delivered stack) and
MariaDB 10.6+. It is not available in MariaDB 10.4 (old XAMPP), where the worker cannot run.
