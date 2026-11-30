#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

if ! command -v node >/dev/null 2>&1; then
    echo "Node.js is required for the frontend build." >&2
    exit 1
fi

if ! command -v npm >/dev/null 2>&1; then
    echo "npm is required for the frontend build." >&2
    exit 1
fi

required_major=20
node_major="$(node -p 'process.versions.node.split(".")[0]')"
if (( node_major < required_major )); then
    echo "Node.js ${required_major}+ is required; found $(node -v)." >&2
    exit 1
fi

npm ci
