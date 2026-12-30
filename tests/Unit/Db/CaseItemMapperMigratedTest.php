<?php

/**
 * The case plan item mapper against the table the app's migrations create.
 *
 * The case-plan services mock this mapper, so its queries only ran on mocked
 * query builders. These tests run them as SQL on the migrated
 * `openregister_case_items` table: an object's items in plan position order,
 * its open count, the items one realisation drives, the listing and count by
 * type and state, and the guarded transition that writes only when the stored
 * state is still the expected one.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\CaseItemMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class CaseItemMapperMigratedTest extends TestCase {

	private CaseItemMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_case_items']);
		$this->mapper = new CaseItemMapper(db: $database->idbConnection());

		// [key, object, type, position, state, terminal, realisation].
		$rows = [
			['k-3', 'obj-a', CaseItem::TYPE_HUMAN_TASK, 2, CaseItem::STATE_ACTIVE, false, 'task-1'],
			['k-1', 'obj-a', CaseItem::TYPE_STAGE, 0, CaseItem::STATE_COMPLETED, true, null],
			['k-2', 'obj-a', CaseItem::TYPE_HUMAN_TASK, 1, CaseItem::STATE_ENABLED, false, 'task-1'],
			['k-4', 'obj-b', CaseItem::TYPE_MILESTONE, 0, CaseItem::STATE_AVAILABLE, false, null],
			['k-5', 'obj-a', CaseItem::TYPE_HUMAN_TASK, 1, CaseItem::STATE_ACTIVE, false, null],
		];
		foreach ($rows as [$key, $object, $type, $position, $state, $terminal, $realisation]) {
			$item = new CaseItem();
			$item->setItemKey($key);
			$item->setName('Item ' . $key);
			$item->setObjectUuid($object);
			$item->setOrigin(CaseItem::ORIGIN_DEFINED);
			$item->setPlanItemType($type);
			$item->setPosition($position);
			$item->setState($state);
			$item->setIsTerminal($terminal);
			$item->setRealisationUuid($realisation);
			$this->mapper->insert($item);
		}
	}//end setUp()

	/**
	 * The item keys of the given items, in the order they came back.
	 *
	 * @param CaseItem[] $items The items.
	 *
	 * @return string[]
	 */
	private static function keys(array $items): array {
		return array_map(static fn (CaseItem $item): string => (string) $item->getItemKey(), $items);
	}//end keys()

	/**
	 * Insert gives a uuid and a creation time; an object's items in plan order, ties by id.
	 *
	 * @return void
	 */
	public function testObjectItemsInPlanOrder(): void {
		$items = $this->mapper->findByObject(objectUuid: 'obj-a');

		$this->assertSame(['k-1', 'k-2', 'k-5', 'k-3'], self::keys($items));
		$this->assertSame(36, strlen((string) $items[0]->getUuid()));
		$this->assertNotNull($items[0]->getCreated());
		$this->assertSame('k-1', $this->mapper->findByUuid(uuid: (string) $items[0]->getUuid())->getItemKey());

		$this->assertSame(3, $this->mapper->countOpenByObject(objectUuid: 'obj-a'));
		$this->assertSame(1, $this->mapper->countOpenByObject(objectUuid: 'obj-b'));
		$this->assertSame(['k-3', 'k-2'], self::keys($this->mapper->findByRealisation(realisationUuid: 'task-1')));
	}//end testObjectItemsInPlanOrder()

	/**
	 * The listing and count by type and state; an empty filter is no filter.
	 *
	 * @return void
	 */
	public function testByTypeAndState(): void {
		$query = static fn (array $filters, int $limit=10, ?int $offset=null): ListQuery => new ListQuery(limit: $limit, offset: $offset, filters: $filters);

		$this->assertSame(['k-3', 'k-2', 'k-5'], self::keys($this->mapper->findByTypeAndState(query: $query(['type' => CaseItem::TYPE_HUMAN_TASK]))));
		$this->assertSame(['k-3', 'k-5'], self::keys($this->mapper->findByTypeAndState(query: $query(['type' => CaseItem::TYPE_HUMAN_TASK, 'state' => CaseItem::STATE_ACTIVE]))));
		$this->assertSame(['k-1', 'k-2', 'k-4', 'k-5'], self::keys($this->mapper->findByTypeAndState(query: $query(['type' => ' '], 10, 1))));
		$this->assertSame(['k-3', 'k-1'], self::keys($this->mapper->findByTypeAndState(query: $query([], 2))));

		$this->assertSame(3, $this->mapper->countByTypeAndState(type: CaseItem::TYPE_HUMAN_TASK, state: null));
		$this->assertSame(2, $this->mapper->countByTypeAndState(type: null, state: CaseItem::STATE_ACTIVE));
		$this->assertSame(5, $this->mapper->countByTypeAndState(type: '', state: null));
	}//end testByTypeAndState()

	/**
	 * A guarded transition writes only from the expected state, and only the changed fields.
	 *
	 * @return void
	 */
	public function testUpdateIfState(): void {
		$item = $this->mapper->findByObject(objectUuid: 'obj-b')[0];
		$item->setState(CaseItem::STATE_ACTIVE);

		$this->assertFalse($this->mapper->updateIfState(item: $item, expectedState: CaseItem::STATE_ENABLED));
		$this->assertSame(CaseItem::STATE_AVAILABLE, $this->mapper->findByUuid(uuid: (string) $item->getUuid())->getState());

		$this->assertTrue($this->mapper->updateIfState(item: $item, expectedState: CaseItem::STATE_AVAILABLE));
		$read = $this->mapper->findByUuid(uuid: (string) $item->getUuid());
		$this->assertSame(CaseItem::STATE_ACTIVE, $read->getState());
		$this->assertNotNull($read->getUpdated());
		$this->assertSame('k-4', $read->getItemKey());

		$this->expectException(InvalidArgumentException::class);
		$this->mapper->updateIfState(item: new CaseItem(), expectedState: CaseItem::STATE_AVAILABLE);
	}//end testUpdateIfState()
}//end class
