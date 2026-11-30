#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

if [[ ! -d node_modules ]]; then
    echo "Dependencies are missing. Run ./scripts/install.sh first." >&2
    exit 1
fi

npm run build
test -s public/editor.bundle.css
install -d stories-repo public/uploads
