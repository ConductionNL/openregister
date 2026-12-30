#!/bin/bash
SP=/tmp/claude-0/-home-user/b7fc8e98-c09a-5ad4-ae0a-812229848d35/scratchpad
o=$($SP/slice.sh $1 $2 | head -1); echo "$o"
if echo "$o" | grep -q "OK, but there were issues! Tests: [0-9]*, Assertions: [0-9]*, PHPUnit Deprecations: 2\.\|PHPUnit Deprecations: 2, Skipped: [0-9]*\.\s*$"; then $SP/pr.sh $1 $2 $3; else echo "NEEDS WORK $1"; fi
