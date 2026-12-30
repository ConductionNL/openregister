<?php

/**
 * Unit tests for CasePlanSeeds, the case-plan engine's seed port.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Case\CasePlanSeeds;
use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Service\Party\TrustedPartyReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Case\CaseAnchor::class)]
final class CasePlanSeedsTest extends TestCase {

	/**
	 * What was deleted, in order.
	 *
	 * @var array<int, string>
	 */
	private array $deleted = [];

	/**
	 * An item of the object.
	 *
	 * @param string $key  The item key.
	 * @param string $kind The realisation kind.
	 * @param string $uuid The realising uuid.
	 *
	 * @return CaseItem
	 */
	private static function item(string $key, string $kind, string $uuid): CaseItem {
		$item = new CaseItem();
		$item->setItemKey($key);
		$item->setRealisationKind($kind);
		$item->setRealisationUuid($uuid);

		return $item;
	}//end item()

	/**
	 * The plan is ensured on the object's register and schema, with its history apart, as the app; the answer maps
	 * each created key to the task that realises it.
	 *
	 * @return void
	 */
	public function testRealiseEnsuresTheItemsAndMapsTheirTasks(): void {
		$object = new ObjectEntity();
		$object->setRegister('4');
		$object->setSchema('9');
		$objects = $this->createMock(TrustedPartyReaderInterface::class);
		$objects->method('findUnscoped')->with('case-1')->willReturn($object);
		$plans = $this->createMock(CasePlanService::class);
		$plans->expects($this->once())->method('ensureItems')->with(new \OCA\OpenRegister\Service\Case\CaseAnchor(objectUuid: 'case-1', registerId: 4, schemaId: 9), ['items' => [['key' => 'a']]], [['item' => 'a', 'to' => 'active']], 'zaak')
			->willReturn(['created' => ['a', 'b'], 'existing' => ['c'], 'items' => []]);
		$items = $this->createMock(CaseItemMapperInterface::class);
		$items->method('findByObject')->with('case-1')->willReturn(
			[
				self::item(key: 'a', kind: CaseItem::REALISATION_TASK, uuid: ' task-a '),
				self::item(key: 'b', kind: 'flow', uuid: 'run-b'),
				self::item(key: 'c', kind: CaseItem::REALISATION_TASK, uuid: 'task-c'),
			]
		);

		$created = (new CasePlanSeeds(plans: $plans, items: $items, objects: $objects, tasks: $this->createMock(TaskMapper::class)))->realise(
			caseUuid: 'case-1',
			definition: ['items' => [['key' => 'a']], 'history' => [['item' => 'a', 'to' => 'active']]],
			app: 'zaak'
		);

		$this->assertSame(['a' => 'task-a', 'b' => ''], $created);
	}//end testRealiseEnsuresTheItemsAndMapsTheirTasks()

	/**
	 * A plan on an object that is not there is refused before anything is ensured.
	 *
	 * @return void
	 */
	public function testRealiseRefusesAMissingObject(): void {
		$objects = $this->createMock(TrustedPartyReaderInterface::class);
		$objects->method('findUnscoped')->willReturn(null);
		$plans = $this->createMock(CasePlanService::class);
		$plans->expects($this->never())->method('ensureItems');

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('no object "case-9" to put the plan on');
		(new CasePlanSeeds(plans: $plans, items: $this->createMock(CaseItemMapperInterface::class), objects: $objects, tasks: $this->createMock(TaskMapper::class)))
			->realise(caseUuid: 'case-9', definition: ['items' => []], app: 'zaak');
	}//end testRealiseRefusesAMissingObject()

	/**
	 * The seeds over a case holding items a (task), b (flow) and c (task, already gone), in the mapper's order.
	 *
	 * @param TaskMapper $tasks The task mapper.
	 *
	 * @return CasePlanSeeds
	 */
	private function seedsOverThreeItems(TaskMapper $tasks): CasePlanSeeds {
		$items = $this->createMock(CaseItemMapperInterface::class);
		$items->method('findByObject')->with('case-1')->willReturn(
			[
				self::item(key: 'a', kind: CaseItem::REALISATION_TASK, uuid: ' task-a '),
				self::item(key: 'b', kind: 'flow', uuid: 'run-b'),
				self::item(key: 'c', kind: CaseItem::REALISATION_TASK, uuid: 'task-c'),
			]
		);
		$items->method('delete')->willReturnCallback(function (CaseItem $item): CaseItem {
			$this->deleted[] = 'item '.$item->getItemKey();
			return $item;
		});

		return new CasePlanSeeds(
			plans: $this->createMock(CasePlanService::class),
			items: $items,
			objects: $this->createMock(TrustedPartyReaderInterface::class),
			tasks: $tasks
		);
	}//end seedsOverThreeItems()

	/**
	 * The realised keys are the given keys whose item is still on the case, in the mapper's order.
	 *
	 * @return void
	 */
	public function testRealisedKeysAreTheGivenKeysStillThere(): void {
		$seeds = $this->seedsOverThreeItems(tasks: $this->createMock(TaskMapper::class));

		$this->assertSame(['a', 'c'], $seeds->realisedKeys(caseUuid: 'case-1', itemKeys: ['c', 'a', 'z']));
		$this->assertSame([], $seeds->realisedKeys(caseUuid: 'case-1', itemKeys: ['z']));
	}//end testRealisedKeysAreTheGivenKeysStillThere()

	/**
	 * Unrealise deletes the given items newest first, each after its task; a flow item has no task, a task already
	 * gone is skipped.
	 *
	 * @return void
	 */
	public function testUnrealiseDeletesNewestFirstWithTheirTasks(): void {
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findByUuid')->willReturnCallback(static function (string $uuid): Task {
			if ($uuid === 'task-c') {
				throw new DoesNotExistException('gone');
			}

			$task = new Task();
			$task->setUuid($uuid);
			return $task;
		});
		$tasks->method('delete')->willReturnCallback(function (Task $task): Task {
			$this->deleted[] = 'task '.$task->getUuid();
			return $task;
		});

		$this->seedsOverThreeItems(tasks: $tasks)->unrealise(caseUuid: 'case-1', itemKeys: ['a', 'b', 'c']);

		$this->assertSame(['item c', 'item b', 'task task-a', 'item a'], $this->deleted);
	}//end testUnrealiseDeletesNewestFirstWithTheirTasks()
}//end class
