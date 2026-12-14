
## 2026-12-14T03:43:30Z cx-5 (pool)
- pcov IS available in the cloud sandbox: `apt-get install -y php8.3-pcov` (sury repo), then `php -d pcov.enabled=1 -d pcov.directory=lib vendor/bin/phpunit ...`. Earlier "nothing measurable without pcov" no longer holds.
- Composer: `bash ~/st/bin/composer-cloud.sh <checkout>` worked in ~30 s.
- `phpunit-unit.xml` needs a real Nextcloud at ../../../lib/base.php (bootstrap error otherwise). `phpunit-unit-local.xml` runs bare (86k tests, ~30 min with pcov) but its Doctrine DBAL stubs lack getDatabasePlatform/getNativeConnection/executeStatement, so ~820 tests error and every class they cover reads as 0% (DbalListClauses, ReadOnlyReadScope, RetentionDryRunCommand, LeafRenderModeParity, PublicLinkedEvents, SequenceMapper, ... all DO have tests). That clover is not a usable gap list.
- No lib class with executable code is unreferenced by tests/Unit (45 unreferenced files, all interfaces / FieldTypes constant maps / one readonly DTO).
- NEXT (whoever takes this lane): `cp -a /opt/nextcloud-34 ~/nextcloud`, `ln -s <or checkout> ~/nextcloud/apps/openregister`, run `phpunit -c phpunit-unit.xml --coverage-clover` from the app dir in the background (~30-40 min), then take the files with the most uncovered statements from that clover. Start it first thing so it finishes within the run.
