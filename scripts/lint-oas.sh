#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# Lints the OpenAPI document a running Open Register instance generates
# against the NLGov REST API Design Rules (.spectral.yml, ruleset 2.2.1
# vendored in tests/oas/).
#
# It reads the document for every register (GET /api/registers/oas), writes it
# to oas-ci.json in the repository root and lints that with Spectral, failing
# on any error. The rules main does not pass yet are warnings in .spectral.yml,
# so this fails on a regression, not on the known gaps the conformance report
# (GET /api/registers/oas/conformance) already counts as `fail`.
#
# Environment:
#   BASE_URL        instance root, default http://localhost:8080
#   ADMIN_USER      user for the request, default admin
#   ADMIN_PASSWORD  its password, default admin
#   OAS_OUT         where to write the document, default oas-ci.json
#
# Used by `npm run validate-oas` and the Newman job in
# .github/workflows/api-test-coverage.yml.
#
# @spec openspec/changes/archive/2026-11-30-api-nl-design-rules-conformance/tasks.md#task-6.1

set -euo pipefail

cd "$(dirname "$0")/.."

BASE_URL="${BASE_URL:-http://localhost:8080}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-admin}"
OAS_OUT="${OAS_OUT:-oas-ci.json}"
URL="${BASE_URL%/}/index.php/apps/openregister/api/registers/oas"

code=$(curl -sS -o "$OAS_OUT" -w '%{http_code}' --max-time 120 \
	-u "$ADMIN_USER:$ADMIN_PASSWORD" -H 'Accept: application/json' "$URL")
if [ "$code" != "200" ]; then
	echo "lint-oas: GET $URL answered HTTP $code, expected 200" >&2
	head -c 500 "$OAS_OUT" >&2 || true
	echo >&2
	exit 1
fi

if ! grep -q '"openapi"' "$OAS_OUT"; then
	echo "lint-oas: $URL did not return an OpenAPI document" >&2
	exit 1
fi

# The repository's own Spectral (devDependency) when installed, else one on PATH.
if [ -x node_modules/.bin/spectral ]; then
	SPECTRAL=node_modules/.bin/spectral
elif command -v spectral >/dev/null 2>&1; then
	SPECTRAL=spectral
else
	echo "lint-oas: Spectral not found; run npm ci or npm install -g @stoplight/spectral-cli" >&2
	exit 1
fi

echo "lint-oas: linting $OAS_OUT ($URL) with .spectral.yml"
"$SPECTRAL" lint "$OAS_OUT" --ruleset .spectral.yml --fail-severity error --display-only-failures
