<?php

/**
 * DecisionTableEvaluatorTailTest: a rule whose input entries are not a list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn;

use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A rule without a list of input entries has no conditions, so it matches any input.
 */
#[CoversClass(DecisionTableEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\ResolvedInputs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\RuleMatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\UnaryTestEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\UnaryTestValue::class)]
class DecisionTableEvaluatorTailTest extends TestCase {

	/**
	 * Input entries that are not a list are read as no entries: every cell is "-".
	 *
	 * @return void
	 */
	public function testARuleWithoutAListOfInputEntriesMatchesAnyInput(): void {
		$result = (new DecisionTableEvaluator())->evaluate(
			decisionTable: [
				'hitPolicy' => 'FIRST',
				'inputs' => [['name' => 'severity', 'type' => 'string']],
				'outputs' => [['name' => 'intervention', 'type' => 'string']],
				'rules' => [
					['id' => 'strict', 'inputEntries' => ['"ernstig"'], 'outputEntries' => ['boete']],
					['id' => 'catch-all', 'inputEntries' => 'not a list', 'outputEntries' => ['waarschuwing']],
				],
			],
			inputs: ['severity' => 'licht']
		);

		$this->assertSame(['catch-all'], $result['matchedRuleIds']);
		$this->assertSame(['intervention' => 'waarschuwing'], $result['outputs']);
	}//end testARuleWithoutAListOfInputEntriesMatchesAnyInput()
}//end class
