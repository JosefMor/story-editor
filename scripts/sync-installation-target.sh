#!/usr/bin/env bash

set -euo pipefail

usage() {
    cat <<'EOF'
Usage: sync-installation-target.sh [--dry-run] --root PATH --commit COMMIT

Synchronize one existing story-editor checkout without touching Apache/PHP
configuration or replacing runtime story/upload data.
EOF
}

dry_run=false
root=''
commit=''

while (( $# > 0 )); do
    case "$1" in
        --dry-run)
            dry_run=true
            shift
            ;;
        --root)
            [[ $# -ge 2 ]] || { usage >&2; exit 2; }
            root="$2"
            shift 2
            ;;
        --commit)
            [[ $# -ge 2 ]] || { usage >&2; exit 2; }
            commit="$2"
            shift 2
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "Unknown argument: $1" >&2
            usage >&2
            exit 2
            ;;
    esac
done

[[ -n "$root" && -n "$commit" ]] || { usage >&2; exit 2; }
[[ "$commit" =~ ^[0-9a-f]{40,64}$ ]] || {
    echo "COMMIT must be a full Git object ID." >&2
    exit 2
}
[[ -d "$root" ]] || {
    echo "Installation path does not exist: $root" >&2
    exit 1
}

root="$(cd "$root" && pwd -P)"
git_dir="$(git -C "$root" rev-parse --show-toplevel 2>/dev/null || true)"
[[ "$git_dir" == "$root" ]] || {
    echo "Installation is not the root of a Git worktree: $root" >&2
    exit 1
}
for required in package.json scripts/install.sh scripts/build.sh; do
    [[ -e "$root/$required" ]] || {
        echo "Installation does not look like story-editor; missing $required: $root" >&2
        exit 1
    }
done

if $dry_run; then
    printf 'DRY RUN: %s\n' "$root"
    printf '  fetch origin, then check out detached %s\n' "$commit"
    printf '  preserve configured story/upload directories\n'
    printf '  run scripts/install.sh and scripts/build.sh\n'
    exit 0
fi

backup=''
restore_runtime=false

read_runtime_paths() {
    if [[ -f config/app.php ]]; then
        php -r '
            $config = require "config/app.php";
            echo $config["stories_dir"], "\n", $config["uploads_dir"], "\n";
        '
    else
        printf '%s\n%s\n' "$root/stories-repo" "$root/public/uploads"
    fi
}

runtime_paths=()
while IFS= read -r runtime_path; do
    [[ -n "$runtime_path" ]] || continue
    runtime_path="${runtime_path%/}"
    [[ -n "$runtime_path" && "$runtime_path" != "/" && "$runtime_path" != "$root" ]] || {
        echo "Refusing unsafe runtime directory: $runtime_path" >&2
        exit 1
    }
    runtime_paths+=("$runtime_path")
done < <(cd "$root" && read_runtime_paths)

allowed_paths=()
managed_runtime_paths=()
for runtime_path in "${runtime_paths[@]}"; do
    if [[ -e "$runtime_path" || -L "$runtime_path" ]]; then
        runtime_path="$(php -r '$path = realpath($argv[1]); echo $path === false ? $argv[1] : $path;' "$runtime_path")"
    fi
    case "$runtime_path" in
        "$root"/*)
            allowed_paths+=("${runtime_path#"$root"/}")
            managed_runtime_paths+=("$runtime_path")
            ;;
    esac
done

while IFS= read -r status_line; do
    [[ -n "$status_line" ]] || continue
    changed_path="${status_line:3}"
    changed_path="${changed_path#\"}"
    changed_path="${changed_path%\"}"
    allowed=false
    for allowed_path in "${allowed_paths[@]}"; do
        if [[ "$changed_path" == "$allowed_path" || "$changed_path" == "$allowed_path/"* ]]; then
            allowed=true
            break
        fi
    done
    if ! $allowed; then
        echo "Refusing to overwrite local changes in $root: $changed_path" >&2
        exit 1
    fi
done < <(git -C "$root" status --porcelain=v1 --untracked-files=all)

restore_runtime_data() {
    $restore_runtime || return 0
    local index=0
    for runtime_path in "${managed_runtime_paths[@]}"; do
        if [[ -e "$backup/$index" || -L "$backup/$index" ]]; then
            rm -rf -- "$runtime_path"
            mkdir -p "$(dirname "$runtime_path")"
            cp -a "$backup/$index" "$runtime_path"
        fi
        index=$((index + 1))
    done
}

cleanup() {
    local result=$?
    restore_runtime_data || result=1
    [[ -z "$backup" ]] || rm -rf -- "$backup"
    exit "$result"
}

backup="$(mktemp -d "${TMPDIR:-/tmp}/story-editor-runtime.XXXXXX")"
trap cleanup EXIT INT TERM

index=0
for runtime_path in "${managed_runtime_paths[@]}"; do
    if [[ -e "$runtime_path" || -L "$runtime_path" ]]; then
        cp -a "$runtime_path" "$backup/$index"
    fi
    index=$((index + 1))
done
restore_runtime=true

git -C "$root" fetch origin --prune --tags
git -C "$root" cat-file -e "$commit^{commit}"
git -C "$root" checkout --detach "$commit"

(
    cd "$root"
    ./scripts/install.sh
    ./scripts/build.sh
)

restore_runtime_data
restore_runtime=false
echo "Synchronized $root to $commit"
