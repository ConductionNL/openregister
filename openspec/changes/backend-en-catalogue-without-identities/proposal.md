# The shipped English backend catalogue holds only what English renders differently

## Why
`l10n/en.json` is the backend catalogue Nextcloud reads and `json_decode`s on every
English OpenRegister request and every Dashboard render (`OC\L10N\L10N::load`, no
cache). It is about 413 KB with about 4,600 keys, and all but one of them map a
sentence to itself (`in_progress` -> `in progress` is the exception). `IL10N::t()`
and `IL10N::n()` already return the source text for a key they do not hold, so those
identity entries cost a decode on each request and change no rendered text. Measured
on PHP 8.4 CLI (median of 7 x 200 decodes): 2.15 ms for the full file, 0.002 ms for
the non-identity entries; through Nextcloud 35's own `OC\L10N\L10N` every `t()`/`n()`
render of every key (with and without parameters, plural counts 0/1/2/5/21) is
byte-identical.

The full key list cannot simply be dropped: spec i18n-backend-messages requires each
fixed refusal sentence and each `ErrorMessageTranslationMiddleware::TEMPLATES` entry to
be a key in the English catalogue, and the middleware tests check that. Coordinator
decision 20 Dec 2026 (perf-openregister QUESTION 11:37Z): keep the full English key
list as a hand-kept source, generate the shipped file from it, gate that they agree.

## What changes
- `l10n/source/en.json` (new) is the full English key list, kept by hand, the layout
  portaliq already uses. Nextcloud's language scan only reads `l10n/*.json`, so the
  subdirectory is invisible to it.
- `l10n/en.json` is generated from it by `npm run l10n:backend-en`
  (`scripts/l10n/backend-en.js`): the non-identity entries plus `pluralForm` and
  `plurals`, the same identity rule `browser-en.js` uses for `en.mjs`.
- `npm run test:l10n:backend-en` fails when the shipped file is missing or stale; it is
  a frontend-checks leg in `code-quality.yml`.
- The catalogue tests (`ErrorMessageTranslationMiddlewareTest`,
  `ScheduledReportMailLanguageTest`) read the English source instead of the shipped file.
- Separate commit: the 10 duplicate keys in the English catalogue are dropped
  (json_decode already served the last one; every pair had the same value).

## Impact
Only the English backend file changes shape. Other locales, the frontend `l10n/*.js`
set and every rendered string are unchanged. Adding a backend English key now means
editing `l10n/source/en.json` and running `npm run l10n:backend-en`.
