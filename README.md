# Sheets Sync

A Laravel + MySQL application that imports data from multiple Google Sheets into a database
every day, driven entirely by configuration. Spreadsheets may have **different column orders,
different header names and extra columns**. A mapping config decides which sheet column goes
into which table and column, and the app **creates and alters tables automatically** when
the config changes.

## Requirements coverage

| # | Requirement | Where |
|---|---|---|
| 1 | Files with similar but different structures | Columns are matched **by header name**, not position (`GoogleSheetsReader::readTab`) |
| 2 | Extract from a list of files, save daily | `SheetSyncService`, `php artisan sheets:sync`, Laravel scheduler + cron |
| 3 | Configurable files, tabs and columns | DB tables `sheet_sources`, `sheet_tabs`, `table_mappings`, `column_mappings` + UI |
| 4 | Matching between file and DB table | `table_mappings` / `column_mappings` (sheet column → table.column + type) |
| 5 | Different names; one file → many tables | Each tab can feed any number of tables, each with its own column map |
| 6 | New config column → `ALTER TABLE` + data | `SchemaManager::ensure()` runs before every sync and on saving a mapping |
| 7 | Google API token instructions | [`docs/google-api.md`](docs/google-api.md) |
| 8 | Repository with setup instructions | This README |
| 9 | Laravel, MySQL | Laravel 13, MySQL 8 |
| 10 | Full Ubuntu setup script | [`setup.sh`](setup.sh) |
| 11 | Management UI | Overview, Sources, Mapping editor, live Preview, Sync log |

## Screenshots

**Overview**: sync status, rows per target table, recent runs and rows synced per day
![Overview](docs/screenshots/overview.png)

**Sources**: add a spreadsheet by URL, see the last result, sync one or all
![Sources](docs/screenshots/sources.png)

**Source detail**: tabs, the tables each tab feeds, header row and pause/resume
![Source detail](docs/screenshots/source-detail.png)

**Live preview**: spreadsheet-style view, refreshed every 10s; mapped columns show where they go
![Preview](docs/screenshots/preview.png)

**Sync log**: every run with status, duration and rows; expand a run for its full log
![Sync log](docs/screenshots/sync-log.png)

**Mapping editor**: sheet column → DB column → type, one card per target table
![Mapping editor](docs/screenshots/mappings.png)

## Quick start (Ubuntu / WSL)

```bash
git clone https://github.com/<your-user>/sheets-sync.git
cd sheets-sync
./setup.sh /path/to/google-key.json
php artisan serve
```

Open <http://127.0.0.1:8000> and log in with **test@example.com / password**.

`setup.sh` installs PHP, Composer, MySQL and cron, creates the database and a dedicated
user, writes `.env`, runs migrations, seeds a demo configuration and installs the cron
entry for the daily sync. It is safe to run more than once.

No Google key yet? Run `./setup.sh` without arguments, follow
[`docs/google-api.md`](docs/google-api.md), then copy the key to
`storage/app/google/credentials.json`.

### Demo data

The seeder configures two public demo spreadsheets (link-shared as Viewer, so any service
account can read them):

- **Shop A**: tab `Sales` with `date | product_name | price | amount` → table `sales`
- **Shop B**: tab `Sales` with `amount | date | product | price | region` (different order,
  a different header name, an extra column) → tables `sales` **and** `regional_sales`;
  tab `Customers` → table `customers`

Click **Sync all now** on the Overview page, or run `php artisan sheets:sync`.

## Manual setup

Requirements: PHP 8.3+ (extensions: pdo_mysql, mbstring, xml, curl, zip, bcmath, intl),
Composer, MySQL 8.

```bash
composer install
cp .env.example .env
php artisan key:generate
# set DB_* in .env and place the Google key (see docs/google-api.md)
php artisan migrate --seed
php artisan serve
```

Daily sync: add this cron entry (one line drives all scheduled jobs):

```
* * * * * cd /path/to/sheets-sync && php artisan schedule:run >> /dev/null 2>&1
```

## Usage

### UI

| Page | What it does |
|---|---|
| **Overview** | Sync status, rows per target table, recent runs, rows synced per day |
| **Sources** | Add a spreadsheet by URL, see last result, sync one or all |
| **Source → tabs** | Add tabs (dropdown of the sheet's real tabs), header row, pause/resume |
| **Mappings** | Per tab: target tables and rows of *sheet column → DB column → type*; auto-fill unmapped columns |
| **Preview** | Spreadsheet-style live view of a tab (refreshes every 10s), highlights mapped columns and changed cells |
| **Sync log** | Every run with status, duration, rows and full log; filter by status and source |

### CLI

```bash
php artisan sheets:sync        # all active sources
php artisan sheets:sync 2      # only source #2
php artisan schedule:list      # show the next scheduled run
php artisan schedule:work      # run the scheduler in the foreground (local testing)
```

### Configuration (`.env`)

| Variable | Default | Purpose |
|---|---|---|
| `GOOGLE_CREDENTIALS_PATH` | `storage/app/google/credentials.json` | Service account key, relative to project root |
| `SHEETS_SYNC_TIME` | `02:00` | Daily sync time (app timezone) |
| `DEMO_SHEET_A_ID`, `DEMO_SHEET_B_ID` | demo sheets | Used by the seeder only |

## How it works

```
Google Sheets ──▶ GoogleSheetsReader ──▶ SheetSyncService ──▶ MySQL
                  rows keyed by          for each tab → table mapping:
                  normalized header        1. SchemaManager::ensure()  (CREATE / ALTER)
                                           2. map + cast columns
                                           3. transaction: delete this tab's rows, insert fresh
                                           4. log result in sync_runs
```

### Configuration model

```
sheet_sources 1──* sheet_tabs 1──* table_mappings 1──* column_mappings
      │1
      └──* sync_runs
```

`table_mappings` is the junction between tabs and target tables: one tab can feed many
tables and one table can receive from many tabs.

### Target tables

Created on demand with system columns `id`, `sheet_tab_id`, `synced_at`, `created_at`,
`updated_at`, plus one column per mapping. Mapped columns use the configured type:
`string`, `text`, `integer`, `decimal(15,2)`, `date`, `datetime`, `boolean`.

## Design decisions

- **Headers, not positions.** Each row becomes an associative array keyed by its header,
  lowercased and trimmed. Column order and header case don't matter.
- **Snapshot per tab, inside a transaction.** Each sync deletes the rows previously imported
  from *that tab* (`sheet_tab_id`) and inserts the fresh ones. Daily runs never duplicate,
  other tabs feeding the same table are untouched, and readers never see a half-written
  table. If an insert fails, the transaction rolls back and the old rows stay.
- **DDL before the transaction.** MySQL commits implicitly on `CREATE`/`ALTER TABLE`, so
  schema changes run before the delete+insert transaction opens.
- **New columns are nullable,** so `ALTER TABLE` works on tables that already hold data.
- **Dynamic identifiers are validated.** Table and column names come from config and can't
  be bound as SQL parameters, so they must match `^[a-z][a-z0-9_]{0,63}$`. The app's own
  tables (`users`, `migrations`, the config tables…) and system columns are blocked as
  targets. The same checks back both the form validation and the sync engine.
- **Guards against destructive imports.** A tab that returns no data rows, or whose header
  row matches none of the mapped columns, is **skipped and its existing rows are kept**.
  Clearing a table on purpose requires turning on *Allow empty* for that tab.
- **No silent data loss when casting.** Values that can't be converted to the column type
  (`"abc"` as integer, `"2.5"` as integer, `"12x"` as decimal, invalid dates) are stored as
  `NULL` **and reported** in the run log with the column, the count and example sheet rows.
  Strings over 255 characters are truncated and reported the same way.
- **Failures are isolated.** Each tab and each tab → table mapping succeeds or fails on its
  own; one unreadable tab or failing insert doesn't stop the rest. A run ends as **success**
  (clean), **warning** (data imported, something needs attention) or **failed** (nothing
  imported).

## Known limitations / future improvements

- Changing the type of an **existing** column in the config does not alter that column
  (risky on tables with data); it is left as a manual decision.
- Number parsing assumes `.` as the decimal separator (`1,234.50`).
- "Sync now" runs inside the web request; very large sheets would benefit from a queued job.
- The preview polls every 10 seconds; instant updates would need a Google Apps Script webhook.
- The empty-tab guard covers a tab that is *empty*, not one that *shrank*: if half the rows
  are deleted in the sheet, the sync mirrors that. A configurable "max row drop %" check
  would be the next safeguard.
- Date parsing uses Carbon and is lenient (it accepts e.g. "tomorrow"); a per-column date
  format would make it strict.

## Project structure

```
app/
  Console/Commands/SyncSheets.php     sheets:sync command
  Http/Controllers/                   UI controllers
  Models/                             SheetSource, SheetTab, TableMapping, ColumnMapping, SyncRun
  Services/
    GoogleSheetsReader.php            Google API access, rows keyed by header
    SchemaManager.php                 CREATE / ALTER target tables, identifier validation
    SheetSyncService.php              orchestration, type casting, transactions, logging
database/migrations/                  config + log tables
database/seeders/SyncConfigSeeder.php demo configuration
resources/views/                      Blade UI
public/css/app.css                    UI styles (no build step)
routes/console.php                    daily schedule
setup.sh                              Ubuntu setup script
docs/google-api.md                    Google credentials guide
```