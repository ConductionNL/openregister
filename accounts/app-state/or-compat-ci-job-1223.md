# or-compat-ci-job-1223

## 2026-12-24T01:00:26Z cc-8 (opus)
- .github#1163 (feature/openregister-compat-job, DRAFT, head 5041cb55): scripts/openregister-compat/check.sh + quality.yml inputs enable-openregister-compat / openregister-compat-ref + job openregister-compat (read-only, in Quality Report needs and table) + render.py auto-enable for apps whose lib/ names OCA\OpenRegister\ (tests 16/16).
- Local proof: opencatalogi v2.1.66-rc.1 vs OR beta.6 = 61 findings (red); main 2c46fe2 vs beta.7 = 1 finding: DatasetViewData.php:152 AggregationQuery::create(groupBy:) in a method_exists('grouped') fallback; beta.7 has grouped(), so opencatalogi should drop the fallback for main to go green.
- TRAP: loading OpenRegister at runtime (bootstrap autoloader) crashes phpstan on OCP\AppFramework\Db\Entity and the JSON then holds 0 file errors: scan statically (scanDirectories OR lib + OCP_DIR) and treat totals.errors>0 as could-not-run.
- NEXT: step 6, CI proof runs. The job only reaches callers once .github#1163 merges and the sync re-renders; to prove before merge, a caller branch can point quality.yml@feature/openregister-compat-job with enable-openregister-compat: true (opencatalogi stable2.1 at v2.1.66-rc.1 red; main green after the fallback is dropped). Then READY.
- 2026-12-24T01:03:47Z cc-8: .github#1163 head 555499a8: ShellCheck fixed (unused OR_ROOT, SC2016 marked), CodeQL cache-poisoning alert fixed (compat script checked out from main, not inputs.hydra-gates-ref). Proof re-run: 61 findings.
