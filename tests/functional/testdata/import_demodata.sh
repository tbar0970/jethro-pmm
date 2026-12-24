#!/bin/bash
# Usage: import_demodata.sh SCHEMA_BASELINE
# Refresh demodata-SCHEMA_BASELINE.sql.gz from the published demo dump.
# The argument is the last fully applied schema upgrade in the dump, as X.Y.

set -euo pipefail

baseline=${1-}
if [[ $# != 1 || ! $baseline =~ ^[0-9]+\.[0-9]+$ ]]; then
	echo >&2 "Usage: ${0##*/} SCHEMA_BASELINE (X.Y)"
	exit 2
fi

basedir="$(dirname "$(readlink -f "$0")")"
fixture="$basedir/demodata-$baseline.sql.gz"

echo "Downloading demodata.."
curl -fL 'https://easyjethro.com.au/demo/jethro_demodata.gz' -o "$fixture"
echo "$fixture has been updated"
echo "From the checkout root, run './devbox run demodata' to load the newest compatible fixture."
