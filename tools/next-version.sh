#!/usr/bin/env bash
# Reads version tags from standard input and prints the next one: next-version.sh patch|minor|major
set -euo pipefail

part="${1:-patch}"
case "$part" in patch | minor | major) ;; *) echo "Choose patch, minor or major." >&2; exit 1 ;; esac

last="$(grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V | tail -n 1 || true)"
if [ -z "$last" ]; then
    [ "$part" = major ] && echo v1.0.0 || echo v0.1.0
    exit 0
fi

IFS=. read -r major minor patch <<< "${last#v}"
case "$part" in
    patch) echo "v$major.$minor.$((patch + 1))" ;;
    minor) echo "v$major.$((minor + 1)).0" ;;
    major) echo "v$((major + 1)).0.0" ;;
esac
