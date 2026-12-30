#!/bin/bash
d=$1; b=$2; lc=$3; cd ~/keepiq
git add -A tests && git commit -qm "test($lc): mocks without expectations become stubs

Mocks that never get an expectation are created with createStub, a with()
on a stub's method becomes a willReturnMap or willReturnCallback, and the
fixtures that share a mock between tests allow mocks without expectations.
The $d tests report no PHPUnit notices or deprecations of their own." && git push -q origin HEAD 2>&1 | grep -i "error\|fatal"
gh api -X POST repos/ConductionNL/keepiq/pulls -f head=feature/2733/phpunit-13-clean-$b -f base=main -f title="test($lc): the $d tests report no PHPUnit notices or deprecations (slice of #2733)" -F draft=false -f body="Mocks in tests/Unit/$d that never get an expectation are now stubs. A \`with()\` on a stub's method became a \`willReturnMap\` or \`willReturnCallback\`, and fixtures that share one mock between tests carry \`#[AllowMockObjectsWithoutExpectations]\`.

The directory runs with 0 notices and 0 deprecations of its own. The two PHPUnit runner deprecations (the \`depends\` execution order and the XML schema) come from the configuration.

Refs ConductionNL/keepiq#2733
Spec: none, no behaviour change
Worker: cc-5" --jq .html_url
