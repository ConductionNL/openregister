# Checking a prototype branch (dd-5, 30 Dec 2026)

`check-branch.sh <pr> <branch> <base>` checks out the branch in a worktree at
`$S/ncroot/apps/tables` (vendor and node_modules symlinked from a proto/base clone with
`COMPOSER_ALLOW_SUPERUSER=1 composer install` and `npm ci`), takes the files the branch
adds or changes since its merge-base with the PR base, and prints one line: php -l,
psalm on the touched PHP, eslint on the touched src files (with the same files'
error count at the merge-base, so inherited errors are told apart), each touched
unit test file on its own with TEST_MODE=local, and `npm run build`.

`autoload.php` goes to `$S/ncroot/tests/autoload.php`: it loads the clone's vendor,
the release tree's 3rdparty and lib autoloaders, OCP from /opt/nextcloud-35/lib/public,
and the worktree's own lib/ and tests/ first. Test files that need a full server
(`Class "OC" not found`, `Test\TestCase`) are counted as needs-server, not failing.
