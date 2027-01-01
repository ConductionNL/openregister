<?php

/**
 * Unit tests for MergeReferences.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReferences;
use OCA\OpenRegister\Service\Merge\MergeRun;
use OCA\OpenRegister\Service\Merge\ReferenceMove;
use OCA\OpenRegister\Service\Merge\ReferenceRelinkPlan;
use OCA\OpenRegister\Service\Merge\ReferenceRelinker;
use OCA\OpenRegister\Service\Merge\ReferencingObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeReferences
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Kernel\Contracts\MergeInstruction
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeRun
 * @uses   \OCA\OpenRegister\Service\Merge\ReferenceMove
 * @uses   \OCA\OpenRegister\Service\Merge\ReferenceRelinkPlan
 * @uses   \OCA\OpenRegister\Service\Merge\ReferencingObject
 */
final class MergeReferencesTest extends TestCase {

	private function run_(): MergeRun {
		$a = new ObjectEntity();
		$b = new ObjectEntity();
		return new MergeRun(new MergeInstruction('from-1', 'into-1', 'dup', 'ann'), new MergePair($a, $b, null, []));
	}//end run_()

	private function move(string $object, string $path, string $schema = 's1'): ReferenceMove {
		return new ReferenceMove(new ReferencingObject($object, 'r', $schema, []), $path, 'from-1', 'into-1');
	}//end move()

	public function testWithoutARelinkerEverythingIsANoOp(): void {
		$references = new MergeReferences(null);
		$this->assertSame([], $references->referencePreview('from-1', 'into-1'));
		$this->assertSame([], $references->referencePlan('from-1', 'into-1')->moves);
		$run = $this->run_();
		$references->guardReferenceCap($run);
		$references->relinkReferences($run);
		$this->assertSame([], $run->movedReferences);
		$this->assertSame([], $run->snapshot);
	}//end testWithoutARelinkerEverythingIsANoOp()

	public function testPlanDropsMovesOnTheSurvivorItself(): void {
		$relinker = $this->createMock(ReferenceRelinker::class);
		$relinker->method('plan')->willReturn(new ReferenceRelinkPlan([$this->move('x', 'a'), $this->move('into-1', 'b'), $this->move('y', 'c', 's2')], 100));
		$references = new MergeReferences($relinker);
		$this->assertCount(2, $references->referencePlan('from-1', 'into-1')->moves);
		$this->assertSame([['schema' => 's1', 'count' => 1], ['schema' => 's2', 'count' => 1]], $references->referencePreview('from-1', 'into-1'));
	}//end testPlanDropsMovesOnTheSurvivorItself()

	public function testCapGuardRefusesAPlanOverTheCap(): void {
		$relinker = $this->createMock(ReferenceRelinker::class);
		$relinker->method('plan')->willReturn(new ReferenceRelinkPlan([], 5, true));
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"from-1" is referenced from more than 5 places. Merge it with a bulk job instead.');
		(new MergeReferences($relinker))->guardReferenceCap($this->run_());
	}//end testCapGuardRefusesAPlanOverTheCap()

	public function testCapGuardPassesWithinTheCap(): void {
		$relinker = $this->createMock(ReferenceRelinker::class);
		$relinker->method('plan')->willReturn(new ReferenceRelinkPlan([], 5));
		(new MergeReferences($relinker))->guardReferenceCap($this->run_());
		$this->addToAssertionCount(1);
	}//end testCapGuardPassesWithinTheCap()

	public function testRelinkRecordsOnlyTheMovesThatWereWritten(): void {
		$relinker = $this->createMock(ReferenceRelinker::class);
		$relinker->method('plan')->willReturn(new ReferenceRelinkPlan([$this->move('x', 'a'), $this->move('y', 'b', 's2')], 100));
		$relinker->expects($this->once())->method('apply')->with($this->anything(), 'ann')->willReturn([
			'applied' => [['object' => 'x', 'path' => 'a', 'before' => 'from-1', 'after' => 'into-1']],
			'skipped' => [['object' => 'y', 'path' => 'b']],
		]);
		$run = $this->run_();
		(new MergeReferences($relinker))->relinkReferences($run);
		$this->assertSame([['schema' => 's1', 'count' => 1]], $run->movedReferences);
		$this->assertSame([['object' => 'y', 'path' => 'b']], $run->skippedReferences);
		$this->assertCount(1, $run->snapshot['referenceMoves']);
	}//end testRelinkRecordsOnlyTheMovesThatWereWritten()
}//end class
