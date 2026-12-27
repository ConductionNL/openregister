<?php

/**
 * An edit-fields step can report named counts over its items.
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
 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepCounts;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\Nodes\SetFieldsNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Tests for `count` on the edit-fields step.
 */
final class SetFieldsCountTest extends TestCase {

	/**
	 * The node.
	 *
	 * @return SetFieldsNode The node.
	 */
	private function node(): SetFieldsNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new SetFieldsNode($l10n, $this->createMock(IURLGenerator::class));
	}//end node()

	/**
	 * Each count is its expression summed over the items the step returns, added to the report.
	 *
	 * @return void
	 */
	public function testACountIsSummedOverTheItems(): void {
		$report = new FlowStepReport();
		$report->put(key: FlowStepCounts::REPORT_KEY, value: ['missing' => 1]);
		$config = [
			'compute' => ['found' => ['var' => 'json.found']],
			'count' => ['missing' => ['-' => [['var' => 'json.wanted'], ['var' => 'json.found']]]],
		];

		$out = $this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['wanted' => 3, 'found' => 1]), FlowItems::item(json: ['wanted' => 2, 'found' => 2])],
			config: $config,
			context: [FlowStepReport::CONTEXT_KEY => $report]
		));

		$this->assertCount(2, $out);
		$this->assertSame(['missing' => 3], $report->value(key: FlowStepCounts::REPORT_KEY), 'two from this step, one already reported');
	}//end testACountIsSummedOverTheItems()

	/**
	 * A count whose expression is not valid is refused at save.
	 *
	 * @return void
	 */
	public function testAnInvalidCountIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node()->validateConfig(['set' => ['a' => 1], 'count' => ['x' => ['unknownOperator' => []]]]);
	}//end testAnInvalidCountIsRefused()
}//end class
