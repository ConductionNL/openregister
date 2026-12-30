<?php

/**
 * Unit tests for CalculationOperatorTable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationOperatorTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The table reads the shipped operator file, and the evaluator answers from the same table.
 */
#[CoversClass(CalculationOperatorTable::class)]
final class CalculationOperatorTableTest extends TestCase {

	/**
	 * The table holds the shipped file's operators with their descriptors.
	 *
	 * @return void
	 */
	public function testTheTableIsTheShippedFile(): void {
		$file = json_decode(
			(string) file_get_contents(dirname(__DIR__, 4) . '/lib/Service/Calculation/calculation-operators.json'),
			true
		);

		$this->assertSame(expected: $file, actual: CalculationOperatorTable::all());
		$this->assertSame(expected: 'dict', actual: CalculationOperatorTable::all()['pick']['arity']);
	}//end testTheTableIsTheShippedFile()

	/**
	 * A declared operator is known; an unknown name is not.
	 *
	 * @return void
	 */
	public function testHasAnswersForDeclaredOperatorsOnly(): void {
		$this->assertTrue(condition: CalculationOperatorTable::has(op: 'pick'));
		$this->assertFalse(condition: CalculationOperatorTable::has(op: 'no-such-operator'));
	}//end testHasAnswersForDeclaredOperatorsOnly()

	/**
	 * The evaluator's own operators() still answers, from the same table.
	 *
	 * @return void
	 */
	public function testTheEvaluatorReadsTheSameTable(): void {
		$this->assertSame(expected: CalculationOperatorTable::all(), actual: CalculationEvaluator::operators());
	}//end testTheEvaluatorReadsTheSameTable()
}//end class
