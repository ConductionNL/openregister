#!/bin/bash
#
# Times the information_schema read a hierarchy check makes on Postgres.
#
# Before story #19943 a hierarchy check read the columns of every magic table
# (`LIKE '%openregister_table_%'`); now one read per request returns only the
# rows of the parent columns it asks about.
# This script seeds a throwaway schema with many magic-style tables and times
# the reads, so the difference can be measured again on any Postgres.
#
# Usage: tests/performance/hierarchy-catalogue-read.sh [tables] [psql args...]
#   tables     Number of magic tables to create (default 1800).
#   psql args  Passed to psql, for example `-h /tmp -p 5432 -U postgres postgres`.
#
# The seeded schema `orbench_catalogue` must not exist yet; it is dropped at the end.
#
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V.

set -euo pipefail

TABLES=${1:-1800}
shift || true
PSQL=(psql -q -v ON_ERROR_STOP=1 "$@")
SCHEMA=orbench_catalogue

COLUMNS=""
for c in $(seq 1 30); do
	COLUMNS="$COLUMNS, c$c text"
done

{
	echo "SET client_min_messages = warning; CREATE SCHEMA $SCHEMA; SET search_path = $SCHEMA;"
	for t in $(seq 1 "$TABLES"); do
		echo "CREATE TABLE oc_openregister_table_1_$t (id bigserial primary key, _uuid text, _owner text, _parent text$COLUMNS);"
	done
} | "${PSQL[@]}" >/dev/null

time_query() {
	local pattern=$1
	local extra=${2:-}
	{
		echo "SET search_path = $SCHEMA;"
		echo '\timing on'
		echo '\o /dev/null'
		for _ in 1 2 3; do
			echo "SELECT table_name, column_name FROM information_schema.columns WHERE table_name LIKE '$pattern' $extra AND table_schema = current_schema();"
		done
	} | "${PSQL[@]}" 2>&1 | grep -o 'Time: [0-9.]* ms' | tr '\n' ' '
	echo
}

echo "tables: $TABLES"
echo "every magic table (before): $(time_query '%openregister_table_%')"
echo "one table:                  $(time_query "%openregister_table_1_$((TABLES / 2))")"
echo "parent columns only (now):  $(time_query '%openregister_table_%' "AND LOWER(column_name) IN ('_parent')")"

# One transaction per 500 tables, so the drop stays under max_locks_per_transaction.
for start in $(seq 1 500 "$TABLES"); do
	end=$((start + 499))
	[ "$end" -gt "$TABLES" ] && end=$TABLES
	echo "DROP TABLE $(seq -s, -f "$SCHEMA.oc_openregister_table_1_%g" "$start" "$end");" | "${PSQL[@]}" >/dev/null
done
echo "DROP SCHEMA $SCHEMA;" | "${PSQL[@]}" >/dev/null
