<?php

/**
 * TaskInboxService when every subject on the page is located: the cross-table
 * search is never asked, and a blank subject identifier reads as none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskRowDerivations;
use OCA\OpenRegister\Service\Task\TaskInboxSubjectSources;
use OCA\OpenRegister\Service\Task\TaskSubjectLocator;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Db\TaskInboxAnchor;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxOrder;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Db\TypedFieldsJson;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Task\InboxListing;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(TaskInboxService::class)]
#[CoversClass(TaskRowDerivations::class)]
#[UsesClass(TaskTemporalProjection::class)]
#[UsesClass(TaskSubjectLocator::class)]
#[UsesClass(TaskInboxPage::class)]
#[UsesClass(InboxListing::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(TypedFieldsJson::class)]
#[UsesClass(TaskInboxSelection::class)]
#[UsesClass(TaskInboxOrder::class)]
#[UsesClass(TaskInboxFilter::class)]
#[UsesClass(TaskInboxDueWindow::class)]
#[UsesClass(TaskInboxCriteria::class)]
#[UsesClass(TaskInboxAudience::class)]
#[UsesClass(TaskInboxAnchor::class)]
#[UsesClass(Task::class)]
#[UsesClass(SchemaCatalog::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Register::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(StatisticsScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxRowFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxSubjectSources::class)]
final class TaskInboxServiceAllLocatedTest extends TestCase {

	public function testAFullyLocatedPageNeverSearchesAcrossTables(): void {
		$register = new Register();
		$schema = new Schema();
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$located = new ObjectEntity();
		$located->setUuid('obj-located');
		$located->setName('Zaak 7');
		$located->setRegister('7');
		$located->setSchema('42');
		$located->setObject(['identifier' => '   ']);

		$objects = $this->createMock(MagicMapper::class);
		$objects->method('findObjectsByUuidsInRegisterSchema')->willReturn(['obj-located' => $located]);
		$objects->expects($this->never())->method('findMultiple');

		$inbox = new TaskInboxService(
			tasks: $tasks = $this->createMock(TaskMapper::class),
			logger: new NullLogger(),
			subjects: new TaskInboxSubjectSources(objects: $objects, locator: new TaskSubjectLocator(new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $objects), new NullLogger()))
		);

		$task = new Task();
		$task->setUuid('t-1');
		$task->setObjectUuid('obj-located');
		$task->setRegisterId(7);
		$task->setSchemaId(42);
		$tasks->method('findInbox')->willReturn([$task]);
		$tasks->method('countInbox')->willReturn(1);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertSame('Zaak 7', $result['results'][0]['subject']['title']);
		$this->assertNull($result['results'][0]['subject']['identifier']);
	}//end testAFullyLocatedPageNeverSearchesAcrossTables()
}//end class
