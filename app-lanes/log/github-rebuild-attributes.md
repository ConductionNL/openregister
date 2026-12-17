
## 2026-12-17T21:45:24Z rc-8 (pool)
- .github#1120 DRAFT (feature/php-attribute-walk from main): #900 applied 3-way; conflicts (imports in check_contract_coverage/check_orphan_auth, gate-16 tests vs ComponentLayoutScope) kept both sides. Suites OK: php_attributes, spec_coverage, contract_coverage, listener_placement, orphan_auth, orphaned_write_capability, redundant_controllers, partition-helper-suites.
- Added fixtures: test_check_orphan_auth.ExclusionAboveAMultiLineAttribute, test_check_listener_placement.DocblockAboveAMultiLineAttribute.
- Next: same fixture for check_contract_coverage, check_orphaned_write_capability, check_caller_identity_exempt (no test file yet), detect-redundant-controllers; push onto the same branch, then write READY .github#1120 + MERGE PLEASE (Ruben) + SUPERSEDES .github#900 in the queue; touch accounts/done/github-rebuild-attributes.
