<?php

/**
 * SchemaWriteOnlyInterface holds the write-only rules split out of SchemaPropertyAuthorizationInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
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

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\SchemaPropertyAuthorizationInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaWriteOnlyInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps every method reachable through SchemaInterface and keeps both halves thin.
 */
final class SchemaWriteOnlySplitTest extends TestCase {

	private const WRITE_ONLY_METHODS = ['hasWriteOnlyProperties', 'getWriteOnlyProperties', 'hasWriteOnlyPaths', 'getWriteOnlyPaths'];

	public function testTheWriteOnlyInterfaceDeclaresTheFourRetentionSwitches(): void {
		$declared = $this->declaredMethods(SchemaWriteOnlyInterface::class);

		$this->assertEqualsCanonicalizing(self::WRITE_ONLY_METHODS, $declared);
	}

	public function testTheAuthorizationInterfaceNoLongerDeclaresThemButStillInheritsThem(): void {
		$declared = $this->declaredMethods(SchemaPropertyAuthorizationInterface::class);

		$this->assertSame([], array_intersect(self::WRITE_ONLY_METHODS, $declared));
		$this->assertLessThanOrEqual(8, count($declared));
		$this->assertTrue(is_subclass_of(SchemaPropertyAuthorizationInterface::class, SchemaWriteOnlyInterface::class));
	}

	public function testSchemaInterfaceStillExposesEveryWriteOnlyRule(): void {
		foreach (self::WRITE_ONLY_METHODS as $method) {
			$this->assertTrue(method_exists(SchemaInterface::class, $method), $method);
		}
	}

	/**
	 * @return string[] Names of the methods an interface declares itself.
	 */
	private function declaredMethods(string $interface): array {
		$names = [];
		foreach ((new ReflectionClass($interface))->getMethods() as $method) {
			if ($method->getDeclaringClass()->getName() === $interface) {
				$names[] = $method->getName();
			}
		}

		return $names;
	}
}//end class
