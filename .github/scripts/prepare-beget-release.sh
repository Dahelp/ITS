#!/bin/sh
# Sent over SSH from the checked-out release. Do not follow links or reuse a run.
set -eu
umask 077
cd -P "$HOME"
base=$(pwd -P)
root="$base/.its-system"
release=$1
[ "$(dirname -- "$release")" = "$root/releases" ] || exit 2
case "${release##*/}" in *[!a-z0-9-]*) exit 2 ;; esac
printf '%s\n' "${release##*/}" | grep -Eq '^[a-z][a-z0-9-]*-[0-9]+-[0-9]+$' || exit 2
for path in "$root" "$root/releases"; do
    if [ ! -e "$path" ]; then
        mkdir -m 700 -- "$path" || [ -d "$path" ]
    fi
    [ ! -L "$path" ] && [ -d "$path" ] && [ "$(stat -c '%u:%a' "$path")" = "$(id -u):700" ] || exit 3
done
mkdir -m 700 -- "$release"
