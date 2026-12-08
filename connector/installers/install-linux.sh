#!/usr/bin/env sh
set -eu

REPO_ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
AUTOSTART_FLAG=""
HUB_FLAG=""
NEXT_IS_HUB=0
for arg in "$@"; do
    if [ "$NEXT_IS_HUB" -eq 1 ]; then
        HUB_FLAG="$arg"
        NEXT_IS_HUB=0
        continue
    fi
    case "$arg" in
        --autostart) AUTOSTART_FLAG="--autostart" ;;
        --hub-origin) NEXT_IS_HUB=1 ;;
    esac
done

if [ -n "$HUB_FLAG" ]; then
    PYTHONPATH="$REPO_ROOT" python3 -m connector.installer install --repo-root "$REPO_ROOT" $AUTOSTART_FLAG --hub-origin "$HUB_FLAG"
else
    PYTHONPATH="$REPO_ROOT" python3 -m connector.installer install --repo-root "$REPO_ROOT" $AUTOSTART_FLAG
fi

echo "Personal AI OS Companion installed."
echo "Custom URI handler registered: personal-ai-os://"
echo "Start in background anytime: ~/.local/bin/personal-ai-companion start"
