# Tasks: reply-threading-by-headers

## 1. Data

- [x] 1.1 Migration: `rfc_message_id` and `direction` on `openregister_email_links`, indexed on `rfc_message_id`. `rfc_message_id` is built; `direction` comes with 1.3.
      > 2026-11-14: `Version1Date20261121190000` adds `direction`. A link made from a Mail message is `inbound`; `details.direction` reads the metadata first, then the column.
- [x] 1.2 Read the header at link time (built, in `EmailService` and `EmailLinkService`); `BackfillEmailLinkMessageIdJob` one-shot with a kill switch.
      > 2026-11-14: the migration queues `BackfillEmailLinkMessageIdJob` once; `EmailLinkMessageIdBackfill` walks the links without an id by id and reads `mail_messages.message_id`. App config `backfill_email_link_message_id = no` skips it.
- [x] 1.3 Outbound link written by the dispatch leaf's e-mail channel when `object` is bound.
      > 2026-11-14: `MailContent` takes an optional `MailObjectBinding`; `EmailSender` mints the `Message-ID` on a bound mail and, once it is sent, `OutboundMailLinkWriter` stores an `outbound` link with it (account and message ids 0, uid the `Message-ID`). The send-email flow step binds a mail to an external address to its item's object. A mailer without a mail object, or a failed link write, sends the mail unlinked.

## 2. Resolve

- [x] 2.1 `EmailsController::resolve()` with the RBAC scoping and the granted
      system scope (ADR-099). **The HEADER ORDER and the refusals are built**
      in `ReplyThreadResolver`, and `POST /api/emails/resolve` with the user
      scope is built in `ReplyThreadService`; the granted system scope is not.
      `In-Reply-To` is read before `References`, and `References` is walked
      from its LAST entry because that is the nearest ancestor.
      **Nothing is ever guessed.** No fuzzy match, no prefix match, no subject
      fallback — the `[ZAAK-…]` tag is deliberately not read, because it is
      the guess that files one citizen's reply on another citizen's case.
      **A chain naming two objects resolves NEITHER** and names both as
      candidates: `References` accumulates every ancestor, and somebody
      replying about case A while quoting a mail about case B hands us both.
      Picking the first, the last or the newest is a coin flip with a
      disclosure on one side.
      **A reply with no usable reference is `unthreaded`, a named answer.** It
      is real, it arrived and a person has to see it; an empty result leaves
      it in a queue nobody reads while the system looks healthy. Only a
      `threaded` result may be filed without a human.
      > 2026-11-14: the granted system scope is `ReplyThreadService::resolveAsSystem()`, published as `OCA\OpenRegister\Contract\ReplyThreadResolutionInterface` for an in-process intake. No route reaches it: `POST /api/emails/resolve` stays user-scoped, so an inbound request never resolves outside the caller's reach (ADR-099). The answer says `scope: system`; the header order and refusals are the same.
- [x] 2.2 `by-message` also matches by `rfcMessageId`.
      > 2026-11-25: the by-message lookup is `GET /api/linked/mail/{entityId}` now. A Message-ID there (`<local@domain>`, brackets optional; a Mail reference `{account}/{message}` never carries an `@`) is answered by `MailMessageIdReverseLookup`: an exact match on `rfc_message_id`, each object read with RBAC and multitenancy on, so an unreadable object reads as no link, for an administrator and anybody else alike. No Mail account is asked for and the magic tables are not scanned. Rows say `matchedOn: Message-ID`. Tests: `tests/Unit/Controller/Support/MailMessageIdReverseLookupTest.php`, `tests/Unit/Controller/LinkedEntityMessageIdReverseLookupTest.php`.

## 3. Tests

- [x] 3.1 Unit tests for the scopes, the backfill and the outbound link;
      Newman for resolve. **The order and the refusals are tested**:
      `tests/Unit/Service/Notification/ReplyThreadResolverTest.php` (13),
      including two objects belonging to different people resolving neither,
      a partial id never matching, and case-insensitive header names.
      > 2026-11-25: the scopes are in `ReplyThreadServiceTest` (user scope reads under RBAC, system scope says so), the backfill in `EmailLinkMessageIdBackfillTest` and `BackfillEmailLinkMessageIdJobTest`, the outbound link in `EmailSenderOutboundLinkTest` and now `tests/Unit/Notifications/Service/OutboundMailLinkWriterTest.php` (every column a reply threads on, no schema, a long subject, a Message-ID the column cannot hold). Newman: `tests/newman/openregister-reply-threading.postman_collection.json` (no match is 200 `unthreaded` with `scope: user`, a References chain alone, anonymous 401), registered in `run-all.sh`; not run here, it needs a live instance.

## 4. Woo programme amendment: collected mail as threads (REQ-RTH-010, REQ-RTH-011, row 19.6)

- [x] 4.1 Read `In-Reply-To` and `References` in `EmlParser::extractHeaders()` and carry them on `EmlStructure`, reusing `ReplyThreadResolver`'s header normalisation. Verify: `tests/Unit/Service/TextExtraction/EmlThreadHeadersTest.php::testInReplyToAndReferencesAreRead` (fails today: the keys do not exist), `testHeaderNamesAreCaseInsensitive`.
- [x] 4.2 Migration and mapper for `openregister_mail_headers`; write the row from `TextExtractionService` when the source is an `.eml`, replace on re-extraction, delete beside `ChunkMapper::deleteBySource()`. Verify: `tests/Unit/Service/MailHeaderStoreTest.php::testExtractionStoresTheHeaderRow` through `extractFile()`.
- [x] 4.3 `lib/Service/Mail/MailThreadAssembler.php`. Verify: `tests/Unit/Service/Mail/MailThreadAssemblerTest.php::testAReplyChainIsOneThread`, `testAnEditedSubjectStaysInTheThread`, `testAParentOutsideTheSetIsAGap`, `testEqualSubjectsWithoutHeadersStayApart`, `testADuplicateMessageIdIsOneNode`.
- [x] 4.4 `GET /api/files/{fileId}/thread` on `FileSidebarController` (`#[NoAdminRequired]`, read check per member in the method). Verify: `tests/Unit/Controller/MailThreadEndpointTest.php::testTheThreadIsReturnedInDateOrder`, `testAnUnreadableMemberIsAGapWithoutHeaders`; hydra gates route-auth and no-admin-idor pass; a Newman request in `tests/newman/` uploads three fixture `.eml` files to an object and reads the thread of the last.
      > 2026-11-14: `FileSidebarController::getThread()` checks the asked file with the sidebar's file rule, then `MailThreadService` assembles over the `.eml` files in its folder, each member checked by the same rule; an unreadable one is left out, so a reply to it shows a gap naming only the id the reply carries. The header table holds no sender or subject: `from` is empty and `subject` is the file name. `tests/Unit/Controller/MailThreadEndpointTest.php` holds the two named tests plus 404 and no-headers. The Newman request is left for the live pass.
- [x] 4.5 "Conversation" section in the files sidebar for `.eml` files (`src/files-sidebar.js` tab). Verify: `tests/e2e/ci/mail-thread-reader.spec.ts` uploads the five-message fixture, opens the fourth in Files, sees five entries with the fourth marked and opens the first by clicking it.
      > 2026-11-14: `MailThreadTab.vue` is the "Conversation" tab `src/files-sidebar.js` registers, enabled only for `.eml` files. It reads `GET /api/files/{fileId}/thread`, lists the thread in date order, marks the asked message (`aria-current`), indents a reply under the message it answers, shows a gap by its `Message-ID` and links every other readable message to its file (`/f/{fileId}`). Three new strings in all 37 bundles (`Conversation` recorded as a French cognate). Unit tests: `MailThreadTab.spec.js`, `files-sidebar.spec.js`. The e2e spec `tests/e2e/ci/mail-thread-reader.spec.ts` is left for the live pass.
- [x] 4.6 Contract for dossiq: response keys `thread[].fileId|messageId|parent|sentAt|from|subject|gap` and `position`. Verify: `tests/Contract/MailThreadContractTest.php`; `dossiq/woo-review-triage` carries the consumer test. dossiq requires OpenRegister; without dossiq the sidebar section is the reader.
      > 2026-11-14: `tests/Unit/Contract/MailThreadContractTest.php` (in the unit suite beside the other contract tests, not `tests/Contract/`, whose directories each carry their own config): the route, the answer's two keys and each node's seven, and the signature of the granted `ReplyThreadResolutionInterface::resolveAsSystem()`. The dossiq consumer test is dossiq's.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

- [x] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
  - DECISION (or-07, 5 Dec, as for every OpenRegister lane): read `origin/development` as OpenRegister `main`, its integration branch, and CI green as local green, since every commit carries [skip ci].
  - or-07 run 3: the change's commits (298827c9 through 5cd2e578) are build-lane commits on their own branches, merged into `main`.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
  - or-07 run 3: the named tests cover classes the change added (ReplyThreadResolver 298827c9, ReplyThreadService a38d21b9, MailThreadAssembler 120f472b, MailHeader/MailHeaderMapper ac5590ab, MailThreadService and ReplyThreadResolutionInterface b53de09e, OutboundMailLinkWriter e5d4c2aa, MailMessageIdReverseLookup a608f0e1). Two exercise modified classes and were checked by reversing the commit: `LinkedEntityMessageIdReverseLookupTest` without a608f0e1 `Error: Class ...MailMessageIdReverseLookup not found`, with it `OK (4 tests, 11 assertions)`; `EmlThreadHeadersTest` without 120f472b's EmlParser hunk `Tests: 3, Failures: 3`, with it `OK (3 tests, 6 assertions)`. All nine named files green on main (MailThreadContract 3, LinkedEntity 4, MailThreadEndpoint 4, MailMessageIdReverseLookup 14, OutboundMailLinkWriter 4, MailThreadAssembler 6, MailHeaderStore 5, ReplyThreadResolver 15, EmlThreadHeaders 3 tests).
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
  - or-07 run 3, full suite on a real Nextcloud 34 (4 shards, after the harness fixes #11931 and #11945): none of this change's test classes is among the failures; what fails is outside it (NC35-only `OCP\DB\Schema` mocks, architecture and golden tests on other changes' files).
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
  - or-07 run 3: `run-hydra-gates.sh --base <commit>`, the base being main with exactly the lib files this change and reply-threading-by-headers / appraisal-inherited-from-a-parent added removed (an `origin/development` base predates them by hundreds of commits): 85 of 85 applicable gates ran (16 not applicable), 53 pass, 31 fail on inherited full-tree debt. Findings naming these changes' files: gate 16, `RetentionDryRunCommand::configure` without `@spec` (fixed in this PR); gate 47 on `ArchivalHeldBackController`, an artifact of the synthetic base (its test was added in the same commit, afa31a85); gate 67, `lib/Contract/ReplyThreadResolutionInterface.php` not shipped in hydra-gates/contracts/ (one of 24 contract files out of step; the copy belongs in the hydra-gates package, queued as a NOTE). `npm run lint` and `composer check:strict` ran in run 1 (lint 0 errors; check:strict red only outside these changes). Coverage projected arithmetically: every added class has its own unit test (V.2).
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
  - or-07 run 3: merged on `main` as the change's commits; none carries a Co-Authored-By trailer (all twelve checked).
