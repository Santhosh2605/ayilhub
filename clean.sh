#!/usr/bin/env bash
#
# ArchHub — reclaim disk space
#
# Removes only regenerable artefacts. Your code, .env, uploaded diagrams and
# the database are never touched.
#
#   ./clean.sh              drop dev dependencies + caches (app keeps running)
#   ./clean.sh --purge      also delete vendor/ entirely (app stops until setup.sh)
#   ./clean.sh --dry-run    show what would be freed, change nothing
#
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$APP_DIR"

PURGE=0
DRY_RUN=0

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

usage() {
    cat <<'EOF'
ArchHub cleanup

Usage: ./clean.sh [options]

  (no options)   Remove dev-only Composer packages (PHPUnit, Pint, Faker,
                 Sail, Mockery, Collision) plus framework caches, compiled
                 views and logs. The application keeps working; only
                 `php artisan test` stops until you run ./setup.sh --dev

  --purge        Additionally delete vendor/ completely. Takes the project
                 to roughly 1 MB. The application will NOT run until you
                 run ./setup.sh again.

  --dry-run      Report what each step would free without deleting anything.

  -h, --help     Show this help.

Never removed: your code, .env, database/database.sqlite,
               storage/app (uploaded diagrams).
EOF
}

while [ $# -gt 0 ]; do
    case "$1" in
        --purge)   PURGE=1 ;;
        --dry-run) DRY_RUN=1 ;;
        -h|--help) usage; exit 0 ;;
        *)         printf 'Unknown option: %s (try --help)\n' "$1" >&2; exit 1 ;;
    esac
    shift
done

have() { command -v "$1" >/dev/null 2>&1; }
composer_cmd() { if have composer; then composer "$@"; else php composer.phar "$@"; fi; }

size_of()  { [ -e "$1" ] && du -sk "$1" 2>/dev/null | cut -f1 || echo 0; }
human()    { awk -v k="$1" 'BEGIN{ if (k>=1024) printf "%.1f MB", k/1024; else printf "%d KB", k }'; }

TOTAL_BEFORE="$(size_of .)"

step "Current usage"
info "project total      $(human "$TOTAL_BEFORE")"
info "vendor/            $(human "$(size_of vendor)")"
info "database           $(human "$(size_of database/database.sqlite)")  (kept)"
info "uploaded diagrams  $(human "$(size_of storage/app)")  (kept)"

# --------------------------------------------------------- dev packages ----
step "Dev-only Composer packages"
if [ ! -d vendor ]; then
    skip "vendor/ not present"
elif [ "$PURGE" -eq 1 ]; then
    skip "skipped — --purge removes vendor/ entirely below"
elif [ "$DRY_RUN" -eq 1 ]; then
    dev_kb=0
    for p in laravel/pint fakerphp/faker phpunit/phpunit laravel/sail \
             laravel/pail mockery/mockery nunomaduro/collision; do
        dev_kb=$((dev_kb + $(size_of "vendor/$p")))
    done
    info "would free about $(human "$dev_kb") (composer install --no-dev)"
else
    if have composer || [ -f composer.phar ]; then
        info "running composer install --no-dev --optimize-autoloader"
        composer_cmd install --no-dev --optimize-autoloader --no-interaction --quiet
        info "dev packages removed, autoloader optimised"
    else
        warn "composer not found — skipping (run ./setup.sh first)"
    fi
fi

# --------------------------------------------------------------- caches ----
step "Framework caches and logs"
CACHE_PATHS=(
    bootstrap/cache
    storage/framework/cache/data
    storage/framework/views
    storage/framework/sessions
    storage/framework/testing
    storage/logs
    .phpunit.cache
    .phpunit.result.cache
)

cache_kb=0
for path in "${CACHE_PATHS[@]}"; do
    [ -e "$path" ] || continue
    cache_kb=$((cache_kb + $(size_of "$path")))
done

if [ "$DRY_RUN" -eq 1 ]; then
    info "would free about $(human "$cache_kb")"
else
    for path in "${CACHE_PATHS[@]}"; do
        [ -e "$path" ] || continue
        if [ -d "$path" ]; then
            # Delete contents, keep the directory and its .gitignore.
            find "$path" -mindepth 1 -not -name '.gitignore' -delete 2>/dev/null || true
        else
            rm -f "$path"
        fi
    done
    mkdir -p bootstrap/cache storage/framework/{cache/data,sessions,views} storage/logs
    info "cleared $(human "$cache_kb") of caches, compiled views and logs"
fi

# -------------------------------------------------------- composer cache ----
step "Composer download cache"
if have composer || [ -f composer.phar ]; then
    cc_dir="$(composer_cmd config --global cache-dir 2>/dev/null || true)"
    if [ -n "$cc_dir" ] && [ -d "$cc_dir" ]; then
        cc_kb="$(size_of "$cc_dir")"
        if [ "$DRY_RUN" -eq 1 ]; then
            info "would free about $(human "$cc_kb") from $cc_dir"
        else
            composer_cmd clear-cache --quiet 2>/dev/null || true
            info "cleared $(human "$cc_kb") (outside the project directory)"
        fi
    else
        skip "no cache directory"
    fi
else
    skip "composer not installed"
fi

# ---------------------------------------------------------------- purge ----
if [ "$PURGE" -eq 1 ]; then
    step "Purging vendor/"
    v_kb="$(size_of vendor)"
    if [ "$DRY_RUN" -eq 1 ]; then
        info "would free $(human "$v_kb")"
    else
        rm -rf vendor
        warn "vendor/ deleted — the application will not run until you run ./setup.sh"
        info "freed $(human "$v_kb")"
    fi
fi

# --------------------------------------------------------------- report ----
step "Result"
if [ "$DRY_RUN" -eq 1 ]; then
    info "dry run — nothing was changed"
else
    TOTAL_AFTER="$(size_of .)"
    FREED=$((TOTAL_BEFORE - TOTAL_AFTER))
    info "before  $(human "$TOTAL_BEFORE")"
    info "after   $(human "$TOTAL_AFTER")"
    info "freed   $(human "$FREED")"
    printf '\n'
    info "Restore dev tools:  ./setup.sh --dev"
fi
printf '\n'
