<?php

/**
 * The role interfaces SlaCalculatorInterface is the union of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Service\Flow\Timer\SlaArithmeticInterface;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use OCA\OpenRegister\Service\Flow\Timer\SlaMeasureInterface;
use OCA\OpenRegister\Service\Flow\Timer\SlaRollInterface;
use OCA\OpenRegister\Service\Flow\Timer\SlaUnitsInterface;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;

/**
 * Each role is part of SlaCalculatorInterface and of SlaCalculator, is bound to the calculator, and the
 * roles together declare every method and constant of the interface exactly once.
 */
final class SlaCalculatorRolesTest extends TestCase {

	private const ROLES = [
		SlaArithmeticInterface::class,
		SlaMeasureInterface::class,
		SlaRollInterface::class,
		SlaUnitsInterface::class,
	];

	/**
	 * One case per role.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function roles(): array {
		$cases = [];
		foreach (self::ROLES as $role) {
			$cases[$role] = [$role];
		}

		return $cases;
	}//end roles()

	#[DataProvider('roles')]
	public function testTheRoleIsPartOfTheInterfaceAndTheCalculator(string $role): void {
		self::assertContains($role, class_implements(SlaCalculatorInterface::class));
		self::assertContains($role, class_implements(SlaCalculator::class));
	}//end testTheRoleIsPartOfTheInterfaceAndTheCalculator()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheCalculator(string $role): void {
		self::assertSame(SlaCalculator::class, ProcessesServiceBindings::bindings()[$role] ?? null);
	}//end testTheRoleIsBoundToTheCalculator()

	public function testTheRolesPartitionTheMethods(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(SlaCalculatorInterface::class))->getMethods()
		);
		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
		self::assertCount(count($all), array_unique($declared));
	}//end testTheRolesPartitionTheMethods()

	public function testTheRolesPartitionTheConstants(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getReflectionConstants() as $constant) {
				self::assertSame($role, $constant->getDeclaringClass()->getName(), $constant->getName() . ' is declared once');
				$declared[] = $constant->getName();
			}
		}

		$all = array_map(
			static fn (ReflectionClassConstant $constant): string => $constant->getName(),
			(new ReflectionClass(SlaCalculatorInterface::class))->getReflectionConstants()
		);
		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
		self::assertSame([SlaRollInterface::ROLL_NONE, SlaRollInterface::ROLL_NEXT, SlaRollInterface::ROLL_PREVIOUS], SlaCalculatorInterface::ROLLS);
		self::assertSame(SlaUnitsInterface::UNITS, SlaCalculatorInterface::UNITS);
	}//end testTheRolesPartitionTheConstants()
}//end class
