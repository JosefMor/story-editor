#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/.."

usage() {
    cat <<'EOF'
Usage: sync-installations.sh [--dry-run] [--ref REF] TARGET1 TARGET2

Synchronize exactly two existing installations to one resolved commit.

Targets are repository paths or SSH targets in [user@]host:absolute/path form.
Without --ref, STORY_EDITOR_DEPLOY_REF is used, then HEAD. The two targets must
be different. SSH is used only for remote target specs.
EOF
}

dry_run=false
ref="${STORY_EDITOR_DEPLOY_REF:-HEAD}"
targets=()

while (( $# > 0 )); do
    case "$1" in
        --dry-run)
            dry_run=true
            shift
            ;;
        --ref)
            [[ $# -ge 2 ]] || { usage >&2; exit 2; }
            ref="$2"
            shift 2
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        --)
            shift
            targets+=("$@")
            break
            ;;
        -*)
            echo "Unknown option: $1" >&2
            usage >&2
            exit 2
            ;;
        *)
            targets+=("$1")
            shift
            ;;
    esac
done

[[ ${#targets[@]} -eq 2 ]] || {
    echo "Exactly two installation targets are required; received ${#targets[@]}." >&2
    usage >&2
    exit 2
}
[[ "${targets[0]}" != "${targets[1]}" ]] || {
    echo "The two installation targets must be different." >&2
    exit 2
}

commit="$(git rev-parse --verify --end-of-options "${ref}^{commit}")" || {
    echo "Cannot resolve deployment ref: $ref" >&2
    exit 1
}
worker="$(pwd)/scripts/sync-installation-target.sh"
[[ -x "$worker" ]] || {
    echo "Target worker is not executable: $worker" >&2
    exit 1
}

printf 'Resolved %s to %s\n' "$ref" "$commit"

for target in "${targets[@]}"; do
    if [[ "$target" == *:* ]]; then
        host="${target%%:*}"
        remote_root="${target#*:}"
        [[ "$host" =~ ^([A-Za-z0-9._-]+@)?[A-Za-z0-9._-]+$ && "$remote_root" == /* ]] || {
            echo "SSH target must use [user@]host:absolute/path: $target" >&2
            exit 2
        }
        if $dry_run; then
            echo "Checking SSH target $host:$remote_root"
            ssh "$host" "bash -s -- --dry-run --root $(printf '%q' "$remote_root") --commit $(printf '%q' "$commit")" < "$worker"
        else
            echo "Synchronizing SSH target $host:$remote_root"
            ssh "$host" "bash -s -- --root $(printf '%q' "$remote_root") --commit $(printf '%q' "$commit")" < "$worker"
        fi
    else
        [[ -e "$target" ]] || {
            echo "Local installation target does not exist: $target" >&2
            exit 1
        }
        local_root="$(cd "$target" && pwd -P)"
        args=(--root "$local_root" --commit "$commit")
        $dry_run && args=(--dry-run "${args[@]}")
        "$worker" "${args[@]}"
    fi
done
