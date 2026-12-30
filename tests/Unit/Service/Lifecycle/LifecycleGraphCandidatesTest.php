<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphBlock;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The graph-mode candidates: ordered moves from the current sibling, nothing without a parent.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleGraphCandidatesTest extends TestCase
{
	private const GRAPH = ['schema' => 'step', 'parentField' => 'case', 'orderField' => 'pos', 'parentFrom' => 'case'];

	/**
	 * A sibling state with a uuid, a name and an order.
	 *
	 * @param string $uuid  The uuid.
	 * @param int    $order The order.
	 *
	 * @return ObjectEntity The sibling.
	 */
	private static function step(string $uuid, int $order): ObjectEntity {
		$step = new ObjectEntity();
		$step->setUuid($uuid);
		$step->setObject(['pos' => $order, 'name' => 'Step ' . $uuid]);

		return $step;
	}//end step()

	/**
	 * Candidates over these siblings.
	 *
	 * @param list<ObjectEntity> $rows What the read returns.
	 * @param int                $reads How often the read is expected.
	 *
	 * @return LifecycleGraphCandidates The candidates.
	 */
	private function candidates(array $rows, int $reads): LifecycleGraphCandidates {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->exactly(count: $reads))->method('findAll')->willReturn($rows);

		return new LifecycleGraphCandidates(
			objectService: $objects,
			permission: new LifecycleCallerPermission(permissionHandler: $this->createMock(originalClassName: ObjectAccessInterface::class), userSession: $this->createMock(originalClassName: IUserSession::class)),
			loadSchema: static fn (ObjectEntity $object): mixed => null
		);
	}//end candidates()

	/**
	 * Forward from the middle sibling offers only the next one, labelled by its name.
	 *
	 * @return void
	 */
	public function testForwardOffersTheNextSibling(): void {
		$object = new ObjectEntity();
		$object->setObject(['case' => 'p-1', 'step' => 'b']);
		$graph = new LifecycleGraphBlock(block: self::GRAPH + ['allowedMoves' => 'forward'], field: 'step');

		$actions = $this->candidates(rows: [self::step(uuid: 'c', order: 3), self::step(uuid: 'a', order: 1), self::step(uuid: 'b', order: 2)], reads: 1)
			->actions(object: $object, graph: $graph);

		$this->assertSame(expected: ['move-to-c'], actual: array_column($actions, 'action'));
		$this->assertSame(expected: 'Step c', actual: $actions[0]['label']);
		$this->assertSame(expected: 'c', actual: $actions[0]['to']);
	}//end testForwardOffersTheNextSibling()

	/**
	 * An unset current value recovers to the first sibling; no parent reads nothing.
	 *
	 * @return void
	 */
	public function testOrphanRecoversToStartAndNoParentOffersNothing(): void {
		$orphan = new ObjectEntity();
		$orphan->setObject(['case' => 'p-1']);
		$graph = new LifecycleGraphBlock(block: self::GRAPH + ['allowedMoves' => 'forward'], field: 'step');

		$candidates = $this->candidates(rows: [self::step(uuid: 'b', order: 2), self::step(uuid: 'a', order: 1)], reads: 1)->candidates(object: $orphan, graph: $graph);
		$this->assertSame(expected: [['step' => 'a']], actual: array_column($candidates, 'write'));

		$noParent = new ObjectEntity();
		$noParent->setObject(['step' => 'a']);
		$this->assertSame(expected: [], actual: $this->candidates(rows: [], reads: 0)->actions(object: $noParent, graph: $graph));
	}//end testOrphanRecoversToStartAndNoParentOffersNothing()
}//end class
