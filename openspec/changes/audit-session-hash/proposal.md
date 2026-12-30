# Audit entries store a keyed hash of the session id

## Why

An audit trail row stores the raw PHP session id in `session`. A reader of the trail, or anyone holding a copy of the table, could take over a live session with it (ConductionNL/openregister#5148, story #17662). Access to the trail is already limited to auditors and administrators. This change stops the leak itself.

## What changes

- A new row stores `h1:` and the HMAC-SHA256 of the session id, keyed by the instance secret (`AuditSessionDigest`). Rows of one session still share one value, so they can be grouped, but the value cannot be turned back into the id.
- A row without a session stores `''`, as before.
- Rows written before the change keep their raw id (decided on #17662, option a). The hash chain seals what was stored, and rewriting old rows would rewrite the history the chain protects. Only auditors and administrators can read those rows, and `ReadableAuditTrailLister` already withholds `session` from everyone else.

## No canonical version step

The story expected a new canonical version after `AuditCanonicalV1`. None is needed. The canonical JSON the chain is computed over keeps the same fields, `session` included. Only the value written into `session` changes, and the chain seals whatever value is stored. A trail that has old rows with raw ids and new rows with hashes therefore verifies under the current canonical form, unbroken. `AuditCanonicalV1` stays frozen and untouched.

## Impact

- `lib/Service/AuditSessionDigest.php` (new), `lib/Db/AuditTrailMapper.php` (both places that stamped `session_id()`).
- No migration. The `session` column (255 characters) holds the 67-character value.
