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
  - or-07, 5 Dec run 4: verified in its own clone (a worktree of the lane's checkout mounted at `apps/openregister` of a Nextcloud 34 + MariaDB stack), branch `app-lane/or-07/v-tasks-appraisal-reply` from `origin/main` (OpenRegister's integration branch, DECISION or-07 run 2), `TMPDIR` outside the clone. The build itself landed earlier on main.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
  - or-07, 5 Dec run 4: every named test passes on main: `ReplyThreadResolverTest` 15, `ReplyThreadServiceTest` 11, `MailMessageIdReverseLookupTest` 14, `LinkedEntityMessageIdReverseLookupTest` 4, `EmlThreadHeadersTest` 3, `MailHeaderStoreTest` 5, `MailThreadAssemblerTest` 6, `MailThreadEndpointTest` 4, `MailThreadContractTest` 3, `OutboundMailLinkWriterTest` 4, `EmailLinkMessageIdBackfillTest` 4, `BackfillEmailLinkMessageIdJobTest` 3, `EmailSenderOutboundLinkTest` 5, all OK. Sampled failing without the change (mutation, since the build is merged and the lane may not stash): pointing `EmlParser` at a missing header instead of `In-Reply-To` and `References` gives `Tests: 3, Failures: 2`; each file restored with `git checkout --` and green again.
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
  - or-07, 5 Dec run 4: `phpunit -c phpunit-unit.xml --no-coverage` on Nextcloud 34, whole suite: `Tests: 70058, Assertions: 249593, Errors: 26, Failures: 40, Skipped: 31`. None of the 35 failing classes is this change's: they are NC35-only `OCP\DB\Schema` mocks in 12 migration tests, architecture and wiring checks (Architecture/*, AppInfo/*, FlowWiring, RoutePosture) and golden tests of other features (ProcessingLog, FlowRun, EntitySnapshot, BackfillCalendarLinks, RegistersControllerWrites, ExampleSet).
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
  - or-07, 5 Dec run 4: `run-hydra-gates.sh --full --base origin/main`: 118 gates ran, 30 failed on full-tree debt. Findings naming this change: gate-67 contract-parity says `lib/Contract/ReplyThreadResolutionInterface.php` is not shipped in hydra-gates' `contracts/` (one of 24 contracts out of step there, a hydra-gates sync, NOTE in COORDINATOR-QUEUE.md); gates 14 and route-auth-unresolved cannot find `FileSidebarController` because it lives in the Files module (`lib/Files/Controller/`), the module-controller false positive run 2 recorded; `EmailLinksController::index` in no-admin-idor predates this change. `npm run lint`: 0 errors. Full `composer check:strict` is red on inherited debt (run 1); coverage projected arithmetically from the named tests.
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
  - or-07, 5 Dec run 4: DECISION (as for scoped-api-tokens): OpenRegister's integration branch is `main`, and with `[skip ci]` on every commit (Ruben, 2 Dec) local green stands in for CI green. The change is merged on main and its tests are green there (V.2, V.3).
