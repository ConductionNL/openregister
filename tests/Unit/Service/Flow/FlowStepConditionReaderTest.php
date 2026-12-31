<?php

/**
 * FlowStepConditionReader: reading and checking a step's condition.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowStepCondition;
use OCA\OpenRegister\Service\Flow\FlowStepConditionReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Covers the save-time preflight (problemWith) and the run-time read (fromStep).
 */
class FlowStepConditionReaderTest extends TestCase {

	/**
	 * A well-formed expression: the item's status is "open".
	 */
	private const OPEN = ['==' => [['var' => 'json.status'], 'open']];

	/**
	 * A step without a condition or a mode is ungated and has no problem.
	 *
	 * @return void
	 */
	public function testAStepWithoutAConditionIsUngated(): void {
		$reader = new FlowStepConditionReader();
		$step = ['node' => 'n1', 'onError' => 'stop'];

		$this->assertNull($reader->problemWith(step: $step));
		$this->assertNull($reader->fromStep(step: $step));
	}//end testAStepWithoutAConditionIsUngated()

	/**
	 * Keys present but null count as not declared.
	 *
	 * @return void
	 */
	public function testNullKeysCountAsNotDeclared(): void {
		$reader = new FlowStepConditionReader();
		$step = [FlowStepCondition::CONDITION => null, FlowStepCondition::MODE => null];

		$this->assertNull($reader->problemWith(step: $step));
		$this->assertNull($reader->fromStep(step: $step));
	}//end testNullKeysCountAsNotDeclared()

	/**
	 * A valid condition in either mode reads into a condition that splits by
	 * its expression and merges by its mode.
	 *
	 * @param string  $mode     The conditionMode.
	 * @param integer $outCount The items after the merge: skip passes the closed one through, drop leaves it out.
	 *
	 * @return void
	 */
	#[DataProvider('modes')]
	public function testAValidConditionIsRead(string $mode, int $outCount): void {
		$reader = new FlowStepConditionReader();
		$step = [FlowStepCondition::CONDITION => self::OPEN, FlowStepCondition::MODE => $mode];

		$this->assertNull($reader->problemWith(step: $step));
		$condition = $reader->fromStep(step: $step);
		$this->assertInstanceOf(FlowStepCondition::class, $condition);

		$matched = $condition->split([['json' => ['status' => 'open']], ['json' => ['status' => 'closed']]], []);
		$this->assertCount(1, $matched, 'only the open item reaches the node');
		$this->assertCount($outCount, $condition->merge([['json' => ['x' => 1], 'pairedItem' => ['item' => 0]]]));
	}//end testAValidConditionIsRead()

	/**
	 * The two modes a condition may have.
	 *
	 * @return array<string, array{0: string, 1: integer}>
	 */
	public static function modes(): array {
		return [
			'skip' => [FlowStepCondition::MODE_SKIP, 2],
			'drop' => [FlowStepCondition::MODE_DROP, 1],
		];
	}//end modes()

	/**
	 * Each malformed declaration gets its own plain-words problem, and the run refuses it.
	 *
	 * @param array  $step     The step.
	 * @param string $expected A part of the problem text.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedConditionIsNamedAndRefused(array $step, string $expected): void {
		$reader = new FlowStepConditionReader();

		$problem = $reader->problemWith(step: $step);
		$this->assertNotNull($problem);
		$this->assertStringContainsString($expected, $problem);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($problem);
		$reader->fromStep(step: $step);
	}//end testAMalformedConditionIsNamedAndRefused()

	/**
	 * Malformed declarations and the problem each one reports.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function malformed(): array {
		$c = FlowStepCondition::CONDITION;
		$m = FlowStepCondition::MODE;
		return [
			'mode without a condition' => [[$m => 'skip'], 'conditionMode is set but the step has no condition'],
			'empty condition' => [[$c => [], $m => 'skip'], 'conditionMode is set but the step has no condition'],
			'condition without a mode' => [[$c => self::OPEN], 'needs conditionMode "skip"'],
			'unknown mode' => [[$c => self::OPEN, $m => 'filter'], 'needs conditionMode "skip"'],
			'mode that is not a string' => [[$c => self::OPEN, $m => 1], 'needs conditionMode "skip"'],
			'fixed value' => [[$c => true, $m => 'drop'], 'must be an expression, not a fixed value'],
			'fixed string' => [[$c => 'open', $m => 'skip'], 'must be an expression, not a fixed value'],
			'unknown operator' => [[$c => ['no_such_operator' => [1, 2]], $m => 'skip'], 'is not a valid expression'],
		];
	}//end malformed()

	/**
	 * The presence check comes before the mode check: a mode alone reports the missing condition.
	 *
	 * @return void
	 */
	public function testAMissingConditionIsReportedBeforeAnUnknownMode(): void {
		$reader = new FlowStepConditionReader();

		$this->assertSame(
			'conditionMode is set but the step has no condition.',
			$reader->problemWith(step: [FlowStepCondition::MODE => 'filter'])
		);
	}//end testAMissingConditionIsReportedBeforeAnUnknownMode()
}//end class
