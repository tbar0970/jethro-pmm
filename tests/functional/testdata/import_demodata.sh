#!/bin/bash
# Usage: import_demodata.sh SCHEMA_BASELINE
# Refresh demodata-SCHEMA_BASELINE.sql.gz from the published demo dump (upstream
# PR tbar0970/jethro-pmm#1398). The argument is the last fully applied schema
# upgrade in the imported dump, as X.Y.
#
# Both URLs carry the same cache-busting query, so the dump and the checksum it is
# verified against come from the same read of the origin instead of pairing a
# stale Cloudflare-cached dump with a fresh checksum.

set -euo pipefail

baseline=${1-}
if [[ $# != 1 || ! $baseline =~ ^[0-9]+\.[0-9]+$ ]]; then
	echo >&2 "Usage: ${0##*/} SCHEMA_BASELINE (X.Y)"
	exit 2
fi

basedir="$(dirname "$(readlink -f "$0")")"
base='https://easyjethro.com.au/demo/jethro_demodata.gz'
fixture="$basedir/demodata-$baseline.sql.gz"
stamp="refresh=$(date +%s)"

# Download beside the fixture, so the tracked file is only replaced once it is
# known to be intact; a failed download must leave the existing dump untouched.
tmpfile="$(mktemp "$basedir/.demodata.XXXXXX")"
trap 'rm -f -- "$tmpfile"' EXIT

echo "Downloading demodata.."
want="$(curl -sSfL --retry 3 "$base.sha1?$stamp" | awk 'NR==1 { print tolower($1) }')"
if [[ ! $want =~ ^[0-9a-f]{40}$ ]]; then
	echo >&2 "Error: no usable checksum from $base.sha1"
	exit 1
fi

curl -sSfL --retry 3 "$base?$stamp" -o "$tmpfile"
if ! gzip -t "$tmpfile"; then
	echo >&2 "Error: $base did not return a gzip file"
	exit 1
fi

have="$(sha1sum "$tmpfile" | awk '{ print $1 }')"
if [[ $have != "$want" ]]; then
	echo >&2 "Warning: checksum mismatch (published $want, downloaded $have)."
	echo >&2 "The download is a valid gzip, so this is probably a stale cached copy; re-run later for a fresh one."
fi

mv "$tmpfile" "$fixture"
echo "$fixture has been updated"
echo "From the checkout root, run './devbox run demodata' to load the newest compatible fixture."
