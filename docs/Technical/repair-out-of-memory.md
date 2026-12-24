# When `occ maintenance:repair` runs out of memory

`occ maintenance:repair` runs every app's repair steps. It also runs on every
`occ upgrade` and `occ app:enable`. This page covers the case where one of
OpenRegister's steps stops it with a PHP out-of-memory error.

## Your instance stays in maintenance mode

Nextcloud turns maintenance mode on when the repair starts. It restores the
previous setting only when the repair finishes. A fatal error, such as running
out of memory, ends PHP before that line runs. So after the crash the instance
is still in maintenance mode, and every user sees the maintenance page.

No app can catch this for core: the switch lives in Nextcloud's own
`maintenance:repair` command. Turn it off yourself:

```bash
occ maintenance:mode --off
```

Check that it is off with `occ status`. The `maintenance` line must read `false`.

## Why a repair step ran out of memory

Flow runs used to store every item of every step in their `log` column. A large
import could leave runs of tens of megabytes each. Measured on one instance on
22 December 2026: 35,410 runs, ten of them over 10 MB and the largest 72 MB.

The `SeedFlowRunTriggerSubject` step read 500 runs at a time, log included, and
decoded each log. One page could take several gigabytes.

Two changes fix this:

- The step now reads only the columns it needs and writes only `subjects`. It
  never loads a run's log.
- New runs keep a bounded sample of each step's items plus exact counts, not
  every item. Old runs stay readable.

## Find the large runs

To see whether your instance has large run logs, ask the database. This example
is for PostgreSQL with the default `oc_` table prefix:

```sql
SELECT id, status, pg_column_size(log) AS log_bytes
FROM oc_openregister_flow_runs
ORDER BY pg_column_size(log) DESC
LIMIT 20;
```

On MySQL or MariaDB use `LENGTH(log)` instead of `pg_column_size(log)`.

## Run the repair again

1. Turn maintenance mode off, as above.
2. Update OpenRegister to a release with the fixed repair step.
3. Run the repair again. If you cannot update yet, give that one run more memory:

   ```bash
   php -d memory_limit=8G occ maintenance:repair
   ```

4. Check that maintenance mode is off again when it finishes.

The repair steps after the one that crashed never ran. Running the repair again
runs them too. Nextcloud expects every repair step to be safe to run again.
