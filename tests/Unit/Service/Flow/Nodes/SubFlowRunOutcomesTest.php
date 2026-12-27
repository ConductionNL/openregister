<?php

/**
 * A sub-flow step adds what its children wrote to its step's report.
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
 *
 * @spec openspec/changes/dry-run-sub-flow-outcomes/specs/flow-run-outcome-summary/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the roll-up of child outcomes into the step's report.
 */
final class SubFlowRunOutcomesTest extends TestCase {

	/**
	 * A finished child whose log records one write.
	 *
	 * @param string $outcome The outcome of its write.
	 *
	 * @return FlowRun The child.
	 */
	private static function child(string $outcome): FlowRun {
		$run = new FlowRun();
		$run->setContext([FlowToken::CONTEXT_KEY => []]);
		$run->setLog([['transition' => 'write', 'type' => 'x.write', 'report' => [FlowWriteOutcomes::REPORT_KEY => [$outcome => 1]]]]);

		return $run;
	}//end child()

	/**
	 * A sub-flow call that shares one step report.
	 *
	 * @param FlowStepReport $report The step's report.
	 *
	 * @return SubFlowRun The call.
	 */
	private static function call(FlowStepReport $report): SubFlowRun {
		return new SubFlowRun(
			target: new SubFlowTarget(flow: ['id' => 'child'], flowId: 'child', stack: ['child']),
			config: ['flow' => 'child', 'fanOut' => true],
			context: [FlowStepReport::CONTEXT_KEY => $report, FlowToken::CONTEXT_KEY => new FlowToken()]
		);
	}//end call()

	/**
	 * The children of every pass of a repeat step add up in the one report the passes share.
	 *
	 * Each pass of a repeat step calls its body's sub-flow step anew. The outcomes
	 * of a later pass are added to the report, not put over the earlier ones.
	 *
	 * @return void
	 */
	public function testTheChildrenOfEveryPassAddUp(): void {
		$report = new FlowStepReport();
		$firstPass = self::call(report: $report);
		$firstPass->absorb(child: self::child(outcome: FlowWriteOutcomes::CREATED));
		$firstPass->absorb(child: self::child(outcome: FlowWriteOutcomes::CREATED));
		$secondPass = self::call(report: $report);
		$secondPass->absorb(child: self::child(outcome: FlowWriteOutcomes::UPDATED));

		$outcomes = $report->take()[FlowWriteOutcomes::REPORT_KEY];

		$this->assertSame(2, $outcomes[FlowWriteOutcomes::CREATED]);
		$this->assertSame(1, $outcomes[FlowWriteOutcomes::UPDATED]);
	}//end testTheChildrenOfEveryPassAddUp()

	/**
	 * A report holds what the step recorded since the last take, and nothing after it.
	 *
	 * @return void
	 */
	public function testAReportAnswersWhatItHoldsUntilItIsTaken(): void {
		$report = new FlowStepReport();
		$report->put(key: 'fetch', value: ['pages' => 2]);

		$this->assertSame(['pages' => 2], $report->value(key: 'fetch'));
		$this->assertNull($report->value(key: 'other'));
		$report->take();
		$this->assertNull($report->value(key: 'fetch'));
	}//end testAReportAnswersWhatItHoldsUntilItIsTaken()
}//end class
