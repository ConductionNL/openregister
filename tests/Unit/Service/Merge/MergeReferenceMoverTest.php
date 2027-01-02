<?php

/**
 * MergeReferenceMover moves the other references to the loser onto the survivor.
 *
 * Without a relinker nothing is previewed, refused or moved. With one, the
 * survivor's own references to the loser are left out of the plan, a plan past
 * the cap refuses the merge, and only the moves the relinker actually wrote are
 * reported as moved while the applied moves go into the snapshot.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReferenceMover;
use OCA\OpenRegister\Service\Merge\MergeRun;
use OCA\OpenRegister\Service\Merge\ReferenceMove;
use OCA\OpenRegister\Service\Merge\ReferenceRelinker;
use OCA\OpenRegister\Service\Merge\ReferenceRelinkPlan;
use OCA\OpenRegister\Service\Merge\ReferencingObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MergeReferenceMoverTest extends TestCase {

	private function move(string $object, string $schema): ReferenceMove {
		return new ReferenceMove(new ReferencingObject($object, 'crm', $schema, []), 'customer', 'from-uuid', 'into-uuid');
	}//end move()

	private function mergeRun(): MergeRun {
		$from = new ObjectEntity();
		$from->setUuid('from-uuid');
		$into = new ObjectEntity();
		$into->setUuid('into-uuid');

		return new MergeRun(new MergeInstruction(from: 'from-uuid', into: 'into-uuid', reason: 'dup', mergedBy: 'admin'), new MergePair($from, $into, null, []));
	}//end mergeRun()

	private function relinker(ReferenceRelinkPlan $plan, array $applied = []): ReferenceRelinker {
		$relinker = $this->createMock(ReferenceRelinker::class);
		$relinker->method('plan')->willReturn($plan);
		$relinker->method('apply')->willReturn(['applied' => $applied, 'skipped' => []]);

		return $relinker;
	}//end relinker()

	public function testWithoutARelinkerNothingHappens(): void {
		$mover = new MergeReferenceMover();
		$run   = $this->mergeRun();

		$this->assertSame([], $mover->referencePreview('from-uuid', 'into-uuid'));
		$mover->guardReferenceCap($run);
		$mover->relinkReferences($run);
		$this->assertArrayNotHasKey('referenceMoves', $run->snapshot);
	}//end testWithoutARelinkerNothingHappens()

	public function testThePreviewLeavesOutTheSurvivorsOwnReferences(): void {
		$plan  = new ReferenceRelinkPlan([$this->move('order-1', 'order'), $this->move('into-uuid', 'organisation'), $this->move('order-2', 'order')], 5000);
		$mover = new MergeReferenceMover($this->relinker($plan));

		$this->assertSame([['schema' => 'order', 'count' => 2]], $mover->referencePreview('from-uuid', 'into-uuid'));
	}//end testThePreviewLeavesOutTheSurvivorsOwnReferences()

	public function testAPlanPastTheCapRefusesTheMerge(): void {
		$mover = new MergeReferenceMover($this->relinker(new ReferenceRelinkPlan([], 10, true)));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"from-uuid" is referenced from more than 10 places.');
		$mover->guardReferenceCap($this->mergeRun());
	}//end testAPlanPastTheCapRefusesTheMerge()

	public function testOnlyTheWrittenMovesAreReportedAndTheAppliedOnesSnapshotted(): void {
		$plan    = new ReferenceRelinkPlan([$this->move('order-1', 'order'), $this->move('invoice-1', 'invoice')], 5000);
		$applied = [['object' => 'order-1', 'path' => 'customer', 'before' => 'from-uuid', 'after' => 'into-uuid']];
		$run     = $this->mergeRun();

		(new MergeReferenceMover($this->relinker($plan, $applied)))->relinkReferences($run);

		$this->assertSame($applied, $run->snapshot['referenceMoves']);
		$this->assertSame([['schema' => 'order', 'count' => 1]], $run->movedReferences);
		$this->assertSame([], $run->skippedReferences);
	}//end testOnlyTheWrittenMovesAreReportedAndTheAppliedOnesSnapshotted()
}//end class
