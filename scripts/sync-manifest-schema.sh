#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# Vendor nextcloud-vue's app-manifest-v2.schema.json into lib/Settings/schemas/.
#
# FormBodyValidator validates a form's config against this copy, so a form body
# and a manifest form page are judged by one schema. Refresh it whenever
# @conduction/nextcloud-vue changes the schema.
#
#   scripts/sync-manifest-schema.sh [<nextcloud-vue checkout>]   copy it
#   scripts/sync-manifest-schema.sh --check [<checkout>]          exit 1 when the copy differs
#
# The source is, in order: the checkout given, $NEXTCLOUD_VUE_DIR, ../nextcloud-vue,
# node_modules/@conduction/nextcloud-vue, else the file on the development branch on GitHub.
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
target="$root/lib/Settings/schemas/app-manifest-v2.schema.json"
relative=src/schemas/app-manifest-v2.schema.json
url="https://raw.githubusercontent.com/ConductionNL/nextcloud-vue/development/$relative"

check=0
if [ "${1:-}" = "--check" ]; then
	check=1
	shift
fi

source=""
for dir in "${1:-}" "${NEXTCLOUD_VUE_DIR:-}" "$root/../nextcloud-vue" "$root/node_modules/@conduction/nextcloud-vue"; do
	if [ -n "$dir" ] && [ -f "$dir/$relative" ]; then
		source="$dir/$relative"
		break
	fi
done

tmp=$(mktemp)
trap 'rm -f "$tmp"' EXIT
if [ -n "$source" ]; then
	cp "$source" "$tmp"
else
	source="$url"
	curl -fsSL "$url" -o "$tmp"
fi

# Refuse anything that is not the v2 manifest schema.
php -r '$s = json_decode(file_get_contents($argv[1]), true); exit(is_array($s) && str_contains((string)($s[chr(36) . "id"] ?? ""), "app-manifest-v2") ? 0 : 1);' "$tmp" \
	|| { echo "sync-manifest-schema: $source is not app-manifest-v2.schema.json" >&2; exit 2; }

if [ "$check" = 1 ]; then
	if cmp -s "$tmp" "$target"; then
		echo "sync-manifest-schema: $target matches $source"
		exit 0
	fi
	echo "sync-manifest-schema: $target differs from $source; run scripts/sync-manifest-schema.sh" >&2
	exit 1
fi

mkdir -p "$(dirname "$target")"
cp "$tmp" "$target"
echo "sync-manifest-schema: copied $source to $target"
