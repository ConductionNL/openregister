<?php

/**
 * StateRefusalOperand: the field a refused state condition turned on, so a refusal can name it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Lifecycle\StateRefusalOperand;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\StateRefusalOperand::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
class StateRefusalOperandTest extends TestCase {

	/**
	 * The object the conditions are judged against.
	 */
	private const DOCUMENT = ['status' => 'open', 'amount' => 5, 'owner' => ''];

	/**
	 * Conditions that refused, and the field each one turned on.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusals(): array {
		$statusOpen = ['==' => [['var' => 'status'], 'open']];
		$amountOverTen = ['>' => [['var' => 'amount'], 10]];

		return [
			'a comparison' => [['==' => [['var' => 'status'], 'closed']], 'status'],
			'a membership test' => [['in' => [['var' => 'status'], ['closed', 'done']]], 'status'],
			'a reference with a default' => [['==' => [['var' => ['status', 'none']], 'closed']], 'status'],
			'a prop reference' => [['!' => [['prop' => ['owner']]]], 'owner'],
			'the clause of an and that failed' => [['and' => [$statusOpen, $amountOverTen]], 'amount'],
			'the first clause of an or' => [['or' => [['==' => [['var' => 'owner'], 'x']], ['==' => [['var' => 'status'], 'closed']]]], 'owner'],
			'a failing clause nested in an and' => [
				['and' => [$statusOpen, ['or' => [$amountOverTen, ['==' => [['var' => 'owner'], 'y']]]]]],
				'amount',
			],
		];
	}//end refusals()

	/**
	 * Conditions that carry a note beside their operator, which the tracer does not read:
	 * the field is then found by walking the condition.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function annotatedRefusals(): array {
		$note = ['note' => 'Only a closed case can be archived'];

		return [
			'a comparison' => [['==' => [['var' => 'status'], 'closed']] + $note, 'status'],
			'a prop reference' => [['!' => [['prop' => ['owner']]]] + $note, 'owner'],
			'a reference with a default' => [['==' => [['var' => ['amount', 0]], 1]] + $note, 'amount'],
			'the first clause of an or' => [
				['or' => [['==' => [['var' => 'owner'], '']] + $note, ['==' => [['var' => 'status'], 'closed']] + $note]],
				'owner',
			],
			'constants only' => [['==' => [1, 2]] + $note, null],
		];
	}//end annotatedRefusals()

	/**
	 * Conditions that turned on no field.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function withoutAField(): array {
		return [
			'constants only' => [['==' => [1, 2]]],
			'an empty reference' => [['!' => [['var' => '']]]],
			'an and whose every clause holds' => [['and' => [['==' => [['var' => 'status'], 'open']]]]],
			'not a condition' => [false],
		];
	}//end withoutAField()

	/**
	 * The operand reader over the real condition dialect.
	 *
	 * @return StateRefusalOperand
	 */
	private function operand(): StateRefusalOperand {
		return new StateRefusalOperand(new ConditionDialect($this->createMock(CalculationEvaluatorInterface::class)));
	}//end operand()

	/**
	 * A refused condition names the field it turned on.
	 *
	 * @param mixed  $condition The condition that refused.
	 * @param string $field     The field it turned on.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusalNamesTheFieldItTurnedOn(mixed $condition, string $field): void {
		$this->assertSame($field, $this->operand()->of(['condition' => $condition, 'document' => self::DOCUMENT, 'message' => 'Refused']));
	}//end testARefusalNamesTheFieldItTurnedOn()

	/**
	 * A condition with a note beside its operator still names the field it turned on.
	 *
	 * @param mixed       $condition The condition that refused.
	 * @param string|null $field     The field it turned on, or null when it names none.
	 *
	 * @return void
	 */
	#[DataProvider('annotatedRefusals')]
	public function testAnAnnotatedConditionIsWalkedForItsField(mixed $condition, ?string $field): void {
		$this->assertSame($field, $this->operand()->of(['condition' => $condition, 'document' => self::DOCUMENT, 'message' => 'Refused']));
	}//end testAnAnnotatedConditionIsWalkedForItsField()

	/**
	 * A condition that turned on no field names none.
	 *
	 * @param mixed $condition The condition.
	 *
	 * @return void
	 */
	#[DataProvider('withoutAField')]
	public function testAConditionWithoutAFieldNamesNone(mixed $condition): void {
		$this->assertNull($this->operand()->of(['condition' => $condition, 'document' => self::DOCUMENT, 'message' => 'Refused']));
	}//end testAConditionWithoutAFieldNamesNone()
}//end class
