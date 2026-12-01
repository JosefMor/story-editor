#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

if [[ ! -d node_modules ]]; then
    echo "Dependencies are missing. Run ./scripts/install.sh first." >&2
    exit 1
fi

npm run build
public_dir="$(php -r '$config = require "config/app.php"; echo $config["public_dir"];')"
stories_dir="$(php -r '$config = require "config/app.php"; echo $config["stories_dir"];')"
uploads_dir="$(php -r '$config = require "config/app.php"; echo $config["uploads_dir"];')"
test -s "$public_dir/editor.bundle.css"
install -d "$stories_dir" "$uploads_dir"
