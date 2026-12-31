<?php

/**
 * IterationPassTrace: one pass of an iteration recorded as a sub-step of the
 * step report, named and closed by how the pass ended.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowSubStep;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\Nodes\IterationPass;
use OCA\OpenRegister\Service\Flow\Nodes\IterationPassTrace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(IterationPassTrace::class)]
#[UsesClass(FlowPageCursor::class)]
#[UsesClass(FlowStepReport::class)]
#[UsesClass(FlowSubStep::class)]
#[UsesClass(FlowSuspension::class)]
#[UsesClass(IterationPass::class)]
final class IterationPassTraceTest extends TestCase {

	private function pass(?FlowStepReport $report, int $index, ?FlowPageCursor $cursor = null): IterationPass {
		$context = ['iteration' => ['index' => $index]];
		if ($report !== null) {
			$context[FlowStepReport::CONTEXT_KEY] = $report;
		}

		return new IterationPass(context: $context, cursor: $cursor);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function substeps(FlowStepReport $report): array {
		return ($report->take()['substeps'] ?? []);
	}

	public function testACompletedPassIsRecordedWithItsCounts(): void {
		$report = new FlowStepReport();
		$trace  = new IterationPassTrace(pass: $this->pass(report: $report, index: 2));

		$answer = $trace->record(run: static fn (): array => ['done' => true]);
		$trace->close(sourced: 5, returned: 3);

		$this->assertSame(['done' => true], $answer);
		$steps = $this->substeps(report: $report);
		$this->assertCount(1, $steps);
		$this->assertSame('Pass 3', $steps[0]['name']);
		$this->assertSame('completed', $steps[0]['status']);
		$this->assertSame(['index' => 2], $steps[0]['input']);
		$this->assertSame(['items' => 5, 'out' => 3], $steps[0]['counts']);
		$this->assertArrayNotHasKey('output', $steps[0]);
	}

	public function testWithoutAReturnedCountOnlyTheSourcedItemsAreCounted(): void {
		$report = new FlowStepReport();
		$trace  = new IterationPassTrace(pass: $this->pass(report: $report, index: 0));

		$trace->record(run: static fn (): ?array => null);
		$trace->close(sourced: 4, returned: null);

		$this->assertSame(['items' => 4], $this->substeps(report: $report)[0]['counts']);
	}

	public function testAPagedPassIsAPageWithItsCursorAndWhatComesNext(): void {
		$report = new FlowStepReport();
		$cursor = new FlowPageCursor(current: 'abc');
		$trace  = new IterationPassTrace(pass: $this->pass(report: $report, index: 0, cursor: $cursor));

		$trace->record(run: static fn (): ?array => null);
		$cursor->next(cursor: 'def');
		$trace->close(sourced: 10, returned: null);

		$step = $this->substeps(report: $report)[0];
		$this->assertSame('Page 1', $step['name']);
		$this->assertSame(['index' => 0, 'cursor' => 'abc'], $step['input']);
		$this->assertSame(['next' => 'def', 'last' => false], $step['output']);
	}

	public function testTheLastPageSaysSo(): void {
		$report = new FlowStepReport();
		$cursor = new FlowPageCursor(current: 'abc');
		$trace  = new IterationPassTrace(pass: $this->pass(report: $report, index: 1, cursor: $cursor));

		$trace->record(run: static fn (): ?array => null);
		$cursor->last();
		$trace->close(sourced: 1, returned: null);

		$step = $this->substeps(report: $report)[0];
		$this->assertSame('Page 2', $step['name']);
		$this->assertTrue($step['output']['last']);
	}

	public function testAFailingPassIsRecordedAsFailedAndRethrown(): void {
		$report = new FlowStepReport();
		$trace  = new IterationPassTrace(pass: $this->pass(report: $report, index: 0));
		$error  = new RuntimeException('source down');

		try {
			$trace->record(run: static fn (): array => throw $error);
			$this->fail('The error must be rethrown.');
		} catch (RuntimeException $caught) {
			$this->assertSame($error, $caught);
		}

		// The pass is already closed: a late close() records nothing more.
		$trace->close(sourced: 1, returned: 1);

		$steps = $this->substeps(report: $report);
		$this->assertCount(1, $steps);
		$this->assertSame('failed', $steps[0]['status']);
		$this->assertSame('source down', $steps[0]['error']);
	}

	public function testASuspendedPassIsSkippedWithTheReason(): void {
		$report = new FlowStepReport();
		$trace  = new IterationPassTrace(pass: $this->pass(report: $report, index: 0));

		$this->expectException(FlowSuspension::class);
		try {
			$trace->record(run: static fn (): array => throw new FlowSuspension(reason: 'waiting for approval'));
		} finally {
			$step = $this->substeps(report: $report)[0];
			$this->assertSame('skipped', $step['status']);
			$this->assertSame('waiting for approval', $step['error']);
		}
	}

	public function testWithoutAReportNothingIsRecordedAndThePassStillRuns(): void {
		$trace = new IterationPassTrace(pass: $this->pass(report: null, index: 0));

		$this->assertSame(['ran' => true], $trace->record(run: static fn (): array => ['ran' => true]));
		$trace->close(sourced: 1, returned: 1);

		$this->expectException(RuntimeException::class);
		$trace->record(run: static fn (): array => throw new RuntimeException('still thrown'));
	}

	public function testAReportOfAnotherTypeInTheContextIsIgnored(): void {
		$trace = new IterationPassTrace(pass: new IterationPass(context: [FlowStepReport::CONTEXT_KEY => 'not a report'], cursor: null));

		$this->assertNull($trace->record(run: static fn (): ?array => null));
		$trace->close(sourced: 0, returned: null);
		$this->addToAssertionCount(1);
	}
}
