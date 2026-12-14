
## 2026-12-14T14:52:39Z cb-8
- Main's last full run 49269737006 (dispatch, 38ecfbab). Shared causes skipped per COMMON.md (composer audit, Newman budget/.github#1061, format, hydra gate-4). integriq#4841 (eslint+format, cb-2) still open, no failing quality check of its own.
- PHPUnit (all 8 legs: 1 error, 4 failures). Fixed the error in integriq#4844 (feature/fix-main-green-dbal-view, 4ab31950): DbalDatabaseConnectionTest built Doctrine View without $sql; the stub defaulted it, the bundled DBAL requires it. Test-only; filter run 9/9 OK.
- Left (they need the CI layout with OpenRegister installed next to integriq; the local stub-only run passes them):
  1. BankfeedSyncServiceTest::testFinaliseConsentFailsClosedWithoutACredentialBroker: 'precondition: broker class absent in unit env' fails at :792 because OR's broker class exists in CI. The test should inject the "broker absent" condition instead of relying on the class being missing.
  2. CallServiceDispatchGoldenTest: the actual Guzzle options gain 'allow_redirects' => ['on_redirect' => []] (OR's CallService adds a redirect guard); the golden file needs regenerating against current OR, or the expectation should compare without that key, after checking with OR whether the guard is intended.
  3. CallServiceEgressTest::testWithoutAGuardTheCallGoesOut: 403 instead of 200 at :268, probably OR's egress guard being present in CI.
  4. LtiAdHocSourceCallPathTest::testAToolKeySetResolvesThroughTheRealCallService: kid null at :97, likely the same egress/redirect guard.
- Also still red, per cb-2: phpstan/psalm (OR classes unknown to the analysers), phpcs (warnings only in the log I read; check its errors-only summary), phpmd.
