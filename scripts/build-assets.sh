#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

public_dir="$(php -r '$config = require "config/app.php"; echo $config["public_dir"];')"
install -d "$public_dir"
cp node_modules/bootstrap/dist/css/bootstrap.min.css "$public_dir/bootstrap.min.css"

if [[ "${1:-}" == "--watch" ]]; then
    exec ./node_modules/.bin/esbuild \
        assets/editor.js \
        --bundle \
        --format=esm \
        --outfile="$public_dir/editor.bundle.js" \
        --watch
fi

exec ./node_modules/.bin/esbuild \
    assets/editor.js \
    --bundle \
    --format=esm \
    --outfile="$public_dir/editor.bundle.js"
