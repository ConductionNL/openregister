# Error answers never echo a token-bearing path

## Why
A live webhook test (22 Dec 2026) sent a delivery with a bad signature to a flow
webhook. The 401 came back as problem details whose `instance` held the full
hook path, including the 32-hex trigger token. Whoever reads that answer, or a
log of it, can then call the hook. The same holds for every address that is
itself the credential: run signals, public case tokens, calendar feeds, share
links and import progress tokens.

## What changes
- `Middleware\Support\SecretBearingPaths` lists those addresses (with and
  without the `/api/v1/` prefix).
- `ProblemDetailsMiddleware` leaves `instance` out for them. Every other error
  answer keeps its `instance`.
- The hook controller's own bodies (`{"error": ...}`) never held the token and
  are unchanged.

## Impact
- Spec: openapi-generation gains "Error responses never echo a secret-bearing path".
- No API shape change apart from the missing `instance` on those paths
  (RFC 9457 makes `instance` optional).
