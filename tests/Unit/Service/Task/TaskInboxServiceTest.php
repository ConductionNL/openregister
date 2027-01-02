<?php

/**
 * The inbox's datastore discipline and read-side synthesis.
 *
 * The property under test is design D-9 made mechanical: the page and the
 * total come from the SAME criteria object handed to the datastore — the
 * service never filters rows in PHP and never counts a page to fake a
 * total. Plus the read-side synthesis rules: a titleless task presents a
 * display title WITHOUT its stored title changing, and the temporal
 * projection is attached to rows only, never written.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Db\TaskInboxStates;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Task\InboxListing;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskInboxSubjectSources;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pagination, totals, visibility plumbing and display-title synthesis.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskInboxService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskTemporalProjection::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[CoversClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSubjectLocator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\InboxListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxRowFlags::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxSubjectSources::class)]
class TaskInboxServiceTest extends TestCase {

	/**
	 * The datastore, mocked.
	 *
	 * @var TaskMapper&MockObject
	 */
	private TaskMapper&MockObject $tasks;

	/**
	 * The service under test.
	 *
	 * @var TaskInboxService
	 */
	private TaskInboxService $inbox;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tasks = $this->createMock(TaskMapper::class);
		$this->inbox = new TaskInboxService(
			tasks: $this->tasks,
			logger: new NullLogger()
		);
	}//end setUp()

	/**
	 * A page of tasks.
	 *
	 * @param int $count How many.
	 *
	 * @return array<int, Task> The tasks.
	 */
	private function tasksPage(int $count): array {
		$page = [];
		for ($i = 0; $i < $count; $i++) {
			$task = new Task();
			$task->setId($i + 1);
			$task->setUuid(sprintf('t-%d', $i + 1));
			$task->setState(Task::STATE_ENABLED);
			$task->setPerformerType(Task::PERFORMER_USER);
			$page[] = $task;
		}

		return $page;
	}//end tasksPage()

	/**
	 * 25 OF 120: the page holds what the datastore returned and the total is
	 * what the datastore counted — over the SAME criteria object, so the two
	 * cannot run different predicates.
	 *
	 * @return void
	 */
	public function testPaginationReportsTheDatastoreTotalOverTheSameCriteria(): void {
		$criteria = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice'));
		$seenByFind = null;
		$seenByCount = null;

		$this->tasks->expects($this->once())->method('findInbox')->willReturnCallback(
			function (TaskInboxCriteria $c, ListQuery $page) use (&$seenByFind): array {
				[$limit, $offset] = [$page->limit, $page->offset];
				$seenByFind = $c;
				$this->assertSame(25, $limit);
				$this->assertSame(0, $offset);

				return $this->tasksPage(count: 25);
			}
		);
		$this->tasks->expects($this->once())->method('countInbox')->willReturnCallback(
			static function (TaskInboxCriteria $c) use (&$seenByCount): int {
				$seenByCount = $c;

				return 120;
			}
		);

		$result = $this->inbox->inbox(criteria: $criteria, page: new TaskInboxPage(limit: 25, offset: 0));

		$this->assertCount(25, $result['results']);
		$this->assertSame(120, $result['total']);
		$this->assertSame($criteria, $seenByFind);
		$this->assertSame($criteria, $seenByCount, 'The total must run over the SAME predicates as the page.');
	}//end testPaginationReportsTheDatastoreTotalOverTheSameCriteria()

	/**
	 * A FILTER NARROWS THE QUERY, NOT THE PAGE: a state filter on page two
	 * reaches both the page read and the count, so the reported total is the
	 * number of tasks matching the filter across every page, not the rows
	 * that happen to sit on this page.
	 *
	 * @return void
	 * @spec openspec/specs/flow-task-projections/spec.md#scenario-a-filter-narrows-the-query-not-the-page
	 */
	public function testAStateFilterNarrowsTheQueryAndTheTotalNotThePage(): void {
		$criteria = new TaskInboxCriteria(
			audience: new TaskInboxAudience(uid: 'alice'),
			selection: new TaskInboxSelection(filter: new TaskInboxFilter(state: new TaskInboxStates(states: [Task::STATE_ACTIVE])))
		);
		$statesSeenByFind = null;
		$statesSeenByCount = null;

		$this->tasks->expects($this->once())->method('findInbox')->willReturnCallback(
			function (TaskInboxCriteria $c, ListQuery $page) use (&$statesSeenByFind): array {
				$statesSeenByFind = $c->states;
				$this->assertSame(10, $page->offset);

				return $this->tasksPage(count: 3);
			}
		);
		$this->tasks->expects($this->once())->method('countInbox')->willReturnCallback(
			static function (TaskInboxCriteria $c) use (&$statesSeenByCount): int {
				$statesSeenByCount = $c->states;

				return 13;
			}
		);

		$result = $this->inbox->inbox(criteria: $criteria, page: new TaskInboxPage(limit: 10, offset: 10));

		$this->assertSame([Task::STATE_ACTIVE], $statesSeenByFind, 'The filter must reach the page query.');
		$this->assertSame([Task::STATE_ACTIVE], $statesSeenByCount, 'The filter must reach the count query.');
		$this->assertCount(3, $result['results']);
		$this->assertSame(13, $result['total'], 'The total counts every matching task, not this page.');
	}//end testAStateFilterNarrowsTheQueryAndTheTotalNotThePage()

	/**
	 * No identity, no inbox: an empty uid returns nothing and asks the
	 * datastore nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyUidReturnsNothing(): void {
		$this->tasks->expects($this->never())->method('findInbox');
		$this->tasks->expects($this->never())->method('countInbox');

		$result = $this->inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: ' ')));

		$this->assertSame([], $result['results']);
		$this->assertSame(0, $result['total']);
	}//end testAnEmptyUidReturnsNothing()

	/**
	 * count() is the inbox total for the same criteria, without reading a page; no identity counts nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function testCountIsTheTotalWithoutAPage(): void {
		$criteria = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice'));
		$this->tasks->expects($this->never())->method('findInbox');
		$this->tasks->expects($this->once())->method('countInbox')->with($criteria)->willReturn(42);

		$this->assertSame(42, $this->inbox->count(criteria: $criteria));
		$this->assertSame(0, $this->inbox->count(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: ' '))));
	}//end testCountIsTheTotalWithoutAPage()

	/**
	 * The page size is clamped so a badge query cannot become a table scan.
	 *
	 * @return void
	 */
	public function testTheLimitIsClamped(): void {
		$this->tasks->expects($this->once())->method('findInbox')->willReturnCallback(
			function (TaskInboxCriteria $c, ListQuery $page): array {
				$limit = $page->limit;
				$this->assertSame(500, $limit);

				return [];
			}
		);
		$this->tasks->method('countInbox')->willReturn(0);

		$this->inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')), page: new TaskInboxPage(limit: 99999));
	}//end testTheLimitIsClamped()

	/**
	 * A TITLELESS TASK STILL DISPLAYS: the row carries a synthesized,
	 * non-empty display title from action and subject — and the STORED title
	 * is still null, because a stored synthesized title goes stale.
	 *
	 * @return void
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-a-titleless-task-still-displays
	 */
	public function testATitlelessTaskGetsADisplayTitleAndStaysTitleless(): void {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setState(Task::STATE_ACTIVE);
		$task->setLastAction('claim');
		$task->setObjectUuid('obj-1');

		$subjects = [
			'obj-1' => [
				'uuid' => 'obj-1',
				'register' => 'aanvragen',
				'schema' => 'bouwtekening',
				'title' => 'Bouwtekening Dorpsstraat 12',
			],
		];

		$row = $this->inbox->row(task: $task, listing: new InboxListing(subjects: $subjects, now: new DateTime('2026-08-31T12:00:00+00:00'), openBlockers: []));

		$this->assertSame('Claim: Bouwtekening Dorpsstraat 12', $row['displayTitle']);
		$this->assertNull($row['title'], 'The stored title must STAY null.');
		$this->assertNull($task->getTitle());
		$this->assertSame('bouwtekening', $row['subject']['schema']);
	}//end testATitlelessTaskGetsADisplayTitleAndStaysTitleless()

	/**
	 * The subject context carries the subject's own human number (`identifier`,
	 * "2026-0074") when the object has one, so a task list can show the case
	 * number under the case title; an object without one reads null.
	 *
	 * @return void
	 */
	public function testSubjectContextCarriesTheSubjectsIdentifier(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturnCallback(
			function (array $ids): array {
				$case = new ObjectEntity();
				$case->setUuid('obj-1');
				$case->setName('Bezwaar parkeerboete Havenstraat');
				$case->setRegister('dossiq');
				$case->setSchema('case');
				$case->setObject(['identifier' => '2026-0074', 'title' => 'Bezwaar parkeerboete Havenstraat']);
				$plain = new ObjectEntity();
				$plain->setUuid('obj-2');
				$plain->setName('Note');
				$plain->setObject(['identifier' => ['not' => 'a number']]);

				return [$case, $plain];
			}
		);
		$inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger(), subjects: new TaskInboxSubjectSources(objects: $objects));

		$first = new Task();
		$first->setUuid('t-1');
		$first->setObjectUuid('obj-1');
		$second = new Task();
		$second->setUuid('t-2');
		$second->setObjectUuid('obj-2');
		$this->tasks->method('findInbox')->willReturn([$first, $second]);
		$this->tasks->method('countInbox')->willReturn(2);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertSame('2026-0074', $result['results'][0]['subject']['identifier']);
		$this->assertSame('Bezwaar parkeerboete Havenstraat', $result['results'][0]['subject']['title']);
		$this->assertNull($result['results'][1]['subject']['identifier']);
	}//end testSubjectContextCarriesTheSubjectsIdentifier()

	/**
	 * A task page: the single read (enrich, what GET /api/flow-tasks/{uuid}
	 * answers) carries the same subject context as the inbox row, so a task
	 * on case 2026-0074 names that case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-a-task-page
	 */
	public function testATaskPageReadsItsCasesIdentifier(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->willReturnCallback(
			function (array $ids): array {
				$this->assertSame(['case-74'], array_values($ids));
				$case = new ObjectEntity();
				$case->setUuid('case-74');
				$case->setName('Bezwaar parkeerboete Havenstraat');
				$case->setRegister('dossiq');
				$case->setSchema('case');
				$case->setObject(['identifier' => '2026-0074']);

				return [$case];
			}
		);
		$inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger(), subjects: new TaskInboxSubjectSources(objects: $objects));

		$task = new Task();
		$task->setUuid('t-74');
		$task->setObjectUuid('case-74');

		$row = $inbox->enrich(task: $task);

		$this->assertSame('2026-0074', $row['subject']['identifier']);
		$this->assertSame('case-74', $row['subject']['uuid']);
	}//end testATaskPageReadsItsCasesIdentifier()

	/**
	 * One request lists my work with case context: four tasks on four
	 * different objects come back as four rows from ONE inbox read and ONE
	 * subject lookup, each row naming its own subject's register, schema,
	 * uuid and display title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-one-request-lists-my-work-with-case-context
	 */
	public function testOneRequestListsFourTasksEachWithItsOwnSubject(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->willReturnCallback(
			function (array $ids): array {
				$this->assertEqualsCanonicalizing(['o-1', 'o-2', 'o-3', 'o-4'], array_values($ids));
				$found = [];
				foreach ([1, 2, 3, 4] as $n) {
					$object = new ObjectEntity();
					$object->setUuid('o-' . $n);
					$object->setName('Zaak ' . $n);
					$object->setRegister('register-' . $n);
					$object->setSchema('schema-' . $n);
					$object->setObject([]);
					$found[] = $object;
				}

				return array_reverse($found);
			}
		);
		$inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger(), subjects: new TaskInboxSubjectSources(objects: $objects));

		$tasks = [];
		foreach ([1, 2, 3, 4] as $n) {
			$task = new Task();
			$task->setUuid('t-' . $n);
			$task->setAssignee('alice');
			$task->setObjectUuid('o-' . $n);
			$tasks[] = $task;
		}

		$this->tasks->expects($this->once())->method('findInbox')->willReturn($tasks);
		$this->tasks->method('countInbox')->willReturn(4);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertCount(4, $result['results']);
		foreach ([1, 2, 3, 4] as $i => $n) {
			$subject = $result['results'][$i]['subject'];
			$this->assertSame('o-' . $n, $subject['uuid']);
			$this->assertSame('register-' . $n, (string)$subject['register']);
			$this->assertSame('schema-' . $n, (string)$subject['schema']);
			$this->assertSame('Zaak ' . $n, $subject['title']);
		}
	}//end testOneRequestListsFourTasksEachWithItsOwnSubject()

	/**
	 * Subject context is resolved in ONE batch for the page and attached to
	 * each row by object uuid; a task whose object is unknown gets null.
	 *
	 * @return void
	 */
	public function testSubjectContextIsBatchedForThePage(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->willReturnCallback(
			function (array $ids): array {
				$this->assertEqualsCanonicalizing(['obj-1', 'obj-2'], $ids);
				// 🔴 THE REAL SHAPE, not a hand-rolled flat one: ObjectEntity
				// serialises identity under `@self` (uuid keyed `id`) with the
				// object's own data at top level. The previous stub returned
				// flat `uuid`/`register`/`schema`/`name` keys the entity never
				// emits, so this test agreed with the exact bug it should have
				// caught — every portal and inbox row shipped `subject: null`.
				$one = new ObjectEntity();
				$one->setUuid('obj-1');
				$one->setName('Zaak 42');
				$one->setRegister('zaken');
				$one->setSchema('zaak');
				$one->setObject(['status' => 'open']);
				$noUuid = new class () implements \JsonSerializable {
					public function jsonSerialize(): array {
						return ['name' => 'orphan'];
					}
				};

				return [$one, $noUuid];
			}
		);
		$inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger(), subjects: new TaskInboxSubjectSources(objects: $objects));

		$first = new Task();
		$first->setUuid('t-1');
		$first->setObjectUuid('obj-1');
		$second = new Task();
		$second->setUuid('t-2');
		$second->setObjectUuid('obj-2');
		$third = new Task();
		$third->setUuid('t-3');
		$this->tasks->method('findInbox')->willReturn([$first, $second, $third]);
		$this->tasks->method('countInbox')->willReturn(3);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertSame('Zaak 42', $result['results'][0]['subject']['title']);
		$this->assertSame('zaak', $result['results'][0]['subject']['schema']);
		$this->assertNull($result['results'][1]['subject']);
		$this->assertNull($result['results'][2]['subject']);
		$this->assertSame('Task: Zaak 42', $result['results'][0]['displayTitle']);
		$this->assertSame('Task: obj-2', $result['results'][1]['displayTitle']);
		$this->assertSame('Task', $result['results'][2]['displayTitle']);
	}//end testSubjectContextIsBatchedForThePage()

	/**
	 * A task that records its subject's register and schema is read from that
	 * one table; only unlocated subjects go to the cross-table search.
	 *
	 * The cross-table search unions every magic table on the instance: 1.5 to
	 * 6 s per inbox call on 1,664 tables (measured 2026-10-06). Asserting the
	 * ARGUMENTS, so a version that still sent every uuid to the union would fail.
	 *
	 * @return void
	 */
	public function testALocatedSubjectIsReadFromItsOwnTable(): void {
		$register = new \OCA\OpenRegister\Db\Register();
		$schema = new \OCA\OpenRegister\Db\Schema();
		$registers = $this->createMock(\OCA\OpenRegister\Db\RegisterMapper::class);
		$registers->expects($this->once())->method('find')->with(7)->willReturn($register);
		$schemas = $this->createMock(\OCA\OpenRegister\Db\SchemaMapper::class);
		$schemas->expects($this->once())->method('find')->with(42)->willReturn($schema);

		$located = new ObjectEntity();
		$located->setUuid('obj-located');
		$located->setName('Zaak 7');
		$located->setRegister('7');
		$located->setSchema('42');
		$unlocated = new ObjectEntity();
		$unlocated->setUuid('obj-legacy');
		$unlocated->setName('Zaak oud');
		$unlocated->setRegister('7');
		$unlocated->setSchema('42');

		$objects = $this->createMock(\OCA\OpenRegister\Db\MagicMapper::class);
		$objects->expects($this->once())->method('findObjectsByUuidsInRegisterSchema')->willReturnCallback(
			function ($reg, $sch, array $uuids) use ($register, $schema, $located): array {
				$this->assertSame($register, $reg);
				$this->assertSame($schema, $sch);
				$this->assertSame(['obj-located'], $uuids);

				return ['obj-located' => $located];
			}
		);
		$objects->expects($this->once())->method('findMultiple')->willReturnCallback(
			function (array $ids) use ($unlocated): array {
				$this->assertSame(['obj-legacy'], $ids, 'only the unlocated subject may reach the cross-table search');

				return [$unlocated];
			}
		);

		$inbox = new TaskInboxService(
			tasks: $this->tasks,
			logger: new NullLogger(),
			subjects: new TaskInboxSubjectSources(objects: $objects, locator: new \OCA\OpenRegister\Service\Task\TaskSubjectLocator(new \OCA\OpenRegister\Db\SchemaCatalog(registers: $registers, schemas: $schemas, tables: $objects), new NullLogger()))
		);

		$first = new Task();
		$first->setUuid('t-1');
		$first->setObjectUuid('obj-located');
		$first->setRegisterId(7);
		$first->setSchemaId(42);
		$second = new Task();
		$second->setUuid('t-2');
		$second->setObjectUuid('obj-legacy');
		$this->tasks->method('findInbox')->willReturn([$first, $second]);
		$this->tasks->method('countInbox')->willReturn(2);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertSame('Zaak 7', $result['results'][0]['subject']['title']);
		$this->assertSame('Zaak oud', $result['results'][1]['subject']['title']);
	}//end testALocatedSubjectIsReadFromItsOwnTable()

	/**
	 * A store that serialises FLAT (uuid/register/schema/name at top level)
	 * still resolves: the flat keys are the documented fallback for stores
	 * that are not ObjectEntity.
	 *
	 * @return void
	 */
	public function testAFlatSerialisingStoreStillResolvesThroughTheFallbacks(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturn(
			[
				new class () implements \JsonSerializable {
					public function jsonSerialize(): array {
						return ['uuid' => 'obj-1', 'register' => 'zaken', 'schema' => 'zaak', 'title' => 'Zaak 42'];
					}
				},
			]
		);
		$inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger(), subjects: new TaskInboxSubjectSources(objects: $objects));

		$task = new Task();
		$task->setUuid('t-1');
		$task->setObjectUuid('obj-1');
		$this->tasks->method('findInbox')->willReturn([$task]);
		$this->tasks->method('countInbox')->willReturn(1);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertSame('zaken', $result['results'][0]['subject']['register']);
		$this->assertSame('Zaak 42', $result['results'][0]['subject']['title'], 'the flat title fallback still answers');
	}//end testAFlatSerialisingStoreStillResolvesThroughTheFallbacks()

	/**
	 * A failing object store never fails the inbox: context reads null.
	 *
	 * @return void
	 */
	public function testAFailingObjectStoreLeavesContextNull(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willThrowException(new \RuntimeException('store down'));
		$inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger(), subjects: new TaskInboxSubjectSources(objects: $objects));

		$task = new Task();
		$task->setUuid('t-1');
		$task->setObjectUuid('obj-1');
		$this->tasks->method('findInbox')->willReturn([$task]);
		$this->tasks->method('countInbox')->willReturn(1);

		$result = $inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')));

		$this->assertSame(1, $result['total']);
		$this->assertNull($result['results'][0]['subject']);
	}//end testAFailingObjectStoreLeavesContextNull()

	/**
	 * Without an object store, no lookup is attempted and the offset is clamped.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectStoreNoLookupIsAttempted(): void {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setObjectUuid('obj-1');
		$this->tasks->method('findInbox')->willReturnCallback(
			function (TaskInboxCriteria $c, ListQuery $page) use ($task): array {
				$offset = $page->offset;
				$this->assertSame(0, $offset, 'a negative offset is clamped to zero');

				return [$task];
			}
		);
		$this->tasks->method('countInbox')->willReturn(1);

		$result = $this->inbox->inbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice')), page: new TaskInboxPage(limit: 0, offset: -5));

		$this->assertSame(1, $result['limit']);
		$this->assertNull($result['results'][0]['subject']);
	}//end testWithoutAnObjectStoreNoLookupIsAttempted()

	/**
	 * A stored title wins over synthesis, verbatim.
	 *
	 * @return void
	 */
	public function testAStoredTitleWins(): void {
		$task = new Task();
		$task->setTitle('Keur de offerte goed');

		$row = $this->inbox->row(task: $task, listing: new InboxListing(subjects: [], now: new DateTime(), openBlockers: []));

		$this->assertSame('Keur de offerte goed', $row['displayTitle']);
	}//end testAStoredTitleWins()

	/**
	 * The row carries the DERIVED projection; the serialised task does not.
	 *
	 * @return void
	 */
	public function testTheProjectionLivesOnTheRowOnly(): void {
		$task = new Task();
		$task->setDueAt(new DateTime('2026-08-01T00:00:00+00:00'));

		$row = $this->inbox->row(task: $task, listing: new InboxListing(subjects: [], now: new DateTime('2026-08-31T00:00:00+00:00'), openBlockers: []));

		$this->assertTrue($row['overdue']);
		$this->assertSame(30, $row['daysOverdue']);
		$this->assertArrayNotHasKey('overdue', $task->jsonSerialize());
	}//end testTheProjectionLivesOnTheRowOnly()
}//end class
