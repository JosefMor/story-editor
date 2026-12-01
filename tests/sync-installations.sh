#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

fixture_root="$PWD/tests/.tmp/sync-installations"
rm -rf -- "$fixture_root"
trap 'rm -rf -- "$fixture_root"' EXIT

mkdir -p "$fixture_root/one/scripts" "$fixture_root/two/scripts"
for target in one two; do
    cp package.json "$fixture_root/$target/package.json"
    cp scripts/install.sh scripts/build.sh "$fixture_root/$target/scripts/"
    cp -a config "$fixture_root/$target/config"
    git -C "$fixture_root/$target" init -q
    git -C "$fixture_root/$target" -c user.name=Test -c user.email=test@example.invalid \
        add package.json scripts config
    git -C "$fixture_root/$target" -c user.name=Test -c user.email=test@example.invalid \
        commit -qm fixture
done

output="$(./scripts/sync-installations.sh --dry-run \
    "$fixture_root/one" "$fixture_root/two")"
grep -q "DRY RUN: $fixture_root/one" <<<"$output"
grep -q "DRY RUN: $fixture_root/two" <<<"$output"

if ./scripts/sync-installations.sh --dry-run "$fixture_root/one" \
    >/dev/null 2>&1; then
    echo "A one-target invocation unexpectedly succeeded." >&2
    exit 1
fi

if ./scripts/sync-installations.sh --dry-run "$fixture_root/one" "$fixture_root/one" \
    >/dev/null 2>&1; then
    echo "Duplicate targets unexpectedly succeeded." >&2
    exit 1
fi

echo "Two-target deployment dry-run checks passed."
