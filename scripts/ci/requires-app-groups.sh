#!/usr/bin/env bash
# Run every `@group requires-app-*` PHPUnit group with its backing app installed,
# and write one summary row per group: tests run, passed, failed, skipped, or
# NOT RUN when the app could not be installed.
#
# Run from the app directory inside a Nextcloud checkout (occ at ../../occ).
# APP_GROUPS: one line per group, "<group> <app> [<app>...]" ("-" for no app).
# Exits 1 when a group has failures or errors, when phpunit itself fails, or when a requires-app group is
# tagged in tests/ but missing from APP_GROUPS. A group that could not run does not
# fail the job; it is named in the summary.
#
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2

set -uo pipefail

OCC="${OCC:-php ../../occ}"
PHPUNIT="${PHPUNIT:-./vendor/bin/phpunit}"
SUMMARY="${GITHUB_STEP_SUMMARY:-/dev/stdout}"
OUT="${OUT_DIR:-coverage}"
mkdir -p "$OUT"
status=0

listed="$(printf '%s\n' "${APP_GROUPS:-}" | awk 'NF {print $1}' | sort -u)"
tagged="$(grep -rhoE '@group requires-app-[a-z0-9-]+' tests/ | awk '{print $2}' | sort -u)"
unlisted="$(comm -13 <(printf '%s\n' "$listed") <(printf '%s\n' "$tagged") | grep -v '^$' || true)"

{
  echo "### requires-app PHPUnit groups"
  echo
  echo "| Group | App | Result | Tests | Passed | Failed | Skipped |"
  echo "| --- | --- | --- | --- | --- | --- | --- |"
} >> "$SUMMARY"

# Install an app from the app store, or enable it when it ships with the server.
install_app() {
  local app="$1"
  [ "$app" = "-" ] && return 0
  $OCC app:enable "$app" >/dev/null 2>&1 && return 0
  $OCC app:install "$app" >/dev/null 2>&1 && return 0
  $OCC app:enable --force "$app" >/dev/null 2>&1
}

# tests failures errors skipped of a junit file, from its top-level testsuite.
junit_counts() {
  php -r '
    $x = @simplexml_load_file($argv[1]);
    if ($x === false) { echo "0 0 0 0"; exit; }
    $s = $x->testsuite ?? $x;
    $a = $s->attributes();
    printf("%d %d %d %d", (int)$a["tests"], (int)$a["failures"], (int)$a["errors"], (int)$a["skipped"]);
  ' "$1"
}

while read -r group apps; do
  [ -n "${group:-}" ] || continue
  missing=""
  for app in $apps; do
    install_app "$app" || missing="$missing $app"
  done
  if [ -n "$missing" ]; then
    echo "| \`$group\` | $apps | NOT RUN: could not install${missing} | - | - | - | - |" >> "$SUMMARY"
    continue
  fi

  log="$OUT/$group.xml"
  rm -f "$log"
  $PHPUNIT -c phpunit.xml --no-coverage --group "$group" --colors=never --log-junit "$log" > "$OUT/$group.txt" 2>&1
  rc=$?
  read -r tests failures errors skipped <<< "$(junit_counts "$log")"
  bad=$((failures + errors))
  passed=$((tests - bad - skipped))
  result="green"
  if [ "$rc" -ne 0 ] && [ "$bad" -eq 0 ]; then
    # phpunit failed without a failing test in the log: a fatal error, a
    # bootstrap failure or a missing log. That is red, not "no tests".
    result="RED: phpunit exited $rc"
    status=1
    tail -40 "$OUT/$group.txt"
  elif [ "$tests" -eq 0 ]; then
    result="NO TESTS"
  elif [ "$bad" -gt 0 ]; then
    result="RED"
    status=1
    tail -40 "$OUT/$group.txt"
  fi
  echo "| \`$group\` | $apps | $result | $tests | $passed | $bad | $skipped |" >> "$SUMMARY"
done <<< "${APP_GROUPS:-}"

if [ -n "$unlisted" ]; then
  {
    echo
    echo "Tagged in tests/ but not listed in APP_GROUPS, so not run:"
    printf -- '- `%s`\n' $unlisted
  } >> "$SUMMARY"
  status=1
fi

exit "$status"
