#!/bin/bash
# usage: slice.sh Dir branchsuffix  (run from ~/keepiq with the branch already holding the converted tests, or fresh)
d=$1; b=$2; cd ~/keepiq
git checkout -q main 2>/dev/null; git checkout -q tests 2>/dev/null
git checkout -q -B feature/2733/phpunit-13-clean-$b main || exit 1
SP=/tmp/claude-0/-home-user/b7fc8e98-c09a-5ad4-ae0a-812229848d35/scratchpad
python3 $SP/stubify.py $(find tests/Unit/$d -name '*.php') >/dev/null
python3 $SP/attr.py tests/Unit/$d >/dev/null
r=$(vendor/bin/phpunit --no-coverage --colors=never -c phpunit-unit.xml tests/Unit/$d --display-notices --display-deprecations 2>&1 | tail -3 | tr '\n' ' ')
echo "$d: $r"; git diff --stat | tail -1
