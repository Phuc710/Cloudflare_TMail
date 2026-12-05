#!/bin/bash

# ==============================================================================
#  KAIMAIL AUTO-DEPLOY SCRIPT (WEBHOOK & CRON SSOT)
# ==============================================================================
# Usage:
#   Manual / Cron: /bin/bash /home/kaishopi/domains/tmail.kaishop.id.vn/public_html/git_deploy.sh
#   Webhook:       /bin/bash .../git_deploy.sh --branch main
# ==============================================================================

set -u

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
if [ -f "${SCRIPT_DIR}/scripts/build.php" ]; then
    PROJECT_DIR="${SCRIPT_DIR}"
else
    PROJECT_DIR="/home/kaishopi/domains/tmail.kaishop.id.vn/public_html"
fi

BRANCH="${DEPLOY_BRANCH:-main}"
while [ "$#" -gt 0 ]; do
    case "$1" in
        --branch)
            shift
            if [ -n "${1:-}" ]; then
                BRANCH="$1"
            fi
            ;;
    esac
    shift || true
done

LOG_FILE="${PROJECT_DIR}/storage/logs/deploy.log"
LOCK_FILE="${PROJECT_DIR}/storage/cache/deploy.lock"
mkdir -p "$(dirname "$LOG_FILE")" "$(dirname "$LOCK_FILE")"

# Ensure HOME & SSH Deploy Key work even when invoked by PHP-FPM/Webserver
if [ -z "${HOME:-}" ] || [ ! -d "${HOME:-}" ]; then
    HOME="$(cd "${PROJECT_DIR}/../../.." 2>/dev/null && pwd || echo "/home/$(whoami)")"
    export HOME
fi

if [ -z "${GIT_SSH_COMMAND:-}" ]; then
    for key_candidate in "${HOME}/.ssh/kaimail_deploy" "${HOME}/.ssh/id_ed25519" "${HOME}/.ssh/id_rsa"; do
        if [ -f "$key_candidate" ]; then
            export GIT_SSH_COMMAND="ssh -i ${key_candidate} -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
            break
        fi
    done
fi

run_deploy() {
    echo "------------------------------------------------------------"
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Starting Git Pull & Deploy (branch=${BRANCH})..."

    cd "$PROJECT_DIR" || { echo "ERROR: Could not change directory to $PROJECT_DIR"; return 1; }

    # Discard any local build artifact modifications so git pull never gets blocked
    git checkout -- static/ 2>/dev/null || true

    git fetch origin "$BRANCH" --prune 2>&1 || return 1
    git pull origin "$BRANCH" --ff-only 2>&1 || return 1

    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Success: Code updated from branch $BRANCH."

    if [ -f "$PROJECT_DIR/scripts/migrate.php" ]; then
        echo "[$(date '+%Y-%m-%d %H:%M:%S')] Running database migrations..."
        php "$PROJECT_DIR/scripts/migrate.php" 2>&1
    fi

    if [ ! -f "$PROJECT_DIR/static/manifest.json" ] && [ -f "$PROJECT_DIR/scripts/build.php" ]; then
        echo "[$(date '+%Y-%m-%d %H:%M:%S')] Assets manifest missing. Compiling via Pure PHP fallback..."
        php "$PROJECT_DIR/scripts/build.php" 2>&1
    fi

    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Deployment completed successfully."
    return 0
}

exec_with_lock() {
    if command -v flock >/dev/null 2>&1; then
        (
            flock -n 9 || { echo "[$(date '+%Y-%m-%d %H:%M:%S')] Deploy already in progress, skipping."; exit 0; }
            run_deploy
        ) 9>"$LOCK_FILE"
    else
        run_deploy
    fi
}

if [ -t 1 ]; then
    exec_with_lock 2>&1 | tee -a "$LOG_FILE"
    exit "${PIPESTATUS[0]}"
else
    exec_with_lock >> "$LOG_FILE" 2>&1
    exit $?
fi
