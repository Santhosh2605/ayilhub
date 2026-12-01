#!/usr/bin/env bash
#
# ArchHub — installer / bootstrapper
#
# Installs the system packages, PHP extensions and Composer dependencies the
# application needs, then prepares the environment and database.
#
# Safe to re-run: every step checks before it acts.
#
#   ./setup.sh                 production install (no dev tools)
#   ./setup.sh --dev --seed    developer install with demo data
#   ./setup.sh --help          all options
#
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$APP_DIR"

PHP_MIN="8.2"
WITH_DEV=0
WITH_SEED=0
FRESH_DB=0
SKIP_SYSTEM=0
SKIP_COMPOSER=0
OPTIMIZE=0

# ---------------------------------------------------------------- output ----
if [ -t 1 ]; then
    C_RST=$'\033[0m'; C_B=$'\033[1m'; C_GRN=$'\033[32m'
    C_YEL=$'\033[33m'; C_RED=$'\033[31m'; C_DIM=$'\033[2m'
else
    C_RST=''; C_B=''; C_GRN=''; C_YEL=''; C_RED=''; C_DIM=''
fi

step() { printf '\n%s==>%s %s%s%s\n' "$C_GRN" "$C_RST" "$C_B" "$1" "$C_RST"; }
info() { printf '    %s\n' "$1"; }
skip() { printf '    %s- %s%s\n' "$C_DIM" "$1" "$C_RST"; }
warn() { printf '    %s! %s%s\n' "$C_YEL" "$1" "$C_RST"; }
die()  { printf '\n%sERROR:%s %s\n\n' "$C_RED" "$C_RST" "$1" >&2; exit 1; }

usage() {
    cat <<'EOF'
ArchHub installer

Usage: ./setup.sh [options]

  --dev            Install dev dependencies (PHPUnit, Pint, Faker).
                   Required if you want to run `php artisan test`.
                   Default is a production install (--no-dev), which is
                   roughly 40 MB smaller.

  --seed           Seed demo data (clients, projects, services, diagrams).
                   Never use on a live internal deployment.

  --fresh          Drop every table and re-run all migrations.
                   DESTRUCTIVE: wipes existing data. Prompts to confirm.

  --optimize       Cache config, routes, views and events. Use in production.

  --skip-system    Do not install OS packages (PHP, extensions, unzip).
                   Use when you lack sudo or already have PHP set up.

  --skip-composer  Do not run `composer install`. Use when vendor/ was
                   shipped to you as an archive on an offline network.

  -h, --help       Show this help.

Examples
  ./setup.sh --dev --seed          fresh developer machine, demo data
  ./setup.sh --optimize            internal server deployment
  ./setup.sh --skip-system         PHP already installed by your sysadmin
EOF
}

while [ $# -gt 0 ]; do
    case "$1" in
        --dev)           WITH_DEV=1 ;;
        --seed)          WITH_SEED=1 ;;
        --fresh)         FRESH_DB=1 ;;
        --optimize)      OPTIMIZE=1 ;;
        --skip-system)   SKIP_SYSTEM=1 ;;
        --skip-composer) SKIP_COMPOSER=1 ;;
        -h|--help)       usage; exit 0 ;;
        *)               die "Unknown option: $1  (try ./setup.sh --help)" ;;
    esac
    shift
done

have() { command -v "$1" >/dev/null 2>&1; }

# sudo only when we are not already root and it exists
SUDO=''
if [ "$(id -u)" -ne 0 ] && have sudo; then
    SUDO='sudo'
fi

# --------------------------------------------------- postgres client ----
# pg_dump refuses to dump from a server newer than itself, so the client major
# version must match the server. Ask the server if we can reach it; otherwise
# install the distribution default and warn.
postgres_client_package() {
    local host port user version
    host="$(env_value DB_HOST 127.0.0.1)"
    port="$(env_value DB_PORT 5432)"
    user="$(env_value DB_USERNAME postgres)"

    if have psql; then
        version="$(PGPASSWORD="$(env_value DB_PASSWORD '')" psql -h "$host" -p "$port" -U "$user" \
            -d postgres -tAc 'SHOW server_version' 2>/dev/null | cut -d. -f1 | tr -dc '0-9')"
    fi

    if [ -n "${version:-}" ]; then
        echo "postgresql-client-${version}"
    else
        echo 'postgresql-client'
    fi
}

env_value() {
    local key="$1" fallback="$2"
    if [ -f .env ]; then
        local found
        found="$(grep -E "^${key}=" .env | head -1 | cut -d= -f2- | tr -d '"'"'"'\r')"
        [ -n "$found" ] && { echo "$found"; return; }
    fi
    echo "$fallback"
}

# ------------------------------------------------------- system packages ----
install_system_packages() {
    step "System packages"

    if [ "$SKIP_SYSTEM" -eq 1 ]; then
        skip "skipped (--skip-system)"
        return
    fi

    # Pick the DB driver extension from .env, defaulting to sqlite.
    local db_driver
    db_driver="$(env_value DB_CONNECTION sqlite)"

    if have apt-get; then
        local pkgs=(php-cli php-mbstring php-xml php-curl php-zip php-gd php-bcmath unzip ca-certificates tar gzip)
        case "$db_driver" in
            mysql|mariadb) pkgs+=(php-mysql mysql-client) ;;
            pgsql)         pkgs+=(php-pgsql "$(postgres_client_package)") ;;
            *)             pkgs+=(php-sqlite3) ;;
        esac

        info "apt-get: ${pkgs[*]}"
        $SUDO apt-get update -qq
        $SUDO DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "${pkgs[@]}" >/dev/null
        info "installed"

    elif have dnf || have yum; then
        local mgr; mgr="$(have dnf && echo dnf || echo yum)"
        local pkgs=(php-cli php-mbstring php-xml php-json php-gd php-bcmath unzip)
        case "$db_driver" in
            mysql|mariadb) pkgs+=(php-mysqlnd) ;;
            pgsql)         pkgs+=(php-pgsql) ;;
            *)             pkgs+=(php-pdo) ;;
        esac

        info "$mgr: ${pkgs[*]}"
        $SUDO "$mgr" install -y -q "${pkgs[@]}" >/dev/null
        info "installed"

    else
        warn "No apt-get/dnf/yum found — install PHP $PHP_MIN+ manually, then re-run with --skip-system"
    fi
}

# ----------------------------------------------------------- php checks ----
check_php() {
    step "PHP runtime"

    have php || die "php not found on PATH. Install PHP $PHP_MIN or newer, then re-run."

    local version
    version="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"

    if [ "$(printf '%s\n%s\n' "$PHP_MIN" "$version" | sort -V | head -1)" != "$PHP_MIN" ]; then
        die "PHP $version found, but Laravel 12 needs $PHP_MIN or newer."
    fi
    info "PHP $version"

    # Capture the module list once. Piping `php -m` into `grep -q` makes grep
    # exit on first match, which SIGPIPEs php — and under `set -o pipefail`
    # that reads as a failure, so every extension looks missing.
    local modules
    modules="$(php -m)"

    local required=(ctype curl dom fileinfo filter hash mbstring openssl pcre pdo session tokenizer xml)
    local missing=()
    local ext
    for ext in "${required[@]}"; do
        grep -qix "$ext" <<<"$modules" || missing+=("$ext")
    done

    # At least one PDO driver must be present.
    if ! grep -qiE '^pdo_(sqlite|mysql|pgsql)$' <<<"$modules"; then
        missing+=("pdo_sqlite (or pdo_mysql / pdo_pgsql)")
    fi

    if [ "${#missing[@]}" -gt 0 ]; then
        die "Missing PHP extensions: ${missing[*]}
    On Debian/Ubuntu: sudo apt-get install php-mbstring php-xml php-curl php-sqlite3"
    fi
    info "all required extensions present"
}

# Backups shell out to these; without them backup:run fails at runtime.
check_backup_tooling() {
    step "Backup tooling"

    local driver
    driver="$(env_value DB_CONNECTION sqlite)"

    for tool in tar gzip; do
        have "$tool" || warn "$tool is not installed — backups will fail"
    done

    if [ "$driver" != 'pgsql' ]; then
        skip "database driver is ${driver}; the backup system targets PostgreSQL"
        return
    fi

    if ! have pg_dump; then
        warn 'pg_dump not found — install postgresql-client to enable backups'
        return
    fi

    local client server
    client="$(pg_dump --version | grep -oE '[0-9]+' | head -1)"
    server="$(PGPASSWORD="$(env_value DB_PASSWORD '')" psql \
        -h "$(env_value DB_HOST 127.0.0.1)" -p "$(env_value DB_PORT 5432)" \
        -U "$(env_value DB_USERNAME postgres)" -d postgres \
        -tAc 'SHOW server_version' 2>/dev/null | cut -d. -f1 | tr -dc '0-9')"

    if [ -z "$server" ]; then
        info "pg_dump $client (could not reach the server to compare versions)"
    elif [ "$client" -lt "$server" ]; then
        warn "pg_dump is v${client} but the server is v${server}. pg_dump refuses to dump from a newer server."
        warn "Install postgresql-client-${server}."
    else
        info "pg_dump v${client} / server v${server} — compatible"
    fi

    if [ -z "$(env_value ARCHHUB_BACKUP_KEY '')" ]; then
        warn 'ARCHHUB_BACKUP_KEY is not set; archives will be signed with APP_KEY.'
        warn 'Set a dedicated key and store a copy with your DR runbook.'
    fi
}

# ------------------------------------------------------------- composer ----
install_composer() {
    step "Composer"

    if have composer; then
        info "$(composer --version 2>/dev/null | head -1)"
        return
    fi

    if [ -f composer.phar ]; then
        info "using local composer.phar"
        return
    fi

    info "downloading installer"
    local tmp; tmp="$(mktemp -d)"
    curl -fsSL https://getcomposer.org/installer -o "$tmp/installer.php" \
        || die "Could not reach getcomposer.org. On an offline network, copy composer.phar
    into $APP_DIR and re-run, or use --skip-composer with a pre-built vendor/."

    # Install globally when we can, otherwise keep it in the project.
    if [ -n "$SUDO" ] || [ "$(id -u)" -eq 0 ]; then
        $SUDO php "$tmp/installer.php" --install-dir=/usr/local/bin --filename=composer --quiet
        info "installed to /usr/local/bin/composer"
    else
        php "$tmp/installer.php" --install-dir="$APP_DIR" --filename=composer.phar --quiet
        info "installed to ./composer.phar"
    fi
    rm -rf "$tmp"
}

composer_cmd() {
    if have composer; then composer "$@"; else php composer.phar "$@"; fi
}

install_dependencies() {
    step "PHP dependencies"

    if [ "$SKIP_COMPOSER" -eq 1 ]; then
        [ -d vendor ] || die "--skip-composer given but vendor/ does not exist."
        skip "skipped (--skip-composer), using existing vendor/"
        return
    fi

    if [ "$WITH_DEV" -eq 1 ]; then
        info "composer install (with dev tools)"
        composer_cmd install --no-interaction --prefer-dist
    else
        info "composer install --no-dev --optimize-autoloader"
        composer_cmd install --no-dev --optimize-autoloader --no-interaction --prefer-dist
    fi
}

# ------------------------------------------------------------ environment --
prepare_environment() {
    step "Environment"

    if [ ! -f .env ]; then
        [ -f .env.example ] || die ".env.example is missing; cannot create .env"
        cp .env.example .env
        info "created .env from .env.example"
    else
        skip ".env already exists, left untouched"
    fi

    if grep -qE '^APP_KEY=.+' .env; then
        skip "APP_KEY already set"
    else
        php artisan key:generate --force --no-interaction >/dev/null
        info "generated APP_KEY"
    fi

    # Laravel needs these writable by whoever runs PHP (CLI user and web user).
    mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
    chmod -R ug+rwX storage bootstrap/cache
    info "storage/ and bootstrap/cache writable"
}

prepare_database() {
    step "Database"

    local driver
    driver="$(env_value DB_CONNECTION sqlite)"
    info "driver: $driver"

    if [ "$driver" = "sqlite" ]; then
        local db_path
        db_path="$(env_value DB_DATABASE 'database/database.sqlite')"

        if [ ! -f "$db_path" ]; then
            mkdir -p "$(dirname "$db_path")"
            touch "$db_path"
            info "created $db_path"
        else
            skip "$db_path already exists"
        fi
    else
        info "expecting $driver to be reachable using the credentials in .env"
    fi

    if [ "$FRESH_DB" -eq 1 ]; then
        warn "--fresh will DROP ALL TABLES and delete existing data."
        if [ -t 0 ]; then
            read -r -p "    Type 'yes' to continue: " confirm
            [ "$confirm" = "yes" ] || die "Aborted by user."
        else
            die "--fresh needs an interactive terminal to confirm."
        fi

        if [ "$WITH_SEED" -eq 1 ]; then
            php artisan migrate:fresh --seed --force --no-interaction
        else
            php artisan migrate:fresh --force --no-interaction
        fi
        return
    fi

    php artisan migrate --force --no-interaction

    if [ "$WITH_SEED" -eq 1 ]; then
        info "seeding demo data"
        php artisan db:seed --force --no-interaction
    fi
}

optimize_app() {
    step "Caches"

    # Always clear first: stale caches from a previous build break the app.
    php artisan config:clear  >/dev/null
    php artisan route:clear   >/dev/null
    php artisan view:clear    >/dev/null

    if [ "$OPTIMIZE" -eq 1 ]; then
        php artisan config:cache >/dev/null
        php artisan route:cache  >/dev/null
        php artisan view:cache   >/dev/null
        info "config, routes and views cached for production"
    else
        info "caches cleared (not cached — fine for development)"
    fi
}

verify() {
    step "Verification"

    php artisan about --only=environment 2>/dev/null | sed 's/^/    /' || true

    local diagrams
    diagrams="$(php artisan tinker --execute='echo App\Models\Diagram::count();' 2>/dev/null | tail -1 | tr -dc '0-9')"
    info "diagrams in database: ${diagrams:-0}"
}

# ------------------------------------------------------------------ main ----
printf '%s\n' "$C_B┌─────────────────────────────────────────────┐$C_RST"
printf '%s\n' "$C_B│  ArchHub — Architecture Registry installer  │$C_RST"
printf '%s\n' "$C_B└─────────────────────────────────────────────┘$C_RST"

install_system_packages
check_php
check_backup_tooling
install_composer
install_dependencies
prepare_environment
prepare_database
optimize_app
verify

step "Done"
if [ "$WITH_DEV" -eq 1 ]; then
    info "Run the test suite:  php artisan test"
fi
info "Start the server:    php artisan serve --host 0.0.0.0 --port 8000"
info "Start a queue worker: php artisan queue:work   (required for backups)"
if [ "$WITH_SEED" -eq 1 ]; then
    info "Sign in as:          a.kirubakaran@example.test / password"
fi
printf '\n'
