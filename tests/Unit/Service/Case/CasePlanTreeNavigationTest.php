<?php

/**
 * CasePlanTreeNavigationTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Case\CasePlanTree}'s
 * navigation over real case items: all, byId, children, descendants, parentOf,
 * ancestors, stateMap and settings; the state-machine suites only reach the
 * tree through plan transitions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CasePlanTree;
use PHPUnit\Framework\TestCase;

/**
 * A plan of a stage with two tasks, one of them with a sub-task, and a repeated task.
 */
final class CasePlanTreeNavigationTest extends TestCase {

	/**
	 * The plan's rows by name.
	 *
	 * @var array<string, CaseItem>
	 */
	private array $rows = [];

	private CasePlanTree $tree;

	/**
	 * Build the plan.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->rows = [
			'stage' => $this->item(id: 1, parent: null, key: 'stage', state: CaseItem::STATE_ACTIVE),
			'intake' => $this->item(id: 2, parent: 1, key: 'intake', state: CaseItem::STATE_COMPLETED, settings: ['autoComplete' => true]),
			'review' => $this->item(id: 3, parent: 1, key: 'review', state: CaseItem::STATE_ACTIVE),
			'check' => $this->item(id: 4, parent: 3, key: 'check', state: 'available'),
			'call1' => $this->item(id: 5, parent: null, key: 'call', state: CaseItem::STATE_COMPLETED, realisation: 1),
			'call2' => $this->item(id: 6, parent: null, key: 'call', state: CaseItem::STATE_ACTIVE, realisation: 2),
		];
		$this->tree = new CasePlanTree(array_values($this->rows));
	}//end setUp()

	/**
	 * All rows are indexed by id; byId finds one, or none for null or an unknown id.
	 *
	 * @return void
	 */
	public function testAllAndById(): void {
		$this->assertSame([1, 2, 3, 4, 5, 6], array_keys($this->tree->all()));
		$this->assertSame($this->rows['review'], $this->tree->byId(id: 3));
		$this->assertNull($this->tree->byId(id: null));
		$this->assertNull($this->tree->byId(id: 99));
	}//end testAllAndById()

	/**
	 * Children of null are the top-level rows; descendants walk depth first.
	 *
	 * @return void
	 */
	public function testChildrenAndDescendants(): void {
		$this->assertSame([$this->rows['stage'], $this->rows['call1'], $this->rows['call2']], $this->tree->children(parentId: null));
		$this->assertSame([$this->rows['intake'], $this->rows['review']], $this->tree->children(parentId: 1));
		$this->assertSame([$this->rows['intake'], $this->rows['review'], $this->rows['check']], $this->tree->descendants(parentId: 1));
		$this->assertSame([], $this->tree->descendants(parentId: 4));
	}//end testChildrenAndDescendants()

	/**
	 * ParentOf and ancestors walk up to the root.
	 *
	 * @return void
	 */
	public function testParentOfAndAncestors(): void {
		$this->assertSame($this->rows['review'], $this->tree->parentOf(item: $this->rows['check']));
		$this->assertNull($this->tree->parentOf(item: $this->rows['stage']));
		$this->assertSame([$this->rows['review'], $this->rows['stage']], $this->tree->ancestors(item: $this->rows['check']));
		$this->assertSame([], $this->tree->ancestors(item: $this->rows['stage']));
	}//end testParentOfAndAncestors()

	/**
	 * A cycle in the parent links does not hang the ancestor walk.
	 *
	 * @return void
	 */
	public function testAncestorsStopOnACycle(): void {
		$a    = $this->item(id: 1, parent: 2, key: 'a', state: CaseItem::STATE_ACTIVE);
		$b    = $this->item(id: 2, parent: 1, key: 'b', state: CaseItem::STATE_ACTIVE);
		$tree = new CasePlanTree([$a, $b]);

		$this->assertCount(1000, $tree->ancestors(item: $a));
	}//end testAncestorsStopOnACycle()

	/**
	 * The state map gives each key the state of its latest realisation.
	 *
	 * @return void
	 */
	public function testStateMapTakesTheLatestRealisation(): void {
		$this->assertSame(
			['stage' => 'active', 'intake' => 'completed', 'review' => 'active', 'check' => 'available', 'call' => 'active'],
			$this->tree->stateMap()
		);
		$this->assertSame([$this->rows['call1'], $this->rows['call2']], $this->tree->rowsForKey(key: 'call'));
		$this->assertTrue($this->tree->keyHasState(key: 'call', state: CaseItem::STATE_COMPLETED));
		$this->assertFalse($this->tree->keyHasState(key: 'check', state: CaseItem::STATE_COMPLETED));
	}//end testStateMapTakesTheLatestRealisation()

	/**
	 * Settings come from the first row that carries any; a plan without them has none.
	 *
	 * @return void
	 */
	public function testSettings(): void {
		$this->assertSame(['autoComplete' => true], $this->tree->settings());
		$this->assertSame([], (new CasePlanTree([$this->rows['check']]))->settings());
	}//end testSettings()

	/**
	 * A case item.
	 *
	 * @param int                       $id          The id.
	 * @param int|null                  $parent      The parent id.
	 * @param string                    $key         The plan item key.
	 * @param string                    $state       The state.
	 * @param int                       $realisation The realisation count.
	 * @param array<string, mixed>|null $settings    Plan settings.
	 *
	 * @return CaseItem The item.
	 */
	private function item(int $id, ?int $parent, string $key, string $state, int $realisation=1, ?array $settings=null): CaseItem {
		$item = new CaseItem();
		$item->setId($id);
		$item->setParentItemId($parent);
		$item->setItemKey($key);
		$item->setState($state);
		$item->setRealisationCount($realisation);
		$item->setPlanSettings($settings);
		return $item;
	}//end item()
}//end class
