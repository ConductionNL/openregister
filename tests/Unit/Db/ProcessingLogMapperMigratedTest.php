<?php

/**
 * The processing log mapper against the table the app's migrations create.
 *
 * The register-of-processing services mock this mapper, so its queries only
 * ran on mocked query builders. The subject match is a LIKE over the stored
 * JSON list of subjects, which only real SQL against the real encoding can
 * check. These tests run the readers as SQL on the migrated
 * `openregister_processing_log` table: a subject's entries (single-subject
 * columns or one element of a list entry, narrowed to that subject), the
 * listing with column and subject filters, read scope (period, organisation,
 * confidential), counts per activity, and the retention delete.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ProcessingLog\ProcessingLogSubject;
use OCA\OpenRegister\Db\ProcessingLogEntry;
use OCA\OpenRegister\Db\ProcessingLogMapper;
use OCA\OpenRegister\Db\ProcessingLogReadScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ProcessingLogMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLog\ProcessingLogSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ProcessingLogMapperMigratedTest extends TestCase {

	private ProcessingLogMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_processing_log']);
		$this->mapper = new ProcessingLogMapper(db: $database->idbConnection());

		// [actor (label), activity, created, subject type, subject value, subject list, organisation, confidential, register].
		$rows = [
			['e-1', 'act-1', '2026-12-01 09:00:00', 'bsn', '999990019', null, 'org-1', false, '1'],
			['e-2', 'act-1', '2026-12-02 09:00:00', null, null, [['type' => 'bsn', 'value' => '999990020'], ['type' => 'bsn', 'value' => '999990019']], 'org-1', false, '1'],
			['e-3', 'act-2', '2026-12-03 09:00:00', 'bsn', '999990020', null, 'org-2', false, '2'],
			['e-4', 'act-2', '2026-12-04 09:00:00', 'bsn', '999990019', null, 'org-1', true, '1'],
			['e-5', 'act-1', '2026-12-05 09:00:00', 'kvk', '999990019', null, 'org-1', false, '1'],
		];
		foreach ($rows as [$actor, $activity, $created, $type, $value, $list, $organisation, $confidential, $register]) {
			$entry = new ProcessingLogEntry();
			$entry->setActor($actor);
			$entry->setActivityId($activity);
			$entry->setCreated(new DateTime($created));
			$entry->setSubjectIdType($type);
			$entry->setSubjectIdValue($value);
			$entry->setSubjectIds($list);
			$entry->setObjectUuids($list === null ? null : ['obj-1', 'obj-2']);
			$entry->setOrganisationId($organisation);
			$entry->setConfidential($confidential);
			$entry->setRegisterId($register);
			$this->mapper->insert($entry);
		}
	}//end setUp()

	/**
	 * The labels of the given entries, in the order they came back.
	 *
	 * @param ProcessingLogEntry[] $entries The entries.
	 *
	 * @return string[]
	 */
	private static function actors(array $entries): array {
		return array_map(static fn (ProcessingLogEntry $entry): string => (string) $entry->getActor(), $entries);
	}//end actors()

	/**
	 * A subject's entries oldest first: its own rows and list rows naming it, never another type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-confidential-activity-entries-are-fg-only
	 */
	public function testFindForSubject(): void {
		$subject = new ProcessingLogSubject(type: 'bsn', value: '999990019');

		$found = $this->mapper->findForSubject(subject: $subject);
		$this->assertSame(['e-1', 'e-2'], self::actors($found));

		// The list entry is narrowed to the asked subject, its other subjects and objects dropped.
		$this->assertSame([['type' => 'bsn', 'value' => '999990019']], $found[1]->getSubjectIds());
		$this->assertSame('999990019', $found[1]->getSubjectIdValue());
		$this->assertNull($found[1]->getObjectUuids());
		$this->assertNull($found[0]->getSubjectIds());

		$this->assertSame(['e-1', 'e-2', 'e-4'], self::actors($this->mapper->findForSubject(subject: $subject, scope: new ProcessingLogReadScope(includeConfidential: true))));
		$this->assertSame(['e-2'], self::actors($this->mapper->findForSubject(subject: $subject, scope: new ProcessingLogReadScope(from: new DateTime('2026-12-02 09:00:00'), to: new DateTime('2026-12-04 09:00:00')))));
		$this->assertSame(['e-1', 'e-2'], self::actors($this->mapper->findForSubject(subject: $subject, scope: new ProcessingLogReadScope(to: new DateTime('2026-12-02 09:00:00'), includeConfidential: true))));
		$this->assertSame(['e-2', 'e-3'], self::actors($this->mapper->findForSubject(subject: new ProcessingLogSubject(type: 'bsn', value: '999990020'))));
		$this->assertSame(['e-3'], self::actors($this->mapper->findForSubject(subject: new ProcessingLogSubject(type: 'bsn', value: '999990020'), scope: new ProcessingLogReadScope(organisationId: 'org-2'))));
	}//end testFindForSubject()

	/**
	 * Insert fills uuid, creation time and object count.
	 *
	 * @return void
	 */
	public function testInsertFillsDefaults(): void {
		$entry = $this->mapper->findForSubject(subject: new ProcessingLogSubject(type: 'kvk', value: '999990019'))[0];

		$this->assertSame(36, strlen((string) $entry->getUuid()));
		$this->assertSame(1, $entry->getObjectCount());

		$blank = new ProcessingLogEntry();
		$blank->setActivityId('act-3');
		$blank->setObjectCount(null);
		$this->assertSame(1, $this->mapper->insert($blank)->getObjectCount());
		$this->assertNotNull($blank->getCreated());
	}//end testInsertFillsDefaults()

	/**
	 * The listing newest first, narrowed by columns and subject, paged.
	 *
	 * @return void
	 */
	public function testFindListed(): void {
		$query = static fn (array $filters, int $limit=10, ?int $offset=null): ListQuery => new ListQuery(limit: $limit, offset: $offset, filters: $filters);

		$this->assertSame(['e-5', 'e-3', 'e-2', 'e-1'], self::actors($this->mapper->findListed(query: $query([]))));
		$this->assertSame(['e-5', 'e-2', 'e-1'], self::actors($this->mapper->findListed(query: $query(['activity_id' => 'act-1']))));
		$this->assertSame(['e-3'], self::actors($this->mapper->findListed(query: $query(['register_id' => 2]))));
		$this->assertSame(['e-5', 'e-3', 'e-2', 'e-1'], self::actors($this->mapper->findListed(query: $query(['actor' => '']))));
		$this->assertSame(['e-2', 'e-1'], self::actors($this->mapper->findListed(query: $query(['subject_id_type' => 'bsn', 'subject_id_value' => '999990019']))));
		$this->assertSame(['e-5', 'e-2', 'e-1'], self::actors($this->mapper->findListed(query: $query(['subject_id_value' => '999990019']))));
		$this->assertSame(['e-3', 'e-2'], self::actors($this->mapper->findListed(query: $query([], 2, 1))));
	}//end testFindListed()

	/**
	 * Counts per activity, narrowed by organisation and register; the retention delete.
	 *
	 * @return void
	 */
	public function testCountAndRetention(): void {
		$counts = $this->mapper->countByActivity();
		ksort($counts);
		$this->assertSame(['act-1' => 3, 'act-2' => 2], $counts);
		$this->assertSame(['act-2' => 1], $this->mapper->countByActivity(organisationId: 'org-2'));
		$this->assertSame(['act-1' => 3, 'act-2' => 1], $this->ksorted($this->mapper->countByActivity(organisationId: 'org-1', registerId: '1')));

		$this->assertSame(2, $this->mapper->deleteCreatedBefore(cutoff: new DateTime('2026-12-03 09:00:00')));
		$this->assertSame(['e-5', 'e-3'], self::actors($this->mapper->findListed(query: new ListQuery(limit: 10))));
	}//end testCountAndRetention()

	/**
	 * A count map sorted by key.
	 *
	 * @param array<string, int> $counts The counts.
	 *
	 * @return array<string, int>
	 */
	private function ksorted(array $counts): array {
		ksort($counts);
		return $counts;
	}//end ksorted()
}//end class
