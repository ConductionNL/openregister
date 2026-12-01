## Why

TenantQuotaMiddleware adds every JSON answer's size to the active
organisation's hourly bandwidth counter. To get that size it `json_encode`d the
response data in `afterController()`, and then Nextcloud encoded the same data
again to send it. So every OpenRegister JSON answer was encoded twice: 16 ms of
a 215 ms `GET /api/registers?_extend[]=schemas&_extend[]=@self.stats` (2.6 MB)
on an install with fleet data, and the same share on every large list or
dashboard answer.

## What Changes

- `afterController()` only remembers which organisation a JSON answer counts
  against; it no longer encodes anything.
- `beforeOutput()`, which Nextcloud calls with the rendered body, adds
  `strlen()` of that body to the counter: the bytes actually sent, measured
  without a second encode.
- A non-JSON answer reads no organisation and counts nothing, as before.

## Impact

- Affected specs: `tenant-quotas` (one added requirement).
- Affected code: `lib/Middleware/TenantQuotaMiddleware.php`.
- The counted size is now the rendered body (Nextcloud's JSON flags, e.g.
  `JSON_HEX_TAG`), a few bytes more than a plain `json_encode` for bodies with
  `<`, `>`, `&` or quotes.
