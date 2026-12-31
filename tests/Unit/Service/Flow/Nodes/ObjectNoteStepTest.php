<?php

/**
 * ObjectNoteStep: the state of one object-note firing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteStep;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteStepTest extends TestCase {

	private function step(array $config = []): ObjectNoteStep {
		return new ObjectNoteStep(new FlowNodeCall(config: $config), $this->createMock(IUser::class));
	}

	public function testTheFiringStartsAtTheFirstItem(): void {
		$this->assertSame('0', $this->step()->index);
	}

	public function testAtMovesTheFiringToTheItemAndReturnsItself(): void {
		$step = $this->step();
		$this->assertSame($step, $step->at('3'));
		$this->assertSame('3', $step->index);
	}

	public function testAnObjectCountsAsCheckedOnlyFromTheSecondAsk(): void {
		$step = $this->step();
		$this->assertFalse($step->checked('obj-1'));
		$this->assertTrue($step->checked('obj-1'));
		$this->assertFalse($step->checked('obj-2'));
	}

	public function testAFailedItemBecomesAFailedOutcomeWithItsReason(): void {
		$this->assertSame(
			['outcome' => 'failed', 'noteId' => null, 'reason' => 'no rights'],
			$this->step()->failed(new RuntimeException('no rights'))
		);
	}

	public function testFailFastRaisesTheFailureInstead(): void {
		$failure = new RuntimeException('no rights');
		try {
			$this->step(['failFast' => true])->failed($failure);
			$this->fail('failFast must raise the failure');
		} catch (RuntimeException $caught) {
			$this->assertSame($failure, $caught);
		}
	}

	public function testAFailFastThatIsNotExactlyTrueDoesNotRaise(): void {
		$this->assertSame('failed', $this->step(['failFast' => 'true'])->failed(new RuntimeException('x'))['outcome']);
	}
}
