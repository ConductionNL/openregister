<?php

/**
 * Unit tests for DryRunStep.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\DryRunStep;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\DryRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DryRunStepTest extends TestCase {

	/**
	 * The node call is the step's items, config and context as given.
	 *
	 * @return void
	 */
	public function testNodeCallCarriesTheStepInput(): void {
		$given = new FlowNodeCall(items: [['id' => 1], ['id' => 2]], config: ['field' => 'x'], context: ['dryRun' => true]);
		$step  = new DryRunStep(nodeId: 'n1', call: $given);

		$call = $step->nodeCall();

		self::assertSame(expected: $given, actual: $call);
		self::assertSame(expected: 'n1', actual: $step->nodeId);

		self::assertSame(expected: [['id' => 1], ['id' => 2]], actual: $call->items);
		self::assertSame(expected: ['field' => 'x'], actual: $call->config);
		self::assertSame(expected: ['dryRun' => true], actual: $call->context);
	}//end testNodeCallCarriesTheStepInput()

	/**
	 * The engine's step travels along when given and is empty otherwise.
	 *
	 * @return void
	 */
	public function testCarriesTheEnginesStepWhenGiven(): void {
		$engineStep = ['id' => 'n1', 'type' => 'read', 'config' => ['field' => 'x']];

		$with = new DryRunStep(nodeId: 'n1', call: new FlowNodeCall(config: ['field' => 'x']), step: $engineStep);
		$without = new DryRunStep(nodeId: 'n1', call: new FlowNodeCall());

		self::assertSame(expected: $engineStep, actual: $with->step);
		self::assertSame(expected: [], actual: $without->step);
	}//end testCarriesTheEnginesStepWhenGiven()

	/**
	 * A described step marks the report handle in its call's context as not performed, and a step without one is left alone.
	 *
	 * @return void
	 */
	public function testMarkNotPerformedWritesToTheReportInTheCallContext(): void {
		$report = new FlowStepReport();
		$step   = new DryRunStep(nodeId: 'n1', call: new FlowNodeCall(context: [FlowStepReport::CONTEXT_KEY => $report]));

		$step->markNotPerformed();
		(new DryRunStep(nodeId: 'n2', call: new FlowNodeCall(context: [])))->markNotPerformed();

		self::assertFalse(condition: $report->value('performed'));
	}//end testMarkNotPerformedWritesToTheReportInTheCallContext()
}//end class
