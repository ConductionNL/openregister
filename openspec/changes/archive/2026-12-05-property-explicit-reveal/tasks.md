# Tasks: property-explicit-reveal

- [x] 1.1 Tests (red on the first version): ExplicitRevealTest (11), ExplicitRevealRoutesTest (4).
- [x] 1.2 Masker at the render boundary for every reader; GraphQL, access links, MCP, export, history.
- [x] 1.3 `_reveal` only on show, per object; filter/sort refused; no free text; no facets.
- [x] 1.4 Restore on single and bulk saves.
- [x] 1.4b Re-review: related-row refusal, rendered revert, authorization form only, uuid grants, admin trails (ExplicitRevealReReviewTest, 5, red on 1415a03c3).
- [x] 1.5 dossiq: brpPerson.citizenServiceNumber `audit: true, reveal: "explicit"`; server code that needs the BSN uses `trustedDuring()`.
  > 5 Dec (or-08, read on dossiq development): `lib/Settings/register.d/25-brp-kvk.json` declares `citizenServiceNumber.authorization = {read: [{group: dossiq-sensitive}], audit: true, reveal: "explicit"}` (dossiq `bsn-reveal-logged` and `bsn-exact-lookup`, archived 2026-11-28); `lib/Service/Support/TrustedRevealRead.php` wraps the server reads that need the BSN in `ExplicitReveal::trustedDuring()` (`tests/Unit/Service/Support/TrustedRevealReadTest.php`).
- [x] 1.6 Live: one property.revealed row per Tonen, none per page view; a list or export shows the mask.
  > 5 Dec (or-08, live NC 34 + PostgreSQL 16, through the API the Tonen button calls): a schema with `bsn` `authorization: {read: [authenticated], audit: true, reveal: "explicit"}`; two `GET .../{id}?_reveal=bsn` wrote two `property.revealed` rows, four plain reads wrote none (only `read` rows); the list (also with `_reveal`), the show, the CSV and the Excel export carry `*****6782`, never the value. The declaration lives in the property's `authorization` block; `audit`/`reveal` at the property's top level are refused by the property vocabulary.
