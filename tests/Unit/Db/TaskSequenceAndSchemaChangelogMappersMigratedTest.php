<?php

/**
 * The task sequence and schema changelog mappers against their migrated tables.
 *
 * Both only ran on mocked query builders. These tests run them as SQL on the
 * migrated `openregister_task_sequences` and `openregister_schema_changelog`
 * tables: the running sequence of an anchor and template, the newest one of a
 * template or anchor by opening time; a schema's changelog newest first and
 * paged, the latest breaking change since a moment, and recording a notice.
 *
 * It needs a Nextcloud server's classes for the migrated tables, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequenceMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TaskSequenceMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaChangelogMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaChangelog::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class TaskSequenceAndSchemaChangelogMappersMigratedTest extends TestCase {

	private TaskSequenceMapper $sequences;

	private SchemaChangelogMapper $changelog;

	protected function setUp(): void {
		$database        = new MigratedSqliteDatabase($this, ['openregister_task_sequences', 'openregister_schema_changelog']);
		$this->sequences = new TaskSequenceMapper(db: $database->idbConnection());
		$this->changelog = new SchemaChangelogMapper(db: $database->idbConnection());
	}//end setUp()

	/**
	 * Store a task sequence.
	 *
	 * @param string $uuid     The uuid, used as a label.
	 * @param string $anchor   The anchor object.
	 * @param string $template The template.
	 * @param string $status   The status.
	 * @param string $openedAt When it opened.
	 *
	 * @return void
	 */
	private function sequence(string $uuid, string $anchor, string $template, string $status, string $openedAt): void {
		$row = new TaskSequence();
		$row->setUuid($uuid);
		$row->setAnchorObjectUuid($anchor);
		$row->setTemplateId($template);
		$row->setStatus($status);
		$row->setOpenedAt(new DateTime($openedAt));
		$this->sequences->insert($row);
	}//end sequence()

	/**
	 * The running sequence of an anchor and template, and the newest by opening time.
	 *
	 * @return void
	 */
	public function testTaskSequenceReaders(): void {
		$this->sequence(uuid: 's-1', anchor: 'obj-a', template: 'tpl-1', status: TaskSequence::STATUS_RUNNING, openedAt: '2026-12-03 09:00:00');
		$this->sequence(uuid: 's-2', anchor: 'obj-a', template: 'tpl-1', status: TaskSequence::STATUS_COMPLETED, openedAt: '2026-12-05 09:00:00');
		$this->sequence(uuid: 's-3', anchor: 'obj-a', template: 'tpl-1', status: TaskSequence::STATUS_RUNNING, openedAt: '2026-12-01 09:00:00');
		$this->sequence(uuid: 's-4', anchor: 'obj-a', template: 'tpl-2', status: TaskSequence::STATUS_RUNNING, openedAt: '2026-12-06 09:00:00');
		$this->sequence(uuid: 's-5', anchor: 'obj-b', template: 'tpl-1', status: TaskSequence::STATUS_RUNNING, openedAt: '2026-12-04 09:00:00');
		$this->sequence(uuid: 's-6', anchor: 'obj-a', template: 'tpl-1', status: TaskSequence::STATUS_TERMINATED, openedAt: '2026-12-02 09:00:00');

		$this->assertSame('s-3', $this->sequences->findRunning(anchorObjectUuid: 'obj-a', templateId: 'tpl-1')?->getUuid());
		$this->assertNull($this->sequences->findRunning(anchorObjectUuid: 'obj-c', templateId: 'tpl-1'));
		$this->assertSame('s-4', $this->sequences->findRunning(anchorObjectUuid: 'obj-a', templateId: 'tpl-2')?->getUuid());

		$this->assertSame('s-2', $this->sequences->findNewestForTemplate(templateId: 'tpl-1')?->getUuid());
		$this->assertNull($this->sequences->findNewestForTemplate(templateId: 'tpl-none'));

		$this->assertSame(
			['s-2', 's-1', 's-6', 's-3'],
			array_map(static fn (TaskSequence $row): ?string => $row->getUuid(), $this->sequences->findForAnchor(anchorObjectUuid: 'obj-a', templateId: 'tpl-1'))
		);
		$this->assertSame('s-2', $this->sequences->findNewestForAnchor(anchorObjectUuid: 'obj-a', templateId: 'tpl-1')?->getUuid());
		$this->assertNull($this->sequences->findNewestForAnchor(anchorObjectUuid: 'obj-c', templateId: 'tpl-1'));
		$this->assertSame('obj-b', $this->sequences->findByUuid(uuid: 's-5')->getAnchorObjectUuid());
	}//end testTaskSequenceReaders()

	/**
	 * A schema's changelog newest first and paged; the latest breaking change since a moment.
	 *
	 * @return void
	 */
	public function testSchemaChangelog(): void {
		// [schema, version, classification, created].
		$rows = [
			[7, '1.1.0', 'minor', '2026-12-01 09:00:00'],
			[7, '2.0.0', 'breaking', '2026-12-02 09:00:00'],
			[8, '3.0.0', 'breaking', '2026-12-03 09:00:00'],
			[7, '2.1.0', 'minor', '2026-12-04 09:00:00'],
			[7, '3.0.0', 'breaking', '2026-12-05 09:00:00'],
			[7, '3.1.0', 'minor', '2026-12-06 09:00:00'],
		];
		foreach ($rows as [$schema, $version, $classification, $created]) {
			$this->changelog->createFromArray(['schemaId' => $schema, 'version' => $version, 'classification' => $classification, 'created' => new DateTime($created)]);
		}

		$versions = static fn (array $entries): array => array_map(static fn (SchemaChangelog $entry): ?string => $entry->getVersion(), $entries);

		$this->assertSame(['3.1.0', '3.0.0', '2.1.0', '2.0.0', '1.1.0'], $versions($this->changelog->findBySchema(schemaId: 7, query: new ListQuery(limit: ListQuery::UNBOUNDED))));
		$this->assertSame(['3.0.0', '2.1.0'], $versions($this->changelog->findBySchema(schemaId: 7, query: new ListQuery(limit: 2, offset: 1))));

		$this->assertSame('3.0.0', $this->changelog->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01 00:00:00'))?->getVersion());
		$this->assertSame('3.0.0', $this->changelog->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-05 09:00:00'))?->getVersion());
		$this->assertNull($this->changelog->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-05 09:00:01')));
		$this->assertNull($this->changelog->findLatestBreakingSince(schemaId: 9, since: new DateTime('2026-12-01 00:00:00')));

		$fresh = $this->changelog->createFromArray(['schemaId' => 9, 'version' => '1.0.0', 'classification' => 'minor']);
		$this->assertNotNull($fresh->getCreated());

		$this->changelog->recordNotice(entry: $fresh, count: 4);
		$read = $this->changelog->find(id: (int) $fresh->getId());
		$this->assertSame(4, $read->getNoticeSentTo());
		$this->assertNotNull($read->getNoticeSentAt());
	}//end testSchemaChangelog()
}//end class
