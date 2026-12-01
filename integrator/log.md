2026-11-23T15:26:53Z NORESULT prs=7667,7828,7830,8084,8344,8456,8819,8951 main=223a653f28 integrator-cloud (suite green after inherited main reds; floor PASS; checker floor NORESULT twice: gitleaks absent, install refused)
2026-11-23T16:25:48Z GREEN prs=7667,7828,7830,8084,8106,8344,8456,8819 main=ec3f0f77d4 integrator-cloud (only #7667 landed: merge step reads PR state through GraphQL, which this sandbox refuses; postcheck verified by hand, local script copy switched to REST; rest rebuilt)
2026-11-23T16:39:49Z GREEN prs=7828,7830,8084,8106,8344,8456,8819,8951 main=4588c723e4 integrator-cloud
2026-11-23T16:45:21Z RED prs=8996,8999,9011,9023,9029,9053,9066,9083 main=4588c723e4 integrator-cloud (ClassAliasStubTest, ComponentDependencyRulesTest; retrying each alone)
2026-11-23T16:49:49Z RED prs=8996 main=4588c723e4 integrator-cloud (solo=8996)
2026-11-23T17:02:10Z GREEN prs=8999 main=cac4b4b4db integrator-cloud
2026-11-23T17:13:58Z GREEN prs=9011 main=757c57ad64 integrator-cloud
2026-11-23T17:25:17Z GREEN prs=9023 main=ca0cfc43d7 integrator-cloud
2026-11-23T17:29:44Z RED prs=9029 main=ca0cfc43d7 integrator-cloud (solo=9029)
2026-11-23T17:34:05Z RED prs=9053 main=ca0cfc43d7 integrator-cloud (solo=9053)
2026-11-23T17:38:20Z RED prs=9066 main=ca0cfc43d7 integrator-cloud (solo=9066)
2026-11-23T19:16:23Z GREEN prs=8397,9083,9092,9103,9163,9199,9219 main=ff0f786ea8 integrator-cloud (NORESULT once on deps: composer clone raced the tree build; retest green; #9131 tree conflict, deferred)
2026-11-23T19:28:12Z GREEN prs=9236,9277,9340,9370,9404,9419,9445,9472 main=66648adda0 integrator-cloud
2026-11-23T19:33:22Z RED prs=9532,9555,9565,9594,9709,9760,9781,9816 main=66648adda0 integrator-cloud (MailAppScriptListenerGoldenTest, PushClientScriptListenerTest; retrying each alone)
2026-11-23T19:43:40Z GREEN prs=9532 main=b0d1d382a9 integrator-cloud
2026-11-23T19:53:29Z GREEN prs=9555 main=d28a757bfe integrator-cloud
2026-11-23T20:03:05Z GREEN prs=9565 main=5fdce3598e integrator-cloud
2026-11-23T20:12:46Z GREEN prs=9594 main=feac21ae52 integrator-cloud
2026-11-23T20:21:57Z GREEN prs=9709 main=bc610a4c65 integrator-cloud
2026-11-23T20:30:10Z GREEN prs=9760 main=20730103f6 integrator-cloud
2026-11-23T20:33:42Z RED prs=9781 main=2073010362 integrator-cloud (solo=9781; MailAppScriptListenerGoldenTest, PushClientScriptListenerTest)
2026-11-23T20:42:30Z GREEN prs=9816 main=4421348cf8 integrator-cloud
2026-11-23T20:53:02Z GREEN prs=8996,9066,9801,9817,9823,9824,9835,9836 main=165d3bcb82 integrator-cloud
2026-11-23T21:04:09Z GREEN prs=9837,9844,9845,9846,9847,9860,9864,10995 main=afdda82ad1 integrator-cloud
2026-11-23T21:12:50Z GREEN prs=10997 main=74e57194ae integrator-cloud
2026-11-23T22:01:46Z RED prs=9029 main=6e870ca5e2 integrator-cloud (solo=9029; ComponentDependencyRulesTest)
2026-11-23T22:12:53Z RED prs=9841 main=6e870ca5e2 integrator-cloud (not the PR: main 6e870ca5 (#10999, merged outside this lane) fails ComponentDependencyRulesTest::testNoComponentEdgeBeyondTheBaseline with 4 Files->Core edges; failed-solo rows for 9029 and 9841 at this main removed; integrator stopped until main is fixed)
2026-11-23T22:43:21Z RED prs=9029,9798,9818,9841 main=6e870ca5e2 integrator-cloud
2026-11-23T23:38:45Z GREEN prs=9029,9059,9818,9841 main=4401ff3862 integrator-cloud (first test NORESULT: deps race with prepare's background install; retried)
2026-11-24T00:16:06Z GREEN prs=9053 main=85629dd492 integrator-cloud
2026-11-24T01:09:32Z GREEN prs=9869 main=751c2764d2 integrator-cloud
2026-11-24T02:15:56Z GREEN prs=9798 main=7569191ed2 integrator-cloud
2026-11-24T02:23:02Z GREEN prs=11000 main=6fbf58fb9e integrator-cloud
2026-11-24T03:20:32Z GREEN prs=9131 main=677fdcdc51 integrator-cloud
2026-11-24T04:16:32Z GREEN prs=11001 main=f1c351debe integrator-cloud
2026-11-24T09:12:37Z GREEN prs=3847,9909,9915,9921,9940,10075,10129,10132 main=cac830e00f integrator-cloud (first verdict NORESULT: apt gitleaks 8.16 / go-built 8.30 too slow, secretscanning hit the 120s timeout; release binary 8.30.0 fixed it)
2026-11-24T09:19:18Z RED prs=10156,10188,10214,10234,10239,10243 main=cac830e00f integrator-cloud (jest src/services/initial-data.golden.spec.js; PRs retried alone)
2026-11-24T09:25:22Z RED prs=10156 main=cac830e00f integrator-cloud (solo=10156; jest initial-data.golden.spec.js EditSource starts from the recorded state)
2026-11-24T09:38:19Z GREEN prs=10188 main=0ca840a80e integrator-cloud
2026-11-24T09:51:43Z GREEN prs=10214 main=a1a5ce8848 integrator-cloud
2026-11-24T10:04:53Z GREEN prs=10234 main=1c8383c69a integrator-cloud
2026-11-24T10:18:03Z GREEN prs=10239 main=ee90cb1834 integrator-cloud
2026-11-24T10:30:17Z GREEN prs=10243 main=3844ed2cc6 integrator-cloud
2026-11-24T10:37:20Z RED prs=10182,10244,10247,10343,10366 main=3844ed2cc6 integrator-cloud
2026-11-24T10:43:00Z RED prs=10182 main=3844ed2cc6 integrator-cloud (solo=10182)
2026-11-24T10:56:38Z GREEN prs=10244 main=87414418e3 integrator-cloud
2026-11-24T11:09:09Z GREEN prs=10247 main=79cbd08d45 integrator-cloud
2026-11-24T11:22:08Z GREEN prs=10343 main=9bd7e0b3c8 integrator-cloud
2026-11-24T11:35:16Z GREEN prs=10366 main=58e8e45047 integrator-cloud
2026-11-24T11:41:56Z RED prs=10154,10190,10232,10269,10277,10314 main=58e8e45047 integrator-cloud
2026-11-24T11:47:25Z RED prs=10190 main=58e8e45047 integrator-cloud (solo=10190)
2026-11-24T12:01:23Z GREEN prs=10154 main=f1790ee333 integrator-cloud
2026-11-24T12:14:42Z GREEN prs=10232 main=09df7dea3d integrator-cloud
2026-11-24T12:26:31Z GREEN prs=10269 main=aa1f24b922 integrator-cloud
2026-11-24T13:52:12Z RED prs=10139,10277,10283,10314,10358,10363 main=aa1f24b922 integrator-cloud
2026-11-24T14:04:36Z FLOOR prs=10139 main=aa1f24b922 integrator-cloud
2026-11-24T14:15:10Z NORESULT prs=10139 main=aa1f24b922 integrator-cloud (corrects the FLOOR line above: suite green, maintainability floor pass, checker floor NORESULT twice: gitleaks exceeds the checker's 120 s limit on a 4-CPU sandbox)
2026-11-24T15:20:19Z GREEN prs=10139 main=856b8b5dbb integrator-cloud (solo retry with gitleaks 8.30.0 release binary; checker floor IMPROVED)
2026-11-24T15:32:50Z GREEN prs=10277 main=68b89c9394 integrator-cloud (solo retry)
2026-11-24T15:37:53Z RED prs=10283 main=68b89c9394 integrator-cloud (solo=10283)
2026-11-24T15:49:33Z GREEN prs=10314 main=322d1734d6 integrator-cloud
2026-11-24T16:00:16Z GREEN prs=10358 main=ab5b6ad1a5 integrator-cloud
2026-11-24T16:04:51Z RED prs=10363 main=ab5b6ad1a5 integrator-cloud (solo=10363)
2026-11-24T16:10:00Z RED prs=10300,10381,10395,10398,10427,10435,10450,10451 main=ab5b6ad1a5 integrator-cloud
2026-11-24T16:10:11Z NOTE prs=10300,10381,10398,10427,10435 main=ab5b6ad1a5 integrator-cloud (corrects the RED line above: only these 5 were built; 10395,10450,10451 conflicted within the tree)
2026-11-24T16:14:43Z RED prs=10300 main=ab5b6ad1a5 integrator-cloud (solo=10300)
2026-11-24T16:25:29Z GREEN prs=10381 main=ed085c0cbb integrator-cloud
2026-11-24T16:36:48Z GREEN prs=10398 main=40c42d78c8 integrator-cloud
2026-11-24T16:47:35Z GREEN prs=10427 main=58479c0d04 integrator-cloud
2026-11-24T16:58:25Z GREEN prs=10435 main=29ee788b9b integrator-cloud
2026-11-24T17:05:40Z RED prs=10182,10395,10450,10483,10491,10493 main=29ee788b9b integrator-cloud
2026-11-24T17:10:18Z RED prs=10182 main=29ee788b9b integrator-cloud (solo=10182)
2026-11-24T17:15:47Z AUTOPARK prs=10395 main=29ee788b9b integrator-cloud (VERDICT-RC 5 AUTOPARK)
2026-11-24T17:26:15Z MERGE-RC5 prs=10450 main=807c5e84cb integrator-cloud (green tree, merge exit 5)
2026-11-24T17:38:24Z GREEN prs=10483 main=3848cdb322 integrator-cloud
2026-11-24T17:50:45Z GREEN prs=10491 main=f22f5cae4b integrator-cloud
2026-11-24T18:02:42Z GREEN prs=10493 main=cf0644219f integrator-cloud
2026-11-24T18:14:51Z GREEN prs=10450 main=9536da6816 integrator-cloud
2026-11-24T18:25:40Z GREEN prs=10490 main=2503e6c023 integrator-cloud
2026-11-24T18:37:07Z GREEN prs=10190 main=d202825e7b integrator-cloud
2026-11-24T19:10:04Z RED prs=10494,10504,10509,10512,10520,10522 main=d202825e7b integrator-cloud (suspects 10494,10504 FilesRegistrar)
2026-11-24T19:30:44Z GREEN prs=10509,10510,10512,10520,10522,10524 main=415a0faf50 integrator-cloud
2026-11-24T19:45:55Z GREEN prs=10487,10528,10532,10534,10538,10539,10542,10552 main=5037a3463f integrator-cloud
2026-11-24T19:46:05Z NOTE previous line: 10539,10552 were dropped at build (tree conflict), not merged; merged=10487,10528,10532,10534,10538,10542 integrator-cloud
2026-11-24T20:00:41Z GREEN prs=10182,10497,10519,10531,10562,10569,10608 main=dfcbe075ef integrator-cloud
2026-11-24T20:15:58Z GREEN prs=10527,10541,10557,10581,10622,10629,10630,10632 main=110034ca45 integrator-cloud
2026-11-24T20:30:45Z GREEN prs=10567,10621,10638,10869,10964,10978,10979,10980 main=46dd353489 integrator-cloud
2026-11-24T20:45:07Z GREEN prs=10981,10984,11002,11004,11010,11012,11014 main=429aa82150 integrator-cloud
2026-11-24T21:00:26Z GREEN prs=10521,11028,11030,11034,11041,11042,11044,11048 main=98ffe7cec3 integrator-cloud
2026-11-24T21:06:32Z AUTOPARK prs=10503,10627,11050,11054,11060,11061 main=98ffe7cec3 integrator-cloud (parked 10627: sbom)
2026-11-24T21:17:40Z GREEN prs=10503,11050,11054,11060,11061 main=b3424e04f4 integrator-cloud
2026-11-24T21:30:27Z GREEN prs=10637,11057 main=a29bad1e21 integrator-cloud
2026-11-24T21:43:46Z GREEN prs=10363,10458,10494 main=0bdacec631 integrator-cloud
2026-11-24T21:56:24Z GREEN prs=11017,11049 main=58d3af3f40 integrator-cloud
2026-11-24T22:08:59Z GREEN prs=10283,10506,10539 main=85883fab13 integrator-cloud
2026-11-24T22:22:30Z GREEN prs=10552,10623,10625,10633 main=b8bc4718b4 integrator-cloud
2026-11-24T22:28:38Z AUTOPARK prs=10587,10635,10640,10643 main=b8bc4718b4 integrator-cloud (parked 10635: sbom)
2026-11-24T22:33:45Z AUTOPARK prs=10587,10640,10643 main=b8bc4718b4 integrator-cloud (parked 10640: sbom)
2026-11-24T22:45:36Z GREEN prs=10587,10643 main=037f95a841 integrator-cloud
2026-11-24T23:35:28Z NORESULT prs=10553,10983,11003,11013,11033,11058,11043 main=037f95a841 integrator-cloud (deps race; retried)
2026-11-24T23:35:28Z GREEN prs=10553,10983,11003,11013,11033,11058,11043 main=037f95a841 integrator-cloud (merged; main now 7bf08ec0b9)
2026-11-24T23:46:42Z GREEN prs=11063,11073,11078,11098 main=7bf08ec0b9 integrator-cloud (merged; main now 06bd93550e)
2026-11-24T23:56:52Z GREEN prs=10518,10496,10498 main=06bd93550e integrator-cloud (merged; main now b9f7ab7b8b; 10526 tree-conflict)
2026-11-25T00:08:47Z AUTOPARK prs=10525,10529,10550,10965 main=b9f7ab7b8b integrator-cloud (parked 10550: floor module_coupling)
2026-11-25T00:15:56Z GREEN prs=10525,10965 main=b9f7ab7b8b integrator-cloud (merged; main now c3d20aa1db)
2026-11-25T00:20:01Z RED prs=10966,11005,11006,11015 main=c3d20aa1db integrator-cloud (RED tree 6cd5df5839 prs 4 front=skip: Tests: 65659, Assertions: 232403, Errors: 9, Failures: 2, Deprecations: 4, PHPUnit Deprecations: 1, Notices: 1, )
2026-11-25T00:28:16Z GREEN prs=10966,11006,11015 main=c3d20aa1db integrator-cloud (merged 10966,11006,11015; main now fb766ac742; merge rc=0)
2026-11-25T00:31:24Z RED prs=11005 main=fb766ac742 integrator-cloud (RED tree 567df30583 prs 1 front=skip: Tests: 65659, Assertions: 232403, Errors: 9, Failures: 2, Deprecations: 4, PHPUnit Deprecations: 1, Notices: 1, )
2026-11-25T00:39:57Z GREEN prs=11062,11090 main=fb766ac742 integrator-cloud (merged 11062,11090; main now 0d540fff55; merge rc=0)
2026-11-25T00:44:25Z RED prs=10005,10513,10631,11016 main=0d540fff55 integrator-cloud (RED tree 7b0825a7e3 prs 3 front=ok: Tests: 65718, Assertions: 232637, Errors: 9, Failures: 2, Deprecations: 4, PHPUnit Deprecations: 1, Notices: 1, Sk)
2026-11-25T00:58:48Z GREEN prs=10005,11016 main=0d540fff55 integrator-cloud (merged 10005,11016; main now 894bdac71c; merge rc=0)
2026-11-25T01:02:57Z RED prs=10513 main=894bdac71c integrator-cloud (RED tree a6ae0a602e prs 1 front=skip: Tests: 65718, Assertions: 232637, Errors: 9, Failures: 2, Deprecations: 4, PHPUnit Deprecations: 1, Notices: 1, )
2026-11-25T01:14:43Z GREEN prs=11046,11072,11100 main=894bdac71c integrator-cloud (merged 11046,11072,11100; main now bebb35ed84; merge rc=0)
2026-11-25T01:25:52Z GREEN prs=10456,11102 main=bebb35ed84 integrator-cloud (merged 10456,11102; main now 6a98afdf59; merge rc=0)
2026-11-25T01:38:12Z GREEN prs=10530,10533,10543,10549 main=6a98afdf59 integrator-cloud (merged 10530,10543; main now 69b48eaf5e; merge rc=0)
2026-11-25T01:50:34Z GREEN prs=11022,11056 main=69b48eaf5e integrator-cloud (merged 11022,11056; main now 9ddfde9dc8; merge rc=0)
2026-11-25T02:03:00Z GREEN prs=10529,10537,10595,11025 main=9ddfde9dc8 integrator-cloud (merged 10529,10595,11025; main now 613a9b807f; merge rc=0)
2026-11-25T02:16:23Z GREEN prs=10395,10554,11045,11047 main=613a9b807f integrator-cloud (merged 10395,10554,11045,11047; main now 0202f3a808; merge rc=0)
2026-11-25T02:29:10Z GREEN prs=11070,11076,11118 main=0202f3a808 integrator-cloud (merged 11070,11076,11118; main now 13bc5dc2f5; merge rc=0)
2026-11-25T02:34:30Z RED prs=11005,11053,11064,11065 main=13bc5dc2f5 integrator-cloud (RED tree 59c6ab67e7 prs 4 front=skip: Tests: 66023, Assertions: 233732, Errors: 9, Failures: 2, Warnings: 1, Deprecations: 4, PHPUnit Deprecations: 1,)
2026-11-25T02:45:58Z GREEN prs=11005,11053,11065 main=13bc5dc2f5 integrator-cloud (merged 11005,11053,11065; main now f7904f9dd7; merge rc=0)
2026-11-25T02:50:20Z RED prs=11064 main=f7904f9dd7 integrator-cloud (RED tree 23375e3a4f prs 1 front=skip: Tests: 66023, Assertions: 233732, Errors: 9, Failures: 2, Deprecations: 4, PHPUnit Deprecations: 1, Notices: 1, )
2026-11-25T03:55:10Z NORESULT prs=11075,11085,11095 main=f7904f9dd7 integrator-cloud (tree b07247e55c deps failed: psalm 7.16.0 lock needs php>=8.3.16, container 8.3.6; vendor installed with --ignore-platform-req=php, retried)
2026-11-25T03:55:10Z GREEN prs=11075,11085,11095 main=f7904f9dd7 integrator-cloud (merged 11075,11085,11095; main now 9d807a8d7f; merge rc=0)
2026-11-25T04:08:28Z GREEN prs=10535,11055,11105,11120 main=9d807a8d7f integrator-cloud (merge rc=0; main now b48bfec939)
2026-11-25T04:20:51Z GREEN prs=10568,11115 main=b48bfec939 integrator-cloud (merge rc=0; main now ee68d246f0)
2026-11-25T04:32:35Z GREEN prs=11088,11125 main=ee68d246f0 integrator-cloud (merge rc=0; main now 28d6ce8f88)
2026-11-25T07:58:18Z NORESULT prs=11059 main=28d6ce8f88 integrator-cloud (tree 45e26b3ba3 suite green, maintainability floor PASS; checker floor NO RESULT: adrvalidator unmeasured, static.developer.overheid.nl refused by this sandbox network policy (Default env allows only package managers + 3 hosts); not retried, deterministic; #11069 build-conflict with #11059)
2026-11-25T08:26:10Z NORESULT prs=none main=28d6ce8f88 integrator-cloud (no tree built: checker floor still cannot reach static.developer.overheid.nl (proxy 403, Default env unchanged); deps also fail on psalm 7.16.0 needing php>=8.3.16 vs 8.3.6; gitleaks not installed. Ready once unblocked: #11059 and #11069 prechecked GREEN but build-conflict with each other)
2026-11-25T09:16:31Z NORESULT prs=11059 main=28d6ce8f88 integrator-cloud (deps failed: php 8.3.6 < psalm 7.16 needs 8.3.16; checker floor host static.developer.overheid.nl still proxy 403; gitleaks absent until go install. Cause: this routine runs in ARCHIVED env 'Default' env_01Wjsu1ZPKwtVve24SGSSQm2 (no setup script, 3 hosts); the fixed env is the other 'Default' env_01YLHY8C83yhz6Fypux5C1nU (unrestricted, setup script). #11069 still build-conflicts with #11059)
2026-11-25T09:42:24Z GREEN prs=11059 main=51f2f1f526 integrator-cloud (merged; tree 84f67697a0; composer via composer-cloud.sh php-version fallback; gitleaks v8.30.0 via go install, apt 8.16 lacks 'dir'; stale cached secretscanning result removed; #11069 build-conflicted with #11059, retried next tree)
2026-11-25T09:48:29Z RED prs=10156,10300,10499 main=51f2f1f526 integrator-cloud (jest initial-data.golden.spec.js EditSource snapshot gains runAs/schedule; suspect #10156; #10451 build-conflict)
2026-11-25T10:01:31Z GREEN prs=10300,10499 main=c6eb5eb60b integrator-cloud (merged; tree a32d701230)
2026-11-25T10:06:55Z RED prs=10156,10523 main=c6eb5eb60b integrator-cloud (same initial-data.golden EditSource snapshot; #10156 again)
2026-11-25T10:19:20Z GREEN prs=10523,10504,10540 main=1e257c721f integrator-cloud (merged)
2026-11-25T10:46:32Z GREEN prs=11023,11071,11081,11112,11122 main=03d2528a7e integrator-cloud (merged)
2026-11-25T11:02:24Z GREEN prs=10547,11020,11064,11074,11084,11087,11091,11097 main=d5dd89eaac integrator-cloud (merged)
2026-11-25T11:17:17Z GREEN prs=11094,11101,11103,11107,11121,11135 main=55f2aa3e63 integrator-cloud (merged)
2026-11-25T11:30:17Z GREEN prs=11104,11123 main=1c939e16cd integrator-cloud (merged)
2026-11-25T11:45:06Z GREEN prs=10508,10550,11096,11134 main=5aa365abba integrator-cloud (merged)
2026-11-25T11:59:33Z GREEN prs=11068,11106,11116,11117,11140,11144 main=76bbb15a14 integrator-cloud (merged)
2026-11-25T12:14:15Z GREEN prs=10516,11079,11126 main=7997381d75 integrator-cloud (merged)
2026-11-25T12:32:17Z GREEN prs=11099,11128,11133,11136,11138,11160,11166 main=2c0aa2063d integrator-cloud (merged)
2026-11-25T12:48:10Z GREEN prs=11021,11093,11137,11139,11143,11147,11149,11161 main=0dc49c78d1 integrator-cloud (merged)
2026-11-25T13:03:40Z GREEN prs=11153,11159,11165,11167,11168,11169,11170 main=03495635ac integrator-cloud (merged)
2026-11-25T13:40:20Z GREEN prs=10537,11163,11173,11177 main=03495635ac integrator-cloud (merged; first run NORESULT deps: psalm 7 vs platform php 8.3, vendor installed with --ignore-platform-req=php)
2026-11-25T13:54:30Z GREEN prs=11172,11178,11182,11183,11187 main=d6c3981f5f integrator-cloud (merged; #11188 conflicted in tree)
2026-11-25T14:08:12Z GREEN prs=11108,11193 main=df7349fe72 integrator-cloud (merged)
2026-11-25T14:27:18Z RED prs=11051,11066,11067 main=d83ef9c562 integrator-cloud (ComponentDefinition/ComponentDependency architecture tests; split)
2026-11-25T14:27:35Z GREEN prs=11051,11066 main=d83ef9c562 integrator-cloud (merged)
2026-11-25T14:31:48Z RED prs=11067 main=2fc34e4540 integrator-cloud (failed-solo: architecture component tests, yaml not regenerated)
2026-11-25T14:46:06Z GREEN prs=11092,11114,11119,11141 main=2fc34e4540 integrator-cloud (merged)
2026-11-25T14:50:28Z RED prs=11171,11176,11181,11185 main=987938d424 integrator-cloud (MagicSearchHandlerRowToEntityTest; suspect #11171)
2026-11-25T15:02:03Z GREEN prs=11176,11181,11185 main=987938d424 integrator-cloud (merged)
2026-11-25T15:06:01Z RED prs=11171 main=1e7c46b1e1 integrator-cloud (failed-solo: MagicSearchHandlerRowToEntityTest)
2026-11-25T15:19:10Z GREEN prs=11129,11142,11180,11186 main=1e7c46b1e1 integrator-cloud (merged)
2026-11-25T15:25:20Z RED prs=11195,11197,11202,11210 main=934a492cf0 integrator-cloud (ComponentDependencyRulesTest edge; no suspect, split)
2026-11-25T15:37:13Z GREEN prs=11195,11197 main=934a492cf0 integrator-cloud (merged)
2026-11-25T17:20:39Z GREEN prs=11215,11190,11202,11212 main=e2cc3a5483 integrator-cloud (merged; NORESULT x2 first: PHP 8.3.6 < psalm's 8.3.16 -> COMPOSER_IGNORE_PLATFORM_REQ=php-64bit; spectral bypassed proxy -> NODE_USE_ENV_PROXY=1)
2026-11-25T17:35:28Z GREEN prs=11124,11171,11219,11220 main=0b78bd2c1a integrator-cloud (merged)
2026-11-25T17:49:55Z GREEN prs=10549,11069,11127 main=e2903df63b integrator-cloud (merged; #11089 conflicted in tree, retried next)
2026-11-25T17:55:03Z RED prs=11152,11199,11201,11208 main=bec7e11e2a integrator-cloud (FlowsDocumentationTest + RoutePostureTest; suspect #11152 new flow node/controller, rebuild without)
2026-11-25T18:07:09Z GREEN prs=11199,11201,11208 main=bec7e11e2a integrator-cloud (merged; #11152 back as single later)
2026-11-25T18:20:16Z GREEN prs=11194,11204,11205,11207 main=cf744dffce integrator-cloud (merged)
2026-11-25T18:33:13Z GREEN prs=10614,11200,11209,11210 main=3035336d9d integrator-cloud (merged)
2026-11-25T18:47:55Z GREEN prs=11217,11152,11206,11216 main=7edd219c7c integrator-cloud (merged)
2026-11-25T18:53:37Z RED prs=10156,11184,11222,11224 main=973cd85b27 integrator-cloud (jest initial-data.golden EditSource snapshot; suspect #10156, rebuild without)
2026-11-25T19:06:30Z GREEN prs=11184,11222,11224,11225 main=973cd85b27 integrator-cloud (merged; #10156 back as single)
2026-11-25T19:11:35Z RED prs=10156 main=0e1d060912 integrator-cloud (failed-solo: initial-data.golden EditSource snapshot)
2026-11-25T19:25:20Z GREEN prs=11067,11198,11229,11230 main=0e1d060912 integrator-cloud (merged)
2026-11-25T19:31:21Z RED prs=11234,11242,11227,11235 main=119f481037 integrator-cloud (jest: QueryConsoleSection imports ESM vue-codemirror6; suspect #11227, rebuild without)
2026-11-25T19:44:21Z GREEN prs=11234,11242,11235 main=119f481037 integrator-cloud (merged; #11227 back as single)
2026-11-25T20:00:08Z GREEN prs=11252,11253,11254,10513 main=458b22618e integrator-cloud (merged)
2026-11-25T20:15:51Z GREEN prs=11262,11113,11145,11213 main=43ba16d948 integrator-cloud (merged)
2026-11-25T20:30:24Z GREEN prs=11237,11239,11214,11223 main=27335744ae integrator-cloud (merged)
2026-11-25T21:48:20Z NORESULT prs=11228,11232,11233,11238,11243,11244,11247,11248 main=292aa09ddf integrator-cloud (deps: php 8.3.6 < psalm 8.3.16; retry with COMPOSER_IGNORE_PLATFORM_REQ=php-64bit)
2026-11-25T22:15:10Z GREEN prs=11228,11232,11233,11238,11243,11244,11247,11248 main=292aa09ddf integrator-cloud (merged; main now 50949d88a4; COMPOSER_IGNORE_PLATFORM_REQ=php-64bit)
2026-11-25T22:21:09Z RED prs=10514,11249,11257,11258,11259,11267 main=50949d88a4 integrator-cloud (TokenCeilingTest x2; suspect #10514, rebuild without; #11089 #11264 build-conflict)
2026-11-25T22:34:49Z GREEN prs=11089,11249,11257,11258,11259,11267 main=50949d88a4 integrator-cloud (merged; main now 1fc51bb3c9; #11264 build-conflict, next tree)
2026-11-25T22:48:37Z GREEN prs=11268,11277,11278,11279,11284 main=1fc51bb3c9 integrator-cloud (merged; main now eeb6c298ca)
2026-11-25T23:00:41Z GREEN prs=11240,11289 main=eeb6c298ca integrator-cloud (merged; main now 64e00061a6)
2026-11-25T23:05:49Z RED prs=11250,10156 main=64e00061a6 integrator-cloud (jest initial-data.golden EditSource snapshot; suspect #10156; #10451 #10526 build-conflict)
2026-11-25T23:18:20Z GREEN prs=11250,10451 main=64e00061a6 integrator-cloud (merged; main now f7cc4367a5; #10526 build-conflict)
2026-11-25T23:36:48Z GREEN prs=11260,11263,11270,11272,11292 main=f7cc4367a5 integrator-cloud (merged; main now 1079b4ab29)
2026-11-25T23:49:31Z GREEN prs=11227,11280,11283,11290 main=1079b4ab29 integrator-cloud (merged; main now 6ecb8625c1)
2026-11-26T00:01:43Z GREEN prs=11287,11293,11310 main=6ecb8625c1 integrator-cloud (merged; main now 99ea152dd5)
2026-11-26T00:13:44Z GREEN prs=11008,11300 main=99ea152dd5 integrator-cloud (merged; main now 99ea152dd5)
2026-11-26T00:19:01Z NOMERGE prs=11008,11300 main=99ea152dd5 integrator-cloud (correction of previous line: merge exit 5, #11300 head moved, nothing merged; rebuilt)
2026-11-26T00:24:34Z GREEN prs=11008,11288,11308 main=99ea152dd5 integrator-cloud (merged; main now 01e805cd5e)
2026-11-26T00:36:20Z GREEN prs=11245,11307 main=01e805cd5e integrator-cloud (merged; main now e07d9e1b14)
2026-11-26T00:49:11Z GREEN prs=11255,11327,11328 main=e07d9e1b14 integrator-cloud (merged; main now a3d3de3e2a)
2026-11-26T01:01:32Z GREEN prs=11265,11275,11313,11322 main=a3d3de3e2a integrator-cloud (merged; main now 32f02f2ec8)
2026-11-26T01:14:26Z GREEN prs=11285,11318,11332 main=32f02f2ec8 integrator-cloud (merged; main now 8b3332a0dd)
2026-11-26T01:25:53Z GREEN prs=11264,11295,11338 main=8b3332a0dd integrator-cloud (merged; main now 53cc7d3aa0)
2026-11-26T01:37:59Z GREEN prs=11294,11320 main=53cc7d3aa0 integrator-cloud (merged; main now d50af8842c)
2026-11-27T05:22:20Z NORESULT prs=10533,11324,11329,11339,11344 main=1abff0ac85 integrator-cloud (suite green, maintainability floor PASS; checker floor NO RESULT: adrvalidator cannot fetch static.developer.overheid.nl, proxy 403 in Default env; nothing merged; #11304 build-conflict)
2026-11-27T06:20:13Z NORESULT prs=none main=1abff0ac85 integrator-cloud (no tree built: static.developer.overheid.nl still proxy 403 in Default env env_018TBEg7 (allowed_hosts empty), checker floor cannot run; same as 05:22 run; ready tree unchanged: #10533 #11324 #11329 #11339 #11344)
2026-11-27T07:20:24Z NORESULT prs=none main=1abff0ac85 integrator-cloud (no tree built: static.developer.overheid.nl still proxy 403 in Default env (allowed_hosts empty, no other environment exists), checker floor cannot run; main unchanged since 05:22; ready tree unchanged: #10533 #11324 #11329 #11339 #11344)
2026-11-27T08:28:00Z GREEN prs=10533,11324,11329,11339,11344 main=1abff0ac85 integrator-cloud (merged; main now 45bf713900; checker floor IMPROVED score 64->92)
2026-11-27T08:39:54Z GREEN prs=11086,11203,11231,11236 main=45bf713900 integrator-cloud (merged; main now bc2133f863)
2026-11-27T08:51:05Z GREEN prs=11241,11246,11251,11256 main=bc2133f863 integrator-cloud (merge exit 6)
2026-11-27T08:51:37Z NOMERGE prs=11241,11246,11251,11256 main=bc2133f863 integrator-cloud (correction of previous line: merge exit 6 was an integrator-side tree.tsv column shift, not a PR fault; nothing merged; rebuilt)
2026-11-27T09:00:45Z GREEN prs=11241,11246,11251,11256 main=bc2133f863 integrator-cloud (merged; main now 0745a707cd)
2026-11-27T09:05:30Z RED prs=10156,11261,11266,11271 main=0745a707cd integrator-cloud (jest initial-data.golden.spec.js EditSource snapshot gains runAs/schedule; suspect #10156 (changes EditSource), rebuilt without it, #10156 back as single)
2026-11-27T09:15:41Z GREEN prs=11261,11266,11271 main=0745a707cd integrator-cloud (merged; main now e422f05fc3)
2026-11-27T09:20:12Z RED prs=10156 main=e422f05fc3 integrator-cloud (solo: jest initial-data.golden EditSource snapshot needs runAs/schedule; plus 1 PHPUnit failure; failed-solo)
2026-11-27T09:25:23Z AUTOPARK prs=11077,11274,11276,11281 main=e422f05fc3 integrator-cloud (AUTOPARK openregister#11077 sbom: package-lock.json changed without sbom.cdx.json; rebuilt without it)
2026-11-27T09:35:40Z GREEN prs=11274,11276,11281,11282 main=e422f05fc3 integrator-cloud (merged; main now 1350f36472)
2026-11-27T09:45:13Z GREEN prs=11291,11296,11297,11298 main=1350f36472 integrator-cloud (merged; main now 57937da5f4)
2026-11-27T09:56:14Z GREEN prs=11299,11300,11301,11302 main=57937da5f4 integrator-cloud (merged; main now 43712f6170)
2026-11-27T10:06:08Z GREEN prs=11303,11304,11306,11309 main=43712f6170 integrator-cloud (merged; main now 41bcdd4ee4)
2026-11-27T10:16:14Z GREEN prs=11330,11311,11312,11315 main=41bcdd4ee4 integrator-cloud (merged; main now ac5887d342)
2026-11-27T10:26:01Z GREEN prs=11340,11146,11316,11319 main=ac5887d342 integrator-cloud (merged; main now 8f20042521)
2026-11-27T10:36:18Z GREEN prs=11321,11323,11325,11331 main=8f20042521 integrator-cloud (merged; main now 2c5e019ef0)
2026-11-27T10:46:11Z GREEN prs=11370,10514,11191,11286 main=2c5e019ef0 integrator-cloud (merged; main now aee2dbe871)
2026-11-27T10:55:49Z GREEN prs=11314,11326,11334,11335 main=aee2dbe871 integrator-cloud (merged; main now 2bb26b5dd0)
2026-11-27T11:05:38Z GREEN prs=11336,11337,11341,11342 main=2bb26b5dd0 integrator-cloud (merged; main now 3405cc7b52)
2026-11-27T11:10:36Z RED prs=11343,11346,11347,11348 main=3405cc7b52 integrator-cloud (SystemOperationContextBoundaryTest: new runAsSystem caller FilinqPolicyImporter; suspect #11346, rebuilt without it)
2026-11-27T11:20:30Z GREEN prs=11343,11347,11348 main=3405cc7b52 integrator-cloud (merged; main now c2f01e11e5)
2026-11-27T11:24:03Z RED prs=11346 main=c2f01e11e5 integrator-cloud (solo: SystemOperationContextBoundaryTest pins runAsSystem callers, FilinqPolicyImporter not in ALLOWED; failed-solo)
2026-11-27T12:13:53Z NORESULT prs=11352,11353,11371,11372 main=c2f01e11e5 integrator-cloud (deps failed: container PHP 8.3.6 < psalm's ~8.3.16; retried with COMPOSER_IGNORE_PLATFORM_REQ=php-64bit,php)
2026-11-27T12:13:57Z GREEN prs=11352,11353,11371,11372 main=c2f01e11e5 integrator-cloud (merged; main now fb25d44783)
2026-11-27T12:25:49Z GREEN prs=11354,11373 main=fb25d44783 integrator-cloud (merged; main now 99cfb73d4b)
2026-11-27T12:38:13Z GREEN prs=11355,11356,11358,11369 main=99cfb73d4b integrator-cloud (merged; main now 2d1be742bb)
2026-11-27T12:43:35Z AUTOPARK prs=11077 main=2d1be742bb integrator-cloud (sbom: package-lock.json changed without sbom.cdx.json)
2026-11-27T13:06:47Z GREEN prs=10260,11350 main=2d1be742bb integrator-cloud (merged; main now 4c5375eed4)
2026-11-27T13:11:55Z RED prs=11346,11374 main=4c5375eed4 integrator-cloud (4 jest suites fail to run; suspect #11374 changes package.json/package-lock.json, rebuilt without it)
2026-11-27T13:22:35Z GREEN prs=11346 main=4c5375eed4 integrator-cloud (merged; main now 63718e5e55)
2026-11-27T13:35:47Z GREEN prs=11345,11351,11375 main=63718e5e55 integrator-cloud (merged; main now da567fd60e)
2026-11-27T13:42:36Z AUTOPARK prs=11374 main=da567fd60e integrator-cloud (sbom: package-lock.json changed without sbom.cdx.json)
2026-11-27T14:05:56Z GREEN prs=11377 main=da567fd60e integrator-cloud (merged; main now 78a1b9c8ba)
2026-11-27T14:48:19Z GREEN prs=11376,11378 main=78a1b9c8ba integrator-cloud (merged; main now b15abef5a0)
2026-11-27T15:02:57Z RED prs=10156 main=b15abef5a0 integrator-cloud (solo, others build-conflicted with it: jest initial-data.golden snapshot again; failed-solo)
2026-11-27T15:16:00Z GREEN prs=10515 main=b15abef5a0 integrator-cloud (merged; 10526,11146,11191 build-conflicted with it; main now 9b2a665d5d)
2026-11-27T15:29:24Z GREEN prs=11286,11374 main=9b2a665d5d integrator-cloud (merged; main now 7e4effd9e2)
2026-11-27T16:12:13Z GREEN prs=11379,11380,11381 main=7e4effd9e2 integrator-cloud (merged; deps needed --ignore-platform-req=php for psalm 7.16 on PHP 8.3.6; main now 4be455ccbd)
2026-11-27T16:37:51Z RED prs=10156,11191 main=4be455ccbd integrator-cloud (jest initial-data.golden EditSource snapshot; suspect 10156 touches EditSource; 11146 build-conflicted)
2026-11-27T16:47:42Z GREEN prs=11146 main=4be455ccbd integrator-cloud (merged; 11191 build-conflicted with it; main now 73be975b7e)
2026-11-27T16:59:34Z GREEN prs=11349 main=73be975b7e integrator-cloud (merged; main now 73be975b7e)
2026-11-27T16:59:41Z CORRECTION prs=11349 main=73be975b7e integrator-cloud (previous line wrong: merge exit 5, head moved during test, NOT merged; reselecting)
2026-11-27T17:44:22Z RED prs=10156,11191,11349 main=73be975b7e integrator-cloud (jest initial-data.golden EditSource snapshot again; suspect 10156; 10526 build-conflicted)
2026-11-27T17:53:35Z GREEN prs=10526,11349 main=73be975b7e integrator-cloud (merged; 11191 build-conflicted, 10156 suspect; main now 957cb680b6)
2026-11-27T18:03:49Z GREEN prs=11382,11383 main=957cb680b6 integrator-cloud (merged; main now d79b3fe0da)
2026-11-27T18:36:32Z GREEN prs=11384 main=d79b3fe0da integrator-cloud (merged; main now f3f348645c)
2026-11-28T09:42:41Z NORESULT prs=11191,11385 main=f3f348645c integrator-cloud (tree a4b977f1ce suite green after retry (first run raced the background composer install), maintainability floor PASS; checker floor NO RESULT: adrvalidator cannot fetch static.developer.overheid.nl, proxy 403 in Default env (allowed_hosts empty); nothing merged; deterministic, other trees not tried; remaining clean candidate #10156 solo; #11035 #11148 #11317 conflict with main)
2026-11-28T10:14:27Z GREEN prs=11191,11385 main=f3f348645c integrator-cloud (merged per PR after tree push refused by ruleset; main now a7954d1370; checker floor IMPROVED score 64->92 with full network)
2026-11-28T10:47:05Z GREEN prs=10156 main=a7954d1370 integrator-cloud (merge rc=0; main now 4457d81ae9)
2026-11-28T11:07:40Z GREEN prs=11386 main=4457d81ae9 integrator-cloud (merge rc=0; main now 0c8ee25a07)
2026-11-28T11:46:19Z GREEN prs=11387 main=0c8ee25a07 integrator-cloud (merge rc=0; main now 00871f9cae)
2026-11-28T12:32:13Z GREEN prs=11388,11389 main=00871f9cae integrator-cloud (merge rc=5; main now 00871f9cae)
2026-11-28T12:41:16Z GREEN prs=11388 main=00871f9cae integrator-cloud (merge rc=0; main now 9d6c98af8a; earlier tree with 11389 hit HEAD-MOVED)
2026-11-28T14:55:37Z GREEN prs=11389 main=9d6c98af8a integrator-cloud (merge rc=0; main now 7e56dc9942; first run RED only because composer-patches did not apply in this sandbox's vendor after a transient psalm fetch failure, patches applied by hand, rerun GREEN)
2026-11-28T15:26:38Z IDLE prs= main=7e56dc9942 integrator-cloud (3 idle cycles: 9781 failed-solo at head; 11035 11148 11317 conflict with main)
2026-11-28T16:44:24Z GREEN prs=11390 main=7e56dc9942 integrator-cloud (merge rc=0 via per-PR fallback; main now 334bf56d3a; checker floor IMPROVED 64->92; 9781 failed-solo at head; 11035 11148 11317 conflict with main)
2026-11-28T17:01:53Z GREEN prs=11391,11392 main=334bf56d3a integrator-cloud (merge rc=0 via per-PR fallback; main now c5e5801803)
2026-11-28T17:30:16Z IDLE prs= main=c5e5801803 integrator-cloud (3 idle cycles: 9781 failed-solo at head; 11035 11148 11317 conflict with main)
2026-11-28T18:43:16Z GREEN prs=11393 main=c5e5801803 integrator-cloud (merge rc=0 via per-PR fallback; main now 1c11ec7526; first run NORESULT: corrupt composer vcs cache for php-di/invoker, cleared, rerun GREEN)
2026-11-28T19:05:01Z GREEN prs=11394 main=1c11ec7526 integrator-cloud (merge via per-PR fallback; main now 4d96808dd7)
2026-11-28T19:47:15Z GREEN prs=11395 main=4d96808dd7 integrator-cloud (merge via per-PR fallback; main now 31cf3a2a82; 3 idle cycles before it: 9781 failed-solo at head; 11035 11148 11317 conflict with main)
2026-11-28T20:11:50Z GREEN prs=10640,11396 main=31cf3a2a82 integrator-cloud (merge via per-PR fallback; main now 90e8e364d8)
2026-11-28T21:09:11Z GREEN prs=11397 main=90e8e364d8 integrator-cloud (merge via per-PR fallback; main now dac1205c61; container restarted once mid-idle, resumed)
2026-11-28T21:33:14Z GREEN prs=11398 main=dac1205c61 integrator-cloud (merge via per-PR fallback; main now dc43417a1a)
2026-11-28T22:03:50Z IDLE prs= main=dc43417a1a integrator-cloud (3 idle cycles: 9781 failed-solo at head; 11035 11148 11317 conflict with main; session end)
2026-11-28T22:52:08Z GREEN prs=11403 main=dc43417a1a integrator-cloud (merge via per-PR fallback; main now bb351e6e40; 2 idle cycles before it: 9781 failed-solo at head; 11035 11148 11317 conflict with main)
2026-11-28T23:04:40Z GREEN prs=11399,11400 main=bb351e6e40 integrator-cloud (merge via per-PR fallback; main now 358337a165)
2026-11-28T23:16:48Z GREEN prs=11405 main=358337a165 integrator-cloud (merge via per-PR fallback; main now 447d8c4749)
2026-11-28T23:35:41Z GREEN prs=11406,11408 main=447d8c4749 integrator-cloud (merge rc=0 via per-PR fallback; main now e5049f89a2)
2026-11-28T23:49:56Z RED prs=11407,11411 main=e5049f89a2 integrator-cloud (ComponentDependencyRulesTest: new Files->Core edge in TagCaller.php added by 11407; rebuilding 11411 alone, 11407 back as single-PR tree)
2026-11-28T23:50:56Z GREEN prs=11411 main=e5049f89a2 integrator-cloud (merge rc=0 via per-PR fallback; main now 106dab9ec7)
2026-11-28T23:55:17Z RED prs=11407 main=106dab9ec7 integrator-cloud (solo: ComponentDependencyRulesTest, TagCaller.php Files->Core edge; failed-solo)
2026-11-29T00:07:34Z GREEN prs=11402,11404,11409,11412 main=106dab9ec7 integrator-cloud (merge rc=0 via per-PR fallback; main now a790e41729)
2026-11-29T00:21:27Z GREEN prs=11401,11414 main=a790e41729 integrator-cloud (merge rc=0 via per-PR fallback; main now a55c08268c)
2026-11-29T00:46:18Z IDLE prs= main=a55c08268c integrator-cloud (3 idle cycles: 9781 11407 failed-solo at head; 11035 11148 11317 conflict with main; session end)
2026-11-29T01:18:21Z GREEN prs=11413,11415 main=a55c08268c integrator-cloud (merge rc=0 via per-PR fallback; main now b8eacc548d)
2026-11-29T01:23:18Z RED prs=11221,11417,11418 main=b8eacc548d integrator-cloud (blame: 11221 TransitionInputPaths.php no component-map row; 11417 v1 URLs vs ObjectServiceSaveObjectGolden/TaskServiceWriteGuardGolden; suspects go solo)
2026-11-29T01:34:35Z GREEN prs=11418 main=b8eacc548d integrator-cloud (merge via per-PR fallback; main now fddaa7e043)
2026-11-29T01:39:28Z RED prs=11221 main=fddaa7e043 integrator-cloud (solo: ComponentDefinitionTest x3 + ComponentDependencyRulesTest, TransitionInputPaths.php has no component-map.csv row; failed-solo)
2026-11-29T01:55:40Z GREEN prs=11077,11407,11417,11419 main=fddaa7e043 integrator-cloud (merge rc=0 via per-PR fallback; main now 77cdfcecd0)
2026-11-29T02:07:55Z GREEN prs=11221,11416 main=77cdfcecd0 integrator-cloud (merge via per-PR fallback; main now 964e091d82; ExampleSetTalkStore failure is sandbox-inherited)
2026-11-29T02:21:29Z GREEN prs=11420 main=964e091d82 integrator-cloud (merge via per-PR fallback; main now 31da83d3df)
2026-11-29T02:53:51Z GREEN prs=11422 main=31da83d3df integrator-cloud (merge via per-PR fallback; main now e60aaed497)
2026-11-29T03:06:02Z GREEN prs=11421 main=e60aaed497 integrator-cloud (merge via per-PR fallback; main now 8684c04deb)
2026-11-29T03:28:16Z GREEN prs=11423 main=8684c04deb integrator-cloud (merge via per-PR fallback; main now 0ca6ad78aa)
2026-11-29T03:40:24Z GREEN prs=11424 main=0ca6ad78aa integrator-cloud (merge rc=0 via per-PR fallback; main now 66f42d9861)
2026-11-29T04:05:41Z RED prs=11425 main=66f42d9861 integrator-cloud (solo; failed-solo)
2026-11-29T04:38:12Z GREEN prs=11426 main=66f42d9861 integrator-cloud (merge rc=0 via per-PR fallback; main now b88a194107)
2026-11-29T04:48:43Z IDLE prs= main=b88a194107 integrator-cloud (session end after ~4h; 9781 11221? no: 9781 11425 failed-solo at head; 11035 11148 11317 conflict with main)
2026-11-29T05:18:55Z GREEN prs=11427,11428 main=b88a194107 integrator-cloud (merge rc=0 via per-PR fallback; main now d822d27ac4)
2026-11-29T05:57:47Z GREEN prs=11425 main=d822d27ac4 integrator-cloud (solo, new head 90b95e46; merge rc=0; main now 2127775d04)
2026-11-29T06:36:19Z GREEN prs=11430 main=2127775d04 integrator-cloud (merge rc=0; main now 8ad5c65fc1)
2026-11-29T06:58:52Z GREEN prs=11429,11431 main=8ad5c65fc1 integrator-cloud (merge rc=6; main now e61f4459cf)
2026-11-29T07:19:42Z GREEN prs=11431,11433 main=e61f4459cf integrator-cloud (merge rc=0; main now f2a38f3a80)
2026-11-29T07:40:26Z GREEN prs=11434 main=f2a38f3a80 integrator-cloud (merge rc=0; main now 9654da79fa)
2026-11-29T08:00:58Z GREEN prs=11432 main=9654da79fa integrator-cloud (merge rc=0; main now 73904a8aa8)
2026-11-29T08:50:42Z GREEN prs=11436 main=73904a8aa8 integrator-cloud (merge rc=0; main now 4d4208e1c2)
2026-11-29T09:42:25Z GREEN prs=11435 main=4d4208e1c2 integrator-cloud (merge rc=0 via per-PR fallback; main now 2de93b9ee8)
2026-11-29T09:54:25Z GREEN prs=11437 main=2de93b9ee8 integrator-cloud (merge via per-PR fallback; main now 232b9774e2)
2026-11-29T17:16:56Z GREEN prs=11443 main=232b9774e2 integrator-cloud (merge via per-PR fallback; main now ac28fe0826)
2026-11-29T18:31:58Z GREEN prs=11446 main=ac28fe0826 integrator-cloud (merge rc=0; main now 2a61daffb3)
2026-11-29T18:50:55Z GREEN prs=11451 main=2a61daffb3 integrator-cloud (merge rc=0; main now abdb1d7d8e)
2026-11-29T23:20:25Z GREEN prs=11317,11439,11440,11441,11442,11444,11445,11447 main=abdb1d7d8e integrator-cloud (merge via per-PR fallback; main now 9157c13042)
2026-11-29T23:38:48Z GREEN prs=11449,11452,11453,11455,11456,11457,11460,11463 main=9157c13042 integrator-cloud (merge via per-PR fallback; main now 12774b4cc4)
2026-11-30T03:49:27Z GREEN prs=11438,11450,11458,11462,11464,11465,11467 main=12774b4cc4 integrator-cloud (merge via per-PR fallback; #11466 tree-conflict, retried next; main now 94965f744d)
2026-11-30T04:04:59Z GREEN prs=11454,11468,11469,11471,11472,11473,11474 main=94965f744d integrator-cloud (merge via per-PR fallback; #11459 tree-conflict, retried next; main now 333b35d192)
2026-11-30T04:18:58Z GREEN prs=11475,11476,11477,11478,11480,11482,11484 main=333b35d192 integrator-cloud (merge via per-PR fallback; #11481 tree-conflict, retried next; main now 0c83f093b3)
2026-11-30T04:32:41Z GREEN prs=11485,11486,11487,11489,11490 main=0c83f093b3 integrator-cloud (merge via per-PR fallback; #11488 tree-conflict, retried next; main now a163b86425)
2026-11-30T04:44:41Z GREEN prs=11466,11493 main=a163b86425 integrator-cloud (merge via per-PR fallback; main now 672d88522c)
2026-11-30T04:58:29Z GREEN prs=11492,11495,11497,11500 main=672d88522c integrator-cloud (merge via per-PR fallback; main now c13f5c9cdc)
2026-11-30T05:11:25Z GREEN prs=11459,11501,11502 main=c13f5c9cdc integrator-cloud (merge via per-PR fallback; main now 209b330297)
2026-11-30T05:24:17Z GREEN prs=11488,11496,11499 main=209b330297 integrator-cloud (merge via per-PR fallback; main now aea9823d60)
2026-11-30T05:35:44Z GREEN prs=11481,11494 main=aea9823d60 integrator-cloud (merge via per-PR fallback; main now 43db8a4344)
2026-11-30T06:12:02Z AUTOPARK prs=11498 main=43db8a4344 integrator-cloud (sbom: package-lock.json changed without sbom.cdx.json; tree empty without it)
2026-11-30T06:34:00Z GREEN prs=11491,11504 main=43db8a4344 integrator-cloud (merge via per-PR fallback; main now 8bd07da80f)
2026-11-30T06:45:10Z GREEN prs=11509 main=8bd07da80f integrator-cloud (merge via per-PR fallback; main now 76d5734ce6)
2026-11-30T06:58:21Z GREEN prs=11508 main=76d5734ce6 integrator-cloud (merge via per-PR fallback; main now b79ac65ed0)
2026-11-30T07:10:05Z GREEN prs=11505 main=b79ac65ed0 integrator-cloud (merge via per-PR fallback; 1 inherited sandbox failure ExampleSetTalkStoreBehaviourTest excused; main now 5a4bdd32a5)
2026-11-30T08:01:05Z GREEN prs=11510,11512 main=5a4bdd32a5 integrator-cloud (merge via per-PR fallback; gitleaks go-install build timed out the 120 s checker scan twice, release binary fixed it; main now 7cfe729a20)
2026-11-30T08:24:11Z AUTOPARK prs=11518 main=7cfe729a20 integrator-cloud (sbom: package-lock.json changed without sbom.cdx.json)
2026-11-30T08:24:11Z GREEN prs=11514,11516,11517 main=7cfe729a20 integrator-cloud (merge via per-PR fallback; main now bf7f5b902c)
2026-11-30T13:25:00Z GREEN-REBUILD prs=11470,11269,11479,11498 main=bf7f5b902c integrator-cloud (green, main moved to 33a58eda8e before merge; reselected)
2026-11-30T13:29:40Z GREEN prs=11470,11524 main=33a58eda8e integrator-cloud (merge via per-PR fallback; main now b0c328ada2)
2026-11-30T13:41:41Z GREEN prs=11511,11513,11521 main=b0c328ada2 integrator-cloud (merge via per-PR fallback; main now fcb532cc35)
2026-11-30T13:53:15Z GREEN prs=11515,11522 main=fcb532cc35 integrator-cloud (merge via per-PR fallback; main now dbab0d4695)
2026-11-30T14:08:55Z GREEN prs=11526,11269,11479,11498 main=dbab0d4695 integrator-cloud (merge via per-PR fallback; main now 72de34bbf8)
2026-11-30T14:23:30Z GREEN prs=11518,11519,11520,11525 main=72de34bbf8 integrator-cloud (merge via per-PR fallback; main now a0ee811b2e)
2026-11-30T14:37:19Z PARTIAL prs=11527,11529,11531,11532 main=a0ee811b2e integrator-cloud (GREEN; #11527 merged; #11529,#11530,#11534 squash-merged to main by rubenvdlinde at 14:35-14:36Z outside the integrator, so #11529's post-check (ALERT-POSTCHECK) stopped the tree; #11531,#11532 not merged, retried next; main now ca9d8d15e2)
2026-12-01T04:31:35Z RED prs=11531,11532,11533,11535 main=23b20142e6 integrator-cloud (no PR to blame: all 9 failures are on main itself; 6 match inherited.re (ReservedColumnNames MariaDB lex.h 404, ExampleSetTalkStore), 3 are a main regression from #11537 (merged by hand 30 Nov 16:48Z): D1InterfaceBindings RegisterMapper, HubClasses ObjectService 11>10, BuiltinIntegrationServicesTable wiring hash; all 3 pass at 9e2a631df5~1. Nothing can land until main is fixed)
2026-12-01T06:05:17Z GREEN-REBUILD prs=11131,11531,11532,11538 main=23b20142e6 integrator-cloud (green; #11131 parked meanwhile by another lane; rebuilt without it)
2026-12-01T06:15:04Z GREEN prs=11531,11532,11533,11538 main=23b20142e6 integrator-cloud (merge via per-PR fallback; #11538 fixes main red since #11537; 1 inherited sandbox failure excused; main now b82f384cf7)
2026-12-01T07:31:39Z GREEN-MOOT prs=11540 main=3766693c7a integrator-cloud (green, but #11540 was squash-merged to main outside the integrator at 07:24Z (c33b0ee615), as #11539 was at 06:47Z; nothing to merge)
2026-12-01T08:38:30Z GREEN prs=11541 main=c33b0ee615 integrator-cloud (merge via per-PR fallback; main now ad8c410d91)
2026-12-01T09:09:36Z GREEN prs=11542 main=ad8c410d91 integrator-cloud (merge via per-PR fallback; main now 6c3a727aaa)
2026-12-01T09:21:22Z GREEN prs=11544 main=6c3a727aaa integrator-cloud (merge via per-PR fallback; main now 541b090da2)
2026-12-01T10:50:18Z GREEN prs=11545 main=541b090da2 integrator-cloud (merge via per-PR fallback; main now e62d5c21a6)
2026-12-01T11:20:31Z GREEN prs=11543 main=e62d5c21a6 integrator-cloud (merge via per-PR fallback; main now 7faaa7fa68)
2026-12-01T12:10:33Z GREEN prs=11130,11131,11523,11535 main=7faaa7fa68 integrator-cloud (merge via per-PR fallback; RED prechecks dated from when main was red; main now e363627ff4)
2026-12-01T13:08:24Z GREEN prs=11546 main=f5b03f3b65 integrator-cloud (merge via per-PR fallback; main now 03ba5e730d)
2026-12-01T13:21:54Z GREEN prs=11548 main=03ba5e730d integrator-cloud (merge via per-PR fallback; main now 37e32a6f38)
2026-12-01T13:43:12Z GREEN prs=11151 main=37e32a6f38 integrator-cloud (merge via per-PR fallback; main now 758180eec3)
