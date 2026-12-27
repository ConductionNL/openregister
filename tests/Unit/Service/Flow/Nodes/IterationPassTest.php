<?php

/**
 * IterationPass: one pass of a loop, its index and the context its source reads.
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

use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\Nodes\IterationPass;
use OCA\OpenRegister\Service\Flow\Nodes\IterationPassTrace;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
 */
class IterationPassTest extends TestCase {

	public function testTheIndexComesFromTheIterationContext(): void {
		$this->assertSame(3, (new IterationPass(context: ['iteration' => ['index' => '3']], cursor: null))->index());
		$this->assertSame(0, (new IterationPass(context: [], cursor: null))->index());
	}

	public function testWithoutACursorTheSourceReadsTheContextAsIs(): void {
		$context = ['iteration' => ['index' => 1], 'x' => 'y'];

		$this->assertSame($context, (new IterationPass(context: $context, cursor: null))->sourceContext());
	}

	/**
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function testWithACursorTheSourceContextCarriesIt(): void {
		$cursor = new FlowPageCursor(current: 'page-2');

		$context = (new IterationPass(context: ['x' => 'y'], cursor: $cursor))->sourceContext();

		$this->assertSame($cursor, $context[FlowPageCursor::CONTEXT_KEY]);
		$this->assertSame('y', $context['x']);
	}

	public function testEveryPassHasItsOwnTrace(): void {
		$pass = new IterationPass(context: [FlowStepReport::CONTEXT_KEY => new FlowStepReport()], cursor: null);

		$this->assertInstanceOf(IterationPassTrace::class, $pass->trace);
		$this->assertSame(['ran' => true], $pass->trace->record(static fn (): array => ['ran' => true]));
	}
	public function testAPagedPassIsASubStepWithItsCursorAndCounts(): void {
		$report = new FlowStepReport();
		$cursor = new FlowPageCursor(current: 'c1');
		$cursor->next('c2');
		$pass = new IterationPass(context: [FlowStepReport::CONTEXT_KEY => $report, 'iteration' => ['index' => 1]], cursor: $cursor);

		$pass->trace->record(static fn (): array => []);
		$pass->trace->close(3, 2);

		$step = $report->take()['substeps'][0];
		$this->assertSame('Page 2', $step['name']);
		$this->assertSame('completed', $step['status']);
		$this->assertSame(['index' => 1, 'cursor' => 'c1'], $step['input']);
		$this->assertSame(['next' => 'c2', 'last' => false], $step['output']);
		$this->assertSame(['items' => 3, 'out' => 2], $step['counts']);
	}

	public function testAPlainPassWithoutAReturnCountHasNoOutput(): void {
		$report = new FlowStepReport();
		$pass   = new IterationPass(context: [FlowStepReport::CONTEXT_KEY => $report], cursor: null);

		$pass->trace->record(static fn (): ?array => null);
		$pass->trace->close(4, null);
		$pass->trace->close(5, 5);

		$steps = $report->take()['substeps'];
		$this->assertCount(1, $steps);
		$this->assertSame('Pass 1', $steps[0]['name']);
		$this->assertSame(['items' => 4], $steps[0]['counts']);
		$this->assertArrayNotHasKey('output', $steps[0]);
	}

	public function testAFailingPassIsAFailedSubStepAndTheErrorGoesOn(): void {
		$report = new FlowStepReport();
		$pass   = new IterationPass(context: [FlowStepReport::CONTEXT_KEY => $report], cursor: null);

		try {
			$pass->trace->record(static function (): never {
				throw new RuntimeException('bad');
			});
			$this->fail('the error was swallowed');
		} catch (RuntimeException $error) {
			$this->assertSame('bad', $error->getMessage());
		}

		$step = $report->take()['substeps'][0];
		$this->assertSame('failed', $step['status']);
		$this->assertSame('bad', $step['error']);
	}

	public function testASuspendedPassIsASkippedSubStep(): void {
		$report = new FlowStepReport();
		$pass   = new IterationPass(context: [FlowStepReport::CONTEXT_KEY => $report], cursor: null);

		try {
			$pass->trace->record(static function (): never {
				throw new FlowSuspension(reason: 'waiting on approval');
			});
		} catch (FlowSuspension) {
			$this->addToAssertionCount(1);
		}

		$this->assertSame('skipped', $report->take()['substeps'][0]['status']);
	}

	public function testWithoutAReportTheTraceOnlyRuns(): void {
		$pass = new IterationPass(context: [], cursor: null);

		$this->assertSame(['x'], $pass->trace->record(static fn (): array => ['x']));
		$pass->trace->close(1, 1);
		$this->addToAssertionCount(1);
	}
}
