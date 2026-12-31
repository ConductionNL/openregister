# A refused example set install is not listed as installed

## Why

An install first makes its prerequisites ready: it imports the OpenRegister registers the set requires and creates
the cast's organisations the instance lacks, and records both on the set's install record. Only then does it check
the set and refuse it, for example because cast accounts already exist and are not adopted. The refused install
writes no account, group or object, but the record is no longer empty, and `example-set:list` (and the admin API's
`loaded`) read any non-empty record as installed. On 29 Dec 2026 launchpad CI trusted `kvk (installed)` after a
refused install and failed far from the cause.

## What changes

- The install record answers `isInstalled()`: true only when a part other than the prerequisites (`registers`,
  `organisations`) holds something.
- `example-set:list` reads a set as installed only through `isInstalled()`. A set that holds only prerequisites reads
  `not installed, prerequisites kept: registers <slugs>; organisations created: <n>`, so what a refused install left
  is reported, and `example-set:remove` still takes it away.
- The admin API's `loaded` flag uses the same answer.
- The install command already exits non-zero on a refusal; that stays.

The prerequisites stay recorded on purpose: remove needs the record to take the imported registers away again.

## Impact

- `lib/Service/ExampleSet/ExampleSetRecord.php`, `ExampleSetRecordInterface.php`, `ExampleSetAdminService.php`
- `lib/Command/ExampleSetListCommand.php`
