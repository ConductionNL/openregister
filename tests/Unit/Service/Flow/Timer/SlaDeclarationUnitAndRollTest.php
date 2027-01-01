<?php

/**
 * Direct tests for SlaDeclaration::validateUnit() and validateRoll(), called on their own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use OCA\OpenRegister\Service\Flow\Timer\SlaDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\SlaDeclaration::class)]
final class SlaDeclarationUnitAndRollTest extends TestCase {

	/**
	 * Every declared unit is returned unchanged.
	 *
	 * @return void
	 */
	public function testEveryDeclaredUnitIsAccepted(): void {
		$declaration = new SlaDeclaration();
		foreach (SlaCalculatorInterface::UNITS as $unit) {
			$this->assertSame($unit, $declaration->validateUnit($unit));
		}
	}//end testEveryDeclaredUnitIsAccepted()

	/**
	 * Values that are not exactly a declared unit.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function refusedUnits(): array {
		return [
			'other case' => ['Hours'],
			'padded' => [' hours'],
			'trailing newline' => ["hours\n"],
			'empty' => [''],
			'null' => [null],
			'list' => [['hours']],
			'integer' => [1],
			'true (loosely equal to any text)' => [true],
		];
	}//end refusedUnits()

	/**
	 * A unit that is not exactly declared is refused, naming the allowed units.
	 *
	 * @param mixed $unit The unit.
	 *
	 * @return void
	 */
	#[DataProvider('refusedUnits')]
	public function testAnUndeclaredUnitIsRefused(mixed $unit): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage(
			sprintf("Unit '%s' is refused: use one of %s.", var_export($unit, true), implode(', ', SlaCalculatorInterface::UNITS))
		);

		(new SlaDeclaration())->validateUnit($unit);
	}//end testAnUndeclaredUnitIsRefused()

	/**
	 * A missing roll (null or empty text) means no roll; a declared one is kept.
	 *
	 * @return void
	 */
	public function testRollDefaultsToNoneAndKeepsADeclaredRoll(): void {
		$declaration = new SlaDeclaration();

		$this->assertSame(SlaCalculatorInterface::ROLL_NONE, $declaration->validateRoll(null));
		$this->assertSame(SlaCalculatorInterface::ROLL_NONE, $declaration->validateRoll(''));
		foreach (SlaCalculatorInterface::ROLLS as $roll) {
			$this->assertSame($roll, $declaration->validateRoll($roll));
		}
	}//end testRollDefaultsToNoneAndKeepsADeclaredRoll()

	/**
	 * Rolls that are not exactly declared.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function refusedRolls(): array {
		return [
			'other case' => ['Next'],
			'trailing newline' => ["next\n"],
			'whitespace only' => [' '],
			'false' => [false],
			'zero' => [0],
			'true (loosely equal to any text)' => [true],
		];
	}//end refusedRolls()

	/**
	 * A roll that is not exactly declared is refused, naming the allowed rolls.
	 *
	 * @param mixed $roll The roll.
	 *
	 * @return void
	 */
	#[DataProvider('refusedRolls')]
	public function testAnUndeclaredRollIsRefused(mixed $roll): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage(
			sprintf("rollToWorkingDay '%s' is refused: use one of %s.", var_export($roll, true), implode(', ', SlaCalculatorInterface::ROLLS))
		);

		(new SlaDeclaration())->validateRoll($roll);
	}//end testAnUndeclaredRollIsRefused()
}//end class
