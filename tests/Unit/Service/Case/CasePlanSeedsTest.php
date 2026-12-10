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
use OCA\OpenRegister\Service\Case\CasePlanSeeds;
use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Service\Party\TrustedPartyReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Case\CasePlanSeeds
 * @uses \OCA\OpenRegister\Db\CaseItem
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 */
final class CasePlanSeedsTest extends TestCase {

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
		$plans->expects($this->once())->method('ensureItems')->with('case-1', 4, 9, ['items' => [['key' => 'a']]], [['item' => 'a', 'to' => 'active']], 'zaak')
			->willReturn(['created' => ['a', 'b'], 'existing' => ['c'], 'items' => []]);
		$items = $this->createMock(CaseItemMapperInterface::class);
		$items->method('findByObject')->with('case-1')->willReturn(
			[
				self::item(key: 'a', kind: CaseItem::REALISATION_TASK, uuid: ' task-a '),
				self::item(key: 'b', kind: 'flow', uuid: 'run-b'),
				self::item(key: 'c', kind: CaseItem::REALISATION_TASK, uuid: 'task-c'),
			]
		);

		$created = (new CasePlanSeeds(plans: $plans, items: $items, objects: $objects))->realise(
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
		(new CasePlanSeeds(plans: $plans, items: $this->createMock(CaseItemMapperInterface::class), objects: $objects))
			->realise(caseUuid: 'case-9', definition: ['items' => []], app: 'zaak');
	}//end testRealiseRefusesAMissingObject()
}//end class
