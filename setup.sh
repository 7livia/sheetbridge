#!/usr/bin/env bash
#
# Sheets Sync: one-command setup for Ubuntu 22.04+ (also works in WSL).
#
# Usage:
#   ./setup.sh [path/to/credentials.json]
#
# Optional overrides:
#   DB_NAME=sheets_sync DB_USER=sheets DB_PASS=secret ./setup.sh
#
# Safe to run more than once: every step checks before it changes anything.

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DB_NAME="${DB_NAME:-sheets_sync}"
DB_USER="${DB_USER:-sheets}"
CREDENTIALS_SRC="${1:-}"
CREDENTIALS_DEST="$APP_DIR/storage/app/google/credentials.json"

green()  { printf '\033[32m%s\033[0m\n' "$*"; }
yellow() { printf '\033[33m%s\033[0m\n' "$*"; }
red()    { printf '\033[31m%s\033[0m\n' "$*"; }
step()   { printf '\n\033[1;35m==> %s\033[0m\n' "$*"; }

# Set KEY=value in .env, replacing an existing or commented-out line
set_env() {
    local key="$1" value="$2"
    if grep -qE "^#?\s*${key}=" .env; then
        sed -i -E "s|^#?\s*${key}=.*|${key}=${value}|" .env
    else
        echo "${key}=${value}" >> .env
    fi
}

# Read KEY from .env (empty if missing)
get_env() { grep -E "^${1}=" .env | tail -n1 | cut -d= -f2- || true; }

cd "$APP_DIR"

if [[ $EUID -eq 0 ]]; then
    red "Run this as your normal user (it uses sudo where needed), not as root."
    exit 1
fi
if ! grep -qi ubuntu /etc/os-release; then
    yellow "This script targets Ubuntu. Continuing anyway."
fi

# ---------------------------------------------------------------------------
step "1/8  Installing system packages (PHP, MySQL, cron)"
sudo apt-get update -y
sudo apt-get install -y \
    php-cli php-mysql php-mbstring php-xml php-curl php-zip php-bcmath php-intl \
    unzip git curl cron mysql-server

if ! php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
    red "PHP 8.3+ is required, found $(php -r 'echo PHP_VERSION;')."
    exit 1
fi
green "PHP $(php -r 'echo PHP_VERSION;')"

# ---------------------------------------------------------------------------
step "2/8  Installing Composer"
if command -v composer >/dev/null; then
    green "Composer already installed"
else
    curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
    sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm /tmp/composer-setup.php
    green "Composer installed"
fi

# ---------------------------------------------------------------------------
step "3/8  Starting MySQL and cron"
sudo service mysql start
sudo service cron start

# ---------------------------------------------------------------------------
step "4/8  Preparing .env"
if [[ ! -f .env ]]; then
    cp .env.example .env
    green "Created .env from .env.example"
else
    green ".env already exists, keeping your values"
fi

# Reuse an existing password on re-runs, otherwise generate one
DB_PASS="${DB_PASS:-$(get_env DB_PASSWORD)}"
if [[ -z "$DB_PASS" ]]; then
    DB_PASS="$(openssl rand -hex 16)"
fi

set_env DB_CONNECTION mysql
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE "$DB_NAME"
set_env DB_USERNAME "$DB_USER"
set_env DB_PASSWORD "$DB_PASS"

# ---------------------------------------------------------------------------
step "5/8  Creating database and user"
sudo mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL
green "Database '${DB_NAME}' ready for user '${DB_USER}'"

# ---------------------------------------------------------------------------
step "6/8  Installing PHP dependencies"
composer install --no-interaction --prefer-dist

if [[ -z "$(get_env APP_KEY)" ]]; then
    php artisan key:generate --force
fi

mkdir -p storage/app/google
chmod -R ug+rwX storage bootstrap/cache
php artisan config:clear

# ---------------------------------------------------------------------------
step "7/8  Google credentials"
if [[ -n "$CREDENTIALS_SRC" ]]; then
    cp "$CREDENTIALS_SRC" "$CREDENTIALS_DEST"
    green "Copied key to storage/app/google/credentials.json"
fi

if [[ -f "$CREDENTIALS_DEST" ]]; then
    SA_EMAIL="$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["client_email"] ?? "";' "$CREDENTIALS_DEST")"
    green "Service account: ${SA_EMAIL}"
else
    SA_EMAIL=""
    yellow "No Google key yet. Follow docs/google-api.md, then place the key at:"
    yellow "  ${CREDENTIALS_DEST}"
fi

# ---------------------------------------------------------------------------
step "8/8  Tables, demo data and daily schedule"
php artisan migrate --force

SOURCE_COUNT="$(php artisan tinker --execute='echo App\Models\SheetSource::count();' 2>/dev/null | tail -n1)"
if [[ "$SOURCE_COUNT" == "0" ]]; then
    php artisan db:seed --force
    green "Seeded demo configuration and login"
else
    green "Configuration already present, skipping demo seed"
fi

CRON_LINE="* * * * * cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1"
EXISTING_CRON="$(crontab -l 2>/dev/null | grep -vF "${APP_DIR} && php artisan schedule:run" || true)"
printf '%s\n%s\n' "$EXISTING_CRON" "$CRON_LINE" | sed '/^$/d' | crontab -

SYNC_TIME="$(get_env SHEETS_SYNC_TIME)"
green "Cron installed: Laravel scheduler runs sheets:sync daily at ${SYNC_TIME:-02:00}"

# ---------------------------------------------------------------------------
echo
green "Setup complete."
cat <<EOF

  Start the app        php artisan serve
  Open                 http://127.0.0.1:8000
  Demo login           test@example.com / password
  Sync from the CLI    php artisan sheets:sync
  Share sheets with    ${SA_EMAIL:-<add your Google key first>}

EOF