# Google API credentials

The app reads spreadsheets with a **service account**: a Google "robot" account with its own
email address and a JSON key. It suits a scheduled job, because no one has to log in through a
browser. You share each spreadsheet with the service account's email, the same way you'd
share it with a colleague.

## 1. Create a Google Cloud project

1. Open <https://console.cloud.google.com>.
2. Open the project picker in the top bar → **New project** → name it (e.g. `sheets-sync`) → **Create**.
3. Make sure the new project is selected in the top bar.

## 2. Enable the Google Sheets API

1. Go to **APIs & Services → Library**.
2. Search for **Google Sheets API** → open it → **Enable**.

## 3. Create the service account

1. Go to **APIs & Services → Credentials → Create credentials → Service account**.
2. Enter a name (e.g. `sheets-reader`) → **Create and continue**.
3. Skip the optional role and user steps → **Done**.
4. Copy the account's email, e.g. `sheets-reader@sheets-sync-123456.iam.gserviceaccount.com`.

## 4. Create a JSON key

1. Open the service account → **Keys** tab → **Add key → Create new key**.
2. Choose **JSON** → **Create**. A `.json` file downloads.
3. Put it in the project:

   ```bash
   mkdir -p storage/app/google
   cp /path/to/downloaded-key.json storage/app/google/credentials.json
   ```

   Or pass it to the setup script: `./setup.sh /path/to/downloaded-key.json`.

The key is a secret. `storage/app` is git-ignored, so it is never committed. Check with
`git status` that `credentials.json` isn't listed. To store it elsewhere, set
`GOOGLE_CREDENTIALS_PATH` in `.env` (relative to the project root).

## 5. Share your spreadsheets

For each spreadsheet you want to sync:

- **Share** → add the service account email → role **Viewer**, **or**
- **Share → General access → Anyone with the link → Viewer** (any service account can read it).

The app only needs read access. It requests the read-only scope `spreadsheets.readonly`.

The **Sources** page in the app shows the service account email under "Add a spreadsheet",
and the sidebar dot next to **Google API** turns green once the key is found.

## 6. Test the connection

```bash
php artisan tinker
```
```php
app(App\Services\GoogleSheetsReader::class)->listTabs('YOUR_SPREADSHEET_ID');
```

The spreadsheet ID is the part of its URL between `/d/` and `/edit`.

## Troubleshooting

| Error | Cause | Fix |
|---|---|---|
| `403 … Google Sheets API has not been used in project … or it is disabled` | API not enabled in the project the key belongs to | Open the link in the error → **Enable** → wait a minute |
| `403 The caller does not have permission` | Sheet not shared with the service account | Share it as Viewer with the service account email |
| `400 Unable to parse range` | Tab name doesn't match | Use the exact tab name (case and spaces) |
| `invalid json for auth config` / `Is a directory` | Key path empty or wrong | Check `GOOGLE_CREDENTIALS_PATH`, then `php artisan config:clear` |
| `404 Requested entity was not found` | Wrong spreadsheet ID | Copy the ID from the URL again |