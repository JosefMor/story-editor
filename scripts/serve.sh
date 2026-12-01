#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

host="${STORY_EDITOR_HOST:-127.0.0.1}"
port="${STORY_EDITOR_PORT:-8087}"

if [[ ! "$port" =~ ^[0-9]+$ ]] || (( port < 1 || port > 65535 )); then
    echo "STORY_EDITOR_PORT must be an integer between 1 and 65535." >&2
    exit 1
fi

exec php -S "${host}:${port}" router.php
