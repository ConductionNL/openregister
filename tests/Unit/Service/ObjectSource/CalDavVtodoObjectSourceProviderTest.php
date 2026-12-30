<?php

/**
 * Unit tests for CalDavVtodoObjectSourceProvider.
 *
 * Covers:
 *  - isEnabled() reflects Tasks/Calendar app availability
 *  - findAll() maps VTODO arrays onto virtual ObjectEntity instances
 *  - find() resolves by uid/id and returns null when absent
 *  - read failures degrade to an empty list (fail closed)
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\CalDavVtodoObjectSourceProvider;
use OCA\OpenRegister\Service\TaskService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Test class for CalDavVtodoObjectSourceProvider.
 */
class CalDavVtodoObjectSourceProviderTest extends TestCase {
	/**
	 * Build a provider with a stubbed TaskService result and app availability.
	 *
	 * @param array $tasks Task arrays returned under results.
	 * @param bool $appsThere Whether tasks/calendar are installed.
	 *
	 * @return CalDavVtodoObjectSourceProvider The provider under test.
	 */
	private function provider(array $tasks, bool $appsThere = true): CalDavVtodoObjectSourceProvider {
		$taskService = $this->createMock(TaskService::class);
		$taskService->method('listUserTasks')->willReturn(['results' => $tasks, 'total' => count($tasks)]);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($appsThere);

		return new CalDavVtodoObjectSourceProvider(taskService: $taskService, app: new \OCA\OpenRegister\Service\ObjectSource\OptionalAppBridge(appManager: $appManager, container: $this->createMock(\Psr\Container\ContainerInterface::class), logger: new NullLogger()));
	}//end provider()

	/**
	 * Sample VTODO task arrays as TaskService returns them.
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 */
	private function tasks(): array {
		return [
			[
				'id' => 'uri-1.ics',
				'uid' => 'uid-1',
				'summary' => 'Send the minutes',
				'description' => 'Follow up on action item',
				'status' => 'needs-action',
				'due' => '2026-07-01',
				'priority' => 5,
				'completed' => null,
				// Linked to the bound register/schema (3/9) so default scoping keeps it.
				'registerId' => 3,
				'schemaId' => 9,
			],
			[
				'id' => 'uri-2.ics',
				'uid' => 'uid-2',
				'summary' => 'Someone else\'s personal task',
				'status' => 'needs-action',
				// Linked to a different schema (99) — default scoping excludes it.
				'registerId' => 3,
				'schemaId' => 99,
			],
		];
	}//end tasks()

	/**
	 * getId() is the stable provider id.
	 *
	 * @return void
	 */
	public function testGetId(): void {
		$this->assertSame('caldav-vtodo', $this->provider([])->getId());
	}//end testGetId()

	/**
	 * isEnabled() reflects Tasks/Calendar availability.
	 *
	 * @return void
	 */
	public function testIsEnabled(): void {
		$this->assertTrue($this->provider([], true)->isEnabled());
		$this->assertFalse($this->provider([], false)->isEnabled());
	}//end testIsEnabled()

	/**
	 * findAll() maps each VTODO onto a virtual ObjectEntity.
	 *
	 * @return void
	 */
	public function testFindAllMapsVtodos(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		// Default scoping: only the VTODO linked to register 3 / schema 9 is returned;
		// the schema-99 task is excluded.
		$objects = $this->provider($this->tasks())->findAll(new SourcedTable(new RegisterSchema($register, $schema)));

		$this->assertCount(1, $objects);
		$data = $objects[0]->getObject();
		$this->assertSame('Send the minutes', $data['title']);
		$this->assertSame('needs-action', $data['status']);
		$this->assertSame('2026-07-01', $data['dueDate']);
		$this->assertSame('uid-1', $objects[0]->getUuid());
	}//end testFindAllMapsVtodos()

	/**
	 * Scoping: default filters to the bound register+schema; `unscoped` returns all.
	 *
	 * @return void
	 */
	public function testScopingByBoundSchema(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		// Default: schema-99 task excluded → 1 of 2.
		$this->assertCount(1, $this->provider($this->tasks())->findAll(new SourcedTable(new RegisterSchema($register, $schema))));

		// unscoped: both tasks returned.
		$this->assertCount(2, $this->provider($this->tasks())->findAll(new SourcedTable(new RegisterSchema($register, $schema), ['unscoped' => true]), []));

		// config.schemas override: scope to schema 99 only → the other task.
		$only99 = $this->provider($this->tasks())->findAll(new SourcedTable(new RegisterSchema($register, $schema), ['schemas' => [99]]), []);
		$this->assertCount(1, $only99);
		$this->assertSame('uid-2', $only99[0]->getUuid());
	}//end testScopingByBoundSchema()

	/**
	 * find() resolves by uid and returns null for an unknown id.
	 *
	 * @return void
	 */
	public function testFindByIdAndMissing(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		$provider = $this->provider($this->tasks());
		$this->assertSame('Send the minutes', $provider->find(new SourcedTable(new RegisterSchema($register, $schema)), 'uid-1')?->getObject()['title']);
		$this->assertSame('Send the minutes', $provider->find(new SourcedTable(new RegisterSchema($register, $schema)), 'uri-1.ics')?->getObject()['title']);
		$this->assertNull($provider->find(new SourcedTable(new RegisterSchema($register, $schema)), 'does-not-exist'));
	}//end testFindByIdAndMissing()

	/**
	 * Property filters on the projected data hold (decidiq action items:
	 * ?assignee=... and ?taskStatus=open used to return every task); the
	 * page is cut after filtering.
	 *
	 * @return void
	 */
	public function testFindAllAppliesPropertyFilters(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		$task = static fn (string $uid, string $assignee, string $taskStatus): array => [
			'id' => $uid . '.ics',
			'uid' => $uid,
			'summary' => 'Task ' . $uid,
			'status' => 'needs-action',
			'registerId' => 3,
			'schemaId' => 9,
			'fields' => ['assignee' => $assignee, 'taskStatus' => $taskStatus],
		];
		$provider = $this->provider([$task('a', 'anna', 'open'), $task('b', 'bob', 'open'), $task('c', 'anna', 'done'), $task('d', 'anna', 'open')]);
		$table = new SourcedTable(new RegisterSchema($register, $schema));

		$uids = static fn (array $objects): array => array_map(static fn ($o): string => (string)$o->getUuid(), $objects);

		$this->assertSame(['a', 'd'], $uids($provider->findAll($table, ['filters' => ['assignee' => 'anna', 'taskStatus' => 'open']])));
		$this->assertSame(['b'], $uids($provider->findAll($table, ['filters' => ['assignee' => 'bob']])));
		$this->assertSame([], $uids($provider->findAll($table, ['filters' => ['assignee' => 'nobody']])));
		$this->assertSame(['d'], $uids($provider->findAll($table, ['filters' => ['assignee' => 'anna', 'taskStatus' => 'open'], 'limit' => 1, 'offset' => 1])));
		// The status filter is the CalDAV read's own; it is not matched again.
		$this->assertCount(4, $provider->findAll($table, ['filters' => ['status' => 'open']]));
	}//end testFindAllAppliesPropertyFilters()

	/**
	 * Non-core schema fields round-tripped via X-OPENREGISTER-DATA (task['fields'])
	 * are merged into the projected object data.
	 *
	 * @return void
	 */
	public function testNonCoreFieldsRoundTrip(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		$task = [
			'id' => 'uri-x.ics',
			'uid' => 'uid-x',
			'summary' => 'Draft the plan',
			'status' => 'needs-action',
			'registerId' => 3,
			'schemaId' => 9,
			'fields' => ['assignee' => 'Wethouder Duurzaamheid', 'taskStatus' => 'open'],
		];

		$objects = $this->provider([$task])->findAll(new SourcedTable(new RegisterSchema($register, $schema)));
		$this->assertCount(1, $objects);
		$data = $objects[0]->getObject();
		$this->assertSame('Draft the plan', $data['title']);
		$this->assertSame('Wethouder Duurzaamheid', $data['assignee']);
		$this->assertSame('open', $data['taskStatus']);
	}//end testNonCoreFieldsRoundTrip()

	/**
	 * Action items as decidiq projects them: three linked to the bound schema, with
	 * assignee/taskStatus round-tripped via X-OPENREGISTER-DATA.
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 */
	private function actionItems(): array {
		$items = [];
		foreach ([['a', 'Alice', 'open'], ['b', 'Bob', 'open'], ['c', 'Alice', 'done']] as [$key, $assignee, $taskStatus]) {
			$items[] = [
				'id' => 'uri-'.$key.'.ics',
				'uid' => 'uid-'.$key,
				'summary' => 'Item '.$key,
				'status' => 'needs-action',
				'registerId' => 3,
				'schemaId' => 9,
				'fields' => ['assignee' => $assignee, 'taskStatus' => $taskStatus],
			];
		}

		return $items;
	}//end actionItems()

	/**
	 * The bound register 3 / schema 9.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 *
	 * @return SourcedTable The sourced table.
	 */
	private function boundTable(array $config = []): SourcedTable {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		return new SourcedTable(new RegisterSchema($register, $schema), $config);
	}//end boundTable()

	/**
	 * The uuids of a list of virtual objects.
	 *
	 * @param array $objects The objects.
	 *
	 * @return array<int, string> Their uuids.
	 */
	private static function uuids(array $objects): array {
		return array_map(static fn ($object): string => (string) $object->getUuid(), $objects);
	}//end uuids()

	/**
	 * A property filter narrows the list: ?assignee=nobody returns nothing,
	 * ?taskStatus=open only the open items, and both together their intersection.
	 *
	 * @return void
	 */
	public function testPropertyFiltersNarrowTheList(): void {
		$provider = $this->provider($this->actionItems());

		$this->assertSame([], $provider->findAll($this->boundTable(), ['filters' => ['assignee' => 'nobody']]));
		$this->assertSame(['uid-a', 'uid-b'], self::uuids($provider->findAll($this->boundTable(), ['filters' => ['taskStatus' => 'open']])));
		$this->assertSame(['uid-a'], self::uuids($provider->findAll($this->boundTable(), ['filters' => ['taskStatus' => 'open', 'assignee' => 'Alice']])));
		$this->assertSame(['uid-a', 'uid-c'], self::uuids($provider->findAll($this->boundTable(), ['filters' => ['assignee' => ['Alice', 'Carol']]])));
	}//end testPropertyFiltersNarrowTheList()

	/**
	 * count() counts the filtered list, so a KPI over ?taskStatus=open does not
	 * count every task in the user's calendars.
	 *
	 * @return void
	 */
	public function testCountHonoursPropertyFilters(): void {
		$provider = $this->provider($this->actionItems());

		$this->assertSame(3, $provider->count($this->boundTable(), []));
		$this->assertSame(2, $provider->count($this->boundTable(), ['filters' => ['taskStatus' => 'open'], 'limit' => 1]));
		$this->assertSame(0, $provider->count($this->boundTable(), ['filters' => ['assignee' => 'nobody']]));
	}//end testCountHonoursPropertyFilters()

	/**
	 * The page is cut after filtering, and search and sort apply too.
	 *
	 * @return void
	 */
	public function testFilteredListIsPagedAfterFilteringAndSearchAndSortApply(): void {
		$provider = $this->provider($this->actionItems());

		$this->assertSame(['uid-c'], self::uuids($provider->findAll($this->boundTable(), ['filters' => ['assignee' => 'Alice'], 'limit' => 1, 'offset' => 1])));
		$this->assertSame(['uid-b'], self::uuids($provider->findAll($this->boundTable(), ['_search' => 'item b'])));
		$this->assertSame(['uid-c', 'uid-b', 'uid-a'], self::uuids($provider->findAll($this->boundTable(), ['sort' => ['title' => 'desc']])));
	}//end testFilteredListIsPagedAfterFilteringAndSearchAndSortApply()

	/**
	 * A status filter alone still goes to the CalDAV read (case-insensitive there)
	 * and is not applied a second time, case-sensitively, in PHP.
	 *
	 * @return void
	 */
	public function testStatusFilterIsLeftToTheCalDavRead(): void {
		$taskService = $this->createMock(TaskService::class);
		$taskService->expects($this->once())
			->method('listUserTasks')
			->with('NEEDS-ACTION', $this->anything())
			->willReturn(['results' => $this->actionItems(), 'total' => 3]);
		$appManager = $this->createMock(IAppManager::class);
		$provider   = new CalDavVtodoObjectSourceProvider(taskService: $taskService, app: new \OCA\OpenRegister\Service\ObjectSource\OptionalAppBridge(appManager: $appManager, container: $this->createMock(\Psr\Container\ContainerInterface::class), logger: new NullLogger()));

		$this->assertCount(3, $provider->findAll($this->boundTable(), ['filters' => ['status' => 'NEEDS-ACTION']]));
	}//end testStatusFilterIsLeftToTheCalDavRead()

	/**
	 * A list of statuses (`status[]=needs-action&status[]=in-process`) keeps the matching
	 * tasks and drops a COMPLETED one, however the case on the wire.
	 *
	 * @return void
	 */
	public function testStatusListDropsTasksWithOtherStatuses(): void {
		$tasks       = $this->actionItems();
		$tasks[0]['status'] = 'needs-action';
		$tasks[1]['status'] = 'in-process';
		$tasks[2]['status'] = 'completed';
		$taskService = $this->createMock(TaskService::class);
		$taskService->expects($this->once())
			->method('listUserTasks')
			->with(null, $this->anything())
			->willReturn(['results' => $tasks, 'total' => 3]);
		$appManager = $this->createMock(IAppManager::class);
		$provider   = new CalDavVtodoObjectSourceProvider(taskService: $taskService, app: new \OCA\OpenRegister\Service\ObjectSource\OptionalAppBridge(appManager: $appManager, container: $this->createMock(\Psr\Container\ContainerInterface::class), logger: new NullLogger()));

		$found = $provider->findAll($this->boundTable(), ['filters' => ['status' => ['Needs-Action', 'in-process']]]);

		$this->assertCount(2, $found);
	}//end testStatusListDropsTasksWithOtherStatuses()
}//end class
