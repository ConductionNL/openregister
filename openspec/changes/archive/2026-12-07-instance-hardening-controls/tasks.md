# Tasks: instance-hardening-controls

## 0. The hardening report and the floors (shipped)

- [x] 0.1 `HardeningPolicy`: the administered controls, the declared floors and the shipped baselines, read from app configuration (REQ-IHC-006).
- [x] 0.2 `PlatformSecurityReader`: Nextcloud's password policy, session policy and brute-force state, read never written.
- [x] 0.3 `HardeningReportService`: every control with its value, its source, its floor and whether the two agree; an unreadable control fails.
- [x] 0.4 `HardeningFloorGuard`: a change below the floor is refused, and a floor below the baseline is refused.
- [x] 0.5 `HardeningSettingsService`: the write path, with an audit row on the change and on the refusal.
- [x] 0.6 `GET /api/hardening/report`, `GET|PUT /api/hardening/floors`, `PUT /api/hardening/controls`, administrator-only.
- [x] 0.7 `SecurityService` reads the inbound ceiling through the policy, so the published number is the enforced one.
- [x] 0.8 `PublicApiCorsMiddleware` reflects an origin only when the allowlist is empty or holds it.
- [x] 0.9 `ThrottledSurfaces`: the six throttler actions named once, referenced by the six controllers.
- [x] 0.10 Unit tests for the policy, the guard, the report, the settings writer, the controller and the middleware.

## 1. The accepted statement (shipped, part 2)

- [x] 1.1 A statement with a version, published by an administrator (D-1). `StatementService::publish()`, `PUT /api/hardening/statement`.
- [x] 1.2 Acceptance required before the application renders, recorded with user, version and time (D-1). `GET /api/hardening/statement` answers `needsAcceptance` for the session's own account; `POST /api/hardening/statement/acceptance` records it.
- [x] 1.3 A new version asks every user again. The acceptance carries the version, so `needsAcceptance` turns true again the moment a new one is published.

## 2. Elevation (shipped, part 2)

- [x] 2.1 A fresh authentication before the administration surface renders (D-2). `POST /api/hardening/elevation` confirms the password of the SESSION's account, throttled.
- [x] 2.2 An administered expiry, refusing administration writes after it lapses (D-2). `admin.elevationSeconds` is a control with an `atMost` floor, and the four administration writes call `requireElevated()` and answer 403.
- [x] 2.3 Elevation written to the audit trail. `elevation.granted`, `elevation.refused` and `elevation.lapsed`.

## 3. Scoped second factor and address binding

- [x] 3.1 A register or schema declares that reading it requires a verified second factor (D-3).
      `"x-openregister-second-factor": true` in the schema's configuration (in the annotation
      vocabulary, so a save keeps it) or in the configuration of any register holding the schema.
      `SecondFactorReadGate` reads both, per request; a register lookup that fails counts as declared.
      A verified second factor is an enabled Nextcloud provider other than backup codes, on a request
      that did not sign in with an app password (Nextcloud enforces the factor, D-3).
- [x] 3.2 A principal without one is refused, naming the requirement.
      Final like classification, administrators included: `PermissionHandler::evaluatePermission()`
      refuses the read, and `checkPermission()` throws `Reading schema '<title>' requires a verified
      second factor` (or `register '<title>'`); both list paths in `MagicRbacHandler` return nothing.
      Writes are not gated. Tests: `SecondFactorReadGateTest`, `PermissionHandlerSecondFactorTest`,
      `MagicRbacSecondFactorTest`, `AnnotationKeysTest`.
- [x] 3.3 An address allowlist on the administration surface and on the API, refusing blankly.
      `AddressAllowlist` (addresses and CIDR ranges, IPv4 and IPv6), one administered list per
      surface in `HardeningPolicy` (`hardening_admin_addresses`, `hardening_api_addresses`;
      empty is unbound), `AddressAllowlistMiddleware` answering a bare 403 through the Kernel
      contract `Kernel\Contracts\AddressAllowlistsInterface`, written through `PUT /api/hardening/controls`
      (`addressAllowlists`) with elevation, audit, and a refusal of a list that would lock out
      the address the change comes from; reported under `observed.addressAllowlists`.

## 4. Content safety

- [x] 4.1 A notification to an unverified address carries a pointer and no case content (D-4).
      A party's e-mail address may carry `verified: false`. `PartyRecipients` then marks the
      recipient `addressVerified: false` (an address that says nothing reads as before), and
      `PartyNotificationService::contentFor()` mails only a fixed pointer (Dutch and English
      sentence, sign in to read it) with the unsubscribe link: no subject, body or name of the
      case. Tests: `PartyNotificationServiceTest::testAnUnverifiedAddressLearnsOnlyThatThereIsSomethingToRead`,
      `testAVerifiedAddressGetsTheMessage`.
- [x] 4.2 Remote references in an inbound message are held until the reader allows them, per message, recorded.
      Built (7 Dec, or-p1, per Ruben's 7 Dec decision 'BUILD a minimal inbound message viewer'): the Files sidebar
      tab `Message` (`MailMessageTab.vue`, on every `.eml`) renders a collected mail from
      `GET /api/files/{fileId}/message` (`InboundMessageController`, same 404-not-403 file check as the other file tabs).
      `RemoteReferenceHold` always drops script, frames, forms, `<base>`, `<link>`, `<meta>`, event handlers and
      `javascript:` links, and holds every `src`, `srcset`, `background`, `poster`, SVG `href` and CSS `url()` that points
      outside the message (`cid:` and `data:` stay) until the reader allows it. The body renders in a frame without
      scripts or same-origin, behind a content security policy that allows no remote fetch while held.
      `POST /api/files/{fileId}/message/remote-content` allows it for that message only: kept per user
      (`inbound_remote_content_allowed`) and written to the audit trail as `message.remote_content_allowed`
      (file id, references held). Tests: `RemoteReferenceHoldTest`, `RemoteContentConsentTest`,
      `InboundMessageViewTest` (the tracking pixel scenario), `InboundMessageControllerTest`, `MailMessageTab.spec.js`.
- [x] 4.3 A published surface declares whether it may be indexed, and the robots answer follows.
      A form, the published surface OpenRegister serves itself, declares `indexable` (forms register
      1.2.0). Nextcloud owns `/robots.txt` and answers `X-Robots-Tag: noindex, nofollow` on every page,
      so the robots answer is per response: `PublicFormPageController::show()` answers `all` only for
      `indexable: true`, and noindex otherwise (undeclared reads as before). Tests:
      `PublicFormPageControllerTest::testTheRobotsAnswerFollowsTheDeclaration`,
      `PublicFormDefinitionTest::testOnlyADeclaredIndexingAnswerIsPassedOn`.

## 5. Privilege guards

- [x] 5.1 Removing the last administrator of a register, schema or organisation is refused.
      `LastAdministratorGuard`: an edit that takes a register's or schema's `manage` rule from
      naming a group to naming none answers 409 naming the definition (`RegistersController::update`,
      `SchemasController::updateBodyRefusal`). An organisation's administrator is its owner, which no
      update path clears. Tests: `LastAdministratorGuardTest`, `RegistersControllerWritesGoldenTest`
      (the two cases that emptied a manage rule now record the refusal).
- [x] 5.2 A grant over the administered share is held for a second administrator, both attempt and outcome recorded (D-5).
      DECISION (5 Dec, or-11, run 5; conservative, no answer came): the share is measured in objects of the register. A grant on a schema counts every object of that schema (a conditional rule counts as the whole schema, an upper bound; in several registers the largest share counts); a grant on the register counts all its objects; share = counted objects / the register's objects, before the write. The threshold is the app config `grant_hold_share_percent`; unset or 0 means no hold, so no existing register changes behaviour until an administrator sets it.
      Built (5 Dec, or-11 run 6): `GrantShare` measures, `GrantHold` decides and keeps the held grants (app config `hardening_held_grants`). A register or schema update whose authorization adds an entry to a rule and whose share is above the threshold answers 202 with the held grant and writes nothing (`HeldGrantAnswer`, called from `RegistersController::update` and `SchemasController::updateBodyRefusal`). `GET /api/hardening/held-grants`, `POST /api/hardening/held-grants/{id}/confirm|reject` (administrator-only, elevated session, a different administrator than the author; confirm re-checks the last administrator and applies the authorization as asked). Attempt, confirmation and rejection are audit trail rows (`grant.held`, `grant.confirmed`, `grant.rejected`); the applied grant is also an access change log row like any authorization edit. Tests: `GrantHoldTest`, `GrantShareTest`, `HardeningHeldGrantControllerTest`; `RegistersControllerWritesGoldenTest` re-recorded (one added lookup per update).
      Live (NC 34.0.6 + PostgreSQL 16, this branch): register of 10 objects, schema with 4; threshold 10. Granting `read` to a new group on the schema answered 202 (share 40, nothing stored); the author's confirm 403, a second administrator's confirm 200 and the rule stored; a register grant (share 100) held and rejected by the second administrator, nothing stored; `grant.held` and `grant.confirmed` rows on the audit trail.
- [x] 5.3 An expression resolves only allowlisted environment variables; anything else is absent and logged (D-7).
- [x] 5.4 A reversible bar with a reason, keeping what the principal already wrote (D-6).
      `PrincipalBars` (app config `hardening_principal_bars`, one bar per account with reason, by and
      time; `principal.barred` / `principal.lifted` on the audit trail), `PrincipalBarMiddleware`
      refusing every non-read request by a barred account with 403 and the reason, and
      `GET|PUT|DELETE /api/hardening/bars[/{userId}]` (administrator-only, writes need elevation).
      Nothing is deleted or re-attributed. Tests: `PrincipalBarsTest`, `PrincipalBarMiddlewareTest`,
      `HardeningBarControllerTest`.
- [x] 5.5 A credential value resolvable from an external secret manager through the broker, with custody unchanged.
      Built by change `credential-outside-vault-reference`: `OutsideVaultReader` (HashiCorp Vault /
      OpenBao KV v2, token or AppRole) read through `OutsideCustody` inside `CredentialBrokerService`,
      after the broker's guards; the value is kept for the request only and never stored, so custody
      stays with the outside vault. Tests: `OutsideVaultReaderTest`, `OutsideCustodyTest`,
      `CredentialBrokerOutsideVaultTest`.

## 6. Tests

- [x] 6.1 `tests/e2e/ci/instance-hardening.spec.ts`: the statement on first use, a new version asking again, and an administration write refused from a session that confirmed no password. The last-administrator refusal waits for section 5.
- [~] 6.2 Unit tests: the elevated session expiry (`ElevationServiceTest`) and the statement (`StatementServiceTest`) are written. The second-factor scope, the blank address, the unverified recipient, the held grant, the absent environment variable and the bar belong to sections 3 to 5, which are not built.
- [x] 6.3 A regression test that an instance declaring none of this behaves as before.
      `InstanceDeclaringNothingTest`: on an empty app configuration no surface is bound to
      addresses, nobody is barred and a write goes on, a schema and register without the
      declaration are read without a second factor, and a definition without a manage rule may
      empty its authorization. The form robots answer and the unverified-address pointer have
      their own undeclared cases (`PublicFormPageControllerTest`, `testAVerifiedAddressGetsTheMessage`).
- [x] 6.4 `openspec validate instance-hardening-controls --strict`.
  - 5 Dec, or-11: valid. It failed on two warnings (REQ-IHC-005 and REQ-IHC-006 requirement text over 500 characters); both shortened without changing a SHALL, the details stay in their scenarios.

## 7. Hand over

> Sections 3, 4 and 5 are NOT built. Part 2 lands the statement and elevation
> because they are the two the rest lean on: a scope that requires a second
> factor and a privilege guard both refuse through an elevated session. What
> remains is named above, task by task, and none of it is half-written.


- [x] 7.1 Hand the statement and the second-factor scope to the dossiq lane, with the eighteen candidate ids.
  - Handed over (5 Dec, or-11): HANDOFF dossiq line in COORDINATOR-QUEUE.md on sig-pipeline/state, with the eighteen C-access-and-privacy ids.
- [x] 7.2 Tell the cluster 66 lane that C-configuration-72 is answered by REQ-IHC-002 and needs no second elevated session.
  - Told (5 Dec, or-11): NOTE for the cluster 66 lane in COORDINATOR-QUEUE.md on sig-pipeline/state.
