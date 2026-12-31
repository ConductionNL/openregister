<?php

/**
 * The content report mapper against the table the app's migrations create.
 *
 * The moderation services mock this mapper, so its queries only ran on mocked
 * query builders. These tests run them as SQL on the migrated
 * `openregister_content_reports` table: insert fills the uuid and stamps,
 * one report by id or uuid, an object's reports newest first, the listing
 * narrowed by status and organisation and capped, and update stamping.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ContentReport;
use OCA\OpenRegister\Db\ContentReportMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ContentReportMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContentReport::class)]
#[UsesClass(\OCA\OpenRegister\Db\NewRowStamps::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ContentReportMapperMigratedTest extends TestCase {

	private ContentReportMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_content_reports']);
		$this->mapper = new ContentReportMapper(db: $database->idbConnection());

		// [reason, object, status, organisation].
		$rows = [
			['r-1', 'obj-a', ContentReport::STATUS_OPEN, 'org-1'],
			['r-2', 'obj-b', ContentReport::STATUS_UPHELD, 'org-1'],
			['r-3', 'obj-a', ContentReport::STATUS_DISMISSED, 'org-2'],
			['r-4', 'obj-a', ContentReport::STATUS_OPEN, 'org-2'],
		];
		foreach ($rows as [$reason, $object, $status, $organisation]) {
			$report = new ContentReport();
			$report->setReason($reason);
			$report->setObjectUuid($object);
			$report->setStatus($status);
			$report->setOrganisationId($organisation);
			$this->mapper->insert($report);
		}
	}//end setUp()

	/**
	 * The reasons of the given reports, in the order they came back.
	 *
	 * @param ContentReport[] $reports The reports.
	 *
	 * @return string[]
	 */
	private static function reasons(array $reports): array {
		return array_map(static fn (ContentReport $report): string => (string) $report->getReason(), $reports);
	}//end reasons()

	/**
	 * Insert fills a uuid and stamps; a report reads back by id and by uuid.
	 *
	 * @return void
	 */
	public function testInsertAndFindOne(): void {
		$report = $this->mapper->findByObjectUuid(objectUuid: 'obj-b')[0];

		$this->assertSame(36, strlen((string) $report->getUuid()));
		$this->assertNotNull($report->getCreated());
		$this->assertSame('r-2', $this->mapper->findByUuid(uuid: (string) $report->getUuid())?->getReason());
		$this->assertSame('r-2', $this->mapper->find(id: (int) $report->getId())->getReason());
		$this->assertNull($this->mapper->findByUuid(uuid: ''));
		$this->assertNull($this->mapper->findByUuid(uuid: 'missing'));
	}//end testInsertAndFindOne()

	/**
	 * An object's reports and the listing come back newest first, narrowed and capped.
	 *
	 * @return void
	 */
	public function testListings(): void {
		$this->assertSame(['r-4', 'r-3', 'r-1'], self::reasons($this->mapper->findByObjectUuid(objectUuid: 'obj-a')));

		$this->assertSame(['r-4', 'r-3', 'r-2', 'r-1'], self::reasons($this->mapper->findAll(query: new ListQuery(limit: ListQuery::UNBOUNDED))));
		$this->assertSame(['r-4', 'r-1'], self::reasons($this->mapper->findAll(query: new ListQuery(limit: 10, filters: ['status' => ContentReport::STATUS_OPEN]))));
		$this->assertSame(['r-4'], self::reasons($this->mapper->findAll(query: new ListQuery(limit: 10, filters: ['status' => ContentReport::STATUS_OPEN, 'organisation_id' => 'org-2']))));
		$this->assertSame(['r-4', 'r-3', 'r-2', 'r-1'], self::reasons($this->mapper->findAll(query: new ListQuery(limit: 10, filters: ['status' => '']))));
		$this->assertSame(['r-4', 'r-3'], self::reasons($this->mapper->findAll(query: new ListQuery(limit: 2))));

		// A report stored without an object is never returned for an empty uuid.
		$orphan = new ContentReport();
		$orphan->setReason('r-0');
		$orphan->setObjectUuid('');
		$this->mapper->insert($orphan);
		$this->assertSame([], $this->mapper->findByObjectUuid(objectUuid: ''));
	}//end testListings()

	/**
	 * Update stamps the update time and writes the change.
	 *
	 * @return void
	 */
	public function testUpdateStamps(): void {
		$report = $this->mapper->findByObjectUuid(objectUuid: 'obj-b')[0];
		$report->setStatus(ContentReport::STATUS_DISMISSED);
		$report->setUpdated(null);
		$this->mapper->update($report);

		$read = $this->mapper->find(id: (int) $report->getId());
		$this->assertSame(ContentReport::STATUS_DISMISSED, $read->getStatus());
		$this->assertNotNull($read->getUpdated());
	}//end testUpdateStamps()
}//end class
