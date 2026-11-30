# Lane TQ: thematiq fixes for the KvK demo (thematiq, base development)
Ruben (30 Nov 17:00 UTC) on the local KvK demo (thematiq development incl. #2384/#2396/#2398):
1. URGENT, generic: thematiq + Mail cannot run together. Enabling Mail fatals:
   `Cannot redeclare function Amp\delay() (previously declared in custom_apps/thematiq/vendor/amphp/amp/src/functions.php:64)
   in custom_apps/mail/vendor/amphp/amp/lib/functions.php`. thematiq ships unscoped third-party code (amphp/amp v3 and maybe
   more) in its vendor/. Scope or remove it the fleet's way (look how other Conduction apps prefix vendored deps, e.g.
   php-scoper / Mozart / a `lib/Vendor` namespace, or drop the dependency if only a dev tool needs it: check `composer why
   amphp/amp`, it may be a require-dev leaking into the release). Prove it: a test or CI step that fails when an unscoped
   global function or class from vendor/ could clash (at least: amphp), and a note how to check with Mail enabled.
2. Workplace top bar shows only text ("KVK" org line + app name); the header logo element (#header .logo) is 0x0. Ruben wants
   the organisation's full logo (wordmark, not the square emblem) top left in the bar, and the org line to read the
   organisation's real name. Add a generic layout option (e.g. `workplace_bar_logo`: none | wordmark | emblem) that shows
   Nextcloud theming's `logoheader` in the bar at a sensible height, with the org name beside it optional; the kvk set's
   layout block turns it on (wordmark). Match board kvk/Header (design-system main, screens-src/kvk/Header.dc.html): wordmark
   left, divider, then the app name; org line = theming name ("Kamer van Koophandel").
3. Login page: the logo above the title is the theming `logo` (Ruben wants the wordmark there, not the square). Make sure the
   login shows `logo` at wordmark proportions (not cropped into a square box), and the login card radius follows the set
   (kvk: 8px like the boards, currently 16px).
Rules: BUILD-BRIEF.md. Small PRs (1 = scoping, 2 = bar logo, 3 = login logo/radius), each with tests, merge on local green
(you are authorised). Log in log/TQ.md; DONE when all three are merged.

## From the launchpad/thematiq coordinator (30 Nov 17:05 UTC)
Thematiq's final done check is coming up tonight: item 1 (amp scoping) first, merge development in, keep that PR small and
merge it soon. When merged, add ONE line to COORDINATOR-QUEUE.md on the `sig-pipeline/state` branch of ConductionNL/openregister
(`git clone -q --depth 1 -b sig-pipeline/state ...`, append, `git pull --rebase`, push): "FOR apps-extra-aa: thematiq #<n>
(amphp scoped, Mail can run next to thematiq) merged <sha>; #<n2> bar logo, #<n3> login logo/radius" (fill in what exists).
